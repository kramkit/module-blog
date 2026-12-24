<?php
declare(strict_types=1);

use KramKit\Blog\Controller\Adminhtml\Post\Edition;
use KramKit\Blog\Model\{Database, Discovery, Editions, Library, Settings, Studio};
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\{Bootstrap, RequestInterface, State};
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Store\Model\{ScopeInterface, StoreManagerInterface};

if (PHP_SAPI !== 'cli' || !in_array('--local', $argv, true) || !is_file(getcwd() . '/app/bootstrap.php')) {
    exit("Run from the root of a local development store with --local.\n");
}
require getcwd() . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$state = $om->get(State::class);
if ($state->getMode() !== State::MODE_DEVELOPER) {
    throw new RuntimeException('Run this test only on a development store.');
}
$state->setAreaCode('adminhtml');
$om->configure($om->get(ConfigLoaderInterface::class)->load('adminhtml'));
$stores = $om->get(StoreManagerInterface::class);
$storeViews = $stores->getStores();
$active = array_keys(array_filter($storeViews, static fn($store): bool => (bool)$store->isActive()));
if (count($active) < 2) {
    throw new RuntimeException('This test requires two active development store views.');
}
[$home, $target] = array_map('intval', array_slice($active, 0, 2));
$stores->setCurrentStore($home);
$config = $om->get(MutableScopeConfigInterface::class);
foreach ($storeViews as $storeId => $store) {
    $settings = [
        'kramkit_blog/general/enabled' => in_array((int)$storeId, [$home, $target], true) ? '1' : '0',
        'kramkit_blog/seo/alternates' => '1',
        'general/locale/code' => (int)$storeId === $target ? 'fr_FR' : 'en_US'
    ];
    foreach ($settings as $path => $value) {
        $config->setValue($path, $value, ScopeInterface::SCOPE_STORE, $storeId);
        if ((int)$storeId === $home) {
            $config->setValue($path, $value, ScopeInterface::SCOPE_STORE);
        }
    }
}
$settings = new Settings($config);
$studio = $om->get(Studio::class);
$editions = $om->create(Editions::class, ['settings' => $settings, 'config' => $config]);
$discovery = $om->create(Discovery::class, ['settings' => $settings, 'config' => $config]);
$library = $om->get(Library::class);
$db = $om->get(Database::class)->db();
$prefix = 'edition-check-' . bin2hex(random_bytes(6));
$check = static function (bool $result, string $test): void {
    if (!$result) {
        throw new RuntimeException('Edition check failed for ' . $test);
    }
};
$run = static function (callable $test) use ($db): void {
    $db->beginTransaction();
    try {
        $test();
    } finally {
        $db->rollBack();
    }
};
$reject = static function (callable $action, string $message) use ($check): void {
    try {
        $action();
    } catch (LocalizedException $error) {
        $check(str_contains($error->getMessage(), $message), $error->getMessage());
        return;
    }
    throw new RuntimeException('Expected edition action to be rejected: ' . $message);
};
$request = $om->get(RequestInterface::class);
$messages = $om->get(ManagerInterface::class);
$permissions = new class implements AuthorizationInterface {
    public bool $publisher = false;

    public function isAllowed($resource, $privilege = null)
    {
        return $resource === 'KramKit_Blog::studio' || ($this->publisher && $resource === 'KramKit_Blog::publish');
    }
};
$context = $om->create(Context::class, ['authorization' => $permissions]);
$submit = static function (int $id, array $fields) use ($request, $messages, $om, $context, $editions): array {
    $messages->getMessages(true);
    $request->setModuleName('kkblog')->setRouteName('kkblog')->setControllerName('post')->setMethod('POST');
    $request->setParam('id', $id)->setPostValue(['edition' => $fields]);
    $om->create(Edition::class, ['context' => $context, 'editions' => $editions])->execute();
    return array_map(static fn($message): string => (string)$message->getText(), $messages->getMessages(true)->getErrors());
};
$base = ['title' => 'A café in the city', 'slug' => $prefix, 'body' => '<p>Visit a café.</p>', 'status' => 'published'];

