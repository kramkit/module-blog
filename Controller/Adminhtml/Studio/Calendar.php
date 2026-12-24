<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml\Studio;

use KramKit\Blog\Controller\Adminhtml\PageAction;
use Magento\Framework\View\Result\Page;

class Calendar extends PageAction
{
    public function execute(): Page
    {
        return $this->page(__('Editorial calendar'));
    }
}
