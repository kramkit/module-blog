<?php
declare(strict_types=1);

use KramKit\Blog\Model\{Content, Database, Discussion, Library, Studio};
use KramKit\Blog\Model\Transfer\Archive;
use Magento\Framework\App\{Bootstrap, State};
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;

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
$storeManager = $om->get(StoreManagerInterface::class);
$stores = array_keys($storeManager->getStores());
$first = (int)$stores[0];
$storeManager->setCurrentStore($first);
$studio = $om->get(Studio::class);
$library = $om->get(Library::class);
$discussion = $om->get(Discussion::class);
$sql = $om->get(Database::class);
$content = $om->get(Content::class);
$archive = $om->get(Archive::class);
$db = $sql->db();
$prefix = 'reading-test-' . bin2hex(random_bytes(6));
$checks = 0;
$check = static function (bool $ok, string $message) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
    ++$checks;
};
$visible = static function (int $id, int $store, ?int $group = 0) use ($library): bool {
    return $library->count($library->visible($store, $group)->where('post.id = ?', $id)) === 1;
};

$clean = $content->render('<h2>Tea &amp; coffee</h2><p onclick="test()">Café 東京</p><script>no</script>'
    . '<a href="javascript:void(0)">Text</a><img src="/media/guide.jpg" alt="Trail">');
$check(count($clean['toc']) === 1 && $clean['toc'][0]['text'] === 'Tea & coffee', 'Outline');
$check(!preg_match('/onclick|script/i', $clean['body']) && str_contains($clean['body'], 'Café 東京'), 'Safe Unicode content');
$check($content->slug('Café du jour') === 'cafe-du-jour', 'Readable URL key');
$check($content->clean('<img src="//unknown.example/a.png">') === '', 'Invalid image source');

