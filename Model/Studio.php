<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;

/** All editorial writes, including imports and revision restores, pass through these rules. */
class Studio
{
    public function __construct(
        private readonly Database $sql,
        private readonly Library $library,
        private readonly Rules $rules,
        private readonly EditionCoverage $editionCoverage,
        private readonly Merchandising\Matches $matches,
        private readonly Discussion $discussion
    ) {
    }

    public function transaction(callable $work): mixed
    {
        return $this->sql->transaction($work);
    }

    private function write(callable $work): mixed
    {
        return $this->sql->transaction(function () use ($work) {
            $result = $work();
            // The new cache generation becomes visible in the same commit as the editorial write.
            $this->sql->db()->insertOnDuplicate($this->sql->table('generation'), [
                'id' => 1, 'stamp' => bin2hex(random_bytes(16))
            ], ['stamp']);
            return $result;
        });
    }

    public function count(array $filters = []): int
    {
        return $this->library->count($this->library->filtered($filters));
    }

    public function posts(array $filters = [], int $page = 1, int $limit = 25): array
    {
        return $this->library->page($this->library->filtered($filters), $filters['sort'] ?? 'updated', $page, $limit, false);
    }

    public function post(int $id): ?array
    {
        return $this->library->rows($this->sql->select('post')->where('id = ?', $id), false)[0] ?? null;
    }

    public function bySlug(string $slug): ?array
    {
        return $this->library->rows($this->sql->select('post')->where('slug = ?', $slug), false)[0] ?? null;
    }

