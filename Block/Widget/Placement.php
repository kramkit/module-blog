<?php
declare(strict_types=1);

namespace KramKit\Blog\Block\Widget;

use KramKit\Blog\Model\Settings;
use KramKit\Blog\Model\Widget\{Options, Type};
use Magento\Framework\View\Element\Template;
use Magento\Widget\Block\BlockInterface;

abstract class Placement extends Template implements BlockInterface
{
    protected const TYPE = Type::Headlines;
    protected $_template = 'KramKit_Blog::widget/placement.phtml';

    public function __construct(
        Template\Context $context,
        private readonly Settings $settings,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function endpoint(): string
    {
        // Product and editorial data are assembled only after the storefront request.
        if (!$this->settings->enabled()) {
            return '';
        }
        $options = Options::from(static::TYPE, $this->getData());
        return $options ? $this->getUrl('kkblog/index/widget', [
            '_scope' => (int)$this->_storeManager->getStore()->getId(),
            '_query' => $options->query(), '_nosid' => true
        ]) : '';
    }
}
