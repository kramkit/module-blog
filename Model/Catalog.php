<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

use Magento\Catalog\Helper\Image;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;

class Catalog
{
    private const CANDIDATE_LIMIT = 96;

    public function __construct(
        private readonly CollectionFactory $collections,
        private readonly StoreManagerInterface $stores,
        private readonly Visibility $visibility,
        private readonly Image $image,
        private readonly PriceCurrencyInterface $currency
    ) {
    }

    public function products(array $skus): array
    {
        if (!$skus) {
            return [];
        }
        $store = $this->stores->getStore();
        $products = $this->visibleProducts($store)
            ->setVisibility($this->visibility->getVisibleInSiteIds())
            ->addAttributeToSelect(['name','small_image','thumbnail','url_key','price','special_price'])
            ->addAttributeToFilter('sku', ['in' => $skus])
            ->addFinalPrice()->addUrlRewrite();
        $bySku = [];
        foreach ($products as $product) {
            $price = $product->getPriceInfo()->getPrice('final_price')->getAmount()->getValue();
            $bySku[mb_strtolower($product->getSku())] = [
                'sku' => (string)$product->getSku(),
                'id' => (int)$product->getId(),
                'name' => (string)$product->getName(),
                'image' => $this->image->init($product, 'category_page_grid')->getUrl(),
                'url' => $product->getProductUrl(),
                'price' => $this->currency->format((float)$price, false)
            ];
        }
        $result = [];
        foreach ($skus as $sku) {
            $key = mb_strtolower($sku);
            if (isset($bySku[$key])) {
                $result[] = $bySku[$key];
                unset($bySku[$key]);
            }
        }
        return $result;
    }

    /** Fetch a small pool in editorial requests. Final ranking checks full words in PHP. */
    public function candidates(array $weights, int $storeId, array $exclude): array
    {
        if (!$weights) {
            return [];
        }
        $collection = $this->visibleProducts($this->stores->getStore($storeId))->addAttributeToSelect('name');
        $connection = $collection->getConnection();
        $conditions = [];
        $scores = [];
        foreach ($weights as $word => $weight) {
            $pattern = '%' . addcslashes((string)$word, '\\%_') . '%';
            $conditions[] = ['attribute' => 'name', 'like' => $pattern];
            $conditions[] = ['attribute' => 'sku', 'like' => $pattern];
            $scores[] = $connection->quoteInto('IF({{name}} LIKE ? OR {{sku}} LIKE ?, ' . (int)$weight . ', 0)', $pattern);
        }
        $collection->addAttributeToFilter($conditions, null, 'left')
            ->addExpressionAttributeToSelect('kkb_match_weight', 'COALESCE(' . implode(' + ', $scores) . ', 0)', ['name', 'sku']);
        if ($exclude) {
            $collection->addAttributeToFilter('sku', ['nin' => $exclude]);
        }
        $collection->getSelect()->order(['kkb_match_weight DESC', 'e.entity_id ASC'])->limit(self::CANDIDATE_LIMIT);
        $result = [];
        foreach ($collection as $product) {
            $sku = (string)$product->getSku();
            $result[] = ['value' => $sku, 'label' => (string)($product->getName() ?: $sku)];
        }
        return $result;
    }

    private function visibleProducts(StoreInterface $store): Collection
    {
        return $this->collections->create()->setStoreId($store->getId())->addStoreFilter($store)
            ->addWebsiteFilter((int)$store->getWebsiteId())
            ->addAttributeToFilter('status', Status::STATUS_ENABLED)
            ->addAttributeToFilter('visibility', ['in' => $this->visibility->getVisibleInSiteIds()]);
    }
}
