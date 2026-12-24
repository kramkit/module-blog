<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Index;

use KramKit\Blog\Model\{Discovery, Engagement, Links, Publication, Reader, Settings};
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Url;
use Magento\Framework\View\Result\Page;

class Index implements HttpGetActionInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly ResultFactory $results,
        private readonly Reader $reader,
        private readonly Settings $settings,
        private readonly Links $links,
        private readonly Publication $publication,
        private readonly Discovery $discovery,
        private readonly Engagement $engagement
    ) {
    }

    public function execute(): ResultInterface
    {
        $alias = (string)$this->request->getAlias(Url::REWRITE_REQUEST_PATH_ALIAS);
        $root = $this->settings->root();
        if (!$this->settings->enabled() || ($alias !== $root && !str_starts_with($alias, $root . '/'))) {
            return $this->missing();
        }
        $path = ltrim(substr($alias, strlen($root)), '/');
        if (in_array($path, ['feed', 'feed.json'], true) || preg_match(Publication::SITEMAP_PATH, $path)) {
            $result = $this->publication->publish($path, $this->reader->store());
            return $result ? $this->results->create(ResultFactory::TYPE_RAW)
                ->setHeader('Content-Type', $result[0] . '; charset=UTF-8', true)
                ->setHeader('X-Content-Type-Options', 'nosniff', true)->setContents($result[1]) : $this->missing();
        }
        $data = $this->reader->resolve($path, $this->param('q'), $this->param('sort'),
            max(1, min(1000000, (int)$this->param('p'))));
        if (!$data) {
            return $this->missing();
        }
        if (isset($data['redirect'])) {
            return $this->results->create(ResultFactory::TYPE_REDIRECT)->setUrl($data['redirect'])->setHttpResponseCode(301);
        }
        if ($data['post'] && $data['engagement'] && $this->request->isGet()) {
            $this->engagement->count($data['post']['id'], false);
        }
        /** @var Page $page */
        $page = $this->results->create(ResultFactory::TYPE_PAGE);
        $page->setHeader('Cache-Control', 'private, no-store, max-age=0', true);
        $this->metadata($page, $data);
        $layout = $page->getLayout();
        foreach (['kramkit.blog.view','kramkit.blog.schema'] as $name) {
            if ($block = $layout->getBlock($name)) {
                $block->setData('blog_data', $data);
            }
        }
        if ($crumbs = $layout->getBlock('breadcrumbs')) {
            $crumbs->addCrumb('home', ['label' => __('Home'), 'title' => __('Home'), 'link' => $this->links->pathToStore()]);
            $crumbs->addCrumb('blog', ['label' => $data['home'], 'title' => $data['home'],
                'link' => $path !== '' ? $this->links->home() : '']);
            if ($path !== '') {
                $crumbs->addCrumb('reading', ['label' => $data['title'], 'title' => $data['title']]);
            }
        }
        return $page;
    }

    private function metadata(Page $page, array $data): void
    {
        $config = $page->getConfig();
        $meta = $this->discovery->metadata($data);
        $title = $meta['title'];
        $description = $meta['description'];
        foreach ($meta['alternates'] as $language => $url) {
            $config->addRemotePageAsset($url, 'link', [
                'attributes' => ['rel' => 'alternate', 'hreflang' => $language]
            ], 'kkblog-language-' . $language);
        }
        if (!$data['post'] && !$meta['noindex']) {
            foreach (['prev' => $data['page'] - 1, 'next' => $data['page'] + 1] as $rel => $number) {
                if ($number > 0 && $number <= $data['pages']) {
                    $url = $data['current'] . ($number > 1 ? '?p=' . $number : '');
                    $config->addRemotePageAsset($url, 'link', ['attributes' => ['rel' => $rel]], 'kkblog-' . $rel);
                }
            }
        }
        $config->getTitle()->set($title);
        $config->setDescription($description);
        $config->addRemotePageAsset($data['canonical'], 'canonical', ['attributes' => ['rel' => 'canonical']]);
        if ($data['feed']) {
            $config->addRemotePageAsset($this->links->path('feed'), 'link', [
                'attributes' => ['rel' => 'alternate', 'type' => 'application/rss+xml']
            ]);
        }
        if ($meta['noindex']) {
            $config->setRobots('NOINDEX,FOLLOW');
        }
        $config->setMetadata('og:title', $title);
        $config->setMetadata('og:description', $description);
        $config->setMetadata('og:type', $data['post'] ? 'article' : 'website');
        $config->setMetadata('og:url', $data['canonical']);
        $config->setMetadata('og:site_name', $data['home']);
        $config->setMetadata('twitter:title', $title);
        $config->setMetadata('twitter:description', $description);
        $config->setMetadata('twitter:card', $meta['image'] ? 'summary_large_image' : 'summary');
        if ($meta['image']) {
            $config->setMetadata('og:image', $meta['image']);
            $config->setMetadata('twitter:image', $meta['image']);
        }
    }

    private function missing(): ResultInterface
    {
        return $this->results->create(ResultFactory::TYPE_FORWARD)->setModule('cms')->setController('noroute')->forward('index');
    }

    private function param(string $key): string
    {
        $value = $this->request->getParam($key, '');
        return is_scalar($value) ? (string)$value : '';
    }
}
