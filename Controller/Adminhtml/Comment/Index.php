<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml\Comment;

use KramKit\Blog\Controller\Adminhtml\PageAction;
use Magento\Framework\View\Result\Page;

class Index extends PageAction
{
    public const ADMIN_RESOURCE = 'KramKit_Blog::moderate';

    public function execute(): Page
    {
        return $this->page(__('Comment moderation'));
    }
}