$db->beginTransaction();
try {
    $parent = $studio->saveTerm(['kind' => 'category', 'name' => "$prefix-guides"]);
    $category = $studio->saveTerm(['kind' => 'category', 'name' => "$prefix-tea", 'parent_id' => $parent]);
    $tag = $studio->saveTerm(['kind' => 'tag', 'name' => "$prefix-tag"]);
    $series = $studio->saveTerm(['kind' => 'series', 'name' => "$prefix-series"]);
    $post = ['title' => "$prefix Café", 'slug' => $prefix, 'store_ids' => [$first],
        'body' => '<h2>A good cup</h2><p>Choose tea or coffee.</p>', 'status' => 'draft',
        'categories' => [$category], 'tags' => [$tag], 'series' => [$series], 'part' => 2,
        'skus' => ['TEA', 'COFFEE'], 'review_at' => '2020-01-01T10:00'];
    $id = $studio->save($post, 'Test');
    $check(!$visible($id, $first), 'A draft leaked');
    $saved = $studio->post($id);
    $check($saved['skus'] === ['TEA','COFFEE'] && $saved['categories'] === [$category], 'Ordered assignments');
    $saved['status'] = 'published';
    $saved['publish_at'] = '2099-12-01 10:30:00';
    $studio->save($saved, 'Test');
    $check(!$visible($id, $first) && $studio->count(['status'=>'scheduled','q'=>$prefix]) === 1, 'Future publication');
    $saved = $studio->post($id);
    $saved['publish_at'] = '2020-01-01 00:00:00';
    $saved['expire_at'] = '2021-01-01 00:00:00';
    $studio->save($saved, 'Test');
    $check(!$visible($id, $first) && $studio->count(['status'=>'expired','q'=>$prefix]) === 1, 'Expiry');
    $saved = $studio->post($id);
    $saved['expire_at'] = '';
    $saved['group_ids'] = [0];
    $saved['slug'] = $prefix . '-new';
    $studio->save($saved, 'Test');
    $check($visible($id, $first) && !$visible($id, $first, null) && !$visible($id, $first, 1), 'Audience isolation');
    if (isset($stores[1])) {
        $check(!$visible($id, (int)$stores[1]), 'Store isolation');
    }
    $check((int)$db->fetchOne($sql->select('alias','post_id')->where('slug = ?', $prefix)) === $id, 'URL history');
    $check($studio->count(['q' => $prefix, 'status' => 'due']) === 1, 'Review queue');
    $check(count($studio->revisions($id)) === 4 && $studio->revisions($id)[3]['post']['status'] === 'draft', 'Revision history');
    $snapshot = $studio->revision($id, 1);
    $check($snapshot['body'] === $saved['body'] && $snapshot['slug'] === $prefix, 'Version detail');
    $terms = $library->terms(null, $first, 0);
    $branch = $library->branch($studio->term($parent), $terms);
    $check(in_array($category, $branch, true) && in_array($parent, array_column($terms, 'id'), true), 'Nested categories');
    $check(!in_array($tag, array_column($library->terms(null, $first, null), 'id'), true), 'Hidden term leak');
    $discussion->submit($id, $first, 0, 'Reader', 'Good advice.');
    $comment = (int)$db->fetchOne($sql->select('comment','id')->where('post_id = ?', $id));
    $check($discussion->approved($id, $first) === [], 'Pending comment');
    $studio->moderate($comment, 'approved');
    $studio->reply($comment, 'Editor', 'Thank you.');
    $check(count($discussion->approved($id, $first)) === 2, 'Approved discussion');
    $studio->moderate($comment, 'rejected');
    $check($discussion->approved($id, $first) === [], 'Hidden parent');
    $payload = ['format'=>'kramkit-blog','version'=>1,'terms'=>[], 'posts'=>[
        ['id'=>700,'title'=>"$prefix A",'slug'=>"$prefix-a",'related_ids'=>[701]],
        ['id'=>701,'title'=>"$prefix B",'slug'=>"$prefix-b"]
    ]];
    $check($archive->import($payload)['posts_new'] === 2 && !$studio->bySlug("$prefix-a"), 'Dry run');
    $archive->import($payload, true);
    $check($studio->bySlug("$prefix-a")['related_ids'] === [$studio->bySlug("$prefix-b")['id']], 'Import remapping');
    $check($archive->import($payload, true)['posts_new'] === 0, 'Repeat import');
    $studio->delete($id, 4);
    $check(!$studio->post($id) && !$studio->revisions($id) && !$db->fetchOne(
        $sql->select('comment','id')->where('post_id = ?', $id)
    ), 'Deletion cleanup');
} finally {
    $db->rollBack();
}

// Test failing transactions separately so one rejected write cannot taint the next transaction.
foreach (['conflict','cycle','duplicate','invalid schedule','import rollback'] as $case) {
    $db->beginTransaction();
    try {
        $id = $studio->save(['title' => $prefix], 'Test');
        $term = $studio->saveTerm(['kind'=>'category','name'=>$prefix]);
        try {
            match ($case) {
                'conflict' => $studio->save(['id'=>$id,'title'=>$prefix,'version'=>0], 'Test'),
                'cycle' => $studio->saveTerm(['id'=>$term,'kind'=>'category','name'=>$prefix,'parent_id'=>$term]),
                'duplicate' => $studio->save(['title'=>$prefix], 'Test'),
                'invalid schedule' => $studio->save(['title'=>$prefix,'publish_at'=>'2026-02-31'], 'Test'),
                'import rollback' => $archive->import(['format'=>'kramkit-blog','version'=>1,'terms'=>[], 'posts'=>[
                    ['id'=>801,'title'=>"$prefix C",'slug'=>"$prefix-c"],
                    ['id'=>802,'title'=>"$prefix D",'slug'=>"$prefix-d",'status'=>'unknown']
                ]], true)
            };
            $check(false, 'Accepted ' . $case);
        } catch (LocalizedException) {
            $check(true, $case);
        }
    } finally {
        $db->rollBack();
    }
}
$check(!$studio->count(['q'=>$prefix]), 'Fixture cleanup');
echo "$checks integration checks passed. Test records rolled back.\n";
