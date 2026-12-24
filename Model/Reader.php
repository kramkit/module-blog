<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

use Magento\Customer\Model\Session;
use Magento\Framework\DB\Select;
use Magento\Store\Model\StoreManagerInterface;

/** Assemble storefront data only within the active store and signed-in customer's audience. */
class Reader
{
    public function __construct(
        private readonly Library $library,
        private readonly Database $sql,
        private readonly StoreManagerInterface $stores,
        private readonly Session $customer,
        private readonly Links $links,
        private readonly Settings $settings,
        private readonly Content $content,
        private readonly Merchandising\Matches $matches,
        private readonly ReadingCache $cache,
        private readonly Discussion $discussion
    ) {
    }

    public function store(): int
    {
        return (int)$this->stores->getStore()->getId();
    }

    public function visible(): Select
    {
        return $this->library->visible($this->store(), (int)$this->customer->getCustomerGroupId());
    }

    public function terms(): array
    {
        return $this->library->terms(null, $this->store(), (int)$this->customer->getCustomerGroupId());
    }

    public function find(int $id): ?array
    {
        return $this->settings->enabled()
            ? ($this->library->rows($this->visible()->where('post.id = ?', $id))[0] ?? null) : null;
    }

    public function resolve(string $path, string $query, string $sort, int $page): ?array
    {
        $load = fn (): ?array => $this->assemble($path, $query, $sort, $page);
        if ($query === '' && ($sort === '' || $sort === 'latest') && $page <= 10
            && preg_match('~^[a-z0-9/-]{0,200}$~D', $path)
        ) {
            $engagement = $this->settings->flag('engagement');
            $scope = [
                $this->store(), (int)$this->customer->getCustomerGroupId(), $this->links->home(), $path, $page,
                $this->settings->title(), $this->settings->value('general/intro'), $this->settings->value('general/layout'),
                $this->settings->value('general/per_page'), $this->settings->flag('recommend'),
                $engagement, $this->settings->flag('share'), $this->settings->flag('feed')
            ];
            $liveLikes = $engagement && preg_match('/^[a-z0-9-]+$/D', $path) ? $path : null;
            $data = $this->cache->remember($scope, $load, $liveLikes);
        } else {
            $data = $load();
        }
        if (!empty($data['post'])) {
            $post = $data['post'];
            $data['products'] = $this->products($post);
            $comments = $this->settings->flag('comments');
            $data['discussion'] = $comments && $post['allow_comments'];
            $data['comments'] = $comments ? $this->discussion->approved($post['id'], $this->store()) : [];
        }
        return $data;
    }

    private function assemble(string $path, string $query, string $sort, int $page): ?array
    {
        $visible = $this->visible();
        $post = null;
        if (preg_match('/^[a-z0-9-]+$/D', $path)) {
            $post = $this->library->rows((clone $visible)->where('post.slug = ?', $path))[0] ?? null;
            if (!$post) {
                $alias = $this->sql->db()->fetchOne($this->sql->select('alias','post_id')->where('slug = ?', $path));
                $target = $alias ? $this->find((int)$alias) : null;
                return $target ? ['redirect' => $this->links->post($target)] : null;
            }
        }
        $terms = $this->terms();
        $home = $this->settings->title();
        $base = [
            'home' => $home, 'terms' => $terms, 'archives' => $this->library->archives($visible),
            'feed' => $this->settings->flag('feed'), 'layout' => $this->settings->value('general/layout'),
            'engagement' => $this->settings->flag('engagement'), 'share' => $this->settings->flag('share'),
            'current' => $this->links->path($path)
        ];
        if ($post) {
            return $this->article($post, $visible, $base);
        }
        $term = null;
        $archive = '';
        $title = $home;
        $intro = $this->settings->value('general/intro');
        if (preg_match('~^(category|tag|author|series)/([a-z0-9-]+)$~D', $path, $parts)) {
            foreach ($terms as $option) {
                if ($option['kind'] === $parts[1] && $option['slug'] === $parts[2]) {
                    $term = $option;
                    break;
                }
            }
            if (!$term) {
                return null;
            }
            $title = $term['name'];
            $intro = $term['description'];
            $this->library->withTerms($visible, $this->library->branch($term, $terms));
        } elseif (preg_match('~^archive/([0-9]{4}-[0-9]{2})$~D', $path, $parts) && isset($base['archives'][$parts[1]])) {
            $archive = $parts[1];
            $title = (string)__('Archive for %1', $archive);
            $intro = '';
            $visible->where('post.publish_at LIKE ?', $archive . '%');
        } elseif ($path !== '') {
            return null;
        }
        $q = trim(mb_substr($query, 0, 120));
        $sort = in_array($sort, ['popular','oldest'], true) ? $sort : 'latest';
        $order = $sort;
        if ($sort === 'latest') {
            $order = $path === '' && $q === '' ? 'featured' : (($term['kind'] ?? '') === 'series' ? 'series' : 'latest');
        }
        $limit = max(1, min(48, (int)$this->settings->value('general/per_page')));
        $results = $this->library->page($this->library->search($visible, $q), $order, $page, $limit, cards: true);
        $pages = max(1, (int)ceil($results['total'] / $limit));
        if ($page > $pages) {
            return null;
        }
        $canonical = $base['current'] . ($page > 1 ? '?p=' . $page : '');
        return $base + $results + compact('term','archive','title','intro','q','sort','page','pages','canonical') + ['post' => null];
    }

