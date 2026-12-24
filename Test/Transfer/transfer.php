<?php
declare(strict_types=1);

use KramKit\Blog\Model\Content;
use KramKit\Blog\Model\Transfer\{Mapping, Source};

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__ . '/../../Model/Content.php';
foreach (['Feed', 'HtmlSource', 'Markdown', 'Mapping', 'Source', 'SourceAddress', 'StructuredSource'] as $model) {
    require __DIR__ . '/../../Model/Transfer/' . $model . '.php';
}

$source = new Source(new Content());
$read = static function (string $contents, string $extension, array $columns = [], string $delimiter = ',') use ($source): array {
    $filename = tempnam(sys_get_temp_dir(), 'archive');
    $path = $filename . '.' . $extension;
    rename($filename, $path);
    try {
        file_put_contents($path, $contents);
        return $source->read($path, $columns, $delimiter);
    } finally {
        unlink($path);
    }
};
$csv = $read("title,body\nCafé guide,<p>Text</p>\n", 'csv');
if ($csv['posts'][0]['status'] !== 'draft' || $csv['posts'][0]['slug'] !== 'cafe-guide') {
    throw new RuntimeException('CSV import failed.');
}
$wxr = <<<'XML'
<rss xmlns:wp="http://wordpress.org/export/1.2/" xmlns:content="http://purl.org/rss/1.0/modules/content/"
     xmlns:dc="http://purl.org/dc/elements/1.1/">
  <channel>
    <item>
      <title>Field notes</title>
      <wp:post_type>post</wp:post_type>
      <wp:post_name>field-notes</wp:post_name>
      <content:encoded><![CDATA[<p>Text</p>]]></content:encoded>
      <category domain="category" nicename="tea">Tea</category>
      <category domain="post_tag" nicename="travel">Travel</category>
      <dc:creator>Alex</dc:creator>
      <wp:postmeta><wp:meta_key>_thumbnail_id</wp:meta_key><wp:meta_value>42</wp:meta_value></wp:postmeta>
    </item>
    <item>
      <wp:post_type>attachment</wp:post_type><wp:post_id>42</wp:post_id>
      <wp:attachment_url>https://example.com/tea.jpg</wp:attachment_url>
    </item>
  </channel>
</rss>
XML;
$data = $read($wxr, 'xml');
$post = $data['posts'][0];
if (count($data['posts']) !== 1 || count($data['terms']) !== 3 || $post['body'] !== '<p>Text</p>'
    || $post['status'] !== 'draft' || $post['image'] !== 'https://example.com/tea.jpg'
    || $post['categories'] !== [1] || $post['tags'] !== [2] || $post['authors'] !== [3]) {
    throw new RuntimeException('WXR import failed.');
}
foreach (['<!DOCTYPE rss><rss/>','<rss><channel>','<html/>'] as $invalid) {
    try {
        $read($invalid, 'xml');
        throw new RuntimeException('Unsupported XML accepted.');
    } catch (InvalidArgumentException) {
        // Expected for every invalid source.
    }
}

$check = static function (bool $valid, string $message): void {
    if (!$valid) {
        throw new RuntimeException($message);
    }
};
$csvMapped = $read("\xEF\xBB\xBFHeadline;post_content;category;date\nMapped;A guide;Tea|Coffee;2025-01-02T03:04:05+02:00\n",
    'csv', ['Headline' => 'title'], ';');
$check($csvMapped['posts'][0]['title'] === 'Mapped'
    && $csvMapped['posts'][0]['publish_at'] === '2025-01-02 01:04:05'
    && $csvMapped['posts'][0]['categories'] === [1, 2], 'Mapped CSV columns and dates');

$rss = $read(<<<'XML'
<rss version="2.0" xmlns:dc="http://purl.org/dc/elements/1.1/">
  <channel><item><title>Brewing Guide</title><link>https://old.example/blog/brewing.html</link>
  <description><![CDATA[<p>A short description.</p>]]></description><category>Tea</category>
  <dc:creator>Alex</dc:creator><pubDate>Fri, 02 Jan 2026 10:30:00 +0100</pubDate>
  <enclosure url="https://old.example/images/cover.jpg" type="image/jpeg" length="5"/>
  </item></channel>
</rss>
XML, 'rss');
$check($rss['posts'][0]['slug'] === 'brewing' && $rss['posts'][0]['tags'] === [1]
    && $rss['posts'][0]['authors'] === [2] && $rss['posts'][0]['publish_at'] === '2026-01-02 09:30:00'
    && $rss['posts'][0]['image'] === 'https://old.example/images/cover.jpg', 'RSS metadata');

