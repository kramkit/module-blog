<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml\Post;

use KramKit\Blog\Controller\Adminhtml\WriteAction;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;

class Restore extends WriteAction
{
    public function execute(): Redirect
    {
        $id = $this->id();
        try {
            $current = $this->requirePost($id);
            $version = (int) $this->requestString('revision');
            $restored = $this->studio->revision($id, $version);
            if (!$restored) {
                throw new LocalizedException(__('That revision is unavailable.'));
            }
            $restored['id'] = $id;
            $restored['version'] = (int) $this->requestString('version');
            $this->requirePublishing($current, $restored);
            $binding = $this->_authorization->isAllowed('Magento_Cms::block') ? ($restored['visual_block'] ?? '') : null;
            $this->studio->save($restored, $this->actor(), $binding);
            $this->messageManager->addSuccessMessage(__('Version %1 was restored as a new revision.', $version));
        } catch (\Exception $error) {
            $this->failure($error);
        }
        return $this->redirect('post/edit', ['id' => $id]);
    }
}
