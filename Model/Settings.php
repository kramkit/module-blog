<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Settings
{
    public function __construct(private readonly ScopeConfigInterface $config)
    {
    }

    public function value(string $key, ?int $storeId = null): string
    {
        return trim((string)$this->config->getValue('kramkit_blog/' . $key, ScopeInterface::SCOPE_STORE, $storeId));
    }

    public function enabled(?int $storeId = null): bool
    {
        return (bool)$this->value('general/enabled', $storeId);
    }

    public function flag(string $key): bool
    {
        return (bool)$this->value('reading/' . $key);
    }

    public function root(?int $storeId = null): string
    {
        return $this->value('general/route', $storeId) ?: 'blog';
    }

    public function title(): string
    {
        return $this->value('general/title') ?: (string)__('Blog');
    }
}
