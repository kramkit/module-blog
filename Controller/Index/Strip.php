<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Index;

use KramKit\Blog\Block\View;
use KramKit\Blog\Controller\Result\ArticleFragmentFactory;
use KramKit\Blog\Model\{Library, Reader, ReadingPath, Settings};
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\View\LayoutInterface;

class Strip implements HttpGetActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly Reader $reader,
        private readonly Library $library,
        private readonly Settings $settings,
        private readonly LayoutInterface $layout,
        private readonly ArticleFragmentFactory $fragments
    ) {
    }

    public function execute(): Raw
    {
        $result = $this->fragments->create()
            ->setHeader('Content-Type', 'text/html; charset=UTF-8', true)
            ->setHeader('X-Robots-Tag', 'noindex', true)
            ->setHeader('X-KramKit-Content', 'articles', true)
            ->setContents('');
        $sku = $this->value('sku', 64);
        $q = $this->value('q', 120);
        if (!$this->settings->enabled() || ($sku && !$this->settings->flag('product_posts'))
            || ($q && !$this->settings->flag('search'))) {
            return $result;
        }
        $selection = $this->value('selection', 16);
        if ($selection === 'path') {
            $rawIds = $this->request->getParam('article_ids');
            $ids = is_string($rawIds) ? ReadingPath::ids($rawIds) : [];
            if (!$ids || $sku !== '' || $q !== '') {
                return $result;
            }
            $path = ReadingPath::build($this->library, $this->reader->visible(), $ids);
            if (!$path['steps']) {
                return $result;
            }
            $path['store'] = $this->reader->store();
            $path['title'] = $this->value('title', 100) ?: (string)__('Reading path');
            $block = $this->layout->createBlock(View::class)->setTemplate('KramKit_Blog::path.phtml')
                ->setData('blog_data', $path);
            return $result->setContents($block->fragmentHtml());
        }
        $select = $this->reader->visible();
        if ($selection === 'featured') {
            $select->where('post.featured = 1');
        }
        if ($termId = (int)$this->value('term_id', 10)) {
            $terms = $this->reader->terms();
            $term = array_column($terms, null, 'id')[$termId] ?? null;
            if (!$term) {
                return $result;
            }
            $this->library->withTerms($select, $this->library->branch($term, $terms));
        }
        if ($sku !== '') {
            $this->library->withSku($select, $sku, $this->reader->store());
        }
        $this->library->search($select, $q);
        ['items' => $items, 'terms' => $terms] = $this->library->strip(
            $select, $this->reader->store(), $selection === 'popular', (int)($this->value('limit', 3) ?: 3)
        );
        if (!$items) {
            return $result;
        }
        $title = $this->value('title', 100) ?: (string)($q ? __('Matching articles') : __('Recommended reading'));
        $block = $this->layout->createBlock(View::class)->setTemplate('KramKit_Blog::strip.phtml')
            ->setData('blog_data', compact('terms','items','title'));
        return $result->setContents($block->fragmentHtml());
    }

    private function value(string $key, int $max): string
    {
        $value = $this->request->getParam($key);
        return is_scalar($value) ? mb_substr(trim((string)$value), 0, $max) : '';
    }
}
