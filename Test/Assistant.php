<?php
declare(strict_types=1);

namespace KramKit\Blog\Model {
    final class AssistantNetwork
    {
        public static string $address = '127.0.0.1';
        public static string $endpoint = '';
        public static string $response = '';
        public static array $options = [];
    }

    function dns_get_record(string $host, int $type): array
    {
        return [['ip' => AssistantNetwork::$address]];
    }

    function curl_init(string $endpoint): object
    {
        AssistantNetwork::$endpoint = $endpoint;
        return new \stdClass();
    }

    function curl_setopt_array(object $session, array $options): bool
    {
        AssistantNetwork::$options = $options;
        return true;
    }

    function curl_exec(object $session): bool
    {
        $write = AssistantNetwork::$options[CURLOPT_WRITEFUNCTION];
        foreach (str_split(AssistantNetwork::$response, 8192) as $chunk) {
            if ($write($session, $chunk) !== strlen($chunk)) {
                return false;
            }
        }
        return true;
    }

    function curl_getinfo(object $session, int $option): int
    {
        return 200;
    }
}

namespace {
    if (PHP_SAPI !== 'cli') {
        exit;
    }
    use KramKit\Blog\Model\Assistant;
    use KramKit\Blog\Model\AssistantNetwork;
    use KramKit\Blog\Model\AssistantSettings;
    use KramKit\Blog\Model\AssistantTransport;
    use Magento\Framework\App\Config\ScopeConfigInterface;
    use Magento\Framework\Encryption\Encryptor;
    use Magento\Framework\Exception\LocalizedException;

    require ($argv[1] ?? getcwd()) . '/app/bootstrap.php';
    require __DIR__ . '/../Model/AssistantTransport.php';
    require __DIR__ . '/../Model/AssistantSettings.php';
    require __DIR__ . '/../Model/Assistant.php';

    $endpoint = 'https://api.example.com/v1/chat/completions';
    if (AssistantTransport::host($endpoint) !== 'api.example.com') {
        throw new RuntimeException('An HTTPS provider endpoint was rejected.');
    }
    foreach (['http://api.example.com/chat', 'https://127.0.0.1/chat', 'https://[::1]/chat',
        'https://name:secret@api.example.com/chat', 'https://api.example.com:8443/chat',
        'https://api.example.com/chat?secret=1', 'https://api.example.com/chat#key', 'https://api.example.com/a\\path'] as $invalid) {
        if (AssistantTransport::host($invalid) !== '') {
            throw new RuntimeException('An invalid provider endpoint was accepted.');
        }
    }
    $settings = new class implements ScopeConfigInterface {
        public bool $enabled = false;
        public bool $coverEnabled = false;
        public string $coverPath = '';
        public string $coverModel = 'testing/image-model';

        public function getValue($path, $scopeType = self::SCOPE_TYPE_DEFAULT, $scopeCode = null)
        {
            return match ($path) {
                'kramkit_blog/assistant/endpoint' => 'https://api.example.com/v1/chat/completions',
                'kramkit_blog/assistant/model' => 'testing/model',
                'kramkit_blog/assistant/api_key' => 'encrypted-fixture',
                'kramkit_blog/assistant/cover_path' => $this->coverPath,
                'kramkit_blog/assistant/cover_model' => $this->coverModel,
                default => null,
            };
        }

        public function isSetFlag($path, $scopeType = self::SCOPE_TYPE_DEFAULT, $scopeCode = null)
        {
            return match ($path) {
                'kramkit_blog/assistant/enabled' => $this->enabled,
                'kramkit_blog/assistant/cover_enabled' => $this->coverEnabled,
                default => false,
            };
        }
    };
    $encryptor = new class extends Encryptor {
        public function __construct()
        {
        }

        public function decrypt($data)
        {
            return $data === 'encrypted-fixture' ? 'test-key' : '';
        }
    };
    $provider = new AssistantSettings($settings, $encryptor);
    $assistant = new Assistant($provider, new AssistantTransport());
    $reject = static function (callable $call, string $message): void {
        try {
            $call();
        } catch (LocalizedException $error) {
            if (str_contains($error->getMessage(), $message)) {
                return;
            }
            throw $error;
        }
        throw new RuntimeException('Unexpectedly accepted a blocked request.');
    };
    $reject(static fn () => $assistant->suggest('rewrite', 'Café notes', 'api.example.com'), 'disabled');
    $settings->enabled = true;
    $reject(static fn () => $assistant->suggest('rewrite', 'Café notes', 'other.example.com'), 'destination');
    $reject(static fn () => $assistant->suggest('publish', 'Café notes', 'api.example.com'), 'Choose a writing task');
    $reject(static fn () => $assistant->suggest('review', str_repeat('茶', 6001), 'api.example.com'), '6000');
    $reject(static fn () => $assistant->suggest('rewrite', 'Café notes', 'api.example.com'), 'public addresses');

