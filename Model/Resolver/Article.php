<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Resolver;

use KramKit\Blog\Model\{Database, Library};
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;

class Article implements ResolverInterface
{
    public function __construct(
        private readonly Storefront $storefront,
        private readonly Library $library,
        private readonly Database $sql
    ) {
    }

    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null): ?array
    {
        $id = $args['id'] ?? null;
        $slug = $args['slug'] ?? null;
        if (($id === null) === ($slug === null) || ($id !== null && $id < 1)) {
            throw new GraphQlInputException(__('Provide one article URL key or a positive article ID.'));
        }
        if ($slug !== null) {
            $this->storefront->slug($slug);
        }
        $scope = $this->storefront->scope($context);
        if (!$scope) {
            return null;
        }
        $visible = $this->storefront->visible($scope);
        $match = $id !== null
            ? (clone $visible)->where('post.id = ?', $id)
            : (clone $visible)->where('post.slug = ?', $slug);
        $post = $this->library->rows($match)[0] ?? null;
        if ($post === null && $slug !== null) {
            $alias = $this->sql->select('alias', 'post_id')->where('slug = ?', $slug);
            $post = $this->library->rows($visible->where('post.id IN ?', $alias))[0] ?? null;
        }
        return $post === null ? null : $this->storefront->article($post, $scope);
    }
}
