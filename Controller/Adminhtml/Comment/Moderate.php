<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml\Comment;

use KramKit\Blog\Controller\Adminhtml\WriteAction;
use KramKit\Blog\Model\Adminhtml\Fields;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;

class Moderate extends WriteAction
{
    public const ADMIN_RESOURCE = 'KramKit_Blog::moderate';

    public function execute(): Redirect
    {
        try {
            $status = $this->requestString('status');
            if (!in_array($status, [...Fields::COMMENT_STATUS, 'delete'], true) || !$this->id()) {
                throw new LocalizedException(__('Select a valid moderation action.'));
            }
            $this->studio->moderate($this->id(), $status);
            $this->messageManager->addSuccessMessage(__('The comment was updated.'));
        } catch (\Exception $error) {
            $this->failure($error);
        }
        return $this->redirect('comment/index', ['_query' => ['filter' => $this->requestString('filter')]]);
    }
}
