<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Transfer;

use KramKit\Blog\Model\{Database, Library, Rules, Studio};

/** Portable blog data; identifiers are remapped on import. */
class Archive
{
    public function __construct(
        private readonly Studio $studio,
        private readonly Rules $rules,
        private readonly Database $sql
    ) {
    }

    /** Read only a named staging table or view on the configured Magento connection. */
    public function stagingRows(string $batch): array
    {
        if (!preg_match('/^[a-z][a-z0-9_]{0,29}$/D', $batch)) {
            throw new \InvalidArgumentException('Use a batch name of up to 30 lowercase letters, digits or underscores starting with a letter.');
        }
        $db = $this->sql->db();
        $table = $this->sql->table('import_' . $batch);
        $fields = array_intersect(['source_id', ...Source::FIELDS], array_keys($db->describeTable($table)));
        if (!in_array('source_id', $fields, true) || !in_array('title', $fields, true)) {
            throw new \InvalidArgumentException('The staging batch requires source_id and title columns.');
        }
        $lengths = array_map(static fn(string $field): string => 'COALESCE(OCTET_LENGTH(' . $db->quoteIdentifier($field) . '), 0)', $fields);
        $select = $db->select()->from($table, $fields)->order('source_id ASC')->limit(1001);
        $sizes = (clone $select)->reset(\Magento\Framework\DB\Select::COLUMNS)
            ->columns(new \Zend_Db_Expr(implode(' + ', $lengths)));
        $bytes = $db->fetchCol($sizes);
        if (count($bytes) > 1000 || array_sum($bytes) > Source::LIMIT) {
            throw new \InvalidArgumentException('Split staging data into batches of up to 1,000 articles and 10 MiB.');
        }
        $rows = $db->fetchAll($select);
        $keys = array_column($rows, 'source_id');
        if (count($rows) !== count($bytes) || count(array_unique($keys)) !== count($rows)
            || in_array(null, $keys, true) || in_array('', $keys, true)
        ) {
            throw new \InvalidArgumentException('Use a stable staging batch with unique, nonempty source IDs.');
        }
        return $rows;
    }

    public function export(): array
    {
        return $this->studio->transaction(function (): array {
            $posts = [];
            $page = 1;
            do {
                $batch = $this->studio->posts(['sort' => 'id'], $page++, 100);
                array_push($posts, ...$batch['items']);
            } while (count($batch['items']) === 100 && count($posts) < (int)$batch['total']);
            return ['format' => 'kramkit-blog', 'version' => 1, 'terms' => $this->studio->terms(), 'posts' => $posts];
        });
    }

    /** Import only new slugs. References to omitted or existing records are resolved by slug. */
    public function import(array $data, bool $apply = false): array
    {
        if ($apply) {
            return $this->studio->transaction(fn() => $this->importData($data, true));
        }
        return $this->importData($data, false);
    }

