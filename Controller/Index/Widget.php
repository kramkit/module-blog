<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Index;

use KramKit\Blog\Block\View;
use KramKit\Blog\Block\Widget\Fragment;
use KramKit\Blog\Controller\Result\ArticleFragmentFactory;
use KramKit\Blog\Model\Settings;
use KramKit\Blog\Model\Widget\{Content, Options, Type};
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\View\LayoutInterface;

class Widget implements HttpGetActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly Settings $settings,
        private readonly Content $content,
        private readonly LayoutInterface $layout,
        private readonly ArticleFragmentFactory $fragments
    ) {
    }

    public function execute(): Raw
    {
        $result = $this->fragments->create()
            ->setHeader('Content-Type', 'text/html; charset=UTF-8', true)
            ->setHeader('X-Content-Type-Options', 'nosniff', true)
            ->setHeader('X-Robots-Tag', 'noindex', true)
            ->setHeader('X-KramKit-Content', 'articles', true)
            ->setContents('');
        $batch = $this->request->getParam('batch');
        if ($batch !== null) {
            return $result->setHeader('Content-Type', 'application/json; charset=UTF-8', true)
                ->setHeader('X-KramKit-Content', 'widgets', true)
                ->setContents(json_encode($this->batch($batch), JSON_THROW_ON_ERROR | JSON_HEX_TAG));
        }
        $input = ['widget' => $this->request->getParam('widget')];
        foreach (Options::FIELDS as $field) {
            $input[$field] = $this->request->getParam($field);
        }
        return $result->setContents($this->render($input));
    }

    /** Return one entry per placement, including an empty string for an unavailable widget. */
    private function batch(mixed $raw): array
    {
        if (!is_string($raw) || strlen($raw) > 4096 || !$this->settings->enabled()) {
            return [];
        }
        $items = json_decode($raw, true, 4);
        if (!is_array($items) || !array_is_list($items) || count($items) > 12) {
            return [];
        }
        $fragments = [];
        foreach ($items as $item) {
            $fragments[] = is_array($item) ? $this->render($item) : '';
        }
        // At most one extra path. Older clients receive exactly the original list of widgets.
        $ids = $this->request->getParam('path_ids');
        if ($items && $ids !== null) {
            $title = $this->request->getParam('path_title', '');
            $path = is_string($ids) && is_string($title) && mb_check_encoding($title, 'UTF-8')
                ? $this->content->path($ids, $title) : [];
            $fragments[] = $path ? $this->layout->createBlock(View::class)->setTemplate('KramKit_Blog::path.phtml')
                ->setData('blog_data', $path)->fragmentHtml() : '';
        }
        return $fragments;
    }

    private function render(array $input): string
    {
        $name = $input['widget'] ?? null;
        $type = is_string($name) ? Type::tryFrom($name) : null;
        if (!$type || !$this->settings->enabled() || (($flag = $type->flag()) && !$this->settings->flag($flag))) {
            return '';
        }
        $options = Options::from($type, $input);
        $data = $options ? $this->content->forWidget($options) : [];
        if (!$data) {
            return '';
        }
        $data['title'] = $options->title !== '' ? $options->title : (string)$type->title();
        $view = $this->layout->createBlock(Fragment::class)
            ->setTemplate('KramKit_Blog::widget/' . $type->value . '.phtml')->setData('blog_data', $data);

        return $view->fragmentHtml();
    }
}