    $response = static fn (string $content, string $reason = 'stop'): string => json_encode([
        'choices' => [['message' => ['content' => $content], 'finish_reason' => $reason]],
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    if (Assistant::suggestion($response("  Café 日本語\x00  "), 'excerpt') !== 'Café 日本語') {
        throw new RuntimeException('Provider response lost Unicode or kept control characters.');
    }
    $reject(static fn () => Assistant::suggestion($response('Partial response', 'length'), 'review'), 'complete suggestion');
    $reject(static fn () => Assistant::suggestion($response(str_repeat('茶', 161)), 'description'), 'available length');
    $reject(static fn () => Assistant::suggestion($response(str_repeat('茶', 256)), 'title'), 'available length');
    $reject(static fn () => Assistant::suggestion('{', 'review'), 'complete suggestion');

    $reject(static fn () => $assistant->suggestCover('Café notes', 'api.example.com'), 'disabled');
    $settings->coverEnabled = true;
    $settings->enabled = false;
    $reject(static fn () => $assistant->suggestCover('Café notes', 'api.example.com'), 'disabled');
    $settings->enabled = true;
    $reject(static fn () => $assistant->suggestCover('Café notes', 'other.example.com'), 'destination');
    $reject(static fn () => $assistant->suggestCover(str_repeat('茶', 6001), 'api.example.com'), '6000');
    if ($provider->coverEndpoint() !== 'https://api.example.com/v1/images/generations') {
        throw new RuntimeException('The default image path did not reuse the chat provider.');
    }
    foreach (['https://other.example.com/generate', '//other.example.com/generate', '/v1/../generate',
        '/v1/%2e%2e/generate', '/v1/generate?key=secret', '/v1/generate#key'] as $invalid) {
        $settings->coverPath = $invalid;
        $reject(static fn () => $assistant->suggestCover('Café notes', 'api.example.com'), 'path is invalid');
    }
    $settings->coverPath = '/custom/images';
    $settings->coverModel = '';
    $reject(static fn () => $assistant->suggestCover('Café notes', 'api.example.com'), 'model identifier');
    $settings->coverModel = 'testing/image-model';
    $reject(static fn () => $assistant->suggestCover('Café notes', 'api.example.com'), 'public addresses');
    if (AssistantNetwork::$endpoint !== '') {
        throw new RuntimeException('A blocked suggestion reached the transport.');
    }

    AssistantNetwork::$address = '1.1.1.1';
    AssistantNetwork::$response = $response("  Café\n茶  ");
    if ($assistant->suggest('title', 'Café notes', 'api.example.com') !== 'Café 茶'
        || AssistantNetwork::$endpoint !== $endpoint
    ) {
        throw new RuntimeException('The title request did not return a single Unicode title from the chat endpoint.');
    }

    $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';
    $imageResponse = static fn (string $encoded): string => json_encode(
        ['data' => [['b64_json' => $encoded]]],
        JSON_THROW_ON_ERROR
    );
    AssistantNetwork::$response = $imageResponse($png);
    $cover = $assistant->suggestCover('Café notes', 'api.example.com');
    $options = AssistantNetwork::$options;
    $body = json_decode($options[CURLOPT_POSTFIELDS], true, 16, JSON_THROW_ON_ERROR);
    if ($cover !== ['mime' => 'image/png', 'base64' => $png] || AssistantNetwork::$endpoint !== 'https://api.example.com/custom/images'
        || $body['model'] !== 'testing/image-model' || $body['n'] !== 1 || !str_ends_with($body['prompt'], 'Café notes')
        || !in_array('Authorization: Bearer test-key', $options[CURLOPT_HTTPHEADER], true)
        || $options[CURLOPT_FOLLOWLOCATION] !== false || $options[CURLOPT_RESOLVE] !== ['api.example.com:443:1.1.1.1']
    ) {
        throw new RuntimeException('The cover request did not use the expected image contract and HTTPS transport.');
    }

    $reject(static fn () => Assistant::coverSuggestion('{"data":[{"url":"https://other.example.com/sample.png"}]}'), 'inline cover image');
    $reject(static fn () => Assistant::coverSuggestion($imageResponse('not;base64')), 'inline cover image');
    $reject(static fn () => Assistant::coverSuggestion($imageResponse(base64_encode('<svg xmlns="http://www.w3.org/2000/svg"/>'))), 'valid JPEG');
    $reject(static fn () => Assistant::coverSuggestion($imageResponse(base64_encode(substr(base64_decode($png), 0, 33)))), 'valid JPEG');
    $oversizePng = substr_replace(base64_decode($png), pack('N', 2049), 16, 4);
    $reject(static fn () => Assistant::coverSuggestion($imageResponse(base64_encode($oversizePng))), '2,048');
    $reject(static fn () => Assistant::coverSuggestion($imageResponse(str_repeat('A', 5592412))), 'under 4 MB');

    AssistantNetwork::$response = str_repeat(' ', 6 * 1024 * 1024 + 1);
    $reject(static fn () => $assistant->suggestCover('Café notes', 'api.example.com'), 'could not complete');
    AssistantNetwork::$response = str_repeat(' ', 65537);
    $reject(static fn () => $assistant->suggest('title', 'Café notes', 'api.example.com'), 'could not complete');

    echo "Writing assistant title, cover, configuration and transport checks passed.\n";
}
