<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Widget;

use KramKit\Blog\Model\{Database, Library, Links, Reader, ReadingPath, Settings};
use KramKit\Blog\Model\Merchandising\Matches;
use Magento\Framework\DB\Select;

class Content
{
    private const PRODUCT_CANDIDATES = 48;

    public function __construct(
        private readonly Database $sql,
        private readonly Reader $reader,
        private readonly Library $library,
        private readonly Matches $matches,
        private readonly Settings $settings,
        private readonly Links $links
    ) {
    }

    /** Return an empty payload when a placement has no content for the current reader. */
    public function forWidget(Options $options): array
    {
        return match ($options->type) {
            Type::Hero, Type::Headlines, Type::Series, Type::Author => $this->articles($options),
            Type::Curated => $this->curated($options),
            Type::Categories => $this->categories($options->limit),
            Type::Topics => $this->topics($options->limit),
            Type::Archive => $this->archives($options->limit),
            Type::Search, Type::Feed => ['home' => $this->links->home()],
            Type::Discussion => $this->discussion($options->limit),
            Type::Shop => $this->shop($options)
        };
    }

    private function articles(Options $options): array
    {
        $visible = $this->reader->visible();
        $term = null;
        if ($options->termId) {
            $term = $this->sql->db()->fetchRow($this->sql->select('term')
                ->where('term.id = ?', $options->termId)->where('term.enabled = ?', 1)
                ->where("(term.store_ids = '0' OR FIND_IN_SET(?, term.store_ids))", $this->reader->store()));
            if (!$term || ($options->type === Type::Author && $term['kind'] !== 'author')
                || ($options->type === Type::Series && $term['kind'] !== 'series')
            ) {
                return [];
            }
            $term['id'] = (int)$term['id'];
            $terms = $term['kind'] === 'category' ? $this->reader->terms() : [];
            $this->library->withTerms($visible, $this->library->branch($term, $terms));
        }

        if ($options->articleId) {
            $visible->where('post.id = ?', $options->articleId);
        } elseif ($options->selection === 'featured') {
            $visible->where('post.featured = 1');
        }

        $order = match (true) {
            $options->type === Type::Series => ['post.part ASC', 'post.publish_at ASC', 'post.id ASC'],
            $options->selection === 'popular' => ['post.views DESC', 'post.likes DESC', 'post.id DESC'],
            default => ['post.publish_at DESC', 'post.id DESC']
        };
        $visible->order($order)->limit($options->limit);
        if ($options->type === Type::Hero) {
            $items = $this->library->cards($visible);
        } else {
            $items = $this->sql->db()->fetchAll(
                $visible->reset(Select::COLUMNS)->columns(['id', 'slug', 'title', 'part', 'publish_at'])
            );
        }

        return $items ? compact('items', 'term') : [];
    }

    /** An optional companion to a group of widgets, with the same audience as a standalone path. */
    public function path(string $ids, string $title): array
    {
        $path = ReadingPath::build($this->library, $this->reader->visible(), ReadingPath::ids($ids));
        if (!$path['steps']) {
            return [];
        }
        $path['store'] = $this->reader->store();
        $path['title'] = mb_substr(trim($title), 0, 100) ?: (string)__('Reading path');
        return $path;
    }

    private function curated(Options $options): array
    {
        $path = ReadingPath::build($this->library, $this->reader->visible(), $options->articleIds);
        $items = array_column($path['steps'], 'article');

        return $items ? ['items' => $items] : [];
    }

    private function categories(int $limit): array
    {
        $terms = array_filter($this->reader->terms(), static fn (array $term): bool => $term['kind'] === 'category');
        $byId = array_column($terms, null, 'id');
        $children = [];
        foreach ($terms as $term) {
            $parent = $term['parent_id'];
            $children[isset($byId[$parent]) ? $parent : 0][] = $term;
        }

        // Breadth-first selection keeps top-level categories available in short placements.
        $queue = $children[0] ?? [];
        $grouped = [];
        for ($i = 0; $i < $limit && isset($queue[$i]); ++$i) {
            $term = $queue[$i];
            $id = $term['id'];
            $grouped[isset($byId[$term['parent_id']]) ? $term['parent_id'] : 0][] = $term;
            foreach ($children[$id] ?? [] as $child) {
                $queue[] = $child;
            }
        }

        return $grouped ? ['branches' => $grouped] : [];
    }

    private function topics(int $limit): array
    {
        $visible = $this->reader->visible()->reset(Select::COLUMNS)->columns('post.id');
        $count = new \Zend_Db_Expr('COUNT(*)');
        $select = $this->sql->select('assignment', ['articles' => $count])
            ->join(['term' => $this->sql->table('term')], 'term.id = assignment.term_id', ['id', 'name', 'slug', 'kind'])
            ->where('assignment.post_id IN ?', $visible)
            ->where('term.kind = ?', 'tag')->where('term.enabled = ?', 1)
            ->where("(term.store_ids = '0' OR FIND_IN_SET(?, term.store_ids))", $this->reader->store())
            ->group(['term.id', 'term.name', 'term.slug', 'term.kind'])
            ->order(['articles DESC', 'term.name ASC', 'term.id ASC'])->limit($limit);
        $items = $this->sql->db()->fetchAll($select);

        return $items ? ['items' => $items] : [];
    }

    private function archives(int $limit): array
    {
        $period = new \Zend_Db_Expr('LEFT(post.publish_at, 7)');
        $select = $this->reader->visible()->reset(Select::COLUMNS)
            ->columns([$period, new \Zend_Db_Expr('COUNT(*)')])
            ->group($period)->order(new \Zend_Db_Expr('1 DESC'))->limit($limit);
        $periods = $this->sql->db()->fetchPairs($select);

        return $periods ? ['periods' => $periods] : [];
    }

    private function discussion(int $limit): array
    {
        $select = $this->reader->visible()->reset(Select::COLUMNS)->columns(['slug', 'title'])
            ->join(['comment' => $this->sql->table('comment')], 'comment.post_id = post.id',
                ['comment_id' => 'id', 'name', 'body'])
            ->where('post.allow_comments = ?', 1)->where('comment.store_id = ?', $this->reader->store())
            ->where('comment.status = ?', 'approved')->where('comment.parent_id = ?', 0)
            ->order(['comment.created_at DESC', 'comment.id DESC'])->limit($limit);
        $items = $this->sql->db()->fetchAll($select);

        return $items ? ['items' => $items] : [];
    }

    private function shop(Options $options): array
    {
        $post = $this->sql->db()->fetchRow($this->reader->visible()->reset(Select::COLUMNS)
            ->columns(['id', 'slug', 'title'])->where('post.id = ?', $options->articleId)->limit(1));
        if (!$post) {
            return [];
        }
        $select = $this->sql->select('product', 'sku')->where('post_id = ?', $post['id'])
            ->order(['position ASC', 'sku ASC'])->limit(self::PRODUCT_CANDIDATES);
        $post['skus'] = $this->sql->db()->fetchCol($select);
        $items = array_slice($this->matches->products($post), 0, $options->limit);
        if ($items && $this->settings->value('attribution/enabled')) {
            foreach ($items as &$product) {
                $product['url'] = rtrim($this->links->pathToStore(), '/') . '/kkblog/index/visit?'
                    . http_build_query(['article' => $post['id'], 'product' => $product['id']], '', '&', PHP_QUERY_RFC3986);
            }
            unset($product);
        }

        return $items ? compact('items', 'post') : [];
    }
}
