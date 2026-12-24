<?php
declare(strict_types=1);

namespace KramKit\Blog\Block;

use KramKit\Blog\Model\Subscription\{Consent, Mailer};
use Magento\Framework\View\Element\Template;
use Magento\Store\Model\StoreManagerInterface;

class Subscriptions extends Template
{
    public function __construct(
        Template\Context $context,
        private readonly Consent $consent,
        private readonly Mailer $mailer,
        private readonly StoreManagerInterface $stores,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function enabled(): bool
    {
        return $this->consent->enabled((int)$this->stores->getStore()->getId());
    }

    public function signupUrl(): string
    {
        return $this->mailer->action('subscribe', (int)$this->stores->getStore()->getId());
    }
}
