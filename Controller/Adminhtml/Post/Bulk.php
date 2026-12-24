<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml\Post;

use KramKit\Blog\Controller\Adminhtml\WriteAction;
use KramKit\Blog\Model\Adminhtml\Fields;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;

class Bulk extends WriteAction
{
    public function execute(): Redirect
    {
        $updated = 0;
        try {
            $action = $this->requestString('operation');
            if (!in_array($action, [...Fields::POST_STATUS, 'delete'], true)) {
                throw new LocalizedException(__('Select a bulk action.'));
            }
            $this->requireResource($action === 'delete' ? 'delete' : 'publish');
            $selected = $this->input('selected');
            if (!$selected || count($selected) > 100) {
                throw new LocalizedException(__('Select between 1 and 100 articles.'));
            }
            if (count(array_filter($selected, 'is_string')) !== count($selected)) {
                throw new LocalizedException(__('Refresh the article list and select valid articles.'));
            }
            foreach (array_unique($selected) as $record) {
                try {
                    if (!preg_match('/\A([1-9][0-9]*):([1-9][0-9]*)\z/', $record, $match)) {
                        throw new LocalizedException(__('An invalid article selection was skipped.'));
                    }
                    $id = (int) $match[1];
                    $version = (int) $match[2];
                    $post = $this->requirePost($id);
                    if ($post['status'] === 'published') {
                        $this->requireResource('publish');
                    }
                    if ($action === 'delete') {
                        $this->studio->delete($id, $version);
                    } else {
                        $post['version'] = $version;
                        $post['status'] = $action;
                        $this->studio->save($post, $this->actor());
                    }
                    ++$updated;
                } catch (\Exception $error) {
                    $this->failure($error);
                }
            }
        } catch (\Exception $error) {
            $this->failure($error);
        }
        if ($updated) {
            $this->messageManager->addSuccessMessage(__('Bulk action applied to %1 article(s).', $updated));
        }
        return $this->redirect('studio/index');
    }
}
