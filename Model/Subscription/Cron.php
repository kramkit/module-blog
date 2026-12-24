<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Subscription;

use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class Cron
{
    public function __construct(
        private readonly Campaigns $campaigns,
        private readonly Consent $consent,
        private readonly StoreManagerInterface $stores,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        foreach ($this->stores->getStores() as $store) {
            try {
                $this->campaigns->run((int)$store->getId(), (bool)$store->getIsActive());
            } catch (\Exception) {
                $this->logger->error('Blog article email campaign could not be processed.', [
                    'store_id' => (int)$store->getId(),
                ]);
            }
        }
        $this->consent->prune();
    }
}
