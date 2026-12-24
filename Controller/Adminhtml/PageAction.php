<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml;

use KramKit\Blog\Model\Studio;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Phrase;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;

abstract class PageAction extends StudioAction implements HttpGetActionInterface
{
    public function __construct(
        Context $context,
        protected readonly Studio $studio,
        private readonly PageFactory $pageFactory
    ) {
        parent::__construct($context);
    }

    protected function page(Phrase $title): Page
    {
        $page = $this->pageFactory->create();
        $page->setActiveMenu('KramKit_Blog::studio');
        $page->getConfig()->getTitle()->prepend($title);
        $page->setHeader('Cache-Control', 'private, no-store', true);
        return $page;
    }
}
