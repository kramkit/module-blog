<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Resolver;

use KramKit\Blog\Model\Library;
use KramKit\Blog\Model\ReadingPath as Path;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;

class ReadingPath implements ResolverInterface
{
    public function __construct(
        private readonly Storefront $storefront,
        private readonly Library $library
    ) {
    }

    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null): array
    {
        $ids = Path::ids($args['article_ids'] ?? []);
        if (!$ids) {
            throw new GraphQlInputException(__('Choose 1 to 12 distinct positive article IDs.'));
        }
        $scope = $this->storefront->scope($context, false);
        if (!$scope) {
            return Path::EMPTY_PATH;
        }
        $path = Path::build($this->library, $this->storefront->visible($scope), $ids);
        foreach ($path['steps'] as $index => $step) {
            $path['steps'][$index]['article'] = $this->storefront->summary($step['article']);
        }
        return $path;
    }
}
