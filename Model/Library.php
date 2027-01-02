<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

use Magento\Framework\DB\Select;

/** Query and hydrate batches. Public callers always enter through visible(). */
class Library
{
    public const TERMS = ['category' => 'categories', 'author' => 'authors', 'tag' => 'tags', 'series' => 'series'];

    public function __construct(
        private readonly Database $sql,
        private readonly Content $content,
        private readonly Merchandising\Matches $matches
    ) {
    }

    public function visible(int $store, ?int $group): Select
    {
        $select = $this->filtered(['store_id' => $store, 'status' => 'live']);
        if ($group === null) {
            $select->where("post.group_ids = ''");
        } else {
            $select->where("(post.group_ids = '' OR FIND_IN_SET(?, post.group_ids))", $group);
        }
        return $select;
    }

    public function filtered(array $filters): Select
    {
        $select = $this->sql->select('post');
        $now = gmdate('Y-m-d H:i:s');
        switch ($filters['status'] ?? '') {
            case 'live':
                $select->where('post.status = ?', 'published')->where('post.publish_at <= ?', $now)
                    ->where('(post.expire_at IS NULL OR post.expire_at > ?)', $now);
                break;
            case 'expiring':
                $select->where('post.status = ?', 'published')->where('post.publish_at <= ?', $now)
                    ->where('post.expire_at > ?', $now);
                break;
            case 'scheduled':
                $select->where('post.status = ?', 'published')->where('post.publish_at > ?', $now);
                break;
            case 'expired':
                $select->where('post.status = ?', 'published')->where('post.expire_at <= ?', $now);
                break;
            case 'due':
                $select->where('post.status <> ?', 'archived')->where('post.review_at <= ?', $now);
                break;
            case '':
                break;
            default:
                $select->where('post.status = ?', $filters['status']);
        }
        if (!empty($filters['from'])) {
            $select->where('post.publish_at >= ?', $filters['from']);
        }
        if (!empty($filters['until'])) {
            $select->where('post.publish_at < ?', $filters['until']);
        }
        if (isset($filters['store_id']) && (string)$filters['store_id'] === '0') {
            $select->where("post.store_ids = '0'");
        } elseif (!empty($filters['store_id'])) {
            $select->where("(post.store_ids = '0' OR FIND_IN_SET(?, post.store_ids))", (int)$filters['store_id']);
        }
        if (!empty($filters['term_id'])) {
            $this->withTerms($select, [(int)$filters['term_id']]);
        }
        if (isset($filters['featured']) && $filters['featured'] !== '') {
            $select->where('post.featured = ?', (int)$filters['featured']);
        }
        return $this->search($select, $filters['q'] ?? '');
    }

    public function search(Select $select, string $query): Select
    {
        if (trim($query) !== '') {
            $value = '%' . addcslashes(trim($query), '\\%_') . '%';
            $conditions = [];
            foreach (['title', 'slug', 'excerpt', 'body'] as $field) {
                $conditions[] = $this->sql->db()->quoteInto("post.$field LIKE ?", $value);
            }
            $select->where('(' . implode(' OR ', $conditions) . ')');
        }
        return $select;
    }

    public function withTerms(Select $select, array $ids): Select
    {
        $matches = $this->sql->select('assignment', 'post_id')->where('term_id IN (?)', $ids ?: [0]);
        return $select->where('post.id IN ?', $matches);
    }

    public function withSku(Select $select, string $sku, ?int $storeId = null): Select
    {
        if ($storeId !== null) {
            return $this->matches->withSku($select, $sku, $storeId);
        }
        $matches = $this->sql->select('product', 'post_id')->where('sku = ?', $sku);
        return $select->where('post.id IN ?', $matches);
    }

    public function count(Select $select): int
    {
        $query = (clone $select)->reset(Select::COLUMNS)->reset(Select::ORDER)->columns(new \Zend_Db_Expr('COUNT(*)'));
        return (int)$this->sql->db()->fetchOne($query);
    }

