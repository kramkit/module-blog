<?php
declare(strict_types=1);

use KramKit\Blog\Controller\Adminhtml\Post\{Save, Restore, Duplicate, Bulk};
use KramKit\Blog\Model\Studio;
use KramKit\Blog\Model\Database;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\{Bootstrap, State, RequestInterface};
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;

if (PHP_SAPI !== 'cli' || !in_array('--local', $argv, true) || !is_file(getcwd() . '/app/bootstrap.php')) {
    exit("Run from the root of a local development store with --local.\n");
}
require getcwd() . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$app = $om->get(State::class);
if ($app->getMode() !== State::MODE_DEVELOPER) {
    throw new RuntimeException('Run this test only on a development store.');
}
$app->setAreaCode('adminhtml');
$om->configure($om->get(ConfigLoaderInterface::class)->load('adminhtml'));
$studio = $om->get(Studio::class);
$connection = $om->get(Database::class)->db();
$slug = 'editor-check-' . bin2hex(random_bytes(6));
$request = $om->get(RequestInterface::class);
$permissions = new class implements AuthorizationInterface {
    public bool $publisher = false;
    public bool $blocks = false;

    public function isAllowed($resource, $privilege = null)
    {
        return $resource === 'KramKit_Blog::studio' || ($this->blocks && $resource === 'Magento_Cms::block')
            || ($this->publisher && $resource === 'KramKit_Blog::publish');
    }
};
$context = $om->create(Context::class, ['authorization' => $permissions]);
$submit = static function (string $controller, int $id, array $fields) use ($request, $om, $context): void {
    $request->setModuleName('kkblog')->setRouteName('kkblog')->setControllerName('post')->setMethod('POST');
    $request->setParam('id', $id)->setPostValue($fields);
    $om->create($controller, ['context' => $context])->execute();
};
$check = static function (bool $ok, string $test): void {
    if (!$ok) {
        throw new RuntimeException('Editorial check failed for ' . $test);
    }
};
$connection->beginTransaction();
try {
    $post = ['title' => 'An editorial test', 'body' => '<p>First version</p>', 'status' => 'draft',
        'slug' => $slug, 'version' => '0', 'store_ids' => ['0'], 'skus' => '"Tea, large", COFFEE'];
    $submit(Save::class, 0, compact('post'));
    $first = $studio->bySlug($slug);
    $check($first && $first['version'] === 1 && $first['skus'] === ['Tea, large','COFFEE'], 'draft creation');
    $id = $first['id'];
    $post['version'] = '1';
    $post['status'] = 'published';
    $post['body'] = '<p>Updated</p>';
    $submit(Save::class, $id, compact('post'));
    $check($studio->post($id)['status'] === 'draft', 'editor cannot publish');
    $permissions->publisher = true;
    $submit(Save::class, $id, compact('post'));
    $check($studio->post($id)['status'] === 'published' && $studio->post($id)['version'] === 2, 'publication');
    $permissions->publisher = false;
    $submit(Restore::class, $id, ['revision' => '1', 'version' => '2']);
    $check($studio->post($id)['version'] === 2, 'editor cannot restore over live content');
    $permissions->publisher = true;
    $submit(Restore::class, $id, ['revision' => '1', 'version' => '2']);
    $restored = $studio->post($id);
    $check($restored['version'] === 3 && $restored['status'] === 'draft'
        && $restored['body'] === $first['body'], 'restore as new revision');
    $submit(Duplicate::class, $id, []);
    $check($studio->count(['q' => $slug, 'status' => 'draft']) === 2, 'duplicate');
    $submit(Bulk::class, 0, ['operation' => 'review', 'selected' => [$id . ':3']]);
    $check($studio->post($id)['status'] === 'review', 'bulk transition');
    $submit(Bulk::class, 0, ['operation' => 'delete', 'selected' => [$id . ':4']]);
    $check($studio->post($id) !== null, 'publisher cannot delete without permission');
    $post['version'] = '4';
    $post['status'] = 'draft';
    $submit(Save::class, $id, compact('post') + ['visual_block' => 'walk.body']);
    $check($studio->post($id)['version'] === 4 && $studio->post($id)['visual_block'] === '', 'block binding requires access');
    $permissions->blocks = true;
    $submit(Save::class, $id, compact('post') + ['visual_block' => 'walk.body']);
    $check($studio->post($id)['visual_block'] === 'walk.body', 'CMS editor can link a block');
    $permissions->blocks = false;
    $post['version'] = '5';
    $post['visual_block'] = 'unauthorized';
    $submit(Save::class, $id, compact('post'));
    $check($studio->post($id)['visual_block'] === 'walk.body', 'ordinary edits preserve the block');
    $submit(Restore::class, $id, ['revision' => '1', 'version' => '6']);
    $check($studio->post($id)['visual_block'] === 'walk.body', 'restricted restore preserves the block');
    $permissions->blocks = true;
    $submit(Restore::class, $id, ['revision' => '1', 'version' => '7']);
    $check($studio->post($id)['visual_block'] === '', 'CMS editor can restore an unlinked revision');
} finally {
    $connection->rollBack();
}
$check($studio->count(['q' => $slug]) === 0, 'test cleanup');
echo "Editorial controller workflow passed with simulated role permissions. Test records rolled back.\n";
