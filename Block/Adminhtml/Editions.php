<?php
declare(strict_types=1);

namespace KramKit\Blog\Block\Adminhtml;

use KramKit\Blog\Model\Editions as EditionService;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;

class Editions extends Template
{
    public function __construct(
        Context $context,
        private readonly EditionService $editions,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function editionPanel(array $article): array
    {
        return $this->editions->panel($article);
    }
}
