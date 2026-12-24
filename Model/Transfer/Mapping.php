<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Transfer;

class Mapping
{
    /** @param string[] $entries */
    public function pairs(array $entries): array
    {
        $pairs = [];
        foreach ($entries as $entry) {
            [$from, $to] = array_pad(explode('=', $entry, 2), 2, '');
            $from = trim($from);
            $to = trim($to);
            if ($from === '' || $to === '' || isset($pairs[$from])) {
                throw new \InvalidArgumentException('Use one destination for each mapping in SOURCE=DESTINATION form.');
            }
            $pairs[$from] = $to;
        }
        return $pairs;
    }

    public function rewrite(array $data, array $urls, array $media, ?int $store): array
    {
        $urls = $this->prefixes($urls);
        $media = $this->prefixes($media);
        foreach (['posts' => ['canonical'], 'terms' => ['link']] as $group => $fields) {
            if (!isset($data[$group]) || !is_array($data[$group])) {
                continue;
            }
            foreach ($data[$group] as &$record) {
                if (!is_array($record)) {
                    continue;
                }
                if ($store !== null) {
                    $record['store_ids'] = [$store];
                }
                foreach ($fields as $field) {
                    if (isset($record[$field]) && is_string($record[$field])) {
                        $record[$field] = $this->replace($record[$field], $urls);
                    }
                }
                if (isset($record['image']) && is_string($record['image'])) {
                    $record['image'] = $this->replace($record['image'], $media);
                }
                if (($urls || $media) && isset($record['body']) && is_string($record['body'])) {
                    $record['body'] = $this->body($record['body'], $urls, $media);
                }
            }
            unset($record);
        }
        return $data;
    }

    private function prefixes(array $pairs): array
    {
        foreach ($pairs as $from => $to) {
            foreach ([$from, $to] as $prefix) {
                if (!str_ends_with($prefix, '/') || !preg_match('~^https?://~i', $prefix)
                    || !filter_var($prefix, FILTER_VALIDATE_URL) || parse_url($prefix, PHP_URL_USER) !== null
                    || parse_url($prefix, PHP_URL_QUERY) !== null || parse_url($prefix, PHP_URL_FRAGMENT) !== null
                ) {
                    throw new \InvalidArgumentException('Use absolute HTTP or HTTPS directory prefixes ending in a slash.');
                }
            }
        }
        uksort($pairs, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
        return $pairs;
    }

    private function replace(string $value, array $pairs): string
    {
        foreach ($pairs as $from => $to) {
            if (str_starts_with($value, $from)) {
                return $to . substr($value, strlen($from));
            }
        }
        return $value;
    }

    private function body(string $html, array $urls, array $media): string
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $document->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        foreach (['a' => ['href', $urls], 'img' => ['src', $media]] as $tag => [$attribute, $pairs]) {
            foreach ($document->getElementsByTagName($tag) as $node) {
                if ($node->hasAttribute($attribute)) {
                    $value = $node->getAttribute($attribute);
                    $node->setAttribute($attribute, $this->replace($value, $pairs));
                }
            }
        }
        $output = '';
        foreach ($document->getElementsByTagName('body')->item(0)?->childNodes ?? [] as $node) {
            $output .= $document->saveHTML($node);
        }
        return $output;
    }
}
