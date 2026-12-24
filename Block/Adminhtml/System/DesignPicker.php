<?php
declare(strict_types=1);

namespace KramKit\Blog\Block\Adminhtml\System;

use KramKit\Blog\Model\Designs;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

class DesignPicker extends Field
{
    protected function _getElementHtml(AbstractElement $element): string
    {
        return parent::_getElementHtml($element) . $this
            ->setTemplate('KramKit_Blog::system/design-picker.phtml')
            ->assign([
                'selectId' => $element->getHtmlId(),
                'designs' => Designs::all(),
            ])
            ->toHtml();
    }
}
