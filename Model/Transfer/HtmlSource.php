<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Transfer;

class HtmlSource
{
    /** Extract one article from a local HTML document or article fragment. */
    public function read(string $html): array
    {
        if (!preg_match('/<(?:html|body|main|article)\b/i', $html)) {
            throw new \InvalidArgumentException('Use an HTML document or a single article or main element.');
        }
        $document = new \DOMDocument('1.0', 'UTF-8');
        $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $articles = $xpath->query('//body//article[not(ancestor::article)]');
        if ($articles->length > 1) {
            throw new \InvalidArgumentException('Use one standalone article per HTML file.');
        }
        $content = $articles->item(0) ?? $xpath->query('//body//main')->item(0) ?? $document->getElementsByTagName('body')->item(0);
        if (!$content) {
            throw new \InvalidArgumentException('The HTML file has no article content.');
        }
        $heading = $xpath->query('.//h1', $content)->item(0);
        $pageTitle = trim($document->getElementsByTagName('title')->item(0)?->textContent ?? '');
        $headingTitle = trim($heading?->textContent ?? '');
        $properties = [];
        foreach ($xpath->query('//head/meta[@content]') as $node) {
            $name = strtolower($node->getAttribute('property') ?: $node->getAttribute('name'));
            $value = trim($node->getAttribute('content'));
            if ($name !== '' && $value !== '') {
                $properties[$name][] = $value;
            }
        }
        $title = $properties['og:title'][0] ?? ($headingTitle ?: $pageTitle);
        $canonical = '';
        foreach ($xpath->query('//head/link[@href]') as $node) {
            $relations = preg_split('/\s+/', strtolower(trim($node->getAttribute('rel'))));
            if (in_array('canonical', $relations, true)) {
                $canonical = $node->getAttribute('href');
                break;
            }
        }
        $canonical = SourceAddress::absolute($canonical) ?: SourceAddress::absolute($properties['og:url'][0] ?? '');
        if ($heading && $headingTitle === $title) {
            $heading->parentNode->removeChild($heading);
        }
        foreach ($xpath->query('.//script | .//style | .//noscript | .//iframe | .//form | .//nav | .//aside | .//footer', $content) as $node) {
            $node->parentNode?->removeChild($node);
        }
        $body = '';
        foreach ($content->childNodes as $child) {
            $body .= $document->saveHTML($child);
        }
        $summary = $properties['description'][0] ?? $properties['og:description'][0] ?? '';
        return [
            'title' => $title, 'slug' => SourceAddress::slug($canonical), 'body' => trim($body), 'canonical' => $canonical,
            'excerpt' => $summary, 'meta_title' => $pageTitle, 'meta_description' => $summary,
            'image' => SourceAddress::absolute($properties['og:image:secure_url'][0] ?? $properties['og:image'][0] ?? '', true),
            'image_alt' => $properties['og:image:alt'][0] ?? '',
            'publish_at' => $properties['article:published_time'][0] ?? '',
            'authors' => $properties['author'] ?? [],
            'tags' => $properties['article:tag'] ?? [],
            'categories' => $properties['article:section'] ?? []
        ];
    }
}
