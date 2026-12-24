<?php
declare(strict_types=1);

namespace KramKit\Blog\Block\Adminhtml;

use KramKit\Blog\Model\Merchandising\Matches;
use Magento\Backend\Block\Template;

class ProductSuggestions extends Template
{
    public function __construct(
        Template\Context $context,
        private readonly Matches $matches,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function storeOptions(): array
    {
        $labels = $this->getParentBlock()->storeOptions();
        $available = array_filter($this->matches->storeIds([0]), $this->matches->available(...));
        return array_intersect_key($labels, array_flip($available));
    }
}
