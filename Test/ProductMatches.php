<?php
declare(strict_types=1);

use KramKit\Blog\Model\Catalog;
use KramKit\Blog\Model\Merchandising\Keywords;
use Magento\Framework\App\{Bootstrap, State};
use Magento\Store\Model\StoreManagerInterface;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require_once __DIR__ . '/../Model/Merchandising/Keywords.php';

$checks = 0;
$check = static function (bool $ok, string $test) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException('Failed ' . $test);
    }
    $checks++;
};
$keywords = new Keywords();
$article = $keywords->article(
    'Choosing the Érable espresso grinder for a small kitchen',
    'The burr grinder, copper kettle and XH-700 are included.',
    '<p>A ceramic dripper is also available.</p><script>hidden tablet</script><img src="label-canvas.jpg">'
);
$candidates = [
    ['value' => 'GENERIC', 'label' => 'Fabric Grinders Bag'],
    ['value' => 'KETTLE-CU', 'label' => 'Copper Kettle'],
    ['value' => 'DRIPPER', 'label' => 'Ceramic Dripper'],
    ['value' => 'HIDDEN', 'label' => 'Hidden Tablet'],
    ['value' => 'CANVAS', 'label' => 'Label Canvas'],
    ['value' => 'ERABLE', 'label' => 'Érable Espresso Grinder'],
    ['value' => 'XH-700', 'label' => 'Coffee Scale'],
];
$expected = ['ERABLE', 'XH-700', 'KETTLE-CU', 'DRIPPER'];
$ranked = $keywords->rank($article, $candidates, 12);
$check(array_column($ranked, 'value') === $expected, 'ranked title, explicit SKU, excerpt and body matches with markup excluded');
$check(array_column($keywords->rank($article, array_reverse($candidates), 2), 'value') === array_slice($expected, 0, 2), 'stable result ordering and limit');
$check(isset($keywords->queryTerms($article)['xh-700']) && count($keywords->queryTerms($article)) <= 8, 'bounded candidate search with an explicit SKU');
$check(!$keywords->queryTerms($keywords->article('The best guide', '', '<p>About this article</p>')), 'stop words do not trigger a catalog query');
$unicode = $keywords->article("E\u{0301}rable et thé", '抹茶 茶道', '');
$check(isset($unicode['weights']['érable'], $unicode['weights']['抹茶']), 'composed accents and Japanese terms');
$check(array_column($keywords->rank($unicode, [['value' => 'MATCHA', 'label' => '抹茶 茶道']], 4), 'value') === ['MATCHA'], 'matching Japanese product names');
$long = $keywords->article('', '', str_repeat(' ', 65536) . 'bicycle');
$check(!$long['weights'], 'body input bound');
$tied = $keywords->rank($keywords->article('Copper Kettle', '', ''), [
    ['value' => 'B', 'label' => 'Copper Kettle'], ['value' => 'A', 'label' => 'Copper Kettle'],
], 2);
$check(array_column($tied, 'value') === ['A', 'B'], 'deterministic ties');

$namedSku = $keywords->article('Travel with RIVER-PACK', '', '');
$check(isset($keywords->queryTerms($namedSku)['river-pack']) && count($keywords->rank($namedSku, [
    ['value' => 'RIVER-PACK', 'label' => 'Waterproof bag']
], 1)) === 1, 'compound SKU without digits');

echo "$checks product ranking checks passed.\n";
if (($argv[1] ?? null) !== '--local-catalog') {
    exit(0);
}
if (!isset($argv[2], $argv[3]) || !ctype_digit($argv[2]) || !is_file(getcwd() . '/app/bootstrap.php')) {
    throw new RuntimeException('Run from a local Magento root with --local-catalog STORE_ID VISIBLE_SKU [EXCLUDED_SKU].');
}
require getcwd() . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$state = $om->get(State::class);
if ($state->getMode() !== State::MODE_DEVELOPER) {
    throw new RuntimeException('Run the catalog checks only on a development store.');
}
$state->setAreaCode('frontend');
$storeId = (int)$argv[2];
$stores = $om->get(StoreManagerInterface::class);
if (!$storeId || !$stores->getStore($storeId)->getIsActive()) {
    throw new RuntimeException('Choose an active storefront store view.');
}
$stores->setCurrentStore($storeId);
$catalog = $om->get(Catalog::class);
$sku = $argv[3];
$products = $catalog->products([$sku, $sku]);
$check(count($products) === 1 && $products[0]['sku'] === $sku, 'visible catalog hydration and deduplication');
$check($products[0]['url'] !== '' && $products[0]['price'] !== '', 'Magento product URL and price');
$items = $catalog->candidates([$sku => 16, 'coastal' => 6, 'guide' => 2], $storeId, []);
$check(count($items) <= 96 && in_array($sku, array_column($items, 'value'), true), 'bounded Magento store-scoped candidate query');
$check(!in_array($sku, array_column($catalog->candidates([$sku => 16], $storeId, [$sku]), 'value'), true), 'manual SKU left out of suggestions');
if (isset($argv[4])) {
    $excluded = $argv[4];
    $check(!$catalog->products([$excluded]) && !in_array($excluded,
        array_column($catalog->candidates([$excluded => 16], $storeId, []), 'value'), true), 'unavailable product excluded');
}
echo "$checks total product checks passed.\n";
