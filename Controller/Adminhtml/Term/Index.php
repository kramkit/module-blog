<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml\Term;

use KramKit\Blog\Controller\Adminhtml\PageAction;
use Magento\Framework\View\Result\Page;

class Index extends PageAction
{
    public const ADMIN_RESOURCE = 'KramKit_Blog::terms';

    public function execute(): Page
    {
        return $this->page(__('Blog taxonomy'));
    }
}
