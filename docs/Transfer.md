# Blog transfer

Export a native archive to a new local file with `bin/magento kramkit:blog:export var/blog.json`. Export refuses to overwrite an existing file. Archives contain current article and taxonomy data, including internal notes. Store them securely.

Preview with `bin/magento kramkit:blog:import var/blog.json`. Preview validates new records against the destination's editorial rules and reports new and existing records. Add `--apply` to save new records in a database transaction. An existing article matches by its current URL key or a retired key that redirects to it. An existing term matches by type and URL key. Import retains those records and remaps references to their destination IDs. A native archive must include the articles and taxonomy records it references. Review native publication statuses, dates, and group IDs before applying an archive to a different store. Native archives preserve those editorial fields. Comment threads, revision history, URL redirect history, and media files are outside the archive.

## Local database migration

The CLI can read a dedicated staging table or view on the Magento database connection. Prepare the data on a trusted development copy. Name the table or view `kramkit_blog_import_guides` for batch `guides`. Add the configured Magento table prefix when applicable. Batch names start with a lowercase ASCII letter and contain up to 30 lowercase ASCII letters, numbers or underscores. The command accepts neither database credentials nor SQL statements.

Expose one row per article. Supply a unique, nonempty `source_id` for ordering, a `title` and preferably a stable `slug`. Use the destination column names listed in the CSV section below. Alias the source columns in your view and separate multiple category names, tags, authors, series and product SKUs with pipes. Other columns are ignored. The destination articles start as drafts.

Keep the selected columns within 10 MiB and each batch within 1,000 articles. Split larger collections by source ID and keep each batch unchanged from preview through import. Review the store scope, image paths and any URL rewrites. The command reads the source and writes only to the blog when applied.

```sh
php bin/magento kramkit:blog:import --batch guides --store default
php bin/magento kramkit:blog:import --batch guides --store default --apply
```

A repeat run skips matching slugs. Keep your original data until content, assignments and media are verified. The module does not manage or remove the staging table or view.

## Local source formats

File imports accept readable UTF-8 files up to 10 MiB. The external formats below create drafts and retain supported publication dates in UTC. Review imported content and media before publishing.

