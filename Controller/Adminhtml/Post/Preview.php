<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml\Post;

use KramKit\Blog\Controller\Adminhtml\PageAction;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\View\Result\Page;

class Preview extends PageAction
{
    public function execute(): Page|Redirect
    {
        if (!$this->studio->post($this->id())) {
            $this->messageManager->addErrorMessage(__('The article no longer exists.'));
            return $this->resultRedirectFactory->create()->setPath('kkblog/studio/index');
        }
        return $this->page(__('Article preview'))->setHeader('X-Robots-Tag', 'noindex, nofollow', true);
    }
}
