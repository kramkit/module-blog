<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Subscription;

use KramKit\Blog\Model\Settings;
use Magento\Framework\App\Area;
use Magento\Framework\Mail\Template\TransportBuilderFactory;
use Magento\Framework\Mail\TransportInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

class Mailer
{
    public function __construct(
        private readonly TransportBuilderFactory $transports,
        private readonly Settings $settings,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function confirmation(int $store, string $email, string $token): TransportInterface
    {
        return $this->prepare($store, $email, 'confirm', ['confirm_url' => $this->action('confirm', $store, $token)]);
    }

    public function article(int $store, string $email, array $post, string $token): TransportInterface
    {
        $scope = $this->stores->getStore($store);
        $postUrl = $this->base($store) . '/' . $this->settings->root($store) . '/' . rawurlencode($post['slug']);
        return $this->prepare($store, $email, 'article', [
            'article_title' => $post['title'],
            'article_excerpt' => mb_strimwidth($post['excerpt'] ?: $post['summary'], 0, 360, '…', 'UTF-8'),
            'article_url' => $postUrl . '?' . http_build_query(['___store' => $scope->getCode()], '', '&', PHP_QUERY_RFC3986),
            'leave_url' => $this->action('unsubscribe', $store, $token),
        ]);
    }

    public function action(string $action, int $store, string $token = ''): string
    {
        $scope = $this->stores->getStore($store);
        $query = ['___store' => $scope->getCode()];
        if ($token !== '') {
            $query['token'] = $token;
        }
        return $this->base($store) . '/kkblog/subscription/' . $action
            . '/?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    private function base(int $store): string
    {
        $scope = $this->stores->getStore($store);
        return rtrim($scope->getBaseUrl(
            UrlInterface::URL_TYPE_LINK,
            $scope->isFrontUrlSecure() || $scope->isCurrentlySecure()
        ), '/');
    }

    private function prepare(int $store, string $email, string $type, array $vars): TransportInterface
    {
        $vars['blog_name'] = $this->settings->value('general/title', $store) ?: (string)__('Blog');
        return $this->transports->create()
            ->setTemplateIdentifier($this->settings->value('subscriptions/' . $type . '_template', $store))
            ->setTemplateOptions(['area' => Area::AREA_FRONTEND, 'store' => $store])
            ->setTemplateVars($vars)
            ->setFromByScope($this->settings->value('subscriptions/sender', $store), $store)
            ->addTo($email)
            ->getTransport();
    }
}
