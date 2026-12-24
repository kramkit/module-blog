<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml\Comment;

use KramKit\Blog\Controller\Adminhtml\WriteAction;
use Magento\Framework\Controller\Result\Redirect;

class Reply extends WriteAction
{
    public const ADMIN_RESOURCE = 'KramKit_Blog::moderate';

    public function execute(): Redirect
    {
        try {
            $name = trim($this->requestString('name'));
            $body = trim($this->requestString('body'));
            $this->studio->reply($this->id(), $name, $body);
            $this->messageManager->addSuccessMessage(__('The reply was posted.'));
        } catch (\Exception $error) {
            $this->failure($error);
        }
        return $this->redirect('comment/index', ['_query' => ['filter' => $this->requestString('filter')]]);
    }
}
