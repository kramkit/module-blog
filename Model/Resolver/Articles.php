<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Resolver;

use KramKit\Blog\Model\{Catalog, Library};
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;

class Articles implements ResolverInterface
{
    public function __construct(
        private readonly Storefront $storefront,
        private readonly Library $library,
        private readonly Catalog $catalog
    ) {
    }

    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null): array
    {
        $args ??= [];
        [$page, $limit] = $this->storefront->pagination($args);
        $search = $args['search'] ?? '';
        if (mb_strlen($search) > 120) {
            throw new GraphQlInputException(__('Use up to 120 search characters.'));
        }
        if (isset($args['slug'])) {
            $this->storefront->slug($args['slug']);
        }
        $termIds = $args['term_ids'] ?? [];
        if (isset($args['term_id'])) {
            $termIds[] = $args['term_id'];
        }
        if (count($termIds) > 12 || array_filter($termIds, static fn(int $id): bool => $id < 1)) {
            throw new GraphQlInputException(__('Use up to 12 positive term IDs.'));
        }
        $sku = trim($args['product_sku'] ?? '');
        if (isset($args['product_sku']) && ($sku === '' || mb_strlen($sku) > 64)) {
            throw new GraphQlInputException(__('Use a product SKU of 1–64 characters.'));
        }
        $month = $args['archive_month'] ?? '';
        if (isset($args['archive_month']) && !preg_match('/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D', $month)) {
            throw new GraphQlInputException(__('Use an archive month in YYYY-MM format.'));
        }
        $empty = $this->storefront->result([], 0, $page, $limit) + ['terms' => []];
        $scope = $this->storefront->scope($context);
        if (!$scope || array_diff($termIds, array_keys($scope['terms']))) {
            return $empty;
        }
        $select = $this->storefront->visible($scope);
        foreach (array_unique($termIds) as $id) {
            $this->library->withTerms($select, $this->library->branch($scope['terms'][$id], $scope['terms']));
        }
        if (isset($args['slug'])) {
            $select->where('post.slug = ?', $args['slug']);
        }
        if (isset($args['featured'])) {
            $select->where('post.featured = ?', (int)$args['featured']);
        }
        if ($month !== '') {
            $select->where('post.publish_at LIKE ?', $month . '-%');
        }
        if ($sku !== '') {
            if (!$this->storefront->flag('products', $scope) || !$this->catalog->products([$sku])) {
                return $empty;
            }
            $this->library->withSku($select, $sku, $scope['store']);
        }
        $fields = $info->getFieldSelection(1);
        $selection = $fields['items'] ?? [];
        $this->library->search($select, $search);
        if (!$selection) {
            $total = $this->library->count($select);
            return $this->storefront->result([], $total, $page, $limit)
                + ['terms' => isset($fields['terms']) ? $this->storefront->terms($scope) : []];
        }
        $full = array_intersect(['body_html', 'headings', 'rendered_html', 'products', 'canonical_url',
            'meta_title', 'meta_description', 'related_articles'], array_keys($selection));
        $result = $this->library->page(
            $select, strtolower($args['sort'] ?? 'LATEST'), $page, $limit, cards: !$full
        );
        $items = array_map(fn(array $post): array => $this->storefront->article($post, $scope), $result['items']);
        return $this->storefront->result($items, $result['total'], $page, $limit)
            + ['terms' => isset($fields['terms']) ? $this->storefront->terms($scope) : []];
    }
}
