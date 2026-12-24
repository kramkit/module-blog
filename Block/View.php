<?php
declare(strict_types=1);

namespace KramKit\Blog\Block;

use KramKit\Blog\Model\Links;
use Magento\Framework\View\Element\Template;
use Magento\Store\Model\ScopeInterface;

class View extends Template
{
    public function __construct(
        Template\Context $context,
        private readonly Links $links,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function links(): Links
    {
        return $this->links;
    }

    public function dataSet(): array
    {
        return (array)$this->getData('blog_data');
    }

    /** Standalone responses have no child blocks. Keep normal block events for theme overrides. */
    public function fragmentHtml(): string
    {
        $scope = ScopeInterface::SCOPE_STORE;
        if ($this->_scopeConfig->isSetFlag('advanced/modules_disable_output/KramKit_Blog', $scope)) {
            return '';
        }
        if (!$this->_scopeConfig->isSetFlag('kramkit_blog/reading/fast_fragments', $scope)) {
            return $this->toHtml();
        }
        $file = $this->getTemplateFile();
        if (!$file || !str_starts_with($file, dirname(__DIR__) . '/view/frontend/templates/')) {
            return $this->toHtml();
        }

        // fetchView validates the resolved file and uses the active Magento template engine.
        return $this->fetchView($file);
    }

    public function visualBody(array $article): string
    {
        $identifier = trim((string)($article['visual_block'] ?? ''));
        if ($identifier === '' || $identifier === '0') {
            return '';
        }
        return trim($this->getLayout()->createBlock(
            \Magento\Cms\Block\BlockByIdentifier::class,
            '',
            ['data' => ['identifier' => $identifier]]
        )->toHtml());
    }

    public function structuredData(): string
    {
        $data = $this->dataSet();
        $post = $data['post'] ?? null;
        if (!$post) {
            if (empty($data['items']) || $data['q'] !== '' || $data['sort'] !== 'latest') {
                return '';
            }
            $items = [];
            foreach ($data['items'] as $index => $item) {
                if (empty($item['noindex'])) {
                    $items[] = ['@type' => 'ListItem', 'position' => count($items) + 1,
                        'name' => $item['title'], 'url' => $this->links->post($item)];
                }
            }
            return $items ? json_encode([
                '@context' => 'https://schema.org', '@type' => 'CollectionPage', 'url' => $data['canonical'],
                'name' => $data['title'], 'mainEntity' => ['@type' => 'ItemList', 'itemListElement' => $items]
            ], JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_APOS) : '';
        }
        $graph = [
            '@context' => 'https://schema.org', '@type' => 'BlogPosting',
            'headline' => $post['title'], 'description' => $post['excerpt'],
            'mainEntityOfPage' => $data['canonical'], 'url' => $data['canonical'],
            'timeRequired' => 'PT' . $post['minutes'] . 'M',
            'isPartOf' => ['@type' => 'Blog', 'url' => $this->links->home(), 'name' => $data['home']],
            'datePublished' => str_replace(' ', 'T', $post['publish_at']) . 'Z',
            'dateModified' => str_replace(' ', 'T', $post['updated_at']) . 'Z'
        ];
        if ($post['image']) {
            $graph['image'] = $this->links->image($post['image']);
        }
        foreach ($data['terms'] as $term) {
            if (in_array($term['id'], $post['categories'], true)) {
                $graph['articleSection'][] = $term['name'];
            }
            if (in_array($term['id'], $post['tags'], true)) {
                $graph['keywords'][] = $term['name'];
            }
            if (in_array($term['id'], $post['authors'], true)) {
                $graph['author'][] = ['@type' => 'Person', 'name' => $term['name'], 'url' => $this->links->term($term)];
            }
        }
        return json_encode($graph, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_APOS);
    }
}
