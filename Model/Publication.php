<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

use Magento\Framework\DB\Select;

class Publication
{
    public const SITEMAP_PATH = '~^sitemap(?:-([1-9][0-9]{0,4}))?\.xml$~D';
    protected const SITEMAP_SIZE = 10000;

    public function __construct(
        private readonly Library $library,
        private readonly Database $sql,
        private readonly Settings $settings,
        private readonly Links $links
    ) {
    }

    /** Public discovery excludes every group-specific article, including guest-only articles. */
    public function publish(string $path, int $store): ?array
    {
        $map = preg_match(self::SITEMAP_PATH, $path, $parts);
        if (!$map && !in_array($path, ['feed', 'feed.json'], true)) {
            return null;
        }
        if (!$this->settings->enabled($store) || !$this->settings->flag($map ? 'sitemap' : 'feed')) {
            return null;
        }
        $select = $this->library->visible($store, null)->where('post.noindex = 0')
            ->where("post.canonical = ''")->order(['post.publish_at DESC','post.id DESC']);
        if ($map) {
            $xml = $this->sitemap($select, $store, (int)($parts[1] ?? 0));
            return $xml === null ? null : ['application/xml', $xml];
        }
        $posts = $this->library->cards($select->limit(30));
        if ($path === 'feed.json') {
            $items = [];
            foreach ($posts as $post) {
                $items[] = [
                    'id' => $this->links->post($post), 'url' => $this->links->post($post), 'title' => $post['title'],
                    'content_text' => $post['excerpt'], 'date_published' => $this->iso($post['publish_at']),
                    'date_modified' => $this->iso($post['updated_at'])
                ];
            }
            return ['application/feed+json', json_encode([
                'version' => 'https://jsonfeed.org/version/1.1', 'title' => $this->settings->title(),
                'home_page_url' => $this->links->home(), 'feed_url' => $this->links->path('feed.json'), 'items' => $items
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)];
        }
        $xml = $this->writer();
        $xml->startElement('rss');
        $xml->writeAttribute('version', '2.0');
        $xml->startElement('channel');
        $xml->writeElement('title', $this->settings->title());
        $xml->writeElement('link', $this->links->home());
        $xml->writeElement('description', $this->settings->value('general/intro') ?: $this->settings->title());
        foreach ($posts as $post) {
            $xml->startElement('item');
            $xml->writeElement('title', $post['title']);
            $xml->writeElement('link', $this->links->post($post));
            $xml->writeElement('guid', $this->links->post($post));
            $xml->writeElement('pubDate', gmdate(DATE_RSS, strtotime($post['publish_at'] . ' UTC')));
            $xml->writeElement('description', $post['excerpt']);
            $xml->endElement();
        }
        $xml->endDocument();
        return ['application/rss+xml', $xml->outputMemory()];
    }

    private function sitemap(Select $select, int $store, int $page): ?string
    {
        $topics = $this->settings->value('seo/terms', $store)
            ? $this->library->terms(null, $store, null, true) : [];
        $beforePosts = 1 + count($topics);
        $pages = (int)ceil(($beforePosts + $this->library->count($select)) / static::SITEMAP_SIZE);
        if ($page > $pages || ($page && $pages === 1)) {
            return null;
        }

        $index = !$page && $pages > 1;
        $xml = $this->writer();
        $xml->startElement($index ? 'sitemapindex' : 'urlset');
        $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        if ($index) {
            for ($number = 1; $number <= $pages; ++$number) {
                $xml->startElement('sitemap');
                $xml->writeElement('loc', $this->links->path("sitemap-$number.xml", $store));
                $xml->endElement();
            }
            $xml->endDocument();
            return $xml->outputMemory();
        }

        // Treat the landing page, topics and articles as one sequence across file boundaries.
        $offset = max(0, $page - 1) * static::SITEMAP_SIZE;
        $remaining = static::SITEMAP_SIZE;
        if (!$offset) {
            $xml->startElement('url');
            $xml->writeElement('loc', $this->links->home($store));
            $xml->endElement();
            --$remaining;
        }
        foreach (array_slice($topics, max(0, $offset - 1), $remaining) as $term) {
            $xml->startElement('url');
            $xml->writeElement('loc', $this->links->path($term['kind'] . '/' . $term['slug'], $store));
            $xml->endElement();
            --$remaining;
        }
        if ($remaining) {
            $select->reset(Select::COLUMNS)->reset(Select::ORDER)->columns(['slug','updated_at'])
                ->order('post.id ASC')->limit($remaining, max(0, $offset - $beforePosts));
            foreach ($this->sql->db()->fetchAll($select) as $post) {
                $xml->startElement('url');
                $xml->writeElement('loc', $this->links->post($post, $store));
                $xml->writeElement('lastmod', $this->iso($post['updated_at']));
                $xml->endElement();
            }
        }
        $xml->endDocument();
        return $xml->outputMemory();
    }

    private function writer(): \XMLWriter
    {
        $xml = new \XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        return $xml;
    }

    private function iso(string $date): string
    {
        return str_replace(' ', 'T', $date) . 'Z';
    }
}
