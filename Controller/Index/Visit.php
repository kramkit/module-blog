<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Index;

use KramKit\Blog\Model\{Attribution, Merchandising\Matches, Links, Reader};
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\{Redirect, RedirectFactory};
use Magento\Framework\Session\SessionManagerInterface;
use Psr\Log\LoggerInterface;

class Visit implements HttpGetActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly Reader $reader,
        private readonly Matches $matches,
        private readonly Attribution $attribution,
        private readonly SessionManagerInterface $session,
        private readonly Links $links,
        private readonly RedirectFactory $redirects,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): Redirect
    {
        $store = $this->reader->store();
        $post = $this->reader->find((int)$this->request->getParam('article'));
        $result = $this->redirects->create()->setHeader('Cache-Control', 'private, no-store', true)
            ->setHeader('X-Robots-Tag', 'noindex, nofollow', true);
        $productId = (int)$this->request->getParam('product');
        $products = $post ? array_column($this->matches->products($post), null, 'id') : [];
        if (!isset($products[$productId])) {
            return $result->setUrl($this->links->home());
        }
        if ($this->attribution->enabled($store) && $this->request->isGet()) {
            try {
                $key = $store . '-' . $productId;
                $seen = (array)$this->session->getData('kkblog_visits');
                $last = $seen[$key] ?? [];
                if (($last['post'] ?? 0) !== $post['id'] || ($last['at'] ?? 0) < time() - 1800) {
                    $this->attribution->visit($store, $post['id']);
                }
                unset($seen[$key]);
                $seen[$key] = ['post' => $post['id'], 'at' => time()];
                $this->session->setData('kkblog_visits', array_slice($seen, -50, null, true));
            } catch (\Throwable $e) {
                $this->logger->warning('Blog product visit could not be recorded.', ['exception' => $e]);
            }
        }
        return $result->setUrl($products[$productId]['url']);
    }
}
