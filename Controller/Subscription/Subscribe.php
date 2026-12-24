<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Subscription;

use KramKit\Blog\Model\Links;
use KramKit\Blog\Model\Subscription\Consent;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Framework\Message\ManagerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class Subscribe implements HttpPostActionInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly Validator $formKey,
        private readonly StoreManagerInterface $stores,
        private readonly Consent $consent,
        private readonly Links $links,
        private readonly RedirectFactory $redirects,
        private readonly ManagerInterface $messages,
        private readonly RemoteAddress $remote,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): Redirect
    {
        $store = (int)$this->stores->getStore()->getId();
        $redirect = $this->redirects->create()->setUrl($this->links->home($store));
        if (!$this->formKey->validate($this->request) || !$this->consent->enabled($store)) {
            return $redirect;
        }
        $email = $this->request->getPostValue('email');
        if ($this->request->getPostValue('consent') !== '1' || !is_string($email)
            || strlen(trim($email)) > 254 || !filter_var(trim($email), FILTER_VALIDATE_EMAIL)
        ) {
            $this->messages->addErrorMessage(__('Enter a valid email address and agree to receive new article emails.'));
            return $redirect;
        }

        try {
            $this->consent->request($store, $email, (string)$this->remote->getRemoteAddress());
        } catch (\Exception) {
            $this->logger->warning('Blog subscription confirmation email could not be processed.', ['store_id' => $store]);
        }
        $this->messages->addSuccessMessage(__('If confirmation is needed, check your inbox for the confirmation link.'));
        return $redirect;
    }
}
