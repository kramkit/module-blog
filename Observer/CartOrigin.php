<?php
declare(strict_types=1);

namespace KramKit\Blog\Observer;

use KramKit\Blog\Model\Attribution;
use Magento\Framework\Event\{Observer, ObserverInterface};
use Magento\Framework\Session\SessionManagerInterface;
use Psr\Log\LoggerInterface;

class CartOrigin implements ObserverInterface
{
    public function __construct(
        private readonly Attribution $attribution,
        private readonly SessionManagerInterface $session,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(Observer $observer): void
    {
        try {
            $event = $observer->getEvent();
            if ($item = $event->getQuoteItem()) {
                $item = $item->getParentItem() ?: $item;
                $store = (int)$item->getStoreId();
                if (!$this->attribution->enabled($store)) {
                    return;
                }
                $origin = $this->session->getData('kkblog_visits')[$store . '-' . $item->getProductId()] ?? null;
                if ($origin && $origin['at'] >= time() - $this->attribution->window($store)) {
                    $item->setData('kkblog_origin', (int)$origin['post']);
                }
            } elseif ($cart = $event->getCart()) {
                $quote = $cart->getQuote();
                $store = (int)$quote->getStoreId();
                if ($this->attribution->enabled($store)) {
                    foreach ($quote->getAllVisibleItems() as $line) {
                        if ($post = $line->getData('kkblog_origin')) {
                            $this->attribution->cart($store, (int)$post, (int)$line->getId());
                            $line->unsetData('kkblog_origin');
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Blog cart origin unavailable.', ['exception' => $e]);
        }
    }
}
