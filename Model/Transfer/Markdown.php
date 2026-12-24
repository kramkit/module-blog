<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Transfer;

/** Import a flat front matter block and a conservative Markdown subset. */
class Markdown
{
    private const ALIASES = ['date' => 'publish_at', 'summary' => 'excerpt', 'author' => 'authors',
        'category' => 'categories', 'cover' => 'image', 'url' => 'canonical'];
    private const LISTS = ['authors', 'categories', 'tags', 'series', 'skus'];

    public function read(string $source): array
    {
        $source = str_replace(["\r\n", "\r"], "\n", $source);
        $fields = [];
        if (str_starts_with($source, "---\n")) {
            if (!preg_match('/\A---\n(.*?)\n---[ \t]*(?:\n|\z)/s', $source, $parts)) {
                throw new \InvalidArgumentException('Close the Markdown front matter with a line containing three hyphens.');
            }
            $fields = $this->frontMatter($parts[1]);
            $source = substr($source, strlen($parts[0]));
        }
        if (preg_match('/\A\s*#[ \t]+([^\n]+)\n?/', $source, $heading)) {
            $fields['title'] ??= trim($heading[1]);
            $source = substr($source, strlen($heading[0]));
        }
        $fields['body'] = $this->blocks($source);
        return $fields;
    }

    private function frontMatter(string $frontMatter): array
    {
        $fields = [];
        foreach (explode("\n", $frontMatter) as $line) {
            if (trim($line) === '' || str_starts_with(trim($line), '#')) {
                continue;
            }
            if (!preg_match('/^([a-z][a-z0-9_]*):[ \t]*(.*)$/D', $line, $match)) {
                throw new \InvalidArgumentException('Use one scalar or JSON string list per Markdown front matter line.');
            }
            $key = self::ALIASES[$match[1]] ?? $match[1];
            if (isset($fields[$key])) {
                throw new \InvalidArgumentException(sprintf('Duplicate Markdown front matter field "%s".', $key));
            }
            $value = trim($match[2]);
            if (str_starts_with($value, '[') || str_starts_with($value, '"')) {
                $value = json_decode($value, true, 32, JSON_THROW_ON_ERROR);
            } elseif (str_starts_with($value, "'")) {
                if (!str_ends_with($value, "'") || strlen($value) < 2) {
                    throw new \InvalidArgumentException('Close quoted Markdown front matter values.');
                }
                $value = str_replace("''", "'", substr($value, 1, -1));
            }
            if (!is_string($value) && (!is_array($value) || !in_array($key, self::LISTS, true)
                || !array_is_list($value) || array_filter($value, 'is_string') !== $value)
            ) {
                throw new \InvalidArgumentException(sprintf('Use a string or supported string list for "%s".', $key));
            }
            $fields[$key] = $value;
        }
        return $fields;
    }

    private function blocks(string $source): string
    {
        $html = [];
        $block = [];
        $list = '';
        $fence = '';
        $flush = static function () use (&$html, &$block, &$list): void {
            if ($block) {
                $html[] = $list !== ''
                    ? '<' . $list . '><li>' . implode('</li><li>', $block) . '</li></' . $list . '>'
                    : '<p>' . implode(' ', $block) . '</p>';
                $block = [];
            }
            $list = '';
        };
        foreach (explode("\n", $source) as $line) {
            if ($fence !== '') {
                if (preg_match('/^' . preg_quote($fence, '/') . '+\s*$/D', $line)) {
                    $html[] = '<pre><code>' . $this->escape(implode("\n", $block)) . '</code></pre>';
                    $fence = '';
                    $block = [];
                } else {
                    $block[] = $line;
                }
                continue;
            }
            if (preg_match('/^(\x60{3,}|~{3,})/', $line, $match)) {
                $flush();
                $fence = $match[1];
            } elseif (trim($line) === '') {
                $flush();
            } elseif (preg_match('/^(#{1,6})[ \t]+(.+)$/D', $line, $match)) {
                $flush();
                $level = max(2, min(4, strlen($match[1])));
                $html[] = "<h$level>" . $this->inline($match[2]) . "</h$level>";
            } elseif (preg_match('/^\s*([-*+]|\d+\.)[ \t]+(.+)$/D', $line, $match)) {
                $kind = ctype_digit($match[1][0]) ? 'ol' : 'ul';
                if ($list !== $kind) {
                    $flush();
                    $list = $kind;
                }
                $block[] = $this->inline($match[2]);
            } elseif (preg_match('/^>[ \t]*(.*)$/D', $line, $match)) {
                $flush();
                $html[] = '<blockquote><p>' . $this->inline($match[1]) . '</p></blockquote>';
            } else {
                if ($list !== '') {
                    $flush();
                }
                $block[] = $this->inline(trim($line));
            }
        }
        if ($fence !== '') {
            throw new \InvalidArgumentException('Close every fenced Markdown code block.');
        }
        $flush();
        return implode("\n", $html);
    }

    private function inline(string $line): string
    {
        $tokens = preg_split(
            '/(\x60[^\x60]+\x60|!?\[[^\]]+\]\((?:https?:\/\/|\/(?!\/))[^\s)]+\)|\*\*[^*]+\*\*|\*[^*]+\*)/',
            $line, -1, PREG_SPLIT_DELIM_CAPTURE
        );
        foreach ($tokens as $index => $token) {
            if ($index % 2 === 0) {
                $tokens[$index] = $this->escape($token);
            } elseif (preg_match('/^(!?)\[([^\]]+)\]\(([^)]+)\)$/D', $token, $link)) {
                $text = $this->escape($link[2]);
                $url = $this->escape($link[3]);
                $tokens[$index] = $link[1] !== '' ? '<img src="' . $url . '" alt="' . $text . '">'
                    : '<a href="' . $url . '">' . $text . '</a>';
            } elseif (str_starts_with($token, '**')) {
                $tokens[$index] = '<strong>' . $this->escape(substr($token, 2, -2)) . '</strong>';
            } else {
                $tag = $token[0] === chr(96) ? 'code' : 'em';
                $tokens[$index] = '<' . $tag . '>' . $this->escape(substr($token, 1, -1)) . '</' . $tag . '>';
            }
        }
        return implode('', $tokens);
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