    private function importData(array $data, bool $apply): array
    {
        if (($data['format'] ?? null) !== 'kramkit-blog' || ($data['version'] ?? null) !== 1
            || !isset($data['terms'], $data['posts']) || !is_array($data['terms']) || !is_array($data['posts'])) {
            throw new \InvalidArgumentException('Invalid blog archive.');
        }
        $termMap = [];
        $postMap = [];
        $termsByKey = [];
        foreach ($this->studio->terms() as $term) {
            $termsByKey[$term['kind'] . ':' . $term['slug']] = (int)$term['id'];
        }
        $plannedTerms = [];
        $termsById = [];
        foreach ($data['terms'] as $term) {
            if (!is_array($term) || !is_string($term['slug'] ?? null) || $term['slug'] === ''
                || !is_string($term['kind'] ?? null) || !isset(Library::TERMS[$term['kind']])) {
                throw new \InvalidArgumentException('Invalid term in archive.');
            }
            $id = $this->identifier($term['id'] ?? null);
            $key = $term['kind'] . ':' . $term['slug'];
            if (array_key_exists($id, $termMap) || isset($plannedTerms[$key])) {
                throw new \InvalidArgumentException('Duplicate term in archive.');
            }
            $plannedTerms[$key] = true;
            $termMap[$id] = $termsByKey[$key] ?? null;
            $termsById[$id] = $term;
            if ($termMap[$id] === null) {
                $this->validateFields($term, ['store_ids'], ['enabled', 'position', 'parent_id']);
                $this->rules->term($term);
            }
        }
        $plannedPosts = [];
        foreach ($data['posts'] as $post) {
            if (!is_array($post) || !is_string($post['slug'] ?? null) || $post['slug'] === ''
                || !is_string($post['title'] ?? null) || $post['title'] === '') {
                throw new \InvalidArgumentException('Invalid post in archive.');
            }
            $id = $this->identifier($post['id'] ?? null);
            if (array_key_exists($id, $postMap) || isset($plannedPosts[$post['slug']])) {
                throw new \InvalidArgumentException('Duplicate post in archive.');
            }
            $plannedPosts[$post['slug']] = true;
            $existing = $this->studio->bySlug($post['slug']);
            $alias = $existing ? null : $this->sql->db()->fetchOne(
                $this->sql->select('alias', 'post_id')->where('slug = ?', $post['slug'])
            );
            $postMap[$id] = $existing ? (int)$existing['id'] : ($alias ? (int)$alias : null);
            if ($postMap[$id] === null) {
                $this->validateFields($post, [
                    'store_ids', 'group_ids', 'related_ids', 'categories', 'tags', 'authors', 'series', 'skus'
                ], ['featured', 'allow_comments', 'noindex', 'part', 'version', 'views', 'likes', 'reading_minutes']);
                $this->rules->post($post);
                $this->validateSkus($post['skus'] ?? []);
            }
        }
        $parents = [];
        foreach ($termsById as $id => $term) {
            $parent = !empty($term['parent_id']) ? $this->identifier($term['parent_id']) : 0;
            if ($parent && ($term['kind'] !== 'category' || ($termsById[$parent]['kind'] ?? '') !== 'category')) {
                throw new \InvalidArgumentException('Every parent must be an included category.');
            }
            $parents[$id] = $parent;
        }
        foreach ($parents as $id => $parent) {
            $seen = [$id => true];
            while ($parent) {
                if (isset($seen[$parent])) {
                    throw new \InvalidArgumentException('Cyclic term hierarchy.');
                }
                $seen[$parent] = true;
                $parent = $parents[$parent];
            }
        }
        foreach ($data['posts'] as $post) {
            foreach (Library::TERMS as $kind => $field) {
                foreach ($this->ids($post[$field] ?? []) as $id) {
                    if (($termsById[$id]['kind'] ?? '') !== $kind) {
                        throw new \InvalidArgumentException('An article taxonomy reference is missing or has the wrong type.');
                    }
                }
            }
            foreach ($this->ids($post['related_ids'] ?? []) as $id) {
                if (!array_key_exists($id, $postMap) || $id === (int)$post['id']) {
                    throw new \InvalidArgumentException('Related reading must reference another included article.');
                }
            }
        }
        $result = [
            'terms_new' => count(array_filter($termMap, static fn($value) => $value === null)),
            'posts_new' => count(array_filter($postMap, static fn($value) => $value === null)),
            'applied' => $apply
        ];
        $result['terms_existing'] = count($termMap) - $result['terms_new'];
        $result['posts_existing'] = count($postMap) - $result['posts_new'];
        if (!$apply) {
            return $result;
        }
        // Create parents first; reject cycles rather than silently changing hierarchy.
        $pending = $data['terms'];
        while ($pending) {
            $progress = false;
            foreach ($pending as $index => $term) {
                $old = (int)$term['id'];
                if ($termMap[$old] !== null) {
                    unset($pending[$index]);
                    $progress = true;
                    continue;
                }
                $parent = (int)($term['parent_id'] ?? 0);
                if ($parent && $termMap[$parent] === null) {
                    continue;
                }
                unset($term['id']);
                $term['parent_id'] = $parent ? $termMap[$parent] : 0;
                $termMap[$old] = $this->studio->saveTerm($term);
                unset($pending[$index]);
                $progress = true;
            }
            if (!$progress) {
                throw new \InvalidArgumentException('Cyclic term hierarchy.');
            }
        }
        $created = [];
        foreach ($data['posts'] as $post) {
            $old = (int)$post['id'];
            if ($postMap[$old] !== null) {
                continue;
            }
            unset($post['id'], $post['version'], $post['created_at'], $post['updated_at'], $post['views'], $post['likes']);
            foreach (['categories', 'tags', 'authors', 'series'] as $field) {
                $post[$field] = array_map(static fn($id) => $termMap[$id], $this->ids($post[$field] ?? []));
            }
            $related = $this->ids($post['related_ids'] ?? []);
            $post['related_ids'] = [];
            $postMap[$old] = $this->studio->save($post, 'import');
            $created[$old] = $related;
        }
        foreach ($created as $old => $related) {
            if (!$related) {
                continue;
            }
            $post = $this->studio->post($postMap[$old]);
            if (!$post) {
                throw new \RuntimeException('Imported post could not be reloaded.');
            }
            $post['related_ids'] = array_map(static fn($id) => $postMap[$id], $related);
            $this->studio->save($post, 'import');
        }
        return $result;
    }

    private function ids(mixed $value): array
    {
        if (!is_array($value) && !is_string($value)) {
            throw new \InvalidArgumentException('Invalid reference list.');
        }
        return $this->rules->ids($value);
    }

    private function identifier(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || !ctype_digit((string)$value)
            || (int)$value < 1 || (int)$value > 4294967295
        ) {
            throw new \InvalidArgumentException('Use positive numeric identifiers in the archive.');
        }
        return (int)$value;
    }

    private function validateFields(array $record, array $lists, array $numerics): void
    {
        foreach ($record as $field => $value) {
            $valid = match (true) {
                in_array($field, $lists, true) => is_string($value) || (is_array($value) && array_is_list($value)),
                in_array($field, [...$numerics, 'id'], true) => is_scalar($value),
                default => is_string($value) || $value === null
            };
            if (!$valid) {
                throw new \InvalidArgumentException(sprintf('Invalid value for archive field "%s".', $field));
            }
        }
    }

    private function validateSkus(array|string $values): void
    {
        $seen = [];
        foreach ($this->rules->values($values) as $sku) {
            $key = mb_strtolower($sku);
            if (mb_strlen($sku) > 64 || isset($seen[$key])) {
                throw new \InvalidArgumentException('Use distinct product SKUs of at most 64 characters.');
            }
            $seen[$key] = true;
        }
    }
}
