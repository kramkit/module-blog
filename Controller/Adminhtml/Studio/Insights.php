<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml\Studio;

use KramKit\Blog\Controller\Adminhtml\PageAction;
use Magento\Framework\View\Result\Page;

class Insights extends PageAction
{
    public function execute(): Page
    {
        return $this->page(__('Reading and content health'));
    }
}
