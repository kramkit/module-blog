<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml\Term;

use KramKit\Blog\Controller\Adminhtml\PageAction;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\View\Result\Page;

class Edit extends PageAction
{
    public const ADMIN_RESOURCE = 'KramKit_Blog::terms';

    public function execute(): Page|Redirect
    {
        if ($this->id() && !$this->studio->term($this->id())) {
            $this->messageManager->addErrorMessage(__('The term no longer exists.'));
            return $this->resultRedirectFactory->create()->setPath('kkblog/term/index');
        }
        return $this->page($this->id() ? __('Edit term') : __('New term'));
    }
}
