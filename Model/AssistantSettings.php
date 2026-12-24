<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\LocalizedException;

final class AssistantSettings
{
    private const PREFIX = 'kramkit_blog/assistant/';

    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    public function enabled(): bool
    {
        return $this->config->isSetFlag(self::PREFIX . 'enabled');
    }

    public function providerHost(): string
    {
        return $this->enabled() ? AssistantTransport::host($this->endpoint()) : '';
    }

    public function endpoint(): string
    {
        return trim((string) $this->config->getValue(self::PREFIX . 'endpoint'));
    }

    public function model(): string
    {
        return trim((string) $this->config->getValue(self::PREFIX . 'model'));
    }

    public function coverEndpoint(): string
    {
        $host = $this->providerHost();
        if ($host === '' || !$this->config->isSetFlag(self::PREFIX . 'cover_enabled')) {
            return '';
        }
        $path = trim((string) $this->config->getValue(self::PREFIX . 'cover_path'));
        if ($path === '') {
            $path = '/v1/images/generations';
        }
        if (!preg_match('~\A/(?:[a-z0-9._-]+/)*[a-z0-9._-]+\z~i', $path)
            || array_intersect(['.', '..'], explode('/', $path))) {
            return '';
        }
        $endpoint = 'https://' . $host . $path;
        return AssistantTransport::host($endpoint) === $host ? $endpoint : '';
    }

    public function coverModel(): string
    {
        return trim((string) $this->config->getValue(self::PREFIX . 'cover_model'));
    }

    public function key(): string
    {
        $encrypted = (string) $this->config->getValue(self::PREFIX . 'api_key');
        try {
            $key = $encrypted === '' ? '' : $this->encryptor->decrypt($encrypted);
        } catch (\Exception) {
            $key = '';
        }
        if (!$key || preg_match('/[^\x21-\x7e]/', $key) || strlen($key) > 1024) {
            throw new LocalizedException(__('Configure a valid writing assistant API key.'));
        }
        return $key;
    }
}
