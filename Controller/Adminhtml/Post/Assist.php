<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml\Post;

use KramKit\Blog\Controller\Adminhtml\StudioAction;
use KramKit\Blog\Model\Assistant;
use KramKit\Blog\Model\Studio;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\LocalizedException;

class Assist extends StudioAction implements HttpPostActionInterface
{
    public function __construct(
        Context $context,
        private readonly Studio $studio,
        private readonly Assistant $assistant,
        private readonly Validator $formKey,
        private readonly JsonFactory $json
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->json->create()->setHeader('Cache-Control', 'no-store', true);
        if (!$this->_authorization->isAllowed('KramKit_Blog::assistant') || !$this->formKey->validate($this->getRequest())) {
            return $result->setHttpResponseCode(403)->setData(['message' => __('Your session or role does not allow this request.')]);
        }
        $id = $this->id();
        if ($id) {
            $post = $this->studio->post($id);
            if (!$post) {
                return $result->setHttpResponseCode(404)->setData(['message' => __('The article no longer exists.')]);
            }
            if ($post['status'] === 'published' && !$this->_authorization->isAllowed('KramKit_Blog::publish')) {
                return $result->setHttpResponseCode(403)->setData(['message' => __('Publishing permission is required for this article.')]);
            }
        }
        try {
            $action = $this->getRequest()->getPostValue('task', '');
            $text = $this->getRequest()->getPostValue('text', '');
            $host = $this->getRequest()->getPostValue('provider', '');
            if (!is_string($action) || !is_string($text) || !is_string($host)) {
                throw new LocalizedException(__('Choose a writing task and supply plain text.'));
            }
            if ($action === 'cover') {
                return $result->setData(['cover' => $this->assistant->suggestCover($text, $host)]);
            }
            return $result->setData(['suggestion' => $this->assistant->suggest($action, $text, $host)]);
        } catch (LocalizedException $error) {
            return $result->setHttpResponseCode(400)->setData(['message' => $error->getMessage()]);
        } catch (\Throwable) {
            return $result->setHttpResponseCode(502)->setData(['message' => __('The writing assistant is unavailable. Try again later.')]);
        }
    }
}
