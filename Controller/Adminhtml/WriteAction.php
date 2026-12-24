<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml;

use KramKit\Blog\Model\Adminhtml\Fields;
use KramKit\Blog\Model\Studio;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;

abstract class WriteAction extends StudioAction implements HttpPostActionInterface
{
    public function __construct(
        Context $context,
        protected readonly Studio $studio,
        protected readonly Fields $fields,
        protected readonly DataPersistorInterface $persistor,
        private readonly AuthSession $authSession,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    protected function redirect(string $route, array $params = []): Redirect
    {
        return $this->resultRedirectFactory->create()->setPath('kkblog/' . $route, $params);
    }

    protected function actor(): string
    {
        return (string) ($this->authSession->getUser()?->getUserName() ?: __('Administrator'));
    }

    protected function input(string $name): array
    {
        $data = $this->getRequest()->getPostValue($name, []);
        if (!is_array($data)) {
            throw new LocalizedException(__('Invalid form data. Refresh the form and try again.'));
        }
        return $data;
    }

    protected function requireResource(string $resource): void
    {
        if (!$this->_authorization->isAllowed('KramKit_Blog::' . $resource)) {
            throw new LocalizedException(__('Your role does not allow this action.'));
        }
    }

    protected function requirePost(int $id): array
    {
        $post = $id > 0 ? $this->studio->post($id) : null;
        if (!$post) {
            throw new LocalizedException(__('The article no longer exists.'));
        }
        return $post;
    }

    protected function requirePublishing(?array $current, array $next): void
    {
        if (($current['status'] ?? '') === 'published' || $next['status'] === 'published') {
            $this->requireResource('publish');
        }
    }

    protected function failure(\Exception $error): void
    {
        if ($error instanceof LocalizedException) {
            $this->messageManager->addErrorMessage($error->getMessage());
            return;
        }
        $this->logger->error('Blog Studio write failed.', ['exception' => $error]);
        $this->messageManager->addErrorMessage(__('The change could not be saved. Try again.'));
    }
}