    private function article(array $post, Select $visible, array $base): array
    {
        $post = array_replace($post, $this->content->render($post['body']));
        $ids = array_column($base['terms'], 'id');
        $series = array_values(array_intersect($post['series'], $ids));
        $parts = $series ? $this->sql->db()->fetchAll(
            $this->library->withTerms(clone $visible, [$series[0]])
                ->reset(Select::COLUMNS)->columns(['id', 'slug', 'title'])
                ->order(['post.part ASC', 'post.publish_at ASC', 'post.id ASC'])->limit(100)
        ) : [];
        $topics = array_intersect([...$post['categories'], ...$post['tags']], $ids);
        return $base + [
            'post' => $post, 'title' => $post['title'], 'intro' => $post['excerpt'], 'term' => null,
            'q' => '', 'sort' => 'latest', 'page' => 1, 'pages' => 1, 'total' => 1, 'items' => [], 'archive' => '',
            'canonical' => $post['canonical'] ?: $this->links->post($post),
            'series' => $parts, 'related' => $this->recommend($post, $visible, $topics),
            'previous' => $this->neighbor($visible, $post, false),
            'next' => $this->neighbor($visible, $post, true)
        ];
    }

    private function products(array $post): array
    {
        if (!$this->settings->flag('products')) {
            return [];
        }
        $items = $this->matches->products($post);
        if ($this->settings->value('attribution/enabled')) {
            foreach ($items as &$product) {
                $product['url'] = rtrim($this->links->pathToStore(), '/') . '/kkblog/index/visit?'
                    . http_build_query(['article' => $post['id'], 'product' => $product['id']]);
            }
            unset($product);
        }
        return $items;
    }

    private function neighbor(Select $visible, array $post, bool $next): ?array
    {
        $operator = $next ? '>' : '<';
        $order = $next ? 'ASC' : 'DESC';
        $select = (clone $visible)->where("(post.publish_at, post.id) $operator (?, " . $post['id'] . ')', $post['publish_at'])
            ->order(["post.publish_at $order", "post.id $order"])->limit(1);
        return $this->sql->db()->fetchRow(
            $select->reset(Select::COLUMNS)->columns(['id', 'slug', 'title'])
        ) ?: null;
    }

    private function recommend(array $post, Select $visible, array $topics): array
    {
        $result = [];
        if ($post['related_ids']) {
            $manual = (clone $visible)->where('post.id IN (?)', $post['related_ids']);
            $records = array_column($this->library->cards($manual), null, 'id');
            foreach ($post['related_ids'] as $id) {
                if (isset($records[$id])) {
                    $result[] = $records[$id];
                }
            }
        }
        if ($topics && count($result) < 3 && $this->settings->flag('recommend')) {
            $matches = $this->library->withTerms(clone $visible, $topics)
                ->where('post.id NOT IN (?)', [$post['id'], ...$post['related_ids']])
                ->order(['post.publish_at DESC','post.id DESC'])->limit(3 - count($result));
            array_push($result, ...$this->library->cards($matches));
        }
        return $result;
    }
}
