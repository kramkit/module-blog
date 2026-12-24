<?php
declare(strict_types=1);

namespace KramKit\Blog\Block;

use KramKit\Blog\Model\{ReadingPath, Settings};
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Template;
use Magento\Widget\Block\BlockInterface;

/** Cached pages contain only the selection criteria. Visibility is evaluated on each request. */
class Placement extends Template implements BlockInterface
{
    protected $_template = 'KramKit_Blog::placement.phtml';

    public function __construct(
        Template\Context $context,
        private readonly Settings $settings,
        private readonly Registry $registry,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function widgetEndpoint(): string
    {
        return $this->getUrl('kkblog/index/widget', [
            '_scope' => (int)$this->_storeManager->getStore()->getId(), '_nosid' => true
        ]);
    }

    public function endpoint(): string
    {
        if (!$this->settings->enabled()) {
            return '';
        }
        $query = [
            'selection' => $this->getData('selection') ?: 'latest',
            'term_id' => (int)$this->getData('term_id'),
            'limit' => (int)($this->getData('limit') ?: 3),
            'title' => mb_substr((string)$this->getData('title'), 0, 100)
        ];
        if ($query['selection'] === 'path') {
            $ids = ReadingPath::ids($this->getData('article_ids'));
            if (!$ids) {
                return '';
            }
            $query['article_ids'] = implode(',', $ids);
            unset($query['term_id'], $query['limit']);
        }
        if ($this->getData('placement') === 'product') {
            $product = $this->registry->registry('current_product');
            if (!$product || !$this->settings->flag('product_posts')) {
                return '';
            }
            $query['sku'] = $product->getSku();
        }
        if ($this->getData('placement') === 'search') {
            $q = $this->getRequest()->getParam('q');
            if (!is_string($q) || trim($q) === '' || !$this->settings->flag('search')) {
                return '';
            }
            $query['q'] = mb_substr(trim($q), 0, 120);
        }
        return $this->getUrl('kkblog/index/strip', [
            '_scope' => (int)$this->_storeManager->getStore()->getId(),
            '_query' => $query, '_nosid' => true
        ]);
    }
}
