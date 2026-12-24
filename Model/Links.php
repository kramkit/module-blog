<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

class Links
{
    public function __construct(private readonly StoreManagerInterface $stores, private readonly Settings $settings)
    {
    }

    public function pathToStore(): string
    {
        return $this->stores->getStore()->getBaseUrl(UrlInterface::URL_TYPE_LINK);
    }

    public function home(?int $storeId = null): string
    {
        return $this->path('', $storeId);
    }

    public function path(string $path, ?int $storeId = null): string
    {
        $store = $this->stores->getStore($storeId);
        if (!$store->getId()) {
            $store = $this->stores->getDefaultStoreView();
        }
        return rtrim($store->getBaseUrl(UrlInterface::URL_TYPE_LINK), '/') . '/'
            . $this->settings->root((int)$store->getId()) . '/' . ltrim($path, '/');
    }

    public function post(array $post, ?int $storeId = null): string
    {
        return $this->path($post['slug'], $storeId);
    }

    public function term(array $term): string
    {
        return $this->path($term['kind'] . '/' . $term['slug']);
    }

    public function image(string $path): string
    {
        if ($path === '' || str_starts_with(strtolower($path), 'https://')) {
            return $path;
        }
        return rtrim($this->stores->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA), '/')
            . '/' . str_replace(' ', '%20', ltrim($path, '/'));
    }
}