$atom = $read(<<<'XML'
<atom:feed xmlns:atom="http://www.w3.org/2005/Atom">
  <atom:author><atom:name>Françoise</atom:name></atom:author>
  <atom:entry><atom:title>Cooling Tea</atom:title><atom:id>tag:example.com,2026:1</atom:id>
    <atom:link href="https://example.com/cooling"/><atom:category term="Methods"/>
    <atom:updated>2026-01-03T10:00:00Z</atom:updated>
    <atom:content type="xhtml"><div xmlns="http://www.w3.org/1999/xhtml"><p>Use a cup.</p></div></atom:content>
  </atom:entry>
  <atom:entry><atom:title>Short note</atom:title><atom:id>tag:example.com,2026:2</atom:id></atom:entry>
</atom:feed>
XML, 'atom');
$check($atom['posts'][0]['slug'] === 'cooling' && str_contains($atom['posts'][0]['body'], '<p>Use a cup.</p>')
    && $atom['posts'][0]['authors'] === [2] && $atom['posts'][1]['body'] === '', 'Atom XHTML and inherited author');

$json = $read(<<<'JSON'
{"version":"https://jsonfeed.org/version/1.1","items":[{
  "id":"a","url":"https://example.com/tea","title":"Plain text","content_text":"<p>Text only</p>",
  "tags":["Tea"],"authors":[{"name":"Zoë"}],"date_published":"2026-01-04T10:00:00Z"
}]}
JSON, 'json');
$check($json['posts'][0]['status'] === 'draft' && $json['posts'][0]['body'] === '<p>&lt;p&gt;Text only&lt;/p&gt;</p>'
    && $json['terms'][1]['name'] === 'Zoë', 'JSON Feed text, taxonomy and dates');

