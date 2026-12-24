<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Resolver;

use KramKit\Blog\Model\{Merchandising\Matches, Content, Discussion, Library};
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;

class ArticleField implements ResolverInterface
{
    public function __construct(
        private readonly Storefront $storefront,
        private readonly Library $library,
        private readonly Content $content,
        private readonly Matches $matches,
        private readonly Discussion $discussion
    ) {
    }

    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null): mixed
    {
        $post = $value['post'];
        $scope = $value['scope'];
        return match ($field->getName()) {
            'headings' => $this->content->render($post['body'])['toc'],
            'rendered_html' => $this->content->render($post['body'])['body'],
            'related_articles' => $this->related($post, $scope),
            'series_articles' => $this->series($post, $scope, $args ?? []),
            'previous_article' => $this->neighbor($post, $scope, false),
            'next_article' => $this->neighbor($post, $scope, true),
            'products' => $this->products($post, $scope),
            'comments' => $this->comments($post, $scope, $args ?? [])
        };
    }

    private function related(array $post, array $scope): array
    {
        $visible = $this->storefront->visible($scope);
        $manual = array_slice($post['related_ids'], 0, 100);
        $ordered = [];
        if ($manual) {
            $matches = $this->library->cards((clone $visible)->where('post.id IN (?)', $manual));
            $byId = array_column($matches, null, 'id');
            foreach ($manual as $id) {
                if (isset($byId[$id])) {
                    $ordered[] = $byId[$id];
                }
            }
        }
        $topics = array_intersect([...$post['categories'], ...$post['tags']], array_keys($scope['terms']));
        if ($topics && count($ordered) < 3 && $this->storefront->flag('recommend', $scope)) {
            $matches = $this->library->withTerms($visible, $topics)
                ->where('post.id NOT IN (?)', [$post['id'], ...$post['related_ids']])
                ->order(['post.publish_at DESC','post.id DESC'])->limit(3 - count($ordered));
            array_push($ordered, ...$this->library->cards($matches));
        }
        return array_map($this->storefront->summary(...), $ordered);
    }

    private function series(array $post, array $scope, array $args): array
    {
        [$page, $limit] = $this->storefront->pagination($args);
        $series = array_values(array_intersect($post['series'], array_keys($scope['terms'])))[0] ?? null;
        if ($series === null) {
            return $this->storefront->result([], 0, $page, $limit);
        }
        $select = $this->library->withTerms($this->storefront->visible($scope), [$series]);
        $result = $this->library->page($select, 'series', $page, $limit, cards: true);
        return $this->storefront->result(
            array_map($this->storefront->summary(...), $result['items']), $result['total'], $page, $limit
        );
    }

    private function neighbor(array $post, array $scope, bool $next): ?array
    {
        $operator = $next ? '>' : '<';
        $order = $next ? 'ASC' : 'DESC';
        $date = $post['publish_at'];
        $select = $this->storefront->visible($scope)
            ->where("((post.publish_at $operator ?) OR (post.publish_at = ? AND post.id $operator "
                . (int)$post['id'] . '))', $date)
            ->order(["post.publish_at $order", "post.id $order"])->limit(1);
        $neighbor = $this->library->cards($select)[0] ?? null;
        return $neighbor ? $this->storefront->summary($neighbor) : null;
    }

    private function products(array $post, array $scope): array
    {
        if (!$this->storefront->flag('products', $scope)) {
            return [];
        }
        return array_map(static fn(array $product): array => [
            'sku' => $product['sku'], 'name' => $product['name'], 'url' => $product['url'], 'image_url' => $product['image']
        ], $this->matches->products(array_replace($post, ['skus' => array_slice($post['skus'], 0, 100)])));
    }

    private function comments(array $post, array $scope, array $args): array
    {
        [$page, $limit] = $this->storefront->pagination($args, 25, 100);
        $rows = $this->storefront->flag('comments', $scope)
            ? $this->discussion->approved($post['id'], $scope['store']) : [];
        $items = array_map(fn(array $row): array => [
            'id' => (int)$row['id'], 'parent_id' => (int)$row['parent_id'] ?: null,
            'name' => $row['name'], 'body' => $row['body'], 'created_at' => $this->storefront->date($row['created_at'])
        ], array_slice($rows, ($page - 1) * $limit, $limit));
        return $this->storefront->result($items, count($rows), $page, $limit);
    }
}
