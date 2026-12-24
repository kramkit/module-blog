<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Resolver;

use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;

class Terms implements ResolverInterface
{
    public function __construct(private readonly Storefront $storefront)
    {
    }

    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null): array
    {
        $args ??= [];
        [$page, $limit] = $this->storefront->pagination($args, 25, 100);
        $kind = isset($args['kind']) ? strtolower($args['kind']) : null;
        $slug = $args['slug'] ?? null;
        $parent = $args['parent_id'] ?? null;
        if ($slug !== null) {
            $this->storefront->slug($slug);
        }
        if ($parent !== null && $parent < 0) {
            throw new GraphQlInputException(__('Use zero for root terms or a positive parent ID.'));
        }
        $scope = $this->storefront->scope($context);
        if (!$scope || ($parent && !isset($scope['terms'][$parent]))) {
            return $this->storefront->result([], 0, $page, $limit);
        }
        $terms = array_filter($scope['terms'], static function (array $term) use ($kind, $slug, $parent, $scope): bool {
            $visibleParent = isset($scope['terms'][$term['parent_id']]) ? $term['parent_id'] : 0;
            return ($kind === null || $term['kind'] === $kind)
                && ($slug === null || $term['slug'] === $slug)
                && ($parent === null || $visibleParent === $parent);
        });
        $items = array_slice($terms, ($page - 1) * $limit, $limit);
        return $this->storefront->result(
            array_map(fn(array $term): array => $this->storefront->term($term, $scope), $items),
            count($terms),
            $page,
            $limit
        );
    }
}
