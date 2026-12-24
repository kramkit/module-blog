<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Transfer;

use KramKit\Blog\Model\Content;

class Source
{
    public const LIMIT = 10485760;
    public const FIELDS = [
        'title', 'slug', 'body', 'excerpt', 'image', 'image_alt', 'canonical', 'publish_at',
        'meta_title', 'meta_description', 'translation_key', 'categories', 'tags', 'authors', 'series',
        'skus', 'part'
    ];
    private const ALIASES = [
        'post_title' => 'title', 'name' => 'title', 'url_key' => 'slug', 'post_name' => 'slug',
        'content' => 'body', 'post_content' => 'body', 'description' => 'excerpt', 'post_excerpt' => 'excerpt',
        'featured_image' => 'image', 'date' => 'publish_at', 'published_at' => 'publish_at',
        'author' => 'authors', 'category' => 'categories', 'product_skus' => 'skus'
    ];

    public function __construct(private readonly Content $content)
    {
    }

    /** Parse local migration sources without fetching remote resources. */
    public function read(string $path, array $columns = [], string $delimiter = ','): array
    {
        if (str_contains($path, '://') || !is_file($path) || !is_readable($path) || filesize($path) > self::LIMIT) {
            throw new \InvalidArgumentException('Use a readable local file of at most 10 MiB.');
        }
        $contents = file_get_contents($path, false, null, 0, self::LIMIT + 1);
        if ($contents === false || strlen($contents) > self::LIMIT || !mb_check_encoding($contents, 'UTF-8')) {
            throw new \InvalidArgumentException('Use a readable UTF-8 file of at most 10 MiB.');
        }
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents);
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($extension !== 'csv' && ($columns || $delimiter !== ',')) {
            throw new \InvalidArgumentException('Column mappings and delimiters apply to CSV sources.');
        }
        if ($extension === 'json' || $extension === 'jsonfeed') {
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($data)) {
                throw new \InvalidArgumentException('Invalid JSON source.');
            }
            if (($data['format'] ?? '') === 'kramkit-blog') {
                return $data;
            }
            if ($extension === 'jsonfeed' || (is_string($data['version'] ?? null)
                && str_starts_with($data['version'], 'https://jsonfeed.org/'))
            ) {
                return $this->drafts((new Feed())->json($data));
            }
            return $this->drafts((new StructuredSource())->json($data));
        }
        $items = match ($extension) {
            'csv' => $this->csv($contents, $columns, $delimiter),
            'xml', 'rss', 'atom', 'wxr' => (new Feed())->xml($contents),
            'md', 'markdown' => [(new Markdown())->read($contents)],
            'html', 'htm' => [(new HtmlSource())->read($contents)],
            'jsonl', 'ndjson' => (new StructuredSource())->lines($contents),
            default => throw new \InvalidArgumentException('Use a supported JSON, JSON Lines, CSV, XML, HTML or Markdown source.')
        };
        return $this->drafts($items);
    }

    /** Convert a local staging batch with the same editorial rules as external files. */
    public function staged(array $rows): array
    {
        if (!$rows || !mb_check_encoding($rows, 'UTF-8')) {
            throw new \InvalidArgumentException('Use a nonempty UTF-8 staging batch.');
        }
        foreach ($rows as $index => $row) {
            $rows[$index] = array_map(static fn($value): string => trim((string)$value), $row);
        }
        return $this->drafts($rows);
    }

    private function csv(string $contents, array $columns, string $delimiter): array
    {
        if (!in_array($delimiter, [',', ';', "\t"], true) || array_diff($columns, self::FIELDS)) {
            throw new \InvalidArgumentException('Select a supported CSV delimiter and valid destination fields.');
        }
        $file = fopen('php://temp', 'w+b');
        try {
            fwrite($file, $contents);
            rewind($file);
            $header = fgetcsv($file, 0, $delimiter, '"', '');
            if (!$header) {
                throw new \InvalidArgumentException('CSV requires a header row.');
            }
            $header = array_map(static fn(?string $field): string => trim($field ?? ''), $header);
            if (in_array('', $header, true) || count($header) !== count(array_unique($header)) || array_diff_key($columns, array_flip($header))) {
                throw new \InvalidArgumentException('Use unique CSV headers and map columns that exist in the file.');
            }
            $mapped = [];
            foreach ($header as $index => $field) {
                $destination = $columns[$field] ?? self::ALIASES[strtolower($field)] ?? strtolower($field);
                if (!in_array($destination, self::FIELDS, true)) {
                    continue;
                }
                if (isset($mapped[$destination])) {
                    throw new \InvalidArgumentException(sprintf('More than one CSV column maps to "%s".', $destination));
                }
                $mapped[$destination] = $index;
            }
            if (!isset($mapped['title'])) {
                throw new \InvalidArgumentException('Map a CSV column to title.');
            }
            $posts = [];
            $record = 1;
            while (($row = fgetcsv($file, 0, $delimiter, '"', '')) !== false) {
                ++$record;
                if ($row === [null]) {
                    continue;
                }
                if (count($row) !== count($header)) {
                    throw new \InvalidArgumentException(sprintf('CSV record %d has a different number of columns than the header.', $record));
                }
                $posts[] = array_map(static fn(int $index): string => trim($row[$index]), $mapped);
            }
            return $posts;
        } finally {
            fclose($file);
        }
    }

    private function drafts(array $items): array
    {
        $posts = [];
        $terms = [];
        foreach ($items as $item) {
            $post = array_intersect_key($item, array_flip(self::FIELDS));
            $title = trim($post['title'] ?? '');
            if ($title === '') {
                throw new \InvalidArgumentException(sprintf('Source record %d has no title.', count($posts) + 1));
            }
            $slug = $this->content->slug(($post['slug'] ?? '') ?: $title);
            if ($slug === '') {
                throw new \InvalidArgumentException(sprintf('Source record %d has no usable URL key.', count($posts) + 1));
            }
            $post['title'] = $title;
            $post['slug'] = $slug;
            $post['id'] = count($posts) + 1;
            $post['status'] = 'draft';
            foreach (['category' => 'categories', 'tag' => 'tags', 'author' => 'authors', 'series' => 'series'] as $kind => $field) {
                $values = $post[$field] ?? [];
                $post[$field] = [];
                foreach (is_array($values) ? $values : explode('|', $values) as $value) {
                    $name = trim(is_array($value) ? $value['name'] : $value);
                    $key = $this->content->slug(is_array($value) ? $value['slug'] ?: $name : $name);
                    if ($name === '' || $key === '') {
                        continue;
                    }
                    $index = $kind . ':' . $key;
                    $terms[$index] ??= ['id' => count($terms) + 1, 'kind' => $kind, 'name' => $name, 'slug' => $key];
                    $post[$field][] = $terms[$index]['id'];
                }
                $post[$field] = array_values(array_unique($post[$field]));
            }
            if (!empty($post['publish_at'])) {
                $post['publish_at'] = $this->date($post['publish_at']);
            }
            if (isset($post['skus']) && is_string($post['skus'])) {
                $post['skus'] = explode('|', $post['skus']);
            }
            $posts[] = $post;
        }
        return $this->wrap($posts, array_values($terms));
    }

    private function date(string $value): string
    {
        $parts = date_parse($value);
        $relative = array_diff_key($parts['relative'] ?? [], ['weekday' => true]);
        if (!$parts['year'] || !$parts['month'] || !$parts['day'] || $parts['error_count'] || $parts['warning_count']
            || array_filter($relative)
        ) {
            throw new \InvalidArgumentException('Use an absolute date and time in source records.');
        }
        $utc = new \DateTimeZone('UTC');
        return (new \DateTimeImmutable($value, $utc))->setTimezone($utc)->format('Y-m-d H:i:s');
    }

    private function wrap(array $posts, array $terms): array
    {
        return ['format' => 'kramkit-blog', 'version' => 1, 'terms' => $terms, 'posts' => $posts];
    }
}
