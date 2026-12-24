<?php
declare(strict_types=1);

namespace Magento\Framework\Data {
    interface OptionSourceInterface
    {
        public function toOptionArray();
    }
}

namespace {
    if (PHP_SAPI !== 'cli') {
        exit;
    }
    use KramKit\Blog\Model\Designs;
    use KramKit\Blog\Model\Source\Design;

    require __DIR__ . '/../Model/Designs.php';
    require __DIR__ . '/../Model/Source/Design.php';

    function __(string $phrase, string|int ...$arguments): string
    {
        foreach ($arguments as $index => $argument) {
            $phrase = str_replace('%' . ($index + 1), (string)$argument, $phrase);
        }
        return $phrase;
    }

    /** Minimal storefront block and URL fixture. The test renders the actual PHTML. */
    final class DesignFixture
    {
        public function __construct(private readonly array $data)
        {
        }

        public function dataSet(): array
        {
            return $this->data;
        }

        public function visualBody(array $article): string
        {
            return '';
        }

        public function links(): self
        {
            return $this;
        }

        public function home(): string
        {
            return '/blog/';
        }

        public function post(array $post): string
        {
            return $this->home() . $post['slug'] . '/';
        }

        public function term(array $term): string
        {
            return $this->home() . $term['kind'] . '/' . $term['slug'] . '/';
        }

        public function path(string $path): string
        {
            return $this->home() . $path . '/';
        }

        public function image(string $path): string
        {
            return $path === '' ? '' : '/media/' . $path;
        }

        public function formatDate(DateTimeImmutable $date, int $format): string
        {
            return $date->format('M j, Y');
        }

        public function escapeHtml(string $value): string
        {
            return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        public function escapeHtmlAttr(string $value): string
        {
            return $this->escapeHtml($value);
        }

        public function escapeUrl(string $value): string
        {
            return $this->escapeHtml($value);
        }

        public function getChildHtml(string $child): string
        {
            return $child === 'subscriptions' ? '<aside id="subscriptions">Subscribe</aside>' : '';
        }

        public function getUrl(string $path): string
        {
            return '/' . $path;
        }

        public function getBlockHtml(string $name): string
        {
            return $name === 'formkey' ? '<input type="hidden" name="form_key" value="example">' : '';
        }
    }

    function check(bool $result, string $message): void
    {
        if (!$result) {
            throw new RuntimeException($message);
        }
    }

