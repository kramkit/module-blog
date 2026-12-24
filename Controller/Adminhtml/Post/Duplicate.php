<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml\Post;

use KramKit\Blog\Controller\Adminhtml\WriteAction;
use Magento\Framework\Controller\Result\Redirect;

class Duplicate extends WriteAction
{
    public function execute(): Redirect
    {
        try {
            $copy = $this->requirePost($this->id());
            unset($copy['id'], $copy['version'], $copy['created_at'], $copy['updated_at'], $copy['views'], $copy['likes']);
            $copy['title'] = mb_substr((string) __('Copy of %1', $copy['title']), 0, 255);
            $copy['slug'] = rtrim(substr($copy['slug'], 0, 169), '-') . '-' . bin2hex(random_bytes(5));
            $copy['status'] = 'draft';
            $copy['translation_key'] = '';
            $copy['featured'] = 0;
            $copy['publish_at'] = $copy['expire_at'] = $copy['review_at'] = $copy['canonical'] = '';
            $copy['part'] = 0;
            $id = $this->studio->save($copy, $this->actor());
            $this->messageManager->addSuccessMessage(__('A draft copy was created.'));
            return $this->redirect('post/edit', ['id' => $id]);
        } catch (\Exception $error) {
            $this->failure($error);
            return $this->redirect('post/edit', ['id' => $this->id()]);
        }
    }
}