$run(static function () use ($base, $studio, $editions, $submit, $discovery, $library, $stores, $check, $home, $target): void {
    $tag = $studio->saveTerm(['kind' => 'tag', 'name' => 'City break', 'slug' => $base['slug']]);
    $sourceId = $studio->save($base + ['tags' => [$tag], 'skus' => ['CITY-TEA'], 'featured' => true], 'Test');
    $original = $studio->post($sourceId);
    $draftId = $editions->create($sourceId, $original['version'], $target, true, 'Test');
    $source = $studio->post($sourceId);
    $draft = $studio->post($draftId);
    $check($source['version'] === 2 && $studio->revision($sourceId, 1)['translation_key'] === ''
        && $source['store_ids'] === [0] && $source['publish_at'] === $original['publish_at'], 'source association and reach');
    $check($draft['status'] === 'draft' && $draft['store_ids'] === [$target] && $draft['translation_key'] !== ''
        && $draft['translation_key'] === $source['translation_key'] && $draft['slug'] !== $source['slug']
        && $draft['publish_at'] === null && $draft['featured'] === 0 && $draft['version'] === 1
        && $draft['body'] === $source['body'] && $draft['tags'] === [$tag] && $draft['skus'] === ['CITY-TEA'], 'scoped draft content');
    $beforeSwitch = $discovery->alternates($source);
    $check($studio->revision($draftId, 1)['translation_key'] === $source['translation_key']
        && count($beforeSwitch) === 2 && array_reduce($beforeSwitch,
            static fn(bool $valid, string $url): bool => $valid && str_ends_with($url, '/' . $source['slug']), true),
        'first draft revision preserves both source URLs and excludes the draft');
    $panel = $editions->panel($draft);
    $check($panel['switch']['source']['id'] === $sourceId && count($panel['stores'][$target]['articles']) === 2
        && !$panel['stores'][$target]['can_create'], 'panel describes shared coverage and linked draft');
    $request = ['operation' => 'switch', 'version' => $draft['version'], 'source' => $sourceId,
        'source_version' => $source['version'], 'confirm' => '1'];
    $check($submit($draftId, $request) && $studio->post($draftId)['status'] === 'draft'
        && $studio->post($sourceId)['version'] === 2, 'editor cannot publish or change the source coverage');
    $editions->publishAndSwitch($draftId, $draft['version'], $sourceId, $source['version'], 'Test');
    $source = $studio->post($sourceId);
    $published = $studio->post($draftId);
    $check($source['version'] === 3 && in_array($home, $source['store_ids'], true)
        && !in_array($target, $source['store_ids'], true) && $published['version'] === 2
        && $published['status'] === 'published', 'atomic handoff');
    $check($library->count($library->visible($target, null)->where('id = ?', $sourceId)) === 0
        && $library->count($library->visible($target, null)->where('id = ?', $draftId)) === 1
        && $library->count($library->visible($home, null)->where('id = ?', $sourceId)) === 1, 'scoped visibility');
    $alternates = $discovery->alternates($source);
    $check(isset($alternates['en-US'], $alternates['fr-FR']) && str_ends_with($alternates['fr-FR'], $published['slug']), 'language links');
    $stores->setCurrentStore($target);
    try {
        $check($discovery->alternates($published) === $alternates, 'reciprocal language links');
    } finally {
        $stores->setCurrentStore($home);
    }
});

$run(static function () use ($base, $studio, $editions, $target, $reject): void {
    $id = $studio->save($base, 'Test');
    $reject(fn() => $editions->create($id, 1, $target, false, 'Test'), 'A publisher must start');
});
$run(static function () use ($base, $studio, $editions, $target, $reject): void {
    $id = $studio->save($base, 'Test');
    $editions->create($id, 1, $target, true, 'Test');
    $reject(fn() => $editions->create($id, 1, $target, true, 'Test'), 'This article changed');
});
$run(static function () use ($base, $studio, $editions, $target, $reject): void {
    $id = $studio->save($base, 'Test');
    $editions->create($id, 1, $target, true, 'Test');
    $reject(fn() => $editions->create($id, 2, $target, true, 'Test'), 'dedicated edition already exists');
});
$run(static function () use ($base, $studio, $editions, $target, $reject): void {
    $id = $studio->save($base + ['translation_key' => $base['slug']], 'Test');
    $draftId = $editions->create($id, 1, $target, false, 'Test');
    $draft = $studio->post($draftId);
    $draft['status'] = 'published';
    $draft['publish_at'] = gmdate('Y-m-d H:i:s', time() + 3600);
    $reject(fn() => $studio->save($draft, 'Test'), 'already covers a selected store view');
});
$run(static function () use ($base, $studio, $editions, $target, $check): void {
    $id = $studio->save($base + ['group_ids' => [0], 'translation_key' => $base['slug']], 'Test');
    $draft = $studio->post($editions->create($id, 1, $target, false, 'Test'));
    $check($draft['group_ids'] === [0] && $editions->panel($draft)['switch'] === null, 'restricted audience is retained');
    $draft['group_ids'] = [];
    $check($editions->panel($draft)['switch'] === null, 'private fallback cannot be switched');
});
$run(static function () use ($base, $studio, $editions, $target, $reject, $check): void {
    $id = $studio->save($base, 'Test');
    $draftId = $editions->create($id, 1, $target, true, 'Test');
    $studio->save(array_replace($studio->post($draftId), ['body' => '']), 'Test');
    $reject(fn() => $editions->publishAndSwitch($draftId, 2, $id, 2, 'Test'), 'Add content before publishing');
    // The failed nested write marks the containing transaction for rollback.
    $check($studio->post($draftId)['status'] === 'draft', 'invalid draft stays unpublished');
});
$check($studio->bySlug($prefix) === null, 'fixture cleanup');
echo "Store view edition checks passed. Test records rolled back.\n";
