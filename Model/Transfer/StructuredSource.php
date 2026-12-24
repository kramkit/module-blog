<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Transfer;

class StructuredSource
{
    private const TEXT_FIELDS = [
        'title', 'slug', 'body', 'excerpt', 'image', 'image_alt', 'canonical', 'publish_at',
        'meta_title', 'meta_description', 'translation_key'
    ];
    private const LIST_FIELDS = ['categories', 'tags', 'authors', 'series', 'skus'];

    public function lines(string $contents): array
    {
        $records = preg_split('/\r?\n/', $contents);
        if (end($records) === '') {
            array_pop($records);
        }
        if (!$records) {
            throw new \InvalidArgumentException('JSON Lines requires at least one article object.');
        }
        $items = [];
        foreach ($records as $index => $line) {
            try {
                $item = json_decode($line, true, 64, JSON_THROW_ON_ERROR);
                $this->object($item, 'JSON Lines article');
                foreach (self::TEXT_FIELDS as $field) {
                    $this->text($item, $field);
                }
                foreach (self::LIST_FIELDS as $field) {
                    $list = $item[$field] ?? [];
                    if (!is_string($list) && (!is_array($list) || !array_is_list($list) || array_filter($list, 'is_string') !== $list)) {
                        throw new \InvalidArgumentException(sprintf('Use a pipe-separated string or list of strings for "%s".', $field));
                    }
                }
                $part = $item['part'] ?? 0;
                if ((!is_int($part) && !is_string($part)) || !ctype_digit((string)$part) || (int)$part > 4294967295) {
                    throw new \InvalidArgumentException('Use a non-negative integer series position.');
                }
                $items[] = array_intersect_key($item, array_flip([...self::TEXT_FIELDS, ...self::LIST_FIELDS, 'part']));
            } catch (\InvalidArgumentException|\JsonException $error) {
                throw new \InvalidArgumentException(sprintf('JSON Lines record %d: %s', $index + 1, $error->getMessage()), 0, $error);
            }
        }
        return $items;
    }

    public function json(array $data): array
    {
        if (array_key_exists('db', $data) || isset($data['meta'], $data['data'])) {
            return $this->ghostExport($data);
        }
        if (isset($data['posts'])) {
            return $this->ghostContent($this->objects($data['posts'], 'Ghost posts'));
        }
        if (array_is_list($data) || is_array($data['title'] ?? null)) {
            return $this->wordpress(array_is_list($data) ? $this->objects($data, 'WordPress posts') : [$data]);
        }
        if (!empty($data['errors'])) {
            throw new \InvalidArgumentException('Save a complete Shopify article response without GraphQL errors.');
        }
        $result = $data['data'] ?? $data;
        $result = $this->object($result, 'article response');
        if (isset($result['blog'])) {
            $result = $this->object($result['blog'], 'Shopify blog');
        }
        if (isset($result['article'])) {
            return $this->shopify([$this->object($result['article'], 'Shopify article')]);
        }
        if (isset($result['articles'])) {
            $articles = $result['articles'];
            if (is_array($articles) && isset($articles['nodes'])) {
                $articles = $articles['nodes'];
            } elseif (is_array($articles) && isset($articles['edges'])) {
                $articles = array_map(fn(array $edge): array => $this->object($edge['node'] ?? null, 'Shopify article node'),
                    $this->objects($articles['edges'], 'Shopify article edges'));
            }
            return $this->shopify($this->objects($articles, 'Shopify articles'));
        }
        throw new \InvalidArgumentException('Use native blog JSON, JSON Feed, Ghost, WordPress REST posts or Shopify article JSON.');
    }

    private function ghostExport(array $source): array
    {
        $documents = isset($source['db']) ? $this->objects($source['db'], 'Ghost backup documents') : [$source];
        $items = [];
        foreach ($documents as $document) {
            if (!is_array($document['meta'] ?? null) || !is_string($document['meta']['version'] ?? null)) {
                throw new \InvalidArgumentException('The Ghost export is missing its version metadata.');
            }
            $data = $this->object($document['data'] ?? null, 'Ghost export data');
            $posts = $this->index($data['posts'] ?? null, 'Ghost posts');
            $tags = $this->index($data['tags'] ?? [], 'Ghost tags');
            $users = $this->index($data['users'] ?? [], 'Ghost authors');
            $meta = $this->index($data['posts_meta'] ?? [], 'Ghost post metadata', 'post_id');
            $tagLinks = $this->links($data['posts_tags'] ?? [], $posts, $tags, 'tag_id');
            $authorLinks = $this->links($data['posts_authors'] ?? [], $posts, $users, 'author_id');
            foreach ($posts as $id => $post) {
                if (($post['type'] ?? 'post') !== 'post' || in_array($post['page'] ?? false, [true, 1, '1'], true)) {
                    continue;
                }
                $post['tags'] = $tagLinks[$id] ?? [];
                $post['authors'] = $authorLinks[$id] ?? [];
                $post['feature_image_alt'] = $meta[$id]['feature_image_alt'] ?? $post['feature_image_alt'] ?? '';
                $items[] = $this->ghostArticle($post);
            }
        }
        return $items;
    }

