<?php
declare(strict_types=1);

namespace KramKit\Blog\Observer;

use KramKit\Blog\Model\Attribution;
use Magento\Framework\Event\{Observer, ObserverInterface};
use Psr\Log\LoggerInterface;

class OrderOrigin implements ObserverInterface
{
    public function __construct(private readonly Attribution $attribution, private readonly LoggerInterface $logger)
    {
    }

    public function execute(Observer $observer): void
    {
        try {
            $order = $observer->getEvent()->getOrder();
            $store = (int)$order->getStoreId();
            if (!$this->attribution->enabled($store)) {
                return;
            }
            foreach ($order->getAllVisibleItems() as $item) {
                $this->attribution->order($store, (int)$item->getQuoteItemId(), (int)$item->getItemId(), (int)$order->getEntityId());
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Blog order origin unavailable.', ['exception' => $e]);
        }
    }
}
