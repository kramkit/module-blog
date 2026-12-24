<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Action;

use KramKit\Blog\Model\{Discussion, Engagement, Links, Reader, Settings};
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;

abstract class Respond implements HttpPostActionInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly Validator $validator,
        private readonly RedirectFactory $redirects,
        protected readonly Reader $reader,
        private readonly Links $links,
        protected readonly Settings $settings,
        protected readonly ManagerInterface $messages,
        protected readonly Discussion $discussion,
        protected readonly Engagement $engagement
    ) {
    }

    public function execute(): Redirect
    {
        $redirect = $this->redirects->create();
        if (!$this->validator->validate($this->request) || !$this->settings->enabled()) {
            return $redirect->setPath('');
        }
        $post = $this->reader->find((int)$this->field('post_id'));
        if (!$post) {
            return $redirect->setUrl($this->links->home());
        }
        try {
            $this->respond($post);
        } catch (LocalizedException $error) {
            $this->messages->addErrorMessage($error->getMessage());
        }
        return $redirect->setUrl($this->links->post($post));
    }

    protected function field(string $key): string
    {
        $value = $this->request->getPostValue($key);
        return is_string($value) ? trim($value) : '';
    }

    abstract protected function respond(array $post): void;
}
