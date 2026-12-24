<?php
declare(strict_types=1);

use KramKit\Blog\Block\View;
use KramKit\Blog\Model\{Database, Settings, Studio};
use KramKit\Blog\Model\Source\Selection;
use Magento\Cms\Api\BlockRepositoryInterface;
use Magento\Cms\Model\BlockFactory;
use Magento\Framework\App\{Bootstrap, State};
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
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
$om->configure($om->get(ConfigLoaderInterface::class)->load('frontend'));
$manager = $om->get(StoreManagerInterface::class);
$stores = array_keys(array_filter($manager->getStores(), static fn ($store) => $store->isActive()));
if (count($stores) < 2) {
    throw new RuntimeException('This test requires two active development store views.');
}
[$first, $second] = array_map('intval', $stores);
$manager->setCurrentStore($first);
$config = $om->get(MutableScopeConfigInterface::class);
foreach ([$first, $second, null] as $storeId) {
    $config->setValue('kramkit_blog/general/enabled', '1', ScopeInterface::SCOPE_STORE, $storeId);
}
$om->configure([Settings::class => ['arguments' => ['config' => ['instance' => MutableScopeConfigInterface::class]]]]);
$db = $om->get(Database::class)->db();
$studio = $om->get(Studio::class);
$layout = $om->get(LayoutInterface::class);
$view = $layout->createBlock(View::class);
$blocks = $om->get(BlockRepositoryInterface::class);
$prefix = 'visual-' . bin2hex(random_bytes(6));
$key = $prefix . '.guide';
$checks = 0;
$check = static function (bool $ok, string $test) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException('Failed ' . $test);
    }
    ++$checks;
};
$db->beginTransaction();
try {
    $post = ['title' => 'Coastal walks', 'slug' => $prefix, 'body' => '<p>Plain guide</p>', 'status' => 'draft'];
    $id = $studio->save($post, 'Test', $key);
    $saved = $studio->post($id);
    $check($studio->revision($id, 1)['visual_block'] === $key && $saved['visual_block'] === $key, 'bound revision');
    $check($view->visualBody($saved) === '', 'missing block fallback');
    $studio->save($saved, 'Test');
    $check($studio->post($id)['visual_block'] === $key, 'regular article save preserves the binding');
    foreach ([$first => 'North coast', $second => 'South coast'] as $store => $label) {
        $block = $om->get(BlockFactory::class)->create()->setData([
            'title' => $label, 'identifier' => $key, 'is_active' => 1,
            'content' => '<p>' . $label . '</p>', 'store_id' => [$store], 'stores' => [$store]
        ]);
        $blocks->save($block);
    }
    $check(str_contains($view->visualBody($saved), 'North coast'), 'first scoped body');
    $manager->setCurrentStore($second);
    $check(str_contains($view->visualBody($saved), 'South coast'), 'second scoped body');
    $block->setIsActive(false);
    $blocks->save($block);
    $check($view->visualBody($saved) === '', 'disabled block fallback');
    $manager->setCurrentStore($first);
    foreach (["bad\nname", '0', str_repeat('a', 256)] as $invalid) {
        try {
            $studio->save($studio->post($id), 'Test', $invalid);
            $check(false, 'invalid block identifier accepted');
        } catch (LocalizedException) {
            $check($studio->post($id)['version'] === 2, 'invalid identifier rejected before save');
        }
    }
    $studio->save($studio->post($id), 'Test', '');
    $check($studio->post($id)['visual_block'] === '' && $studio->post($id)['body'] === $post['body'], 'unlink');
    $component = json_decode(file_get_contents(__DIR__ . '/../etc/hyva_cms/components.json'), true, 512, JSON_THROW_ON_ERROR)['kramkit_blog'];
    $check($component['content']['placement_mode']['options'] === Selection::class, 'shared option source');
    $render = static function (string $mode) use ($layout, $component): string {
        return $layout->createBlock(Template::class)->setTemplate($component['template'])
            ->setPlacementMode($mode)->setArticleId(4)->setTermId(7)->setArticleIds('4,2')
            ->setHeading('Trail <map>')->toHtml();
    };
    foreach ($om->get(Selection::class)->toOptionArray() as $option) {
        $mode = $option['value'];
        $html = $render($mode);
        $check(str_contains($html, 'data-kkblog-selection') && str_contains($html, '=' . $mode)
            && !str_contains($html, '<map>'), 'component output ' . $mode);
    }
    $check(!str_contains($render('unknown'), 'data-kkblog-selection'), 'unknown display type');
    foreach ([$second, $first] as $storeId) {
        $manager->setCurrentStore($storeId);
        $base = $manager->getStore()->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_LINK);
        foreach (['path' => 'strip', 'shop' => 'widget'] as $mode => $endpoint) {
            $check(str_contains($render($mode), 'data-kkblog-selection="' . $base . 'kkblog/index/' . $endpoint),
                "scope after switching stores for $mode");
        }
    }
} finally {
    $db->rollBack();
}
echo "$checks visual content checks passed. Test records rolled back.\n";