    public function save(array $post, string $actor, ?string $visualBlock = null): int
    {
        $row = $this->rules->post($post);
        if ($visualBlock !== null) {
            $row['visual_block'] = trim($visualBlock);
            $identifier = $row['visual_block'];
            if ($identifier === '0' || !mb_check_encoding($identifier, 'UTF-8')
                || mb_strlen($identifier) > 255 || preg_match('/[[:cntrl:]]/u', $identifier)
            ) {
                throw new LocalizedException(__('Choose a CMS block identifier up to 255 characters long. The value 0 is reserved.'));
            }
        }
        $matches = $this->matches->prepare($row + ['skus' => $this->rules->values($post['skus'] ?? [])]);
        return $this->write(function () use ($post, $row, $actor, $matches): int {
            $db = $this->sql->db();
            $id = (int)($post['id'] ?? 0);
            $previous = $id ? $this->lock($id, (int)($post['version'] ?? 0)) : null;
            $this->editionCoverage->assertAvailable($row, $previous);
            $existing = $db->fetchOne($this->sql->select('post', 'id')->where('slug = ?', $row['slug']));
            $alias = $db->fetchOne($this->sql->select('alias', 'post_id')->where('slug = ?', $row['slug']));
            if (($existing && (int)$existing !== $id) || ($alias && (int)$alias !== $id)) {
                throw new LocalizedException(__('Another article already uses this URL or redirects from it.'));
            }
            $row['version'] = (int)($previous['version'] ?? 0) + 1;
            $row['updated_at'] = gmdate('Y-m-d H:i:s');
            $table = $this->sql->table('post');
            if ($previous) {
                if ($previous['slug'] !== $row['slug']) {
                    $db->delete($this->sql->table('alias'), ['slug = ?' => $row['slug'], 'post_id = ?' => $id]);
                    $db->insert($this->sql->table('alias'), ['slug' => $previous['slug'], 'post_id' => $id]);
                }
                $db->update($table, $row, ['id = ?' => $id]);
            } else {
                $row['created_at'] = $row['updated_at'];
                $db->insert($table, $row);
                $id = (int)$db->lastInsertId($table);
            }
            $this->assign($id, $post);
            if ($previous || $matches) {
                $this->matches->replace($id, $matches);
            }
            $db->insert($this->sql->table('revision'), [
                'post_id' => $id, 'version' => $row['version'], 'actor' => mb_substr($actor, 0, 128),
                'created_at' => $row['updated_at'],
                'snapshot' => json_encode($this->post($id), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
            ]);
            return $id;
        });
    }

    private function assign(int $id, array $post): void
    {
        $db = $this->sql->db();
        $links = [];
        foreach (Library::TERMS as $kind => $field) {
            $ids = $this->rules->ids($post[$field] ?? []);
            if (!$ids) {
                continue;
            }
            $valid = $this->sql->select('term', 'id')->where('id IN (?)', $ids)->where('kind = ?', $kind);
            if (array_diff($ids, $db->fetchCol($valid))) {
                throw new LocalizedException(__('Check the selected %1 records. A selection is missing or has changed.', $field));
            }
            foreach ($ids as $position => $termId) {
                $links[] = ['post_id' => $id, 'term_id' => $termId, 'position' => $position];
            }
        }
        $related = $this->rules->ids($post['related_ids'] ?? []);
        if ($related && (in_array($id, $related, true)
            || array_diff($related, $db->fetchCol($this->sql->select('post', 'id')->where('id IN (?)', $related))))
        ) {
            throw new LocalizedException(__('Choose other existing posts for related reading.'));
        }
        $products = [];
        foreach ($this->rules->values($post['skus'] ?? []) as $position => $sku) {
            if (mb_strlen($sku) > 64 || isset($products[mb_strtolower($sku)])) {
                throw new LocalizedException(__('Enter distinct product SKUs of up to 64 characters.'));
            }
            $products[mb_strtolower($sku)] = ['post_id' => $id, 'sku' => $sku, 'position' => $position];
        }
        foreach (['assignment' => $links, 'product' => $products] as $name => $rows) {
            $table = $this->sql->table($name);
            $db->delete($table, ['post_id = ?' => $id]);
            if ($rows) {
                $db->insertMultiple($table, array_values($rows));
            }
        }
    }

    private function lock(int $id, int $version): array
    {
        $current = $this->sql->db()->fetchRow($this->sql->select('post')->where('id = ?', $id)->forUpdate());
        if (!$current || (int)$current['version'] !== $version) {
            throw new LocalizedException(__('This article changed or was removed. Copy your edits and reload the latest version.'));
        }
        return $current;
    }

    public function revision(int $postId, int $version): ?array
    {
        $query = $this->sql->select('revision', 'snapshot')->where('post_id = ?', $postId)->where('version = ?', $version);
        $json = $this->sql->db()->fetchOne($query);
        return $json ? json_decode($json, true, 512, JSON_THROW_ON_ERROR) : null;
    }

    /** Fetch summaries without loading the complete body of every past version. */
    public function revisions(int $postId): array
    {
        $query = $this->sql->select('revision', [
            'version', 'actor', 'created_at',
            'title' => new \Zend_Db_Expr("JSON_UNQUOTE(JSON_EXTRACT(snapshot, '$.title'))"),
            'status' => new \Zend_Db_Expr("JSON_UNQUOTE(JSON_EXTRACT(snapshot, '$.status'))")
        ])->where('post_id = ?', $postId)->order('version DESC');
        $rows = [];
        foreach ($this->sql->db()->fetchAll($query) as $row) {
            $row['post'] = ['title' => $row['title'], 'status' => $row['status']];
            $row['version'] = (int)$row['version'];
            $rows[] = $row;
        }
        return $rows;
    }

    public function delete(int $id, int $version): void
    {
        $this->write(function () use ($id, $version): void {
            $this->lock($id, $version);
            if ($this->sql->db()->fetchOne($this->sql->select('post', 'id')->where('FIND_IN_SET(?, related_ids)', $id))) {
                throw new LocalizedException(__('Remove links to this article from related reading before deleting it.'));
            }
            $this->sql->db()->delete($this->sql->table('post'), ['id = ?' => $id]);
        });
    }

    public function terms(?string $kind = null): array
    {
        return $this->library->terms($kind);
    }

    public function term(int $id): ?array
    {
        return array_column($this->terms(), null, 'id')[$id] ?? null;
    }

    public function saveTerm(array $term): int
    {
        $row = $this->rules->term($term);
        return $this->write(function () use ($row, $term): int {
            $id = (int)($term['id'] ?? 0);
            $db = $this->sql->db();
            $table = $this->sql->table('term');
            $sameKind = $this->sql->select('term')->where('kind = ?', $row['kind'])->forUpdate();
            $terms = array_column($db->fetchAll($sameKind), null, 'id');
            if ($id && !isset($terms[$id])) {
                throw new NoSuchEntityException(__('This entry is unavailable or has a different type.'));
            }
            foreach ($terms as $other) {
                if ((int)$other['id'] !== $id && $row['slug'] === $other['slug']) {
                    throw new LocalizedException(__('This URL is taken. Enter a different URL key.'));
                }
            }
            $seen = [$id => true];
            $parent = $row['parent_id'];
            while ($parent) {
                if (!isset($terms[$parent]) || isset($seen[$parent])) {
                    throw new LocalizedException(__('Select an existing parent outside this category branch.'));
                }
                $seen[$parent] = true;
                $parent = (int)$terms[$parent]['parent_id'];
            }
            if ($id) {
                $db->update($table, $row, ['id = ?' => $id]);
                return $id;
            }
            $db->insert($table, $row);
            return (int)$db->lastInsertId($table);
        });
    }

    public function deleteTerm(int $id): void
    {
        $this->write(function () use ($id): void {
            $db = $this->sql->db();
            if (!$id || !$db->fetchOne($this->sql->select('term', 'id')->where('id = ?', $id)->forUpdate())) {
                throw new NoSuchEntityException(__('The entry was already removed.'));
            }
            if ($db->fetchOne($this->sql->select('term', 'id')->where('parent_id = ?', $id))
                || $db->fetchOne($this->sql->select('assignment', 'term_id')->where('term_id = ?', $id))) {
                throw new LocalizedException(__('Remove assignments and move subcategories before deleting this entry.'));
            }
            $db->delete($this->sql->table('term'), ['id = ?' => $id]);
        });
    }

    public function comments(string $status = '', int $page = 1, int $limit = 25): array
    {
        return $this->discussion->queue($status, $page, $limit);
    }

    public function moderate(int $id, string $status): void
    {
        $this->discussion->moderate($id, $status);
    }

    public function reply(int $id, string $name, string $body): void
    {
        $this->discussion->reply($id, $name, $body);
    }

    public function editComment(int $id, string $name, string $body): void
    {
        $this->discussion->edit($id, $name, $body);
    }
}