    function render(array $data): DOMXPath
    {
        $block = new DesignFixture($data);
        ob_start();
        try {
            include __DIR__ . '/../view/frontend/templates/view.phtml';
            $html = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $dom = new DOMDocument();
        $dom->loadHTML('<!doctype html><meta charset="utf-8"><main>' . $html . '</main>', LIBXML_NOERROR);
        return new DOMXPath($dom);
    }

    function values(DOMXPath $xpath, string $selector): array
    {
        return array_map(static fn (DOMNode $node): string => trim($node->nodeValue), iterator_to_array(
            $xpath->query($selector)
        ));
    }

    $designs = Designs::all();
    $keys = array_keys($designs);
    $options = (new Design())->toOptionArray();
    check(count($keys) === 28, 'The layout catalog must contain 28 layouts');
    check(array_column($options, 'value') === $keys, 'Admin options must match the layout catalog');
    check(array_slice($keys, 0, 3) === ['journal', 'grid', 'list'], 'Existing keys must retain their values');
    check(count(array_unique(array_column($options, 'label'))) === count($keys), 'Layout labels must be unique');
    check(Designs::resolve('invalid" onclick="') === Designs::resolve('journal'), 'Invalid layout must fall back');

    $posts = [];
    for ($index = 1; $index <= 13; $index++) {
        $posts[] = [
            'id' => $index, 'slug' => 'article-' . $index, 'title' => 'Café & design <' . $index . '>',
            'excerpt' => 'Photographs and field notes for international readers.',
            'image' => $index % 2 === 0 ? 'sample.jpg' : '', 'image_alt' => 'Hills & fields',
            'authors' => [31], 'categories' => [32], 'tags' => [], 'featured' => $index === 1,
            'publish_at' => '2025-03-01 10:00:00', 'minutes' => 3, 'likes' => 0,
            'series' => [], 'body' => '<h2 id="land">Landscape</h2><p>Cover story.</p>',
            'toc' => [['id' => 'land', 'text' => 'Landscape', 'level' => 2]],
        ];
    }
    $category = [
        'id' => 32, 'kind' => 'category', 'name' => 'Field guides', 'slug' => 'guides',
        'parent_id' => 0, 'link' => '', 'image' => '',
    ];
    $data = [
        'title' => 'Patterns', 'home' => 'Patterns', 'intro' => '', 'post' => null, 'term' => null,
        'archive' => '', 'archives' => ['2025-03' => 13], 'feed' => true, 'engagement' => true,
        'terms' => [['id' => 31, 'kind' => 'author', 'name' => 'Naomi', 'slug' => 'naomi'], $category],
        'q' => '', 'sort' => 'latest', 'page' => 1, 'pages' => 3, 'current' => '/blog/',
        'items' => $posts, 'total' => 39, 'canonical' => '/blog/', 'share' => true,
        'series' => [], 'products' => [], 'previous' => null, 'next' => null, 'related' => [],
        'discussion' => true, 'comments' => [],
    ];
    $css = file_get_contents(__DIR__ . '/../view/frontend/web/css/blog.css');
    $articleLinks = array_map(static fn (array $post): string => '/blog/' . $post['slug'] . '/', $posts);
    $cardLinks = '//article[@data-card]//*[self::h2 or self::h3]/a/@href';

    foreach ($designs as $key => $design) {
        $listing = render($data + ['layout' => $key]);
        check(values($listing, '//*[@data-kk-blog]/@data-edition') === [$key], 'Wrong listing edition for ' . $key);
        check(values($listing, '//h1') === ['Patterns'], 'Missing primary heading for ' . $key);
        check(values($listing, $cardLinks) === $articleLinks, 'Article order or coverage changed for ' . $key);
        check(values($listing, '//article[@data-card]//*[self::h2 or self::h3]/a') === array_column($posts, 'title'),
            'Titles did not survive escaping for ' . $key);
        check(count(values($listing, '//*[@data-kk-save and @hidden]')) === count($posts),
            'Bookmark state changed for ' . $key);
        check(values($listing, '//a[@rel="next"]/@href') === ['/blog/?p=2'], 'Paging URL changed for ' . $key);
        check(values($listing, '//*[@id="subscriptions"]') === ['Subscribe'], 'Listing subscriptions missing');

        if (!in_array($key, ['journal', 'grid', 'list'], true)) {
            check(str_contains($css, '[data-edition="' . $key . '"]'), 'No stylesheet for ' . $key);
            $spreads = Designs::spreads($posts, $design['cards']);
            $entries = array_merge(...$spreads);
            check(values($listing, '//article/@data-card') === array_column($entries, 'style'),
                'Listing did not use the design sequence for ' . $key);
            $imageEntries = array_filter($entries, static fn (array $entry): bool => Designs::hasMedia($entry['style']));
            $hasImage = array_filter($imageEntries, static fn (array $entry): bool => $entry['post']['image'] !== '');
            check(count(values($listing, '//article[@data-card]//img')) === count($hasImage),
                'Unexpected media in ' . $key);
            check(count(values($listing, '//img[@fetchpriority="high"]')) === ($hasImage ? 1 : 0),
                'Wrong number of priority images in ' . $key);
        }

        $detail = render(array_replace($data, [
            'layout' => $key, 'post' => $posts[1], 'title' => $posts[1]['title'],
            'products' => [['url' => '/field-jacket.html?source=blog', 'image' => '', 'name' => 'Field jacket', 'price' => '']],
            'related' => [$posts[2]],
        ]));
        check(values($detail, '//*[@data-cover]/@data-cover') === [$design['cover']], 'Wrong cover for ' . $key);
        check(values($detail, '//h1') === [$posts[1]['title']], 'Wrong article heading for ' . $key);
        check(values($detail, '//img[@fetchpriority="high"]/@alt') === ['Hills & fields'], 'Cover image lost alternative text');
        check(values($detail, '//*[@data-kk-reading]//h2/@id') === ['land'], 'Article body missing');
        check(values($detail, '//*[@aria-labelledby="kkb-toc-heading"]//a/@href') === ['#land'], 'Section navigation missing');
        check(values($detail, '//*[@aria-labelledby="kkb-products-heading"]//a/@href') === ['/field-jacket.html?source=blog'],
            'Product link lost its storefront URL');
        check(values($detail, $cardLinks) === [$articleLinks[2]], 'Related article changed');
        check(values($detail, '//*[@id="subscriptions"]') === ['Subscribe'], 'Article subscriptions missing');
    }

    $listing = render(array_replace($data, [
        'layout' => 'journal', 'term' => $category, 'title' => $category['name'], 'q' => 'Café & design',
        'sort' => 'oldest', 'page' => 2, 'current' => '/blog/category/guides/', 'items' => [$posts[1]],
    ]));
    check(values($listing, '//h1') === [$category['name']], 'Category heading missing');
    check(values($listing, $cardLinks) === [$articleLinks[1]], 'Search must retain the result');
    check(values($listing, '//*[contains(@class,"kkb-lead")]') === [], 'Journal must not promote a filtered result');
    check(values($listing, '//a[@rel="next"]/@href') === ['/blog/category/guides/?q=Caf%C3%A9%20%26%20design&sort=oldest&p=3'],
        'Paginated search must preserve query and order');

    $empty = render(array_replace($data, ['layout' => 'mosaic', 'items' => [], 'q' => 'No matches', 'pages' => 1]));
    check(values($empty, '//*[contains(@class,"kkb-empty")]//h2') === ['No results for “No matches”'],
        'Empty search must offer a useful message');

    fwrite(STDOUT, "Verified admin options, listings and article markup for 28 storefront layouts.\n");
}
