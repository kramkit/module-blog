<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

use Magento\Framework\Exception\LocalizedException;

/** Rebuild merchant HTML from supported elements. Never execute CMS directives in articles. */
class Content
{
    private const ALLOWED = [
        'p','div','span','br','hr','h2','h3','h4','ol','ul','li','strong','b','em','i','u','del',
        'blockquote','pre','code','a','img','figure','figcaption','table','thead','tbody','tr','th','td',
        'details','summary','sup','sub','mark','caption','tfoot','dl','dt','dd','small','kbd'
    ];

    public function slug(string $title): string
    {
        $ascii = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $title) ?: $title;
        return trim(substr((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), 0, 180), '-');
    }

    public function url(string $value, bool $asset = false): string
    {
        if ($value === '') {
            return '';
        }
        if ($asset && preg_match('~^[\pL\pN_-][\pL\pN._ /-]*$~uD', $value)
            && !str_contains($value, '..')
        ) {
            return $value;
        }
        if (!$this->absolute($value) || ($asset && !str_starts_with(strtolower($value), 'https://'))) {
            throw new LocalizedException($asset
                ? __('Use a relative media path or an HTTPS image address.')
                : __('Provide a valid absolute HTTP or HTTPS address.'));
        }
        return $value;
    }

    public function readingInfo(string $html): array
    {
        $text = $this->plain($html);
        $length = mb_strlen($text);
        return [
            'reading_minutes' => max(1, (int)ceil(max(
                (int)preg_match_all('/[\p{L}\p{N}]+/u', $text) / 220, $length / 1250
            ))),
            'summary' => mb_substr($text, 0, 180) . ($length > 180 ? '…' : '')
        ];
    }

    public function clean(string $html): string
    {
        return $this->render($html, false)['body'];
    }

    public function render(string $html, bool $outline = true): array
    {
        if (strlen($html) > 2097152 || !mb_check_encoding($html, 'UTF-8')) {
            throw new LocalizedException(__('Use UTF-8 article content up to 2 MB.'));
        }
        $document = new \DOMDocument('1.0', 'UTF-8');
        $document->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $toc = [];
        $body = $document->getElementsByTagName('body')->item(0);
        return ['body' => $body ? trim($this->children($body, $outline, $toc)) : '', 'toc' => $toc];
    }

    public function plain(string $html): string
    {
        return trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(
            strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8'
        )));
    }

    private function children(\DOMNode $parent, bool $outline, array &$toc): string
    {
        $out = '';
        foreach ($parent->childNodes as $node) {
            if ($node instanceof \DOMText) {
                $out .= $this->escape($node->textContent);
                continue;
            }
            if (!$node instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($node->tagName);
            if (in_array($tag, ['script','style','svg','math','template','iframe','object','noscript','form','head'], true)) {
                continue;
            }
            if (!in_array($tag, self::ALLOWED, true)) {
                $out .= $this->children($node, $outline, $toc);
                continue;
            }
            $attributes = '';
            if ($tag === 'a' || $tag === 'img') {
                $key = $tag === 'img' ? 'src' : 'href';
                $url = trim($node->getAttribute($key));
                $rel = preg_match('~^/(?!/)[^\s\\\\]*$~uD', $url) === 1;
                if ($rel || $this->absolute($url) || ($tag === 'a' && preg_match('/^#[a-z0-9_-]+$/iD', $url))) {
                    $attributes = ' ' . $key . '="' . $this->escape($url) . '"';
                }
                if ($tag === 'a' && $attributes !== '' && $node->getAttribute('class') === 'kkb-cta') {
                    $attributes .= ' class="kkb-cta"';
                }
                if ($tag === 'img') {
                    if ($attributes !== '') {
                        $out .= '<img' . $attributes . ' alt="' . $this->escape($node->getAttribute('alt')) . '" loading="lazy">';
                    }
                    continue;
                }
            }
            if ($outline && in_array($tag, ['h2','h3','h4'], true) && trim($node->textContent) !== '') {
                $id = 'kkb-section-' . (count($toc) + 1);
                $attributes = ' id="' . $id . '"';
                $toc[] = ['id' => $id, 'text' => trim($node->textContent), 'level' => (int)$tag[1]];
            }
            $out .= '<' . $tag . $attributes . '>';
            if ($tag !== 'br' && $tag !== 'hr') {
                $out .= $this->children($node, $outline, $toc) . '</' . $tag . '>';
            }
        }
        return $out;
    }

    private function absolute(string $url): bool
    {
        return (bool)preg_match('~^https?://~i', $url) && !str_contains($url, '\\')
            && filter_var($url, FILTER_VALIDATE_URL) && parse_url($url, PHP_URL_USER) === null;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
