<?php
declare(strict_types=1);

use KramKit\Blog\Model\{Attribution, Content, Database, Discovery, Library, Links, Publication, Reader, Settings, Studio};
use KramKit\Blog\Observer\{CartOrigin, OrderOrigin};
use Magento\Framework\App\{Bootstrap, ResourceConnection, State};
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Session\SessionManagerInterface;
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
$state->setAreaCode('frontend');
$manager = $om->get(StoreManagerInterface::class);
$stores = array_keys($manager->getStores());
$store = (int)$stores[0];
$manager->setCurrentStore($store);
$config = $om->get(MutableScopeConfigInterface::class);
foreach ($stores as $i => $id) {
    foreach (['general/enabled' => 1, 'attribution/enabled' => 1, 'seo/alternates' => 1,
        'seo/title' => '{title} · {category}', 'seo/description' => '{summary}', 'seo/terms' => 1,
        'reading/sitemap' => 1] as $path => $setting) {
        $config->setValue('kramkit_blog/' . $path, (string)$setting, ScopeInterface::SCOPE_STORE, $id);
        if ($id === $store) {
            $config->setValue('kramkit_blog/' . $path, (string)$setting, ScopeInterface::SCOPE_STORE);
        }
    }
    $config->setValue('general/locale/code', $i === 0 ? 'en_US' : 'fr_FR', ScopeInterface::SCOPE_STORE, $id);
}
$om->configure([Settings::class => ['arguments' => ['config' => ['instance' => MutableScopeConfigInterface::class]]]]);
$studio = $om->get(Studio::class);
$sql = $om->get(Database::class);
$db = $sql->db();
$resource = clone $om->get(ResourceConnection::class);
$prefix = 'reading-' . bin2hex(random_bytes(6));
$checkCount = 0;
$check = static function (bool $ok, string $test) use (&$checkCount): void {
    if (!$ok) {
        throw new RuntimeException('Failed ' . $test);
    }
    $checkCount++;
};
$tables = [];
try {
    // All order data lives in connection-local temporary tables. Never create a live order.
    foreach (['sales_order','sales_order_item'] as $name) {
        $temp = 'test_' . bin2hex(random_bytes(6));
        $columns = $name === 'sales_order'
            ? ['entity_id', 'store_id', 'state', 'total_item_count', 'base_currency_code', 'created_at']
            : ['order_id', 'item_id', 'parent_item_id', 'qty_invoiced', 'base_row_invoiced', 'base_discount_invoiced',
                'base_amount_refunded', 'base_discount_refunded'];
        $empty = $db->select()->from($resource->getTableName($name), $columns)->where('1 = 0');
        $db->query('CREATE TEMPORARY TABLE ' . $db->quoteIdentifier($temp) . ' AS ' . $empty);
        $tables[$name] = $temp;
        $resource->setMappedTableName($name, $temp);
    }
    $service = new Attribution($sql, $resource, $om->get(Settings::class));

    $db->beginTransaction();
    $category = $studio->saveTerm(['kind' => 'category', 'name' => 'City walks', 'slug' => $prefix]);
    $base = ['title' => 'A day outside', 'slug' => $prefix, 'translation_key' => $prefix, 'store_ids' => [$store],
        'status' => 'published', 'body' => '<h2>Walk</h2><p>' . str_repeat('Maps and rivers. ', 180) . '</p>'
            . '<p><a class="kkb-cta" href="/map" onclick="bad()">Open map</a></p>', 'categories' => [$category]];
    $id = $studio->save($base, 'Test');
    $reader = $om->get(Reader::class);
    $data = $reader->resolve($prefix, '', 'latest', 1);
    $check($data['post']['minutes'] >= 3 && str_contains($data['post']['body'], 'class="kkb-cta"')
        && !str_contains($data['post']['body'], 'onclick'), 'reading time and CTA');
    $card = $reader->resolve('category/' . $prefix, '', 'latest', 1)['items'][0];
    $check(!isset($card['body']) && $card['excerpt'] === $data['post']['excerpt'], 'compact cards');
    $discovery = $om->create(Discovery::class, ['config' => $config]);
    $meta = $discovery->metadata($data);
    $check($meta['title'] === 'A day outside · City walks' && mb_strlen($meta['description']) <= 160 && str_ends_with($meta['description'], '…'), 'SEO rules ' . json_encode($meta));
    if (isset($stores[1])) {
        $other = $studio->save(array_replace($base, ['slug' => $prefix . '-fr', 'store_ids' => [(int)$stores[1]]]), 'Test');
        $profiler = $db->getProfiler();
        $profiler->clear();
        $profiler->setEnabled(true);
        $alts = $discovery->alternates($data['post']);
        $profiler->setEnabled(false);
        $queries = array_filter($profiler->getQueryProfiles() ?: [], static fn ($query): bool =>
            str_contains($query->getQuery(), 'translation_key'));
        $check(count($queries) === 1, 'one lookup for all language links');
        $check(isset($alts['en-US'], $alts['fr-FR']) && str_ends_with($alts['fr-FR'], '-fr'), 'language links');
        $studio->save(array_replace($studio->post($other), ['group_ids' => [0]]), 'Test');
        $check(!$discovery->alternates($data['post']), 'private translations');
    }
    $map = $om->get(Publication::class)->publish('sitemap.xml', $store)[1];
    $check(str_contains($map, '/category/' . $prefix), 'indexable categories');
    $split = new class($om->get(Library::class), $sql, $om->get(Settings::class), $om->get(Links::class)) extends Publication {
        protected const SITEMAP_SIZE = 2;
    };
    $index = simplexml_load_string($split->publish('sitemap.xml', $store)[1]);
    $check($index->getName() === 'sitemapindex' && count($index->sitemap) > 1, 'sitemap index');
    $urls = [];
    foreach ($index->sitemap as $entry) {
        $path = basename((string)$entry->loc);
        $chunk = simplexml_load_string($split->publish($path, $store)[1]);
        $check(count($chunk->url) > 0 && count($chunk->url) <= 2, 'sitemap file size');
        foreach ($chunk->url as $url) {
            $urls[] = (string)$url->loc;
        }
    }
    $expectedUrls = [];
    foreach (simplexml_load_string($map)->url as $url) {
        $expectedUrls[] = (string)$url->loc;
    }
    $check($urls === $expectedUrls && count($urls) === count(array_unique($urls)), 'complete sitemap coverage');
    $check($split->publish('sitemap-0.xml', $store) === null
        && $split->publish('sitemap-' . (count($index->sitemap) + 1) . '.xml', $store) === null,
        'unavailable sitemap files');
    $studio->save(array_replace($studio->post($id), ['noindex' => 1]), 'Test');
    $map = $om->get(Publication::class)->publish('sitemap.xml', $store)[1];
    $check(!str_contains($map, $prefix), 'noindex discovery');
    $service->visit($store, $id);
    $service->visit($store, $id);
    $lineId = random_int(1000000000, 2000000000);
    $item = new DataObject(['id' => $lineId, 'store_id' => $store, 'product_id' => 20]);
    $session = $om->get(SessionManagerInterface::class);
    $cart = $om->create(CartOrigin::class, ['attribution' => $service]);
    $add = new Observer(['event' => new Event(['quote_item' => $item])]);
    $session->setData('kkblog_visits', [$store . '-20' => ['post' => $id, 'at' => time() - 172800]]);
    $cart->execute($add);
    $check(!$item->getData('kkblog_origin'), 'expired visit');
    $session->setData('kkblog_visits', [$store . '-20' => ['post' => $id, 'at' => time()]]);
    $cart->execute($add);
    $check($item->getData('kkblog_origin') === $id, 'matched product');
    $quote = new DataObject(['entity_id' => 1, 'store_id' => $store, 'all_visible_items' => [$item]]);
    $cart->execute(new Observer(['event' => new Event(['cart' => new DataObject(['quote' => $quote])])]));
    $item->setData('quote_item_id', $lineId)->setData('item_id', $lineId + 1);
    $event = new Observer(['event' => new Event(['order' => $quote])]);
    $om->create(OrderOrigin::class, ['attribution' => $service])->execute($event);
    $om->create(OrderOrigin::class, ['attribution' => $service])->execute($event);
    $db->insert($tables['sales_order'], ['entity_id' => 1, 'store_id' => $store, 'state' => 'processing',
        'created_at' => gmdate('Y-m-d H:i:s'), 'total_item_count' => 1, 'base_currency_code' => 'EUR']);
    $db->insert($tables['sales_order_item'], ['order_id' => 1, 'item_id' => $lineId + 1, 'qty_invoiced' => 1,
        'base_row_invoiced' => 100, 'base_discount_invoiced' => 10, 'base_amount_refunded' => 25, 'base_discount_refunded' => 2.5]);
    $report = $service->report(30);
    $check((int)array_column($report['visits'], 'visits', 'post_id')[$id] === 2, 'product visits');
    $check(count($report['sales']) === 1 && (float)$report['sales'][0]['net'] === 67.5
        && $report['sales'][0]['base_currency_code'] === 'EUR', 'refunded net sales');
    $db->update($tables['sales_order'], ['state' => 'canceled'], ['entity_id = ?' => 1]);
    $check(!$service->report(30)['sales'], 'canceled orders');
} finally {
    if ($db->getTransactionLevel()) {
        $db->rollBack();
    }
    foreach ($tables as $table) {
        $db->dropTemporaryTable($table);
    }
}
$check(!$studio->bySlug($prefix), 'fixture cleanup');
echo "$checkCount commerce and discovery checks passed. Test records rolled back.\n";
