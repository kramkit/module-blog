<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Merchandising;

use KramKit\Blog\Model\{Catalog, Database, Settings};
use Magento\Framework\DB\Select;
use Magento\Store\Model\StoreManagerInterface;

final class Matches
{
    public const DEFAULT_LIMIT = 4;
    public const MAX_LIMIT = 12;

    public function __construct(
        private readonly Catalog $catalog,
        private readonly Keywords $keywords,
        private readonly Database $database,
        private readonly Settings $settings,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function limit(int $storeId): int
    {
        $value = $this->settings->value('reading/auto_product_limit', $storeId);
        return ctype_digit($value) ? max(1, min(self::MAX_LIMIT, (int)$value)) : self::DEFAULT_LIMIT;
    }

    public function enabled(int $storeId): bool
    {
        return $this->available($storeId) && (bool)$this->settings->value('reading/auto_products', $storeId);
    }

    public function available(int $storeId): bool
    {
        return $storeId > 0 && $this->settings->enabled($storeId)
            && (bool)$this->settings->value('reading/products', $storeId);
    }

    /** @param list<int> $selected The editor uses [0] for all store views. */
    public function storeIds(array $selected): array
    {
        $stores = $this->stores->getStores();
        $all = in_array(0, $selected, true);
        $ids = [];
        foreach ($stores as $store) {
            $id = (int)$store->getId();
            if ($store->getIsActive() && ($all || in_array($id, $selected, true))) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    public function preview(array $article, int $storeId): array
    {
        if (!$this->available($storeId)) {
            return [];
        }
        return $this->find($this->terms($article), $storeId, $article['skus'], $this->limit($storeId));
    }

    /** Calculate before locking the article row. Pass the validated article fields with the manual SKU list. */
    public function prepare(array $article): array
    {
        if (($article['status'] ?? '') === 'archived') {
            return [];
        }
        $scope = array_map('intval', is_array($article['store_ids']) ? $article['store_ids'] : explode(',', $article['store_ids']));
        $stores = array_filter($this->storeIds($scope), $this->enabled(...));
        if (!$stores) {
            return [];
        }
        $terms = $this->terms($article);
        if (!$this->keywords->queryTerms($terms)) {
            return [];
        }
        $result = [];
        foreach ($stores as $storeId) {
            $result[$storeId] = array_column($this->find($terms, $storeId, $article['skus'] ?? [], self::MAX_LIMIT), 'value');
        }
        return $result;
    }

    /** Replace in the same transaction as the article write, with the article row locked. */
    public function replace(int $postId, array $byStore): void
    {
        $connection = $this->database->db();
        $table = $this->database->table('product_match');
        $rows = [];
        foreach ($byStore as $storeId => $skus) {
            foreach ($skus as $position => $sku) {
                $rows[] = ['post_id' => $postId, 'store_id' => $storeId, 'sku' => $sku, 'position' => $position];
            }
        }
        $connection->delete($table, ['post_id = ?' => $postId]);
        if ($rows) {
            $connection->insertMultiple($table, $rows);
        }
    }

    public function products(array $article): array
    {
        $storeId = (int)$this->stores->getStore()->getId();
        if (!$this->available($storeId)) {
            return [];
        }
        $skus = $article['skus'];
        if ($this->enabled($storeId) && !empty($article['id'])) {
            $select = $this->database->select('product_match', 'sku')->where('post_id = ?', (int)$article['id'])
                ->where('store_id = ?', $storeId)->order('position ASC')->limit($this->limit($storeId));
            array_push($skus, ...$this->database->db()->fetchCol($select));
        }
        return $skus ? $this->catalog->products($skus) : [];
    }

    /** Keep product-page and storefront API filters consistent with the positions shown in articles. */
    public function withSku(Select $select, string $sku, int $storeId): Select
    {
        $manual = $this->database->select('product', 'post_id')->where('sku = ?', $sku);
        if (!$this->enabled($storeId)) {
            return $select->where('post.id IN ?', $manual);
        }
        $automatic = $this->database->select('product_match', 'post_id')->where('sku = ?', $sku)
            ->where('store_id = ?', $storeId)->where('position < ?', $this->limit($storeId));
        return $select->where('post.id IN (' . $manual->assemble() . ') OR post.id IN (' . $automatic->assemble() . ')');
    }

    private function terms(array $article): array
    {
        return $this->keywords->article($article['title'], $article['excerpt'], $article['body']);
    }

    private function find(array $terms, int $storeId, array $exclude, int $limit): array
    {
        $query = $this->keywords->queryTerms($terms);
        return $query ? $this->keywords->rank($terms, $this->catalog->candidates($query, $storeId, $exclude), $limit) : [];
    }
}
