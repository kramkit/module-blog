<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Adminhtml;

use KramKit\Blog\Model\Database;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Store\Model\StoreManagerInterface;

final class Suggestions
{
    private const LIMIT = 12;

    public function __construct(
        private readonly Database $database,
        private readonly CollectionFactory $productCollectionFactory,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function articles(string $query, int $exclude, int $storeId, array $values): array
    {
        $database = $this->database->db();
        $select = $this->database->select('post', ['id', 'title', 'slug', 'store_ids']);
        if ($exclude) {
            $select->where('post.id <> ?', $exclude);
        }
        if ($values) {
            $ids = array_values(array_filter($values, static fn (string $value): bool => ctype_digit($value)));
            if (!$ids) {
                return [];
            }
            $select->where('post.id IN (?)', array_map('intval', $ids));
        } else {
            $pattern = '%' . $this->like($query) . '%';
            $condition = $database->quoteInto('post.title LIKE ?', $pattern)
                . ' OR ' . $database->quoteInto('post.slug LIKE ?', $pattern);
            if (ctype_digit($query)) {
                $condition .= ' OR ' . $database->quoteInto('post.id = ?', (int) $query);
            }
            $select->where('(' . $condition . ')');
            if ($storeId) {
                $select->where("(post.store_ids = '0' OR FIND_IN_SET(?, post.store_ids))", $storeId);
            }
        }
        $select->order('post.id DESC')->limit(self::LIMIT);
        $labels = [0 => (string) __('All Store Views')];
        foreach ($this->stores->getStores() as $store) {
            $labels[(int) $store->getId()] = $store->getName();
        }
        $results = [];
        foreach ($database->fetchAll($select) as $post) {
            $scope = array_map(static fn (string $id): string => $labels[(int) $id] ?? '#' . $id, explode(',', $post['store_ids']));
            $results[] = [
                'value' => (string) $post['id'],
                'label' => $post['title'],
                'detail' => (string) __('Article #%1 · %2', $post['id'], implode(', ', $scope)),
            ];
        }
        return $results;
    }

    public function products(string $query, int $storeId, array $values): array
    {
        $collection = $this->productCollectionFactory->create()->addAttributeToSelect('name');
        $scope = (string) __('Default catalog values');
        if ($storeId) {
            $store = $this->stores->getStore($storeId);
            $collection->setStoreId($storeId);
            $scope = $store->getName();
            if (!$values) {
                $collection->addStoreFilter($store);
            }
        }
        if ($values) {
            $collection->addAttributeToFilter('sku', ['in' => $values]);
        } else {
            $pattern = $this->like($query);
            $collection->addAttributeToFilter([
                ['attribute' => 'sku', 'like' => $pattern . '%'],
                ['attribute' => 'name', 'like' => '%' . $pattern . '%'],
            ], null, 'left');
        }
        $collection->setPageSize(self::LIMIT)->setCurPage(1)->setOrder('entity_id', 'DESC');
        $results = [];
        foreach ($collection as $product) {
            $sku = (string) $product->getSku();
            $results[] = [
                'value' => $sku,
                'label' => (string) ($product->getName() ?: $sku),
                'detail' => (string) __('SKU %1 · %2', $sku, $scope),
            ];
        }
        return $results;
    }

    private function like(string $query): string
    {
        return addcslashes($query, '\\%_');
    }
}