$markdown = $read(<<<'MARKDOWN'
---
title: "Café guide"
authors: ["Zoë", "Alex"]
tags: Coffee|Brewing
publish_at: 2026-01-04
image: https://old.example/images/tea.jpg
canonical: https://old.example/blog/tea
---
## Cups

**Strong** notes and [link](https://old.example/blog/other).

- One
- Two

![Photo](https://old.example/images/tea.jpg)

<script>Literal HTML</script>
MARKDOWN, 'md');
$check($markdown['posts'][0]['authors'] === [3, 4] && $markdown['terms'][2]['name'] === 'Zoë',
    'Markdown author list');
$body = $markdown['posts'][0]['body'];
$check(str_contains($body, '<h2>Cups</h2>') && str_contains($body, '<strong>Strong</strong>')
    && str_contains($body, '<ul><li>One</li><li>Two</li></ul>')
    && str_contains($body, '&lt;script&gt;Literal HTML&lt;/script&gt;'), 'Markdown safe formatting');

$map = new Mapping();
$rewritten = $map->rewrite($markdown, $map->pairs(['https://old.example/blog/=https://new.example/guides/']),
    $map->pairs(['https://old.example/images/=https://cdn.example/tea/']), 2);
$post = $rewritten['posts'][0];
$check($post['canonical'] === 'https://new.example/guides/tea' && $post['image'] === 'https://cdn.example/tea/tea.jpg'
    && str_contains($post['body'], 'https://new.example/guides/other')
    && str_contains($post['body'], 'https://cdn.example/tea/tea.jpg')
    && $post['store_ids'] === [2] && $rewritten['terms'][0]['store_ids'] === [2], 'URL and store mapping');

foreach ([
    ["title,name\nDuplicate,Title\n", 'csv'],
    ["title,date\nInvalid,2026-03-01 tomorrow\n", 'csv'],
    ['<!DOCTYPE rss SYSTEM "file:///example"><rss><channel/></rss>', 'rss'],
    ["---\nauthor:\n  name: Alex\n---\n# Invalid", 'md'],
    ["# Invalid\n~~~php\nExample", 'md'],
    ['{"version":"https://jsonfeed.org/version/1.1","items":[{"id":"a","tags":[3]}]}', 'json']
] as [$bad, $format]) {
    try {
        $read($bad, $format);
        throw new RuntimeException('Invalid source accepted.');
    } catch (InvalidArgumentException|JsonException) {
        continue;
    }
}

$html = $read(<<<'HTML'
<!doctype html><html><head><title>Café and Tea</title>
<meta property="og:title" content="A Café Guide">
<meta name="description" content="Read over a cup">
<meta name="author" content="Zoë">
<meta property="article:published_time" content="2026-01-21T11:00:00+02:00">
<meta property="article:section" content="Drinks">
<meta property="article:tag" content="Coffee">
<meta property="article:tag" content="Brewing">
<meta property="og:image" content="https://images.example/cafe.jpg">
<meta property="og:image:alt" content="A cup">
<link rel="canonical" href="https://example.com/guides/cafe.html">
</head><body><nav>Menu</nav><main><article><h1>A Café Guide</h1>
<p>Have a <strong>café</strong>.</p><script>Discard</script><footer>Copyright</footer>
</article></main></body></html>
HTML, 'html');
$post = $html['posts'][0];
$check($post['title'] === 'A Café Guide' && $post['slug'] === 'cafe' && $post['meta_title'] === 'Café and Tea'
    && $post['excerpt'] === 'Read over a cup' && $post['publish_at'] === '2026-01-21 09:00:00'
    && $post['image_alt'] === 'A cup' && $post['tags'] === [2, 3] && $html['terms'][3]['name'] === 'Zoë'
    && !preg_match('/Discard|Copyright|Menu/', $post['body']) && str_contains($post['body'], '<strong>café</strong>'),
    'Standalone HTML article and metadata');

$jsonl = $read(<<<'JSONL'
{"title":"Brewing","body":"<p>First line</p>","tags":["Tea","Coffee"],"authors":"Zoë|Alex","status":"published"}
{"title":"Serving","slug":"serve","body":"<p>Second line</p>","part":2,"skus":["TEA-1"]}
JSONL, 'jsonl');
$check(count($jsonl['posts']) === 2 && $jsonl['posts'][0]['status'] === 'draft'
    && $jsonl['posts'][0]['authors'] === [3, 4] && $jsonl['posts'][1]['part'] === 2
    && $jsonl['posts'][1]['skus'] === ['TEA-1'], 'JSON Lines with separate drafts');

$wordpress = $read(<<<'JSON'
[{
  "id": 13, "type": "post", "slug": "rest-post", "status": "publish",
  "date_gmt": "2026-01-21T11:00:00", "link": "https://example.com/rest-post/",
  "title": {"rendered": "Tea &amp; Coffee"}, "content": {"rendered": "<p>Hello</p>"},
  "excerpt": {"rendered": "<p>Small &amp; useful</p>"},
  "_embedded": {
    "author": [{"name": "Zoë", "slug": "zoe"}],
    "wp:featuredmedia": [{"source_url": "https://images.example/tea.jpg", "alt_text": "Tea"}],
    "wp:term": [[{"taxonomy":"category","name":"Guide","slug":"field-guide"}], [{"taxonomy":"post_tag","name":"Tea"}]]
  }
}]
JSON, 'json');
$post = $wordpress['posts'][0];
$check($post['title'] === 'Tea & Coffee' && $post['status'] === 'draft' && $post['body'] === '<p>Hello</p>'
    && $post['excerpt'] === 'Small & useful' && $post['categories'] === [1] && $post['tags'] === [2]
    && $post['authors'] === [3] && $post['image_alt'] === 'Tea' && $wordpress['terms'][0]['slug'] === 'field-guide',
    'WordPress REST fields and embedded relationships');

$ghost = $read(<<<'JSON'
{"db":[{"meta":{"version":"6.0.0"},"data":{
  "posts":[{"id":"p1","type":"post","status":"published","slug":"ghost-guide","title":"A guide","html":"<p>Preserve HTML</p>",
    "feature_image":"https://images.example/guide.jpg","published_at":"2026-01-21 11:00:00",
    "canonical_url":"https://example.com/guide/","custom_excerpt":"Choose a kettle"},
    {"id":"p2","type":"page","title":"Skip this static page"}],
  "tags":[{"id":"t1","name":"First","slug":"first"},{"id":"t2","name":"Second","slug":"second"}],
  "users":[{"id":"u1","name":"Alex","slug":"alex"},{"id":"u2","name":"Zoë","slug":"zoe"}],
  "posts_tags":[{"post_id":"p1","tag_id":"t1","sort_order":2},{"post_id":"p1","tag_id":"t2","sort_order":1}],
  "posts_authors":[{"post_id":"p1","author_id":"u2"},{"post_id":"p1","author_id":"u1"}],
  "posts_meta":[{"post_id":"p1","feature_image_alt":"A kettle"}]
}}]}
JSON, 'json');
$post = $ghost['posts'][0];
$check(count($ghost['posts']) === 1 && $post['status'] === 'draft' && $post['image_alt'] === 'A kettle'
    && $post['body'] === '<p>Preserve HTML</p>' && array_column($ghost['terms'], 'name') === ['Second', 'First', 'Zoë', 'Alex'],
    'Ghost export relationship and metadata preservation');

$ghostContent = $read('{"posts":[{"title":"Content API guide","slug":"content-guide","html":"<p>Text</p>","tags":[{"name":"Internal","visibility":"internal"},{"name":"Tea"}]}]}', 'json');
$check(array_column($ghostContent['terms'], 'name') === ['Tea'], 'Ghost rendered Content API excludes internal tags');

$shopifyRest = $read(<<<'JSON'
{"articles":[{"id":42,"author":"Zoë","title":"Handle guide","handle":"handle-guide","body_html":"<p>Send this HTML</p>",
"published_at":"2026-01-21T11:30:00+02:00","summary_html":"<p>Summary</p>","tags":"Coffee, Tea",
"image":{"src":"https://images.example/coffee.jpg","alt":"Coffee beans"}}]}
JSON, 'json');
$post = $shopifyRest['posts'][0];
$check($post['slug'] === 'handle-guide' && $post['publish_at'] === '2026-01-21 09:30:00'
    && $post['status'] === 'draft' && $post['image_alt'] === 'Coffee beans' && $post['excerpt'] === 'Summary'
    && array_column($shopifyRest['terms'], 'name') === ['Coffee', 'Tea', 'Zoë'], 'Shopify REST article records');

$shopifyGraphql = $read(<<<'JSON'
{"data":{"blog":{"articles":{"edges":[{"node":{
  "handle":"graphql-guide","title":"A GraphQL guide","body":"<p>HTML</p>","summary":"A summary",
  "publishedAt":"2026-01-21T09:30:00Z","tags":["Kettle"],"author":{"name":"Alex"},
  "image":{"url":"https://images.example/kettle.jpg","altText":"A kettle"}
}}]}}}}
JSON, 'json');
$check($shopifyGraphql['posts'][0]['body'] === '<p>HTML</p>'
    && $shopifyGraphql['posts'][0]['image_alt'] === 'A kettle'
    && array_column($shopifyGraphql['terms'], 'name') === ['Kettle', 'Alex'], 'Shopify GraphQL article connection');

$archive = $read('{"format":"kramkit-blog","version":1,"terms":[],"posts":[{"id":5,"title":"Native","slug":"native","status":"published"}]}', 'json');
$check($archive['posts'][0]['id'] === 5 && $archive['posts'][0]['status'] === 'published', 'Native JSON passthrough');

foreach ([
    ['<article><h1>One</h1></article><article><h1>Two</h1></article>', 'html'],
    ["{\"title\":\"Good\"}\n\n{\"title\":\"Bad\"}", 'jsonl'],
    ['{"title":"Malformed","tags":[{}]}', 'ndjson'],
    ['[{"type":"page","title":{"rendered":"Page"},"content":{"rendered":"Page"}}]', 'json'],
    ['{"posts":[{"slug":"raw","title":"Raw editor","html":null,"lexical":"{}"}]}', 'json'],
    ['{"db":[{"meta":{"version":"6.0.0"},"data":{"posts":[{"id":"p1","title":"Missing tag","html":"Text"}],"posts_tags":[{"post_id":"p1","tag_id":"t1"}]}}]}', 'json'],
    ['{"articles":[{"title":"Wrong body","body_html":[]}]}', 'json']
] as [$bad, $format]) {
    try {
        $read($bad, $format);
        throw new RuntimeException('Invalid structured source accepted.');
    } catch (InvalidArgumentException|JsonException) {
        continue;
    }
}
echo "All 12 blog source formats, metadata mappings and malformed-input checks passed.\n";
