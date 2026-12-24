<?php
declare(strict_types=1);

use KramKit\Blog\Console\Command\MatchProductsCommand;
use KramKit\Blog\Model\{Catalog, Database, Library, Settings, Studio};
use KramKit\Blog\Model\Merchandising\Matches;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\{Bootstrap, ResourceConnection, State};
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Store\Model\{ScopeInterface, StoreManagerInterface};
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
if (count($argv) !== 4 || $argv[1] !== '--local' || !ctype_digit($argv[2]) || (int)$argv[2] < 1
    || trim($argv[3]) === '' || !is_file(getcwd() . '/app/bootstrap.php')
) {
    fwrite(STDERR, "Run from a local Magento root with --local STORE_ID VISIBLE_SKU.\n");
    exit(1);
}
require getcwd() . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$state = $om->get(State::class);
if ($state->getMode() !== State::MODE_DEVELOPER) {
    throw new RuntimeException('Run this test only on a development store.');
}
$state->setAreaCode('frontend');
$om->configure($om->get(ConfigLoaderInterface::class)->load('frontend'));
$stores = $om->get(StoreManagerInterface::class);
$store = $stores->getStore((int)$argv[2]);
$storeId = (int)$store->getId();
if (!$store->getIsActive()) {
    throw new RuntimeException('Choose an active storefront store view.');
}
$stores->setCurrentStore($storeId);
$activeIds = [];
foreach ($stores->getStores() as $candidate) {
    if ($candidate->getIsActive()) {
        $activeIds[] = (int)$candidate->getId();
    }
}
$otherStore = array_values(array_diff($activeIds, [$storeId]))[0] ?? null;

$config = $om->get(MutableScopeConfigInterface::class);
$setting = static function (string $path, string $value, int $scope) use ($config): void {
    $config->setValue('kramkit_blog/' . $path, $value, ScopeInterface::SCOPE_STORE, $scope);
};
foreach ($activeIds as $scope) {
    foreach (['general/enabled' => '1', 'reading/products' => '1',
        'reading/auto_products' => '0', 'reading/auto_product_limit' => '1'] as $path => $value) {
        $setting($path, $value, $scope);
    }
}
$om->configure([Settings::class => ['arguments' => ['config' => ['instance' => MutableScopeConfigInterface::class]]]]);

$catalog = $om->get(Catalog::class);
$target = $catalog->products([$argv[3]])[0] ?? null;
if (!$target) {
    throw new RuntimeException('Choose a product SKU visible in this store.');
}
$sku = $target['sku'];
$name = $target['name'];
$otherProducts = $om->get(CollectionFactory::class)->create()->setStoreId($storeId)
    ->addStoreFilter($store)->addWebsiteFilter((int)$store->getWebsiteId())
    ->addAttributeToFilter('status', Status::STATUS_ENABLED)
    ->addAttributeToFilter('visibility', ['in' => $om->get(Visibility::class)->getVisibleInSiteIds()])
    ->addAttributeToFilter('sku', ['neq' => $sku])->setOrder('entity_id', 'ASC')->setPageSize(12)->setCurPage(1);
$otherSku = $catalog->products(array_values($otherProducts->getColumnValues('sku')))[0]['sku'] ?? null;

$studio = $om->get(Studio::class);
$library = $om->get(Library::class);
$matches = $om->get(Matches::class);
$sql = $om->get(Database::class);
$db = $sql->db();
$customerGroups = $om->get(ResourceConnection::class)->getTableName('customer_group');
$privateGroup = (int)$db->fetchOne($db->select()->from($customerGroups, 'customer_group_id')
    ->where('customer_group_id > ?', 0)->order('customer_group_id ASC')->limit(1));
