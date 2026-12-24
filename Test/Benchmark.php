<?php
declare(strict_types=1);

use KramKit\Blog\Model\{Database, Reader, Studio};
use Magento\Framework\App\{Bootstrap, State};
use Magento\Store\Model\StoreManagerInterface;

if (PHP_SAPI !== 'cli' || !in_array('--local', $argv, true) || !is_file(getcwd() . '/app/bootstrap.php')) {
    exit("Run from the root of a local development store with --local.\n");
}
require getcwd() . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$state = $om->get(State::class);
if ($state->getMode() !== State::MODE_DEVELOPER) {
    throw new RuntimeException('Use a disposable development store.');
}
$state->setAreaCode('frontend');
$manager = $om->get(StoreManagerInterface::class);
$manager->setCurrentStore(array_key_first($manager->getStores()));
$reader = $om->get(Reader::class);
$studio = $om->get(Studio::class);
$db = $om->get(Database::class)->db();
$prefix = 'field-journal-' . bin2hex(random_bytes(5));
$paragraph = '<p>On a morning walk, we carried a light pack along the river. Choose a quiet trail, '
    . 'keep a notebook handy and check the route before leaving the station. A few simple tools make '
    . 'the difference between a long day on your feet and an easy trip through the valley.</p>';
$body = '<h2>Before the walk</h2>' . str_repeat($paragraph, 20) . '<h2>On the trail</h2>' . str_repeat($paragraph, 20);
$warm = in_array('--publish-fixtures', $argv, true);
if ($warm && !in_array('--disposable', $argv, true)) {
    throw new RuntimeException('Use --publish-fixtures --disposable only on an isolated store without real visitors.');
}
$category = $series = 0;
$ids = [];
if (!$warm) {
    $db->beginTransaction();
}
try {
    $category = $studio->saveTerm(['kind' => 'category', 'name' => 'Field guides', 'slug' => $prefix]);
    $series = $studio->saveTerm(['kind' => 'series', 'name' => 'A week outdoors', 'slug' => $prefix]);
    for ($i = 1; $i <= 120; ++$i) {
        $ids[] = $studio->save([
            'title' => 'Walking by the river, day ' . $i, 'slug' => "$prefix-$i", 'body' => $body,
            'status' => 'published', 'publish_at' => gmdate('Y-m-d H:i:s', 1704067200 + 86400 * $i),
            'categories' => [$category], 'series' => $i <= 12 ? [$series] : [], 'part' => $i
        ], 'Benchmark');
    }
    $result = ['fixture_mode' => $warm ? 'published' : 'transactional', 'articles' => 120, 'bytes_per_body' => strlen($body), 'samples_per_route' => 60];
    $profiler = $db->getProfiler();
    foreach (['listing' => ["category/$prefix", ''], 'article' => ["$prefix-6", ''], 'search' => ['', $prefix]] as $key => $args) {
        $times = [];
        for ($i = -5; $i < 60; ++$i) {
            $start = hrtime(true);
            $data = $reader->resolve(...[...$args, 'latest', 1]);
            $elapsed = (hrtime(true) - $start) / 1e6;
            if (($data['total'] ?? 0) !== ($key === 'article' ? 1 : 120)
                || ($key === 'article' && count($data['series']) !== 12)) {
                throw new RuntimeException("Unexpected response for $key");
            }
            if ($i >= 0) {
                $times[] = $elapsed;
            }
        }
        sort($times);
        $profiler->setEnabled(true);
        $profiler->clear();
        $reader->resolve(...[...$args, 'latest', 1]);
        $result[$key] = ['p50_ms' => round($times[29], 3), 'p95_ms' => round($times[56], 3),
            'queries' => $profiler->getTotalNumQueries()];
        $profiler->setEnabled(false);
    }
    if ($warm) {
        $live = $reader->resolve("$prefix-6", '', 'latest', 1);
        if ($live['engagement']) {
            $db->update($om->get(Database::class)->table('post'), ['likes' => 17], ['id = ?' => $ids[5]]);
            $updated = $reader->resolve("$prefix-6", '', 'latest', 1);
            if ($updated['post']['likes'] !== 17 || $updated['post']['id'] !== $ids[5]) {
                throw new RuntimeException('The cache retained an old reaction count.');
            }
        }
        $post = $studio->post($ids[5]);
        $studio->save(array_replace($post, ['status' => 'draft']), 'Benchmark');
        if ($reader->resolve("$prefix-6", '', 'latest', 1) !== null
            || $reader->resolve("category/$prefix", '', 'latest', 1)['total'] !== 119) {
            throw new RuntimeException('The cache retained an unpublished article.');
        }
        $post = $studio->post($ids[5]);
        $studio->save(array_replace($post, ['status' => 'published',
            'expire_at' => gmdate('Y-m-d H:i:s', time() + 3)]), 'Benchmark');
        if (!$reader->resolve("$prefix-6", '', 'latest', 1)) {
            throw new RuntimeException('The republished article did not appear.');
        }
        sleep(4);
        if ($reader->resolve("$prefix-6", '', 'latest', 1)) {
            throw new RuntimeException('The cache retained an expired article.');
        }
    }
} finally {
    if (!$warm) {
        $db->rollBack();
    } else {
        foreach ($ids as $id) {
            $post = $studio->post($id);
            if ($post && str_starts_with($post['slug'], $prefix . '-')) {
                $studio->delete($id, $post['version']);
            }
        }
        foreach ([$series, $category] as $term) {
            if ($term) {
                $studio->deleteTerm($term);
            }
        }
    }
}
if ($studio->bySlug("$prefix-6")) {
    throw new RuntimeException('Fixture cleanup failed.');
}
echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
