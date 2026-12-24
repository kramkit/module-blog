<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Transfer;

final class SourceAddress
{
    public static function absolute(string $value, bool $https = false): string
    {
        return preg_match($https ? '~^https://~i' : '~^https?://~i', $value)
            && !str_contains($value, '\\') && filter_var($value, FILTER_VALIDATE_URL)
            && parse_url($value, PHP_URL_USER) === null ? $value : '';
    }

    public static function slug(string $url): string
    {
        $path = (string)parse_url($url, PHP_URL_PATH);
        return (string)preg_replace('/\.(?:html?|php)$/i', '', rawurldecode(basename(rtrim($path, '/'))));
    }
}
