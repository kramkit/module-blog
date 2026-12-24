<?php
declare(strict_types=1);

use KramKit\Blog\Block\Placement;
use KramKit\Blog\Controller\Index\Widget;
use KramKit\Blog\Model\{Catalog, Database, Settings, Studio};
use KramKit\Blog\Model\Merchandising\Matches;
use KramKit\Blog\Model\Widget\{Content, Type};
use Magento\Customer\Model\Session;
use Magento\Framework\App\{Bootstrap, State};
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Store\Model\{ScopeInterface, StoreManagerInterface};
use Magento\Widget\Model\Template\Filter;
use Magento\Widget\Model\Widget as WidgetConfig;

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
$stores = array_values(array_filter($manager->getStores(), static fn ($store) => $store->isActive()));
if (!$stores) {
    throw new RuntimeException('An active development store view is required.');
}
$store = (int)$stores[0]->getId();
$manager->setCurrentStore($store);
$config = $om->get(MutableScopeConfigInterface::class);
$setting = static function (string $path, string $value) use ($config, $manager): void {
    $id = (int)$manager->getStore()->getId();
    $config->setValue('kramkit_blog/' . $path, $value, ScopeInterface::SCOPE_STORE, $id);
    $config->setValue('kramkit_blog/' . $path, $value, ScopeInterface::SCOPE_STORE);
};
foreach (['general/enabled' => '1', 'general/route' => 'field-notes', 'reading/search' => '1', 'reading/feed' => '1',
    'reading/comments' => '1', 'reading/products' => '1', 'reading/auto_products' => '0',
    'attribution/enabled' => '0'] as $path => $value) {
    $setting($path, $value);
}
$om->configure([Settings::class => ['arguments' => ['config' => ['instance' => MutableScopeConfigInterface::class]]]]);
$session = $om->get(Session::class);
$session->setCustomerGroupId(0);
$studio = $om->get(Studio::class);
$sql = $om->get(Database::class);
$db = $sql->db();
$prefix = 'widgets-' . bin2hex(random_bytes(6));
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException('Failed ' . $label);
    }
    ++$checks;
};

$render = static function (string $widget, array $params = [], ?Content $content = null) use ($om, $check): string {
    $request = $om->create(Request::class);
    $request->setParams(['widget' => $widget] + $params);
    $response = $om->create(Response::class);
    $response->setHeader('Cache-Control', 'public, s-maxage=300', true);
    $arguments = ['request' => $request];
    if ($content !== null) {
        $arguments['content'] = $content;
    }
    $om->create(Widget::class, $arguments)->execute()->renderResult($response);
    $directives = array_map('trim', explode(',', $response->getHeader('Cache-Control')->getFieldValue()));
    $check($response->getMetadata('NotCacheable') === true && in_array('private', $directives, true)
        && in_array('no-store', $directives, true) && in_array('max-age=0', $directives, true)
        && !in_array('public', $directives, true), "$widget private response");
    $check($response->getHeader('Content-Type')->getFieldValue() === 'text/html; charset=UTF-8'
        && $response->getHeader('X-Content-Type-Options')->getFieldValue() === 'nosniff'
        && $response->getHeader('X-Robots-Tag')->getFieldValue() === 'noindex'
        && $response->getHeader('X-KramKit-Content')->getFieldValue() === 'articles', "$widget fragment headers");
    $body = (string)$response->getBody();
    $check($body === '' || str_contains($body, 'kkb-strip kkb-widget'), "$widget fragment root");
    return $body;
};