| Format | Imported fields |
| --- | --- |
| Native JSON archive | Article and taxonomy content, scope, customer groups, editorial metadata, ordered associations, product SKUs and related article references. |
| CSV | Title and the supported destination columns below. |
| WXR XML | Article title, URL key, HTML, excerpt, UTC publication date, canonical URL, categories, tags, author names and HTTPS featured images. |
| RSS 2.0 | Title, article URL, HTML or description, publication date, tags, Dublin Core creator and HTTPS image enclosure or media thumbnail. |
| Atom | Title, alternate URL, text, HTML or XHTML content, summary, publication or update date, categories as tags, authors and HTTPS image enclosure. |
| JSON Feed 1 or 1.1 | Title, URL, HTML or plain text, summary, publication date, tags, author names and HTTPS image. |
| Markdown | One article per file with a title from a leading level-one heading or flat front matter. The importer supports headings, paragraphs, lists, quotes, fenced code, inline emphasis, links and images. |
| Standalone HTML | One article per file. Imports article markup, the canonical URL, available Open Graph metadata, publication time, author names, section and tags. [Open Graph protocol](https://ogp.me/) |
| JSON Lines | One article object per line, using the same editable fields as CSV. Use strings for text fields and either arrays of strings or pipe-separated strings for taxonomy and SKU fields. [JSON Lines format](https://jsonlines.org/) |
| Ghost JSON | Content backup with rendered HTML or a saved Content API posts response. Imports article metadata, ordered tag and author relationships and HTTPS cover images. [Backup structure](https://docs.ghost.org/migration/custom), [Content API posts](https://docs.ghost.org/content-api/posts) |
| WordPress REST posts JSON | Saved posts array or a single post. Imports article HTML, UTC date and URL. Embedded author, taxonomy and featured media records supply names and image metadata when included. [Posts schema](https://developer.wordpress.org/rest-api/reference/posts/), [Embedded resources](https://developer.wordpress.org/rest-api/using-the-rest-api/global-parameters/#_embed) |
| Shopify article JSON | Saved REST article or articles response, or Admin GraphQL article and blog article results. Imports HTML body, handle, summary, publication date, author, tags and HTTPS image. [Article fields](https://shopify.dev/docs/api/admin-graphql/latest/objects/Article) |

The file extension selects the parser. Use `.csv`, `.xml`, `.rss`, `.atom`, `.wxr`, `.json`, `.jsonfeed`, `.jsonl`, `.ndjson`, `.html`, `.htm`, `.md`, or `.markdown`. The shape of a `.json` file identifies the source format. XML imports reject document type and entity declarations. Imports retain link and image references as text and never download files.

### HTML and structured exports

Put each saved HTML article in its own file. The importer selects its outer `article` element, then falls back to `main` or `body`. It keeps article markup and removes navigation, sidebars, forms, scripts and footers. Use absolute or root-relative references in the article. Provide a canonical link or an Open Graph URL when the destination should retain the source address.

In JSON Lines, place one article object on each line. These lines can include `title`, `slug`, `body`, `excerpt`, `categories`, `tags` and the other fields listed under CSV columns. Keep HTML inside the JSON string for `body` and escape any newlines within the string.

```jsonl
{"title":"Choosing a kettle","slug":"choosing-a-kettle","body":"<p>Compare the handle and spout.</p>","tags":["Tea","Equipment"]}
{"title":"Preparing loose-leaf tea","body":"<p>Allow the leaves to unfold.</p>","authors":["Alex","Zoë"]}
```

For Ghost, use the JSON file from the backup archive. If a post has only Lexical or Mobiledoc editor data, use a saved Content API response that includes rendered HTML. Include authors and tags in that response to preserve them. Ghost pages and internal tags are excluded. WordPress REST exports need embedded author, term and featured media objects when those relationships are required. The importer does not look up numeric IDs. For Shopify GraphQL exports, include each article's title, handle and HTML body. Request author, tags, summary, image URL, image alt text and publication date to preserve them.

### CSV columns

CSV requires a unique header row. The importer recognizes `title`, `slug`, `body`, `excerpt`, `image`, `image_alt`, `canonical`, `publish_at`, `meta_title`, `meta_description`, `translation_key`, `categories`, `tags`, `authors`, `series`, `skus`, and `part`. Use a pipe character between multiple taxonomy names or SKUs in one cell. Common aliases include `post_title`, `post_name`, `post_content`, `post_excerpt`, `url_key`, `featured_image`, and `product_skus`.

Use `--column 'Source header=destination'` for each custom column mapping. Use `--delimiter semicolon` or `--delimiter tab` for alternative delimiters.

```sh
php bin/magento kramkit:blog:import var/guides.csv \
  --column 'Headline=title' --column 'Article HTML=body' \
  --column 'Topics=tags' --delimiter semicolon --store default
```

### Markdown front matter

Place simple `key: value` lines between opening and closing `---` lines. Use the same metadata fields as CSV. Use a quoted JSON list or pipe-separated names for multiple tags, categories, authors, series or SKUs. Raw HTML is rendered as text. Use absolute dates, optionally with a time zone.

```markdown
---
title: A guide to loose-leaf tea
slug: loose-leaf-tea
date: 2026-03-01T10:00:00Z
tags: ["Tea", "Brewing"]
---

## Choosing a cup

Start with your preferred brewing method.
```

### Store and URL mapping

Use `--store` with a destination store-view code or ID to assign every new article and term to a specific store. The value `0` assigns them to all store views. Without an override, native archives retain their store-view IDs and external sources use the all-store default. Group IDs in native archives must exist in the destination.

Use repeatable `--url-map 'SOURCE=DESTINATION'` and `--media-map 'SOURCE=DESTINATION'` for canonical and link URLs or for images. Both sides are absolute directory prefixes ending in a slash. The longest matching prefix wins, and the remaining path, query and fragment are preserved. Use HTTPS for destination image references.

```sh
php bin/magento kramkit:blog:import var/articles.rss --store default \
  --url-map 'https://old.example/blog/=https://shop.example/guides/' \
  --media-map 'https://old.example/images/=https://cdn.example/guides/'
```

Check the preview and use the same options with `--apply`. Review the imported drafts in the editorial workspace.