    public function page(Select $select, string $sort, int $page, int $limit, bool $reader = true, bool $cards = false): array
    {
        $total = $this->count($select);
        $order = match ($sort) {
            'id' => ['post.id ASC'],
            'updated' => ['post.updated_at DESC', 'post.id DESC'],
            'expiry' => ['post.expire_at ASC', 'post.id ASC'],
            'review' => ['post.review_at ASC', 'post.id ASC'],
            'schedule' => ['post.publish_at ASC', 'post.id ASC'],
            'popular' => ['post.views DESC', 'post.likes DESC', 'post.id DESC'],
            'oldest' => ['post.publish_at ASC', 'post.id ASC'],
            'series' => ['post.part ASC', 'post.publish_at ASC', 'post.id ASC'],
            'featured' => ['post.featured DESC', 'post.publish_at DESC', 'post.id DESC'],
            default => ['post.publish_at DESC', 'post.id DESC']
        };
        $select->order($order)->limitPage(max(1, $page), max(1, min(500, $limit)));
        return ['items' => $total ? ($cards ? $this->cards($select) : $this->rows($select, $reader)) : [], 'total' => $total];
    }

    /** Non-paginated strips need neither a total nor every topic in the blog. */
    public function strip(Select $visible, int $storeId, bool $popular, int $limit): array
    {
        $order = $popular
            ? ['post.views DESC', 'post.likes DESC', 'post.id DESC']
            : ['post.publish_at DESC', 'post.id DESC'];
        $cards = $this->cards($visible->order($order)->limit(max(1, min(12, $limit))), false);
        if (!$cards) {
            return ['items' => [], 'terms' => []];
        }
        $items = array_column($cards, null, 'id');
        $select = $this->sql->select('assignment', ['post_id'])
            ->join(['t' => $this->sql->table('term')], 't.id = assignment.term_id', ['id', 'kind', 'name', 'slug'])
            ->where('assignment.post_id IN (?)', array_keys($items))
            ->where('t.kind = ?', 'category')->where('t.enabled = 1')
            ->where("(t.store_ids = '0' OR FIND_IN_SET(?, t.store_ids))", $storeId)
            ->order(['assignment.position ASC', 't.id ASC']);
        $terms = [];
        foreach ($this->sql->db()->fetchAll($select) as $term) {
            $id = (int)$term['id'];
            $items[$term['post_id']]['categories'][] = $id;
            $terms[$id] = $term;
        }
        return ['items' => array_values($items), 'terms' => array_values($terms)];
    }

    /** Return only the fields used by storefront cards. Old rows remain readable during an upgrade. */
    public function cards(Select $select, bool $assignments = true): array
    {
        $select->reset(Select::COLUMNS)->columns([
            'id', 'version', 'part', 'featured', 'views', 'likes', 'noindex', 'allow_comments', 'title', 'slug',
            'excerpt', 'image', 'image_alt', 'publish_at', 'updated_at', 'reading_minutes', 'summary',
            'body' => new \Zend_Db_Expr("IF(post.reading_minutes = 0, post.body, '')")
        ]);
        return $this->rows($select, true, true, $assignments);
    }

