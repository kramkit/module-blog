<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

use Magento\Framework\Exception\LocalizedException;

final class AssistantTransport
{
    private const RESPONSE_BYTES = 65536;
    private const COVER_RESPONSE_BYTES = 6 * 1024 * 1024;

    public static function host(string $endpoint): string
    {
        if (strlen($endpoint) > 1024 || preg_match('/[\x00-\x20\x7f\\\\]/', $endpoint)) {
            return '';
        }
        $parts = parse_url($endpoint);
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';
        if (strtolower($parts['scheme'] ?? '') !== 'https' || ($parts['port'] ?? 443) !== 443
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || !str_contains($host, '.') || !preg_match('/\.[a-z][a-z0-9-]*\z/', $host)
            || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || !str_starts_with($path, '/') || $path === '/'
        ) {
            return '';
        }
        return $host;
    }

    public function complete(string $endpoint, string $key, array $request): string
    {
        return $this->post($endpoint, $key, $request, self::RESPONSE_BYTES, 20);
    }

    public function generateImage(string $endpoint, string $key, array $request): string
    {
        return $this->post($endpoint, $key, $request, self::COVER_RESPONSE_BYTES, 60);
    }

    private function post(string $endpoint, string $key, array $request, int $responseBytes, int $timeout): string
    {
        $host = self::host($endpoint);
        if ($host === '') {
            throw new LocalizedException(__('Configure a public HTTPS writing assistant endpoint.'));
        }
        $records = @dns_get_record($host . '.', DNS_A | DNS_AAAA);
        $ip = '';
        foreach ($records ?: [] as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? '';
            if ($address === '') {
                continue;
            }
            if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
                throw new LocalizedException(__('The writing assistant endpoint must resolve to public addresses.'));
            }
            if ($ip === '' || isset($record['ip'])) {
                $ip = $address;
            }
        }
        if ($ip === '') {
            throw new LocalizedException(__('The writing assistant endpoint could not be resolved.'));
        }
        $pinned = str_contains($ip, ':') ? '[' . $ip . ']' : $ip;
        $session = curl_init($endpoint);
        $body = '';
        $options = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($request, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROXY => '',
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_RESOLVE => [$host . ':443:' . $pinned],
            CURLOPT_WRITEFUNCTION => static function ($session, string $chunk) use (&$body, $responseBytes): int {
                if (strlen($body) + strlen($chunk) > $responseBytes) {
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ];
        if (defined('CURLOPT_PROTOCOLS_STR')) {
            $options[CURLOPT_PROTOCOLS_STR] = 'HTTPS';
        } else {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        }
        if ($session === false || !curl_setopt_array($session, $options)) {
            throw new LocalizedException(__('The writing assistant connection could not be configured.'));
        }
        $received = curl_exec($session);
        $status = curl_getinfo($session, CURLINFO_RESPONSE_CODE);
        if ($status === 429) {
            throw new LocalizedException(__('The writing assistant provider is busy or its quota was reached. Try again later.'));
        }
        if ($received === false || $status < 200 || $status >= 300) {
            throw new LocalizedException(__('The writing assistant provider could not complete the request. Check the configuration or try again.'));
        }
        return $body;
    }
}
