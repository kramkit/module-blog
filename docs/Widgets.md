# Storefront widgets

Use the KramKit Blog widgets to bring articles, discovery tools and shopping guides into CMS pages and blocks. Enable the blog for each store view where you place a widget.

## Add a widget

1. Edit a CMS page or block under **Content → Elements**. Use **Insert Widget** in the content editor and select a type whose name starts with **KramKit Blog**.
2. Enter the placement settings. Find article IDs beside the URL keys in **KramKit Blog → Articles**. For taxonomy IDs, open the relevant category, tag, author or series in **KramKit Blog → Taxonomy** and use the number after `/id/` in its edit URL.
3. Save and open the storefront page. Check the placement in the intended store view and with a customer account in the intended group.

For placement through layout containers, create the widget in **Content → Elements → Widgets**, select its theme and store views, and choose a container under **Layout Updates**. A page layout controls which sidebar containers are available.

## Placement options

Each widget accepts a heading up to 100 characters. Leaving the heading empty uses the widget's translated default. The Limits column gives the default followed by the accepted range. Enter an integer within the range.

| Widget | Content and settings | Limits |
| --- | --- | --- |
| Article selection | Latest, popular or featured articles, with optional taxonomy filtering. Reading path mode uses an ordered list of article IDs with a progress checklist. | 3 (1–12), or 1–12 explicit IDs for a path |
| Editorial hero | The latest featured article or the latest article, with its cover, excerpt and reading time. Select an optional taxonomy ID. Pin a specific article ID to override automatic selection. A taxonomy filter still applies to a pinned article. | 1 article |
| Compact headlines | Dated headline links for recent or popular articles, with optional taxonomy filtering. Use this placement in a sidebar or narrow content column. | 5 (1–12) |
| Ordered series | Enter a series ID. Articles follow their part numbers, with publication date and article ID resolving ties. | 8 (1–12) |
| Hand-picked cards | Enter distinct article IDs separated by commas in the order you want them shown. Cards use the article covers where available. | 1–12 explicit IDs |
| Author spotlight | Enter an author ID. The profile uses the author's optional portrait and biography and links to their latest articles. | 3 (1–12) |
| Category navigation | A nested menu of categories leading to visible articles. Short menus prioritize top-level categories. | 12 (1–24) |
| Topic cloud | Tags ranked by visible article count, with a link to each tag page. | 12 (1–24) |
| Monthly archive | The most recent months with visible publications. Links follow the blog's UTC publication months and display month names in the store locale. | 6 (1–24) |
| Blog search | A form that sends readers to the blog's own search results. | |
| RSS link | A link to the current store's RSS feed. Enable **Publish RSS and JSON feeds** in the store's blog reading settings. | |
| Recent discussion | Excerpts from recent approved comments that started a discussion on an article open for comments. Enable **Accept moderated comments** in the store's blog reading settings. | 4 (1–12) |
| Shop the guide | Enter a guide article ID. Products use the active store's catalog and the article's manual links, followed by automatic matches when enabled. The widget checks the first 48 manual links. Enable **Show linked products in articles** in the store's blog reading settings. | 4 (1–12) |

Taxonomy filtering on article widgets includes subcategories when the selected term is a category. Popular ordering uses article views and then likes. Unavailable articles disappear from a curated widget or series, and a widget with no eligible content stays hidden.

## CMS directive examples

Use the Content editor to configure and insert the directives. The examples below use sample IDs.

```text
{{widget type="KramKit\Blog\Block\Widget\Hero" title="Start here" article_id="24"}}
{{widget type="KramKit\Blog\Block\Widget\Series" term_id="9" limit="6"}}
{{widget type="KramKit\Blog\Block\Widget\Curated" title="Weekend reading" article_ids="24,11,39"}}
{{widget type="KramKit\Blog\Block\Widget\Shop" article_id="24" limit="4"}}
```

## Visibility and verification

The cached CMS page contains a placeholder with display settings. Identical concurrent placements share a result, with separate markup for each instance. JavaScript groups up to twelve distinct widgets on the same store endpoint in a private, non-cacheable request. Long URLs split into smaller batches. One reading path can join a group of one to twelve widgets on the same store endpoint. A second path or an overlong request falls back to its own URL. A standalone placement uses its original HTML response. Regular article selections, product recommendations and search results keep their separate endpoint. A disabled or empty widget leaves an empty entry in the response and does not change the order of its neighbors. Guest and signed-in audiences get the same eligibility rules as the blog storefront, including store assignments, customer groups, publication windows, taxonomy visibility and moderation. The widgets require JavaScript and collapse when the request has no eligible content.

Run the developer check from a disposable Magento development installation with the module installed.

```sh
php app/code/KramKit/Blog/Test/Widgets.php --local
```

The check uses Magento's widget configuration and CMS filter, invokes the storefront fragment action, verifies response headers and audience changes, and rolls back article, taxonomy, discussion and product-match records. It tests cross-store access when a second active store view is available. Product-card rendering uses a controlled catalog result and also checks that the real catalog omits a missing SKU.