$db->beginTransaction();
try {
    $taxon = static function (string $kind, string $name, array $data = []) use ($studio, $prefix, $store): int {
        return $studio->saveTerm($data + ['kind' => $kind, 'name' => $name, 'slug' => "$prefix-$kind",
            'store_ids' => [$store]]);
    };
    $parent = $taxon('category', 'Hiking');
    $child = $taxon('category', 'Waterfront', ['parent_id' => $parent, 'slug' => "$prefix-waterfront"]);
    $tag = $taxon('tag', 'Désert');
    $privateTag = $taxon('tag', 'Group-only topic', ['slug' => "$prefix-hidden-topic"]);
    $disabledTag = $taxon('tag', 'Disabled topic', ['enabled' => false, 'slug' => "$prefix-disabled-topic"]);
    $series = $taxon('series', 'Trail School', ['description' => 'Plan your first trip.']);
    $author = $taxon('author', 'Inez Álvarez', ['description' => 'A guide to the river.']);
    $base = [
        'store_ids' => [$store], 'status' => 'published', 'body' => '<p>Mountain trail</p>',
        'categories' => [$child], 'tags' => [$tag, $disabledTag], 'series' => [$series], 'authors' => [$author]
    ];
    $save = static function (string $suffix, string $title, array $data = []) use ($studio, $prefix, $base): int {
        return $studio->save($data + ['title' => $title, 'slug' => "$prefix-$suffix"] + $base, 'Widget test');
    };
    $publicationDate = gmdate('Y-m-d H:i:s', time() - 3);
    $first = $save('first', 'First Reykjavík walk', ['part' => 1,
        'publish_at' => $publicationDate, 'skus' => ["$prefix-missing"]]);
    $second = $save('second', 'Second river walk', ['featured' => true, 'part' => 2,
        'publish_at' => gmdate('Y-m-d H:i:s', time() - 4), 'image' => 'https://example.com/river.jpg',
        'image_alt' => 'A river and bridge']);
    $private = $save('hidden', 'Group article', ['group_ids' => [1], 'tags' => [$privateTag], 'featured' => true,
        'skus' => ["$prefix-missing"]]);
    $future = $save('future', 'Scheduled article', ['publish_at' => gmdate('Y-m-d H:i:s', time() + 86400)]);
    $expired = $save('expired', 'Expired article', ['publish_at' => gmdate('Y-m-d H:i:s', time() - 172800),
        'expire_at' => gmdate('Y-m-d H:i:s', time() - 86400)]);
    $draft = $save('draft', 'Draft article', ['status' => 'draft']);
    $db->update($sql->table('post'), ['views' => 100], ['id = ?' => $second]);

    $ids = implode(',', [$second, $future, $private, $expired, $draft, $first]);
    $parameters = [
        'hero' => ['term_id' => $parent], 'headlines' => ['term_id' => $parent], 'series' => ['term_id' => $series],
        'curated' => ['article_ids' => $ids], 'author' => ['term_id' => $author], 'shop' => ['article_id' => $first]
    ];
    $widgetConfig = $om->get(WidgetConfig::class);
    $filter = $om->create(Filter::class);
    $check($widgetConfig->getWidgetByClassType(Placement::class) !== null, 'existing widget type');
    foreach (Type::cases() as $type) {
        $name = $type->value;
        $class = 'KramKit\\Blog\\Block\\Widget\\' . $type->name;
        $definition = $widgetConfig->getWidgetByClassType($class);
        $check(($definition['parameters']['template']['values']['default']['value'] ?? null)
            === 'KramKit_Blog::widget/placement.phtml', "$name registered with layout template");
        $args = '';
        foreach ($parameters[$name] ?? [] as $key => $value) {
            $args .= ' ' . $key . '="' . $value . '"';
        }
        $widget = $filter->filter('{{widget type="' . $class . '"' . $args . '}}');
        $check(str_contains($widget, 'data-kkblog-selection') && str_contains($widget, 'widget=' . $name)
            && str_contains($widget, 'css/widgets.css') && str_contains($widget, 'js/selection.js')
            && !str_contains($widget, 'Reykjavík') && !str_contains($widget, 'Group article'), "$name CMS placement shell");
    }
    $check(trim($filter->filter('{{widget type="KramKit\Blog\Block\Widget\Series"}}')) === '',
        'incomplete CMS placement');

    $hero = $render('hero', ['term_id' => $parent, 'title' => 'A & B <test>']);
    $check(str_contains($hero, "$prefix-second") && str_contains($hero, 'A &amp; B &lt;test&gt;')
        && !str_contains($hero, '<test>') && str_contains(html_entity_decode($hero, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'alt="A river and bridge"'), 'featured hero and escaped heading');
    $check(str_contains($render('hero', ['article_id' => $first]), 'First Reykjavík walk'), 'explicit hero pin');
    $check($render('hero', ['article_id' => $private]) === '', 'private hero pin');
    $headlines = $render('headlines', ['term_id' => $parent, 'limit' => 1]);
    $check(str_contains($headlines, "$prefix-first") && !str_contains($headlines, "$prefix-second"), 'latest headline limit');
    $check(str_contains($render('headlines', ['selection' => 'popular', 'term_id' => $parent, 'limit' => 1]), "$prefix-second"),
        'popular headline selection');
    $sequence = $render('series', ['term_id' => $series]);
    $check(str_contains($sequence, 'Trail School') && str_contains($sequence, '<ol')
        && str_contains($sequence, "$prefix-first") && str_contains($sequence, "$prefix-second")
        && strpos($sequence, "$prefix-first") < strpos($sequence, "$prefix-second")
        && !str_contains($sequence, "$prefix-hidden"), 'series part order and audience');
    $check($render('series', ['term_id' => $author]) === '', 'typed series ID');
    $check(str_contains($render('author', ['term_id' => $author]), 'Inez Álvarez')
        && $render('author', ['term_id' => $series]) === '', 'author spotlight and typed author ID');

    $cards = $render('curated', ['article_ids' => $ids]);
    $check(str_contains($cards, "$prefix-second") && str_contains($cards, "$prefix-first")
        && strpos($cards, "$prefix-second") < strpos($cards, "$prefix-first")
        && !str_contains($cards, "$prefix-hidden") && !str_contains($cards, "$prefix-future")
        && !str_contains($cards, "$prefix-expired") && !str_contains($cards, "$prefix-draft"), 'curated order and publication state');
    $session->setCustomerGroupId(1);
    $check(str_contains($render('curated', ['article_ids' => $ids]), "$prefix-hidden"), 'authorized audience');
    $session->setCustomerGroupId(0);
    $check($render('curated', ['article_ids' => (string)$private]) === '', 'no cross-audience fragment reuse');

    $categories = $render('categories', ['limit' => 24]);
    $check(str_contains($categories, "/category/$prefix-category") && str_contains($categories, "/category/$prefix-waterfront"),
        'category navigation hierarchy');
    $topics = html_entity_decode($render('topics', ['limit' => 24]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $check(str_contains($topics, 'Désert') && str_contains($topics, '2 articles')
        && !str_contains($topics, 'Group-only topic') && !str_contains($topics, 'Disabled topic'), 'topic visibility and counts');
    $check(str_contains($render('archive'), '/archive/' . substr($publicationDate, 0, 7)), 'monthly archive links');
    $search = $render('search');
    $check(str_contains($search, 'name="q"') && str_contains($search, 'method="get"')
        && str_contains($search, '/field-notes/'), 'search form and store route');
    $check(str_contains($render('feed'), '/field-notes/feed'), 'RSS link and store route');

    $comment = static function (int $post, string $status, string $text, int $parentId = 0) use ($db, $sql, $store): int {
        $db->insert($sql->table('comment'), ['post_id' => $post, 'store_id' => $store,
            'name' => 'Reader', 'body' => $text, 'status' => $status, 'parent_id' => $parentId,
            'created_at' => gmdate('Y-m-d H:i:s')]);
        return (int)$db->lastInsertId($sql->table('comment'));
    };
    $visibleId = $comment($first, 'approved', 'The river & <bridge>');
    $pending = $comment($second, 'pending', 'Pending root');
    $comment($second, 'approved', 'Approved reply on pending root', $pending);
    $comment($private, 'approved', 'Group-only discussion');
    $comments = $render('discussion', ['limit' => 12]);
    $check(str_contains($comments, 'The river &amp; &lt;bridge&gt;') && str_contains($comments, "#kkb-comment-$visibleId")
        && !str_contains($comments, 'Pending root') && !str_contains($comments, 'Approved reply')
        && !str_contains($comments, 'Group-only discussion'), 'moderation, audience and comment anchor');

    $check($render('shop', ['article_id' => $first]) === '', 'real catalog ignores missing SKUs');
    // Keep catalog fixtures independent of indexing and permanent product data.
    $catalog = new class extends Catalog {
        public function __construct()
        {
        }

        public function products(array $skus): array
        {
            foreach ($skus as $sku) {
                if (str_ends_with($sku, '-auto')) {
                    return [['id' => 101, 'name' => 'River map & guide', 'image' => '/media/map.png',
                        'url' => '/river-map.html', 'price' => '$20.00']];
                }
            }
            return [];
        }
    };
    $matches = $om->create(Matches::class, ['catalog' => $catalog]);
    $matches->replace($first, [$store => ["$prefix-auto"]]);
    $matches->replace($private, [$store => ["$prefix-auto"]]);
    $content = $om->create(Content::class, ['matches' => $matches]);
    $check($render('shop', ['article_id' => $first], $content) === '', 'automatic match setting');
    $setting('reading/auto_products', '1');
    $products = $render('shop', ['article_id' => $first], $content);
    $check(str_contains($products, 'River map &amp; guide') && str_contains($products, '/river-map.html')
        && str_contains($products, '$20.00'), 'automatic matches and product links');
    $setting('attribution/enabled', '1');
    $check(str_contains($render('shop', ['article_id' => $first], $content), "/kkblog/index/visit?article=$first&amp;product=101"),
        'attribution visit link');
    $check($render('shop', ['article_id' => $private], $content) === '', 'restricted shopping guide');
    $session->setCustomerGroupId(1);
    $check(str_contains($render('shop', ['article_id' => $private], $content), 'River map &amp; guide'),
        'authorized shopping guide');
    $session->setCustomerGroupId(0);

    $batch = static function (mixed $payload, array $extras = []) use ($om, $check): array {
        $request = $om->create(Request::class);
        $request->setParams(['batch' => $payload] + $extras);
        $response = $om->create(Response::class);
        $om->create(Widget::class, ['request' => $request])->execute()->renderResult($response);
        $check($response->getMetadata('NotCacheable') === true
            && str_contains($response->getHeader('Cache-Control')->getFieldValue(), 'no-store')
            && $response->getHeader('Content-Type')->getFieldValue() === 'application/json; charset=UTF-8'
            && $response->getHeader('X-KramKit-Content')->getFieldValue() === 'widgets', 'private widget batch');
        return json_decode($response->getBody(), true, 4, JSON_THROW_ON_ERROR);
    };
    $query = json_encode([
        ['widget' => 'hero', 'article_id' => $private], ['widget' => 'search'], ['widget' => 'unknown'],
        ['widget' => 'curated', 'article_ids' => $ids], ['widget' => 'feed']
    ], JSON_THROW_ON_ERROR);
    $fragments = $batch($query);
    $check(count($fragments) === 5 && $fragments[0] === '' && $fragments[1] === $search && $fragments[2] === ''
        && $fragments[3] === $cards && $fragments[4] !== '', 'ordered batch, access rules and identical markup');
    $session->setCustomerGroupId(1);
    $check(str_contains($batch($query)[0], "$prefix-hidden"), 'private batch changes with the reader');
    $check(substr_count($batch($query, ['path_ids' => $ids])[5], 'data-step=') === 3, 'signed-in path in a batch');
    $session->setCustomerGroupId(0);
    $combined = $batch($query, ['path_ids' => $ids, 'path_title' => 'A & B <test>']);
    $check(array_slice($combined, 0, 5) === $fragments && substr_count($combined[5], 'data-step=') === 2
        && !str_contains($combined[5], "$prefix-hidden") && str_contains($combined[5], 'A &amp; B &lt;test&gt;'),
        'guest path keeps visibility, escapes the title and preserves widget order');
    foreach ([['path_ids' => '2,2'], ['path_ids' => [$first]], ['path_ids' => $ids, 'path_title' => []]] as $bad) {
        $check($batch($query, $bad)[5] === '', 'invalid companion does not affect the rest of the response');
    }
    foreach (['bad JSON', 'true', '[]', ['widget' => 'feed'], str_repeat(' ', 4097),
        json_encode(array_fill(0, 13, ['widget' => 'search']))] as $invalid) {
        $check($batch($invalid) === [], 'reject invalid or oversized batch');
    }

    $setting('reading/search', '0');
    $check(str_contains($render('search'), 'name="q"'), 'blog search independent of catalog search placement');
    foreach (['feed' => 'feed', 'discussion' => 'comments', 'shop' => 'products'] as $widget => $flag) {
        $setting('reading/' . $flag, '0');
        $check($render($widget, $parameters[$widget] ?? [], $content) === '', "$widget disabled per store");
    }
    foreach ([
        ['curated', ['article_ids' => "$first,$first"]], ['headlines', ['limit' => '999']],
        ['headlines', ['term_id' => ['1']]], ['headlines', ['term_id' => '1e2']],
        ['hero', ['article_id' => '-1']], ['hero', ['selection' => 'unknown']], ['custom', []]
    ] as [$widget, $params]) {
        $check($render($widget, $params) === '', "$widget invalid options");
    }
    $check($batch($query)[4] === '', 'feed disabled in grouped response');
    $setting('general/enabled', '0');
    $check($batch($query) === [], 'disabled store returns no grouped content');
    $check($render('archive') === '', 'store blog disabled');
    if (isset($stores[1])) {
        $manager->setCurrentStore((int)$stores[1]->getId());
        $setting('general/enabled', '1');
        $check($render('curated', ['article_ids' => $ids]) === '', 'article store isolation');
        $check($render('series', ['term_id' => $series]) === '', 'taxonomy store isolation');
        $manager->setCurrentStore($store);
    }
} finally {
    $db->rollBack();
}
$check(!$studio->bySlug("$prefix-first"), 'fixture cleanup');
echo "$checks widget checks passed. Test records rolled back.\n";
