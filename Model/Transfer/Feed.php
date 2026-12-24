<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Transfer;

class Feed
{
    private const ATOM = 'http://www.w3.org/2005/Atom';
    private const CONTENT = 'http://purl.org/rss/1.0/modules/content/';
    private const CREATOR = 'http://purl.org/dc/elements/1.1/';
    private const MEDIA = 'http://search.yahoo.com/mrss/';

    public function xml(string $xml): array
    {
        if (str_contains($xml, "\0") || preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i', $xml)) {
            throw new \InvalidArgumentException('XML entity and doctype declarations are unsupported.');
        }
        if (preg_match('/^\s*<\?xml[^?]*encoding\s*=\s*["\']([^"\']+)["\']/i', $xml, $encoding)
            && !in_array(strtolower($encoding[1]), ['utf-8', 'us-ascii'], true)
        ) {
            throw new \InvalidArgumentException('Use UTF-8 XML.');
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $root = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
            if ($root === false) {
                throw new \InvalidArgumentException('Invalid XML source.');
            }
            if ($root->getName() === 'feed' && in_array(self::ATOM, $root->getDocNamespaces(), true)) {
                return $this->atom($root->children(self::ATOM));
            }
            if ($root->getName() !== 'rss' || !isset($root->channel)) {
                throw new \InvalidArgumentException('Use RSS 2.0, WXR or Atom XML.');
            }
            foreach ($root->getDocNamespaces(true) as $uri) {
                if (preg_match('~^http://wordpress\.org/export/[0-9.]+/$~D', $uri)) {
                    return $this->wxr($root->channel, $uri);
                }
            }
            return $this->rss($root->channel);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    public function json(array $data): array
    {
        if (!in_array($data['version'] ?? '', ['https://jsonfeed.org/version/1', 'https://jsonfeed.org/version/1.1'], true)
            || !isset($data['items']) || !is_array($data['items']) || !array_is_list($data['items'])
        ) {
            throw new \InvalidArgumentException('Use a KramKit archive or JSON Feed version 1 or 1.1.');
        }
        $posts = [];
        foreach ($data['items'] as $item) {
            if (!is_array($item) || !is_string($item['id'] ?? null)) {
                throw new \InvalidArgumentException('Every JSON Feed item requires a string ID.');
            }
            $url = $this->itemText($item, 'url');
            $authors = $item['authors'] ?? (isset($item['author']) ? [$item['author']] : []);
            $tags = $item['tags'] ?? [];
            if (!is_array($authors) || !is_array($tags) || array_filter($tags, 'is_string') !== $tags) {
                throw new \InvalidArgumentException('Use valid JSON Feed author and tag lists.');
            }
            $title = $this->itemText($item, 'title') ?: $this->itemText($item, 'summary');
            $body = $this->itemText($item, 'content_html') ?: $this->plain($this->itemText($item, 'content_text'));
            $posts[] = [
                'title' => $title ?: $this->itemText($item, 'id'),
                'slug' => SourceAddress::slug($url), 'body' => $body,
                'excerpt' => $this->itemText($item, 'summary'), 'canonical' => SourceAddress::absolute($url),
                'publish_at' => $this->itemText($item, 'date_published'),
                'image' => SourceAddress::absolute($this->itemText($item, 'image') ?: $this->itemText($item, 'banner_image'), true),
                'tags' => $tags, 'authors' => array_map(function ($author): string {
                    if (!is_array($author)) {
                        throw new \InvalidArgumentException('Use valid JSON Feed author objects.');
                    }
                    return $this->itemText($author, 'name');
                }, $authors)
            ];
        }
        return $posts;
    }

    private function atom(\SimpleXMLElement $feed): array
    {
        $posts = [];
        foreach ($feed->entry as $entry) {
            $url = '';
            $image = '';
            foreach ($entry->link as $link) {
                $attributes = $link->attributes();
                $rel = (string)$attributes['rel'];
                if ($url === '' && ($rel === '' || $rel === 'alternate')) {
                    $url = SourceAddress::absolute((string)$attributes['href']);
                }
                if ($rel === 'enclosure' && str_starts_with((string)$attributes['type'], 'image/')) {
                    $image = SourceAddress::absolute((string)$attributes['href'], true);
                }
            }
            $authors = [];
            foreach (count($entry->author) ? $entry->author : $feed->author as $author) {
                $authors[] = (string)$author->name;
            }
            $tags = [];
            foreach ($entry->category as $tag) {
                $attributes = $tag->attributes();
                $tags[] = (string)$attributes['label'] ?: (string)$attributes['term'];
            }
            $posts[] = [
                'title' => trim(strip_tags((string)$entry->title)),
                'slug' => SourceAddress::slug($url), 'canonical' => $url, 'image' => $image,
                'body' => $this->atomContent($entry->content ?? $entry->summary ?? null),
                'excerpt' => trim(strip_tags((string)$entry->summary)),
                'publish_at' => (string)$entry->published ?: (string)$entry->updated,
                'authors' => $authors, 'tags' => $tags
            ];
        }
        return $posts;
    }

    private function atomContent(?\SimpleXMLElement $content): string
    {
        if ($content === null) {
            return '';
        }
        return match ((string)$content->attributes()['type']) {
            'html' => (string)$content,
            'xhtml' => $content->children('http://www.w3.org/1999/xhtml')->div->asXML() ?: '',
            default => $this->plain((string)$content)
        };
    }

    private function rss(\SimpleXMLElement $channel): array
    {
        $posts = [];
        foreach ($channel->item as $item) {
            $description = (string)$item->description;
            $url = SourceAddress::absolute((string)$item->link);
            $tags = [];
            foreach ($item->category as $tag) {
                $tags[] = (string)$tag;
            }
            $image = '';
            foreach ($item->enclosure as $enclosure) {
                if (str_starts_with((string)$enclosure['type'], 'image/')) {
                    $image = SourceAddress::absolute((string)$enclosure['url'], true);
                    break;
                }
            }
            $media = $item->children(self::MEDIA);
            $creator = (string)$item->children(self::CREATOR)->creator;
            $posts[] = [
                'title' => (string)$item->title,
                'slug' => SourceAddress::slug($url), 'canonical' => $url,
                'body' => (string)$item->children(self::CONTENT)->encoded ?: $description,
                'excerpt' => trim(strip_tags(html_entity_decode($description, ENT_QUOTES | ENT_HTML5, 'UTF-8'))),
                'publish_at' => (string)$item->pubDate,
                'image' => $image ?: SourceAddress::absolute((string)($media->thumbnail->attributes()['url'] ?? ''), true),
                'tags' => $tags, 'authors' => [$creator]
            ];
        }
        return $posts;
    }

    private function wxr(\SimpleXMLElement $channel, string $namespace): array
    {
        $attachments = [];
        foreach ($channel->item as $item) {
            $meta = $item->children($namespace);
            if ((string)$meta->post_type === 'attachment') {
                $attachments[(string)$meta->post_id] = SourceAddress::absolute((string)$meta->attachment_url, true);
            }
        }
        $posts = [];
        foreach ($channel->item as $item) {
            $meta = $item->children($namespace);
            if ((string)$meta->post_type !== 'post') {
                continue;
            }
            $excerpt = $item->children($namespace . 'excerpt/');
            $post = [
                'title' => (string)$item->title, 'slug' => (string)$meta->post_name,
                'body' => (string)$item->children(self::CONTENT)->encoded,
                'excerpt' => (string)$excerpt->encoded, 'canonical' => SourceAddress::absolute((string)$item->link),
                'publish_at' => (string)$meta->post_date_gmt,
                'authors' => [(string)$item->children(self::CREATOR)->creator]
            ];
            if (($post['publish_at'] ?? '') === '0000-00-00 00:00:00') {
                $post['publish_at'] = '';
            }
            foreach ($item->category as $category) {
                $field = match ((string)$category['domain']) {
                    'category' => 'categories', 'post_tag' => 'tags', default => null
                };
                if ($field !== null) {
                    $post[$field][] = ['name' => (string)$category, 'slug' => (string)$category['nicename']];
                }
            }
            foreach ($meta->postmeta as $extra) {
                if ((string)$extra->meta_key === '_thumbnail_id') {
                    $post['image'] = $attachments[(string)$extra->meta_value] ?? '';
                }
            }
            $posts[] = $post;
        }
        return $posts;
    }

    private function itemText(array $item, string $key): string
    {
        $value = $item[$key] ?? '';
        if (!is_string($value)) {
            throw new \InvalidArgumentException(sprintf('Use a string for JSON Feed field "%s".', $key));
        }
        return $value;
    }

    private function plain(string $text): string
    {
        return $text === '' ? '' : '<p>' . nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false) . '</p>';
    }
}
