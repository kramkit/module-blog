<?php
declare(strict_types=1);

use Magento\Framework\App\{Bootstrap, State};
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponent\ContextFactory;
use Magento\Framework\View\Result\PageFactory;
use Magento\Framework\Validation\ValidationException;
use Magento\PageBuilder\Model\Config as PageBuilderConfig;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Ui\Component\Wrapper\UiComponent;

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
$om->get(StoreManagerInterface::class)->setCurrentStore(0);
if (!class_exists(PageBuilderConfig::class) || !$om->get(PageBuilderConfig::class)->isEnabled()) {
    throw new RuntimeException('Enable Magento Page Builder to run the Admin form checks.');
}
$checks = 0;
$check = static function (bool $ok, string $test) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException('Failed ' . $test);
    }
    ++$checks;
};
$type = $om->get(PageBuilderConfig::class)->getContentTypes()['kramkit-articles'] ?? [];
$handle = $type['form'] ?? '';
$check($handle === 'pagebuilder_kramkit_articles_form', 'registered form name');
$source = $handle . '_data_source';

// The modal requests a layout handle by form namespace and binds to a provider with this suffix.
$page = $om->get(PageFactory::class)->create();
$page->addHandle(['default', $handle]);
$layout = $page->getLayout();
$block = $layout->getBlock($handle);
$check($block instanceof UiComponent, 'Admin form layout block');
$context = $om->get(ContextFactory::class)->create(['namespace' => $handle, 'pageLayout' => $layout]);
$form = $om->get(UiComponentFactory::class)->create($handle, null, ['context' => $context]);
$check($form->getContext()->getDataProvider()->getName() === $source, 'Page Builder provider name');
$markup = $block->toHtml();
$dom = new DOMDocument();
$dom->loadHTML($markup, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
$script = (new DOMXPath($dom))->query('//script[@type="text/x-magento-init"]')->item(0);
$check($script !== null, 'rendered form initialization');
$config = json_decode($script->textContent, true, 512, JSON_THROW_ON_ERROR)['*']['Magento_Ui/js/core/app'];
$children = $config['components'][$handle]['children'];
$check(isset($children[$source]) && $config['types'][$handle]['provider'] === $handle . '.' . $source,
    'form and provider binding');
$check($config['types']['dataSource']['component'] === 'Magento_PageBuilder/js/form/provider',
    'Page Builder save events');
$fields = $children[$handle]['children']['article_options']['children'];
$check(in_array('path', array_column($fields['selection']['config']['options'], 'value'), true),
    'reading path selection');
foreach (['article_id', 'article_ids', 'selection', 'term_id', 'limit'] as $name) {
    $check(($fields[$name]['dataScope'] ?? '') === $name, 'form field ' . $name);
}
$modes = array_column($fields['selection']['config']['options'], 'value');
foreach (KramKit\Blog\Model\Widget\Type::cases() as $mode) {
    $check(in_array($mode->value, $modes, true), 'registered mode ' . $mode->value);
}
$rules = $fields['article_ids']['config']['validation'];
$check(!empty($rules['required-entry']) && !empty($rules['kramkit-reading-order']), 'reading order validation');
foreach (['article_id', 'article_ids', 'term_id', 'limit'] as $name) {
    $check(($fields[$name]['config']['component'] ?? '') === 'KramKit_Blog/js/pagebuilder/selection-field',
        'selection visibility for ' . $name);
}

// Validate the surrounding stage markup too. The CMS checks the complete page when saving.
$validator = $om->get('DefaultWYSIWYGValidator');
$placement = '<div data-content-type="row" data-background-lazy-load="">'
    . '<div data-content-type="column" data-background-lazy-load="1">'
    . '<div data-content-type="kramkit-articles" data-appearance="default" data-selection="path" '
    . 'data-article-id="18" data-article-ids="18,7,23" data-limit="3" data-term="0" data-element="main">'
    . '{{widget type="KramKit\Blog\Block\Placement" selection="path" article_ids="18,7,23"}}'
    . '</div></div></div>';
$validator->validate($placement);
$rejected = false;
try {
    $validator->validate('<div data-unknown-placement-option="1"></div>');
} catch (ValidationException) {
    $rejected = true;
}
$check($rejected, 'unregistered attributes still rejected');
echo "$checks Page Builder Admin checks passed.\n";
