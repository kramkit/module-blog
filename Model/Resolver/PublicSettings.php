<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Resolver;

use KramKit\Blog\Model\{Designs, Links, Settings};
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Store\Model\StoreManagerInterface;

class PublicSettings implements ResolverInterface
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Links $links,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null): array
    {
        $store = (int)$this->stores->getStore()->getId();
        $enabled = $store > 0 && $this->settings->enabled($store);
        $design = null;
        if ($enabled && isset($info->getFieldSelection(0)['design'])) {
            $design = Designs::resolve($this->settings->value('general/layout', $store));
            $design['label'] = (string)$design['label'];
        }
        return [
            'design' => $design,
            'enabled' => $enabled,
            'title' => $enabled ? ($this->settings->value('general/title', $store) ?: (string)__('Blog')) : '',
            'intro' => $enabled ? $this->settings->value('general/intro', $store) : '',
            'url' => $enabled ? $this->links->home($store) : '',
            'meta_title' => $enabled ? $this->settings->value('general/meta_title', $store) : '',
            'meta_description' => $enabled ? $this->settings->value('general/meta_description', $store) : '',
            'comments_enabled' => $enabled && (bool)$this->settings->value('reading/comments', $store),
            'likes_enabled' => $enabled && (bool)$this->settings->value('reading/engagement', $store),
            'search_enabled' => $enabled && (bool)$this->settings->value('reading/search', $store),
            'product_links_enabled' => $enabled && (bool)$this->settings->value('reading/products', $store)
        ];
    }
}
