<?php
declare(strict_types=1);

use KramKit\Blog\Controller\Index\Strip;
use KramKit\Blog\Model\{Database, ReadingPath};
use Magento\Framework\App\{Bootstrap, State};
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Store\Model\StoreManagerInterface;

if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--local' || count($argv) !== 7
    || !is_file(getcwd() . '/app/bootstrap.php')
) {
    exit("Run from the development store root with --local STORE_ID ARTICLE_IDS VISIBLE_STEPS SKU QUERY.\n");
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
$ids = ReadingPath::ids($argv[3]);
$visible = (int)$argv[4];
if (!ctype_digit($argv[2]) || !(int)$argv[2] || !$manager->getStore((int)$argv[2])->isActive()
    || !$ids || !ctype_digit($argv[4]) || !$visible || $visible > count($ids)
    || trim($argv[5]) === '' || trim($argv[6]) === ''
) {
    throw new InvalidArgumentException('Choose an active store, ordered IDs, visible step count, SKU and search text.');
}
$manager->setCurrentStore((int)$argv[2]);
$cases = [
    'path' => ['selection' => 'path', 'article_ids' => implode(',', $ids)],
    'latest' => ['selection' => 'latest'],
    'product' => ['sku' => $argv[5]],
    'search' => ['q' => $argv[6]]
];
$profiler = $om->get(Database::class)->db()->getProfiler();
$results = [];
foreach ($cases as $name => $params) {
    $request = $om->create(Request::class);
    $request->setParams($params + ['limit' => '6']);
    $controller = $om->create(Strip::class, ['request' => $request]);
    $times = [];
    $hash = null;
    for ($i = -4; $i <= 80; ++$i) {
        if ($i === 80) {
            $profiler->setEnabled(true);
            $profiler->clear();
        }
        $response = $om->create(Response::class);
        $start = hrtime(true);
        $controller->execute()->renderResult($response);
        $elapsed = (hrtime(true) - $start) / 1e6;
        $html = $response->getBody();
        $digest = hash('sha256', $html);
        if (!str_contains($html, 'kkb-strip') || ($hash !== null && $digest !== $hash)
            || ($name === 'path' && substr_count($html, 'data-step=') !== $visible)
        ) {
            throw new RuntimeException("Unexpected or unstable response for $name.");
        }
        $hash = $digest;
        if ($i >= 0 && $i < 80) {
            $times[] = $elapsed;
        }
    }
    $queries = $profiler->getTotalNumQueries();
    $profiler->setEnabled(false);
    sort($times);
    $results[$name] = [
        'median_ms' => round(($times[39] + $times[40]) / 2, 3), 'p95_ms' => round($times[75], 3),
        'sql' => $queries, 'bytes' => strlen($html), 'sha256' => $hash
    ];
}
echo json_encode($results, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
