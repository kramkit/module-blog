<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml\Post;

use KramKit\Blog\Controller\Adminhtml\WriteAction;
use Magento\Framework\Controller\Result\Redirect;

class Save extends WriteAction
{
    public function execute(): Redirect
    {
        $id = $this->id();
        $post = [];
        $saved = false;
        try {
            $post = $this->fields->post($this->input('post'));
            $post['id'] = $id;
            $current = $id ? $this->requirePost($id) : null;
            $this->requirePublishing($current, $post);
            $binding = $this->getRequest()->getPostValue('visual_block');
            if ($binding !== null && (!$this->_authorization->isAllowed('Magento_Cms::block') || !is_string($binding))) {
                throw new \Magento\Framework\Exception\LocalizedException(__('CMS block access is required to change this link.'));
            }
            if ($binding !== null) {
                $post['visual_block'] = $binding;
            }
            $id = $this->studio->save($post, $this->actor(), $binding);
            $this->persistor->clear('kramkit_blog_post_' . $this->id());
            $saved = true;
            $this->messageManager->addSuccessMessage(__('The article was saved.'));
        } catch (\Exception $error) {
            if ($post) {
                $this->persistor->set('kramkit_blog_post_' . $id, $post);
            }
            $this->failure($error);
        }
        return $this->redirect('post/edit', ($id ? ['id' => $id] : []) + ($saved ? ['saved' => '1'] : []));
    }
}
