<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Result;

use Magento\Framework\App\Response\Http;
use Magento\Framework\App\Response\HttpInterface;
use Magento\Framework\Controller\Result\Raw;

/** Article recommendations are private to the current store and reader. */
class ArticleFragment extends Raw
{
    protected function render(HttpInterface $response)
    {
        $response->setHeader('Cache-Control', 'private, no-store, max-age=0', true);
        if ($response instanceof Http) {
            // PageCache reads this flag before updating the parent page's X-Magento-Vary cookie.
            $response->setMetadata('NotCacheable', true);
        }

        return parent::render($response);
    }
}