if (!$privateGroup) {
    throw new RuntimeException('A signed-in development customer group is required.');
}
$prefix = 'product-matches-' . bin2hex(random_bytes(6));
$fixtureIds = [];
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException('Failed ' . $label);
    }
    ++$checks;
};
$base = [
    'title' => mb_substr($name, 0, 170) . ' ' . $sku,
    'excerpt' => $name . ' ' . $sku,
    'body' => '<p>' . htmlspecialchars($name . ' ' . $sku, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>',
    'store_ids' => [0],
    'status' => 'published',
];
$save = static function (string $suffix, array $fields = []) use ($studio, $prefix, $base, &$fixtureIds): int {
    $id = $studio->save($fields + ['slug' => "$prefix-$suffix"] + $base, 'Product matches test');
    $fixtureIds[] = $id;
    return $id;
};
$stored = static function (int $id) use ($sql, $db): array {
    return $db->fetchAll($sql->select('product_match', ['store_id', 'sku', 'position'])
        ->where('post_id = ?', $id)->order(['store_id ASC', 'position ASC']));
};
$shown = static function (int $id) use ($studio, $matches): array {
    return array_column($matches->products($studio->post($id)), 'sku');
};
$filtered = static function (int $scope, int $group, array $ids) use ($library, $sku): array {
    $select = $library->visible($scope, $group)->where('post.id IN (?)', $ids)->order('post.id ASC');
    return array_column($library->cards($library->withSku($select, $sku, $scope)), 'id');
};
$checkFirst = static function (int $id) use ($check, $stored, $storeId, $sku): void {
    $rows = $stored($id);
    $scopes = array_values(array_unique(array_map('intval', array_column($rows, 'store_id'))));
    $check($scopes === [$storeId] && $rows[0]['sku'] === $sku && (int)$rows[0]['position'] === 0,
        'ranked SKU persisted in the enabled store only');
};

$db->beginTransaction();
try {
    $disabled = $save('disabled');
    $manual = $save('manual', ['skus' => [$sku]]);
    $check($stored($disabled) === [] && $shown($disabled) === [], 'disabled automatic matching at save and read');
    $check($stored($manual) === [] && $shown($manual) === [$sku], 'manual products with automatic matching disabled');
    $check($filtered($storeId, 0, [$disabled, $manual]) === [$manual], 'manual SKU filtering with automatic matching disabled');

    $setting('reading/auto_products', '1', $storeId);
    $automatic = $save('automatic');
    $manualSame = $save('manual-same', ['skus' => [$sku]]);
    $private = $save('restricted', ['group_ids' => [$privateGroup]]);
    $draft = $save('draft', ['status' => 'draft']);
    $checkFirst($automatic);
    $checkFirst($private);
    $checkFirst($draft);
    $check($shown($automatic) === [$sku] && $studio->post($automatic)['skus'] === [],
        'configured limit and separate manual selection');
    $check($shown($manualSame)[0] === $sku && !in_array($sku, array_column($stored($manualSame), 'sku'), true),
        'manual selection is first and absent from automatic matches');
    if ($otherSku !== null) {
        $manualFirst = $save('manual-first', ['skus' => [$otherSku]]);
        $checkFirst($manualFirst);
        $check($shown($manualFirst) === [$otherSku, $sku], 'manual product precedes the automatic product');
    }
    $ids = [$automatic, $manual, $private, $draft];
    $check($filtered($storeId, 0, $ids) === [$manual, $automatic], 'product article filter enforces audience and publication');
    $check($filtered($storeId, $privateGroup, $ids) === [$manual, $automatic, $private], 'assigned customer group sees its article');
    if ($otherStore !== null) {
        $setting('reading/auto_products', '1', $otherStore);
        $stores->setCurrentStore($otherStore);
        $check($shown($automatic) === [] && $filtered($otherStore, 0, [$automatic]) === [], 'stored matches are isolated between stores');
        $stores->setCurrentStore($storeId);
        $setting('reading/auto_products', '0', $otherStore);
    }

    $savedMatches = $stored($automatic);
    $setting('reading/auto_products', '0', $storeId);
    $check($shown($automatic) === [] && $shown($manual) === [$sku] && $filtered($storeId, 0, $ids) === [$manual],
        'disabling automatic matches hides saved associations and preserves manual products');
    $setting('reading/auto_products', '1', $storeId);
    $check($stored($automatic) === $savedMatches && $shown($automatic) === [$sku],
        're-enabling automatic products uses existing stored matches');
    $setting('reading/products', '0', $storeId);
    $check($shown($automatic) === [] && $shown($manual) === [] && $filtered($storeId, 0, [$automatic]) === [],
        'linked products setting gates automatic matches');
    $setting('reading/products', '1', $storeId);

    $studio->save(array_replace($studio->post($automatic), [
        'title' => 'About this article', 'excerpt' => '', 'body' => '<p>About this article</p>',
    ]), 'Product matches test');
    $check($stored($automatic) === [] && $shown($automatic) === [] && $filtered($storeId, 0, [$automatic]) === [],
        'saving new content clears stale matches');

    $before = $studio->post($disabled);
    $revisions = $studio->revisions($disabled);
    $check($stored($disabled) === [], 'existing article needs a refresh');
    $command = $om->get(MatchProductsCommand::class);
    $input = ['--post-id' => (string)$disabled];
    if (class_exists(CommandTester::class)) {
        $tester = new CommandTester($command);
        $result = $tester->execute($input);
        $output = $tester->getDisplay();
    } else {
        $buffer = new BufferedOutput();
        $result = $command->run(new ArrayInput($input), $buffer);
        $output = $buffer->fetch();
    }
    $check($result === Command::SUCCESS && str_contains($output, 'Refreshed 1 article(s).'), 'single-article command: ' . trim($output));
    $checkFirst($disabled);
    $check($shown($disabled) === [$sku] && $stored($automatic) === [] && $stored($private) !== [], 'refresh affects only the requested article');
    $check($studio->post($disabled) === $before && $studio->revisions($disabled) === $revisions,
        'refresh preserves article fields, version and revision history');
} finally {
    $db->rollBack();
}
$check(!$db->fetchOne($sql->select('post', 'id')->where('id IN (?)', $fixtureIds))
    && !$db->fetchOne($sql->select('product_match', 'post_id')->where('post_id IN (?)', $fixtureIds))
    && !$db->fetchOne($sql->select('revision', 'post_id')->where('post_id IN (?)', $fixtureIds)), 'fixture rollback');
echo "$checks stored product checks passed. Test records rolled back.\n";