    private function ghostContent(array $posts): array
    {
        return array_map($this->ghostArticle(...), $posts);
    }

    private function ghostArticle(array $post): array
    {
        $body = $this->text($post, 'html');
        if ($body === '') {
            if (!empty($post['lexical']) || !empty($post['mobiledoc']) || !array_key_exists('html', $post)) {
                throw new \InvalidArgumentException('Ghost posts require rendered HTML. Use a rendered Content API posts response when the backup contains editor data only.');
            }
        }
        $tags = $this->objects($post['tags'] ?? [], 'Ghost tags');
        $tags = array_filter($tags, fn(array $tag): bool => $this->text($tag, 'visibility') !== 'internal'
            && !str_starts_with($this->text($tag, 'name'), '#'));
        $authors = $this->objects($post['authors'] ?? [], 'Ghost authors');
        return [
            'title' => $this->text($post, 'title'), 'slug' => $this->text($post, 'slug'), 'body' => $body,
            'excerpt' => $this->text($post, 'custom_excerpt') ?: $this->text($post, 'excerpt'),
            'canonical' => SourceAddress::absolute($this->text($post, 'canonical_url') ?: $this->text($post, 'url')),
            'image' => SourceAddress::absolute($this->text($post, 'feature_image'), true),
            'image_alt' => $this->text($post, 'feature_image_alt'),
            'meta_title' => $this->text($post, 'meta_title'), 'meta_description' => $this->text($post, 'meta_description'),
            'publish_at' => $this->text($post, 'published_at'), 'tags' => array_map($this->named(...), $tags),
            'authors' => array_map($this->named(...), $authors)
        ];
    }

    private function wordpress(array $posts): array
    {
        $items = [];
        foreach ($posts as $post) {
            if (($post['type'] ?? 'post') !== 'post' || !is_array($post['title'] ?? null) || !is_array($post['content'] ?? null)) {
                throw new \InvalidArgumentException('Use WordPress REST posts with title and content objects.');
            }
            $embedded = isset($post['_embedded']) ? $this->object($post['_embedded'], 'WordPress embedded data') : [];
            $body = $this->wordpressText($post, 'content');
            if ($body === '' && ($post['content']['protected'] ?? false)) {
                throw new \InvalidArgumentException('An exported WordPress post is missing its protected content.');
            }
            $groups = $embedded['wp:term'] ?? [];
            if (!is_array($groups) || !array_is_list($groups)) {
                throw new \InvalidArgumentException('Use WordPress embedded term lists.');
            }
            $terms = ['categories' => [], 'tags' => []];
            foreach ($groups as $group) {
                foreach ($this->objects($group, 'WordPress terms') as $term) {
                    $field = match ($term['taxonomy'] ?? '') {
                        'category' => 'categories', 'post_tag' => 'tags', default => null
                    };
                    if ($field !== null) {
                        $terms[$field][] = $this->named($term);
                    }
                }
            }
            $media = $this->objects($embedded['wp:featuredmedia'] ?? [], 'WordPress featured media')[0] ?? [];
            $published = $this->text($post, 'date_gmt');
            $items[] = [
                'title' => $this->plain($this->wordpressText($post, 'title')),
                'slug' => rawurldecode($this->text($post, 'slug')), 'body' => $body,
                'excerpt' => $this->plain($this->wordpressText($post, 'excerpt')),
                'canonical' => SourceAddress::absolute($this->text($post, 'link')),
                'image' => SourceAddress::absolute($this->text($media, 'source_url'), true),
                'image_alt' => $this->text($media, 'alt_text'),
                'publish_at' => str_starts_with($published, '0000-00-00') ? '' : $published,
                'authors' => array_map($this->named(...), $this->objects($embedded['author'] ?? [], 'WordPress authors'))
            ] + $terms;
        }
        return $items;
    }

