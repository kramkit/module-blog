<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml\Term;

use KramKit\Blog\Controller\Adminhtml\WriteAction;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;

class Delete extends WriteAction
{
    public const ADMIN_RESOURCE = 'KramKit_Blog::terms';

    public function execute(): Redirect
    {
        $kind = 'category';
        try {
            $this->requireResource('delete');
            $term = $this->studio->term($this->id());
            if (!$term) {
                throw new LocalizedException(__('The term no longer exists.'));
            }
            $kind = $term['kind'];
            $this->studio->deleteTerm($this->id());
            $this->messageManager->addSuccessMessage(__('The term was deleted.'));
        } catch (\Exception $error) {
            $this->failure($error);
            return $this->redirect('term/edit', ['id' => $this->id()]);
        }
        return $this->redirect('term/index', ['kind' => $kind]);
    }
}