    public function rows(Select $select, bool $reader = true, bool $card = false, bool $assignments = true): array
    {
        $db = $this->sql->db();
        $result = [];
        foreach ($db->fetchAll($select) as $row) {
            foreach (['id','version','part','featured','views','likes','noindex','allow_comments'] as $field) {
                $row[$field] = (int)$row[$field];
            }
            foreach (['store_ids','group_ids','related_ids'] as $field) {
                $row[$field] = $this->ids($row[$field] ?? '');
            }
            foreach (self::TERMS as $field) {
                $row[$field] = [];
            }
            $row['skus'] = [];
            if ($reader) {
                $info = (int)$row['reading_minutes'] > 0 ? $row : $this->content->readingInfo($row['body']);
                $row['minutes'] = (int)$info['reading_minutes'];
                if ($row['excerpt'] === '') {
                    $row['excerpt'] = $info['summary'];
                }
                unset($row['notes'], $row['review_at']);
                if ($card) {
                    unset($row['body']);
                }
            }
            unset($row['summary'], $row['reading_minutes']);
            $result[$row['id']] = $row;
        }
        if (!$result || !$assignments) {
            return array_values($result);
        }
        $ids = array_keys($result);
        $terms = $this->sql->select('assignment')->join(
            ['t' => $this->sql->table('term')], 't.id = assignment.term_id', ['kind']
        )->where('assignment.post_id IN (?)', $ids)->order('assignment.position ASC');
        foreach ($db->fetchAll($terms) as $term) {
            $result[$term['post_id']][self::TERMS[$term['kind']]][] = (int)$term['term_id'];
        }
        if ($card) {
            return array_values($result);
        }
        $products = $this->sql->select('product')->where('post_id IN (?)', $ids)->order('position ASC');
        foreach ($db->fetchAll($products) as $product) {
            $result[$product['post_id']]['skus'][] = $product['sku'];
        }
        return array_values($result);
    }

    public function terms(?string $kind = null, ?int $store = null, ?int $group = null, bool $indexable = false): array
    {
        $select = $this->sql->select('term')->order(['position ASC','name ASC','id ASC']);
        if ($kind !== null) {
            $select->where('kind = ?', $kind);
        }
        $used = [];
        if ($store !== null) {
            $select->where('enabled = 1')->where("(store_ids = '0' OR FIND_IN_SET(?, store_ids))", $store);
            $visible = $this->visible($store, $group)->reset(Select::COLUMNS)->columns('post.id');
            if ($indexable) {
                $visible->where('post.noindex = 0')->where("post.canonical = ''");
            }
            $inUse = $this->sql->select('assignment', 'term_id')->distinct()->where('post_id IN ?', $visible);
            // Include unused ancestors in the same round trip and prune them after walking the tree.
            $select->joinLeft(['usage_ids' => $inUse], 'usage_ids.term_id = term.id', ['in_use' => 'term_id']);
        }
        $result = [];
        foreach ($this->sql->db()->fetchAll($select) as $term) {
            foreach (['id','parent_id','position','enabled'] as $key) {
                $term[$key] = (int)$term[$key];
            }
            if (isset($term['in_use'])) {
                $used[$term['id']] = true;
            }
            unset($term['in_use']);
            $term['store_ids'] = $this->ids($term['store_ids']);
            $result[$term['id']] = $term;
        }
        if ($store !== null) {
            foreach (array_keys($used) as $id) {
                while (($parent = $result[$id]['parent_id'] ?? 0) && !isset($used[$parent])) {
                    $used[$parent] = true;
                    $id = $parent;
                }
            }
            $result = array_intersect_key($result, $used);
        }
        return array_values($result);
    }

    public function branch(array $term, array $terms): array
    {
        $ids = [$term['id']];
        if ($term['kind'] === 'category') {
            $seen = [$term['id'] => true];
            $children = [];
            foreach ($terms as $entry) {
                $children[$entry['parent_id']][] = $entry['id'];
            }
            for ($i = 0; isset($ids[$i]); $i++) {
                foreach ($children[$ids[$i]] ?? [] as $child) {
                    if (!isset($seen[$child])) {
                        $seen[$child] = true;
                        $ids[] = $child;
                    }
                }
            }
        }
        return $ids;
    }

    public function archives(Select $visible): array
    {
        $archive = (clone $visible)->reset(Select::COLUMNS)
            ->columns([new \Zend_Db_Expr('LEFT(post.publish_at, 7)'), new \Zend_Db_Expr('COUNT(*)')])
            ->group(new \Zend_Db_Expr('LEFT(post.publish_at, 7)'))->order(new \Zend_Db_Expr('1 DESC'));
        return $this->sql->db()->fetchPairs($archive);
    }

    private function ids(string $list): array
    {
        return $list === '' ? [] : array_map('intval', explode(',', $list));
    }
}
