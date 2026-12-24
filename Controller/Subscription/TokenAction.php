<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Subscription;

use KramKit\Blog\Model\Links;
use KramKit\Blog\Model\Subscription\{Consent, Mailer};
use Magento\Framework\App\Action\{HttpGetActionInterface, HttpPostActionInterface};
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\{Raw, RawFactory};
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Escaper;
use Magento\Store\Model\StoreManagerInterface;

abstract class TokenAction implements HttpGetActionInterface, HttpPostActionInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly FormKey $formKey,
        private readonly Validator $validator,
        private readonly StoreManagerInterface $stores,
        private readonly Links $links,
        private readonly Mailer $mailer,
        private readonly Escaper $escaper,
        private readonly RawFactory $results,
        protected readonly Consent $consent
    ) {
    }

    abstract protected function path(): string;

    abstract protected function label(): string;

    abstract protected function apply(int $store, string $token): string;

    public function execute(): Raw
    {
        $store = (int)$this->stores->getStore()->getId();
        $title = $this->escaper->escapeHtml($this->label());
        $returnUrl = $this->escaper->escapeUrl($this->links->home($store));
        $returnText = $this->escaper->escapeHtml((string)__('Return to the blog'));
        $token = $this->request->isPost() ? $this->request->getPostValue('token') : $this->request->getQueryValue('token');
        $valid = is_string($token) && $this->consent->validToken($token);
        if ($this->request->isPost() && $valid && $this->validator->validate($this->request)) {
            $text = '<p>' . $this->escaper->escapeHtml($this->apply($store, $token)) . '</p>';
        } elseif ($this->request->isGet() && $valid) {
            $action = $this->escaper->escapeUrl($this->mailer->action($this->path(), $store));
            $key = $this->escaper->escapeHtmlAttr($this->formKey->getFormKey());
            $safeToken = $this->escaper->escapeHtmlAttr($token);
            $text = '<form method="post" action="' . $action . '">'
                . '<input type="hidden" name="form_key" value="' . $key . '">'
                . '<input type="hidden" name="token" value="' . $safeToken . '">'
                . '<button type="submit">' . $title . '</button></form>';
        } else {
            $text = '<p>' . $this->escaper->escapeHtml((string)__('This link is unavailable.')) . '</p>';
        }
        return $this->results->create()
            ->setHeader('Content-Type', 'text/html; charset=UTF-8', true)
            ->setHeader('Cache-Control', 'no-store, private', true)
            ->setHeader('Referrer-Policy', 'no-referrer', true)
            ->setHeader('X-Robots-Tag', 'noindex, nofollow', true)
            ->setContents('<!doctype html><html lang="en"><head><meta charset="utf-8">'
                . '<meta name="viewport" content="width=device-width, initial-scale=1">'
                . '<title>' . $title . '</title></head><body><main><h1>' . $title . '</h1>'
                . $text . '<p><a href="' . $returnUrl . '">' . $returnText . '</a></p></main></body></html>');
    }
}
