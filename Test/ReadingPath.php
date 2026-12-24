<?php
declare(strict_types=1);

use KramKit\Blog\Controller\Index\Strip;
use KramKit\Blog\Model\{Database, ReadingPath, Settings, Studio};
use Magento\Framework\App\{Bootstrap, State};
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Store\Model\{ScopeInterface, StoreManagerInterface};
use Magento\Widget\Model\Template\Filter;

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
$om->configure($om->get(ConfigLoaderInterface::class)->load('frontend'));
$manager = $om->get(StoreManagerInterface::class);
$stores = array_keys($manager->getStores());
$store = (int)$stores[0];
$manager->setCurrentStore($store);
$config = $om->get(MutableScopeConfigInterface::class);
foreach ($stores as $storeId) {
    $config->setValue('kramkit_blog/general/enabled', '1', ScopeInterface::SCOPE_STORE, $storeId);
}
$om->configure([Settings::class => ['arguments' => ['config' => ['instance' => MutableScopeConfigInterface::class]]]]);
$checks = 0;
$check = static function (bool $ok, string $test) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException('Failed ' . $test);
    }
    ++$checks;
};
$check(ReadingPath::ids(' 04, 2,10 ') === [4, 2, 10], 'ordered normalized IDs');
foreach (['', ' ,3', '2,02', '3,-5', '12e3', '0', '2147483648', range(1, 13), [null], str_repeat('0', 256) . '1'] as $bad) {
    $check(!ReadingPath::ids($bad), 'invalid IDs');
}
$studio = $om->get(Studio::class);
$db = $om->get(Database::class)->db();
$prefix = 'path-' . bin2hex(random_bytes(6));
$render = static function (string $selection, string $ids) use ($om): string {
    $request = $om->create(Request::class);
    $request->setParams(['selection' => $selection, 'article_ids' => $ids, 'limit' => '1', 'title' => 'A & B <test>']);
    $response = $om->create(Response::class);
    $om->create(Strip::class, ['request' => $request])->execute()->renderResult($response);
    return (string)$response->getBody();
};
$db->beginTransaction();
try {
    $base = ['store_ids' => [$store], 'status' => 'published', 'body' => '<p>Mountain trail</p>'];
    $start = $studio->save(['title' => "$prefix A", 'slug' => "$prefix-a"] + $base, 'Test');
    $hidden = $studio->save(['title' => "$prefix B", 'slug' => "$prefix-b", 'group_ids' => [1]] + $base, 'Test');
    $last = $studio->save(['title' => "$prefix C", 'slug' => "$prefix-c"] + $base, 'Test');
    $ids = "$last,$hidden,$start";
    $content = '<div data-content-type="kramkit-articles" data-appearance="default" data-selection="path" '
        . 'data-term="0" data-limit="3" data-article-ids="' . $ids . '">'
        . '{{widget type="KramKit\Blog\Block\Placement" selection="path" article_ids="' . $ids . '"}}</div>';
    if (class_exists(\Magento\PageBuilder\Model\ContentType\DataProvider::class)) {
        $om->get('DefaultWYSIWYGValidator')->validate($content);
    }
    $widget = $om->create(Filter::class)->filter($content);
    $check(str_contains($widget, 'data-kkblog-selection') && str_contains($widget, 'selection=path')
        && str_contains(rawurldecode($widget), 'article_ids=' . $ids)
        && str_contains($widget, 'css/path.css'), 'CMS directive');
    $output = $render('path', $ids);
    $check(str_contains($output, 'A &amp; B &lt;test&gt;') && !str_contains($output, '<test>'), 'heading escaping');
    $check(substr_count($output, 'data-step=') === 2 && !str_contains($output, $prefix . '-b')
        && strpos($output, $prefix . '-c') < strpos($output, $prefix . '-a'), 'visible step order');
    $check(!str_contains($output, 'data-step="' . $hidden . '-') && str_contains($output, '2 min in total'), 'shared audience filters');
    $check(str_contains($output, 'data-kk-path="' . $store . '"')
        && str_contains($output, '<progress value="0" max="2"'), 'store and visible step count');
    $check(str_contains($output, 'data-path-notice') && str_contains($output, 'data-tab="')
        && str_contains($output, 'data-page="'), 'storage availability notices');
    $studio->save(['id' => $start, 'version' => 1, 'title' => "$prefix A revised", 'slug' => "$prefix-a"] + $base, 'Test');
    $updated = $render('path', $ids);
    $check(str_contains($updated, 'data-step="' . $start . '-2"')
        && !str_contains($updated, 'data-step="' . $start . '-1"')
        && str_contains($updated, 'data-step="' . $last . '-1"'), 'only the revised step changes its progress key');
    $check($render('path', "$last,$last") === '' && $render('path', (string)$hidden) === '', 'no fallback on empty paths');
    $check(str_contains($render('latest', ''), 'kkb-card'), 'existing recommendations');
    if (isset($stores[1])) {
        $manager->setCurrentStore((int)$stores[1]);
        $check($render('path', $ids) === '', 'store isolation');
    }
} finally {
    $db->rollBack();
}
$check(!$studio->bySlug($prefix . '-a'), 'fixture cleanup');
echo "$checks reading path checks passed. Test records rolled back.\n";