    private function wordpressText(array $post, string $key): string
    {
        if (!isset($post[$key])) {
            return '';
        }
        $field = $this->object($post[$key], 'WordPress ' . $key);
        return $this->text($field, isset($field['raw']) ? 'raw' : 'rendered');
    }

    private function shopify(array $posts): array
    {
        $items = [];
        foreach ($posts as $post) {
            if (!array_key_exists('body_html', $post) && !array_key_exists('body', $post)) {
                throw new \InvalidArgumentException('A Shopify article must include its HTML body.');
            }
            $image = isset($post['image']) ? $this->object($post['image'], 'Shopify article image') : [];
            $author = $post['author'] ?? '';
            $tagValues = $post['tags'] ?? [];
            if (is_string($tagValues)) {
                $tagValues = explode(',', $tagValues);
            } elseif (!is_array($tagValues) || !array_is_list($tagValues) || array_filter($tagValues, 'is_string') !== $tagValues) {
                throw new \InvalidArgumentException('Use a Shopify article tag string or a list of strings.');
            }
            $items[] = [
                'title' => $this->text($post, 'title'), 'slug' => $this->text($post, 'handle'),
                'body' => $this->text($post, array_key_exists('body_html', $post) ? 'body_html' : 'body'),
                'excerpt' => $this->plain($this->text($post, 'summary_html') ?: $this->text($post, 'summary')),
                'canonical' => SourceAddress::absolute($this->text($post, 'onlineStoreUrl') ?: $this->text($post, 'url')),
                'image' => SourceAddress::absolute($this->text($image, 'src') ?: $this->text($image, 'url'), true),
                'image_alt' => $this->text($image, 'alt') ?: $this->text($image, 'altText'),
                'publish_at' => $this->text($post, 'published_at') ?: $this->text($post, 'publishedAt'),
                'meta_title' => $this->text($post, 'meta_title'), 'meta_description' => $this->text($post, 'meta_description'),
                'tags' => $tagValues,
                'authors' => [is_string($author) ? $author : $this->text($this->object($author, 'Shopify author'), 'name')]
            ];
        }
        return $items;
    }

    private function links(mixed $links, array $posts, array $targets, string $target): array
    {
        $grouped = [];
        foreach ($this->objects($links, 'Ghost relationships') as $link) {
            $postId = $this->identity($link, 'post_id');
            $targetId = $this->identity($link, $target);
            if (!isset($posts[$postId], $targets[$targetId])) {
                throw new \InvalidArgumentException('A Ghost relationship references a post or term missing from the export.');
            }
            $position = $link['sort_order'] ?? PHP_INT_MAX;
            if ((!is_int($position) && !is_string($position)) || !ctype_digit((string)$position)) {
                throw new \InvalidArgumentException('Use a non-negative Ghost relationship position.');
            }
            $grouped[$postId][] = ['position' => (int)$position, 'target' => $targets[$targetId]];
        }
        foreach ($grouped as &$links) {
            usort($links, static fn(array $first, array $second): int => $first['position'] <=> $second['position']);
            $links = array_column($links, 'target');
        }
        unset($links);
        return $grouped;
    }

    private function index(mixed $records, string $label, string $field = 'id'): array
    {
        $index = [];
        foreach ($this->objects($records, $label) as $record) {
            $id = $this->identity($record, $field);
            if (isset($index[$id])) {
                throw new \InvalidArgumentException(sprintf('Duplicate identifier in %s.', $label));
            }
            $index[$id] = $record;
        }
        return $index;
    }

    private function identity(array $record, string $key): string
    {
        $value = $record[$key] ?? null;
        if ((!is_int($value) && !is_string($value)) || trim((string)$value) === '') {
            throw new \InvalidArgumentException('Use a nonempty Ghost reference identifier.');
        }
        return (string)$value;
    }

    private function named(array $record): array
    {
        return ['name' => $this->text($record, 'name'), 'slug' => $this->text($record, 'slug')];
    }

    private function objects(mixed $value, string $label): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new \InvalidArgumentException(sprintf('Use an array of objects for %s.', $label));
        }
        return array_map(fn($item): array => $this->object($item, $label), $value);
    }

    private function object(mixed $value, string $label): array
    {
        if (!is_array($value) || array_is_list($value)) {
            throw new \InvalidArgumentException(sprintf('Use an object for %s.', $label));
        }
        return $value;
    }

    private function text(array $record, string $field): string
    {
        $value = $record[$field] ?? '';
        if (!is_string($value)) {
            throw new \InvalidArgumentException(sprintf('Use a string for field "%s".', $field));
        }
        return $value;
    }

    private function plain(string $html): string
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
