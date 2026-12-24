# KramKit Blog

A practical guide to publishing, promoting and maintaining articles in Magento.

## 1. Prepare the store

Install the module in a development copy first. Check out the current store release, back up its database and media, and use the PHP version supported by the installed Magento release. This guide uses the Magento application root as the working directory. The reference environment is Magento Open Source 2.4.9 and PHP 8.4 with Hyvä and Luma storefronts.

The ZIP contains a Magento module at its root. Extract it into an empty **app/code/KramKit/Blog** directory. The expected paths include **app/code/KramKit/Blog/registration.php** and **app/code/KramKit/Blog/etc/module.xml**. If the module is already installed via Composer, update the existing installation through the same channel. Avoid duplicate module registration.

```sh
php bin/magento module:enable KramKit_Blog
php bin/magento setup:upgrade
php bin/magento setup:di:compile
php bin/magento setup:static-content:deploy -f en_US
php bin/magento cache:clean
php bin/magento module:status KramKit_Blog
php bin/magento setup:db:status
```

Follow your hosting provider’s release process for maintenance, deployment and cache invalidation. Deploy each locale used by your store. The English package uses Magento translation phrases and accepts international content.

### Configure each store view

Open **Stores → Configuration → General → KramKit Blog**. Select the store scope before editing settings. Start with the storefront off while preparing content. A disabled storefront still lets authorized staff work in the studio.

| Setting | Merchant decision |
| --- | --- |
| Blog URL key | Choose a route unused by a product, category, CMS page or another extension. The default is `blog`. |
| Blog title and introduction | Give the publication a recognizable name. Leave the introduction blank for a compact opening with the main article near the top. |
| Search title and description | Write a short title and description for the landing page. |
| Main menu | Add a link to the blog. Check both desktop and mobile menus after clearing cached navigation. |
| Listing design | Select one of 28 layouts. Open **Compare listing designs** for a schematic preview, then select a tile or use the drop-down. Clear inheritance to override a website setting. |
| Posts per page | Choose 1–48 articles. Start with nine and test on a phone. |
| Reading and discovery | Control new comments, counters, sharing, feeds, sitemap, linked products, product placements, search and automatic recommendations independently. |

Changes to the blog root require an explicit redirect from the old root in your web server or URL rewrite policy. Article slug changes under the same root create redirects automatically. After configuration changes clean the configuration, layout, block and full page caches, including external caches used by the store.

### Assign roles

Grant **Content → Elements → KramKit Blog** permissions by responsibility. The studio permission provides access to drafts, previews, the calendar, insights and the article library. Add only the capabilities each role needs.

| Capability | Intended use |
| --- | --- |
| Studio | Create drafts, edit unpublished material, duplicate articles and review saved versions. |
| Publish | Change published or scheduled articles, publish articles, set publication windows and perform bulk status updates. |
| Delete | Permanently remove articles or unused terms. Deleting a published article also requires publishing rights. |
| Manage categories, tags, series and authors | Edit taxonomy and author pages. Grant deletion separately if required. |
| Moderate | Approve, edit, reject, delete or reply to reader comments. |
| Request external writing suggestions | Send reviewed plain text to the configured provider from the article editor. |
| View attributed sales | See the product visits and revenue panels in Insights. |
| Configure | Manage store settings alongside the relevant Magento configuration permissions. |

Product search in the editor also requires the Magento catalog products permission. Store visibility controls who can read an article. Editorial permissions apply across the studio. Plan access to internal notes and revision history accordingly.

## 2. Publish the first guide

Open **Content → Elements → KramKit Blog**. The first screen lists articles and workflow counts. Use **Taxonomy** to create an author, a category and a series, then return to **Articles → New article**.

1. Choose a descriptive title. Leave the URL key blank to derive one from the title, or enter lowercase letters, digits and single hyphens. Article keys must be unique across the installation, including past article addresses.
2. Write an excerpt that helps the reader decide whether to open the story. Listings generate one from the article when this field is empty.
3. Choose a block, then select **Add block**. Add headings, formatted text, lists, images or button links. Reorder the blocks and switch to HTML to inspect the result. The reader builds a table of contents from headings at levels two to four.
4. Add a cover and meaningful alternative text. Use a relative Magento media path or an HTTPS image address. The uploader accepts JPEG, PNG, GIF and WebP files up to 8 MB and 8,000 pixels per side. The storefront provides geometric illustrations for articles without a cover.
5. Assign categories, tags and authors. Add a series and part number when readers should follow a particular order. Use the move controls to put lead contributors first.
6. Select store views and optional customer groups. Choose **All Store Views** for a shared article. Leave groups empty to reach everyone. The guest group targets signed-out readers only.
7. Save a draft. Use **Preview edits** to inspect unsaved text, or preview a saved revision. Check the URL, summary, image description and permissions before switching the status to **In review**.
8. With publishing rights, choose **Published**. Leave the publication time empty for immediate release, or enter a future UTC date. Set an optional expiry and an independent follow-up date. Save the article.
9. Enable the blog at the intended scope. Open the storefront in a private window, then verify the article with the appropriate customer groups.

### Work with blocks and writing suggestions

Select a block to insert after it. Use **Move up**, **Move down**, **Duplicate**, **Remove**, **Undo** and **Redo** to refine the article. The outline jumps to a heading. Unsupported visual patterns stay in editable HTML blocks. Save and review complex imported markup in a draft before publishing.

The built-in outline, excerpt and search description tools run locally. To enable optional AI suggestions, open **Writing assistant** at default scope. Enter the full HTTPS Chat Completions endpoint on port 443, the model identifier and the provider key. Grant the separate assistant permission only to editors approved to share text. Check the provider's data terms, limits and billing.

An editor selects a task and reviews up to 6,000 characters in the share field. Only an explicit submission sends that text to the displayed host. The assistant can propose a title, outline, rewrite, excerpt or search description, or review a draft. Inspect the plain-text result before applying it. Saving and publishing remain separate editorial actions.

### Optional cover proposals

Image requests have a separate switch. Enable them only if the same HTTPS provider and API key support an image model that returns inline base64 data. Configure its model identifier and endpoint path. The default path is `/v1/images/generations`. The provider may charge for each request. Review the text and provider before requesting a preview. Applying a cover uploads the selected image through the store’s media uploader. Review the result, add meaningful alternative text and save the draft.

### Supported content

The editor keeps semantic paragraphs, headings, lists, figures, tables, quotations, links, code, details and summaries. It removes scripts, event handlers, inline styling and unsupported elements. Article text does not execute Magento CMS directives. Use the CMS widget for placing articles on other pages. Test a representative article before importing complex layouts. Relative links inside the body should begin with a single slash. Use fully qualified HTTP or HTTPS links for external destinations. Keep images on trusted origins permitted by the store’s content security policy.

### Use a visual CMS block

Create a CMS block for the intended store views under **Content → Elements → Blocks**. Use Page Builder or the installed Hyvä CMS editor to design that block. In **Visual article body**, enter its identifier, for example `coastal-walk.body`, then save and check the article in each storefront. A matching active block replaces the article text on that storefront. The original text remains available when the block is missing, disabled or empty. Clear the identifier to unlink the block.

Keep the article text accurate for search, reading time, previews, feeds, API responses and matching. A visual body hides the table of contents generated from that text. Editing a shared block can immediately affect all linked articles. Blog revisions only save the identifier. Changing the link requires Magento Blocks permission.

### A sample editorial workflow

A running store wants a three-part weekend guide. Create the series **Weekend walks**, set successive part numbers, and feature the opening article. Attach the same category and at least one product to each relevant part. Give the first article a review deadline before the next seasonal range launches. The series page follows part numbers, while the article page lets readers move between parts and open product details.

## 3. Maintain the publication

### Prepare an edition for another store view

1. Save your changes. Open **Store view editions**, choose the target store view and select **Create edition draft**. The source remains available. The copy has a separate URL, revision history and translation key shared with the source.
2. Adapt the text, URL key, products, image descriptions, metadata and audience. Choose a visual block separately if needed. Save and review the draft.
3. For an uncovered store view, publish through the ordinary controls. For a shared article, review **Switch published coverage** on the saved draft. A publisher can confirm an immediate switch when the shared article retains another store view and both articles have unrestricted audiences. Overlapping publication windows in one family are rejected.
4. Check each storefront after publishing. The original URL stops opening in the switched view. Plan a redirect first if customers still use that URL. An original assignment to all stores becomes a list of the other existing views, so add future store views explicitly.

### Understand the calendar

All editorial dates and archive months use UTC. Publication begins at the specified time and ends immediately at the expiry boundary. The reader applies these checks at request time. No publication cron job is needed. A saved time on a draft has no publishing effect.

| State or filter | Meaning |
| --- | --- |
| Draft | Work in progress, hidden from storefront readers. |
| In review | Ready for editorial review, still hidden. |
| Scheduled | Published status with a future start time. |
| Live | Published, started and within the optional end date. Store and group restrictions still apply. |
| Expired | The publication window ended. |
| Archived | Withdrawn by the editorial team. |
| Review due | A non-archived article has reached its internal follow-up date. This does not withdraw it. |

The calendar shows up to 100 publication entries for the selected month and links to the complete filtered queues. The dashboard can filter by status, store, topic and featured position. Bulk actions use a version check for each selected row. Review partial success messages if another editor changed a selection.

### Recover and compare work

Browser recovery keeps a local copy of unsaved form fields for up to seven days, scoped by editor and article. It is available on the same origin and browser profile if local storage is enabled. Shared computers should use separate browser profiles. Discard unwanted recovery data. Treat saved server revisions as the durable record.

A save creates a new revision. If another editor has saved first, preserve the current text before refreshing. In **Revision history**, preview an older entry to compare its changed fields with the current version. Use **Restore** to create another revision from that entry. Check status, audience, URL, product links and publication dates before restoring. The operation can republish a past state. It preserves current reader counts and discussions. Deleted terms or unavailable references can prevent a restore.

Use **Duplicate as draft** for a separate experiment. It creates another article and URL. Editing an already published record and saving it with Published status changes that live record immediately. Changing it to Draft removes it from the storefront. Prepare major rewrites in a separate draft when the original must remain available.

### Use Insights

The report covers live articles across stores. Sort by views, likes and approved comments, inspect review deadlines, or find guides without products. Checks flag missing product SKUs for catalog users, missing bylines, incomplete summaries, information that needs review and images that may need alternative text. A flag is a prompt for an editor. A decorative image can have empty alternative text.

Storefront counters estimate activity by session. Authenticated GraphQL likes are limited to one per customer and article. A session remembers the last 500 article IDs per counter. Counts aggregate all store views of the same article. They do not measure unique people or attributed revenue. Approved comment counts can include replies hidden when a parent is rejected. Product existence checks do not prove a linked product is available on every website.

### Manage discussion

Enable comments in configuration and on the article. New reader comments enter the pending queue. Open **Comments** to review them and reply to approved comments. Reject a parent to hide the thread, or remove replies before permanently deleting a parent. Closing submissions leaves approved discussion readable. Comments are scoped to a store view.

The form collects a display name and plain text. The limits are 100 characters for the name and 4,000 for the message. A form key, hidden bot field and 30-second per-session cooldown protect submissions. Review the queue regularly and use the store’s existing edge rate controls on high-traffic sites. Set a retention and removal policy for submitted names, messages, uploaded files and editorial revisions.

## 4. Connect articles with commerce

Search for articles by title, URL key or ID. Find products by SKU or product name. Choose a single store view to narrow the results. Reorder or remove selections, or enter comma-separated values manually. Quote an SKU that contains a comma. Up to twelve suggestions appear at a time.

Manual related articles appear in the chosen order after publication and audience checks. With automatic recommendations enabled, the reader fills empty places up to three suggestions from matching categories or tags. Hidden articles stay out of recommendations, navigation and reading series.

The product section loads enabled, site-visible products assigned to the active website. An article can stay available when a product is removed. Review the Insights report after catalog changes. Check configurable products, special prices and tax display in the target storefront.

### Suggest products from the guide

Choose a **Preview store view** and select **Suggest products from article**. The editor uses the current title, excerpt and body. Review the matching words, select **Add** or **Add all suggestions**, then save. Preview requires access to catalog products and an enabled blog with linked products. The accepted SKUs join the manual product list.

To append automatic results after manual picks, enable **Suggest products from article content** in the store's reading settings. Choose a limit from 1 to 12. The default is four. The module stores ranked SKUs per article and store when the article is saved. Magento resolves visibility and prices at display time. After enabling this feature or changing catalog names and assignments, rebuild matches in a quiet period. To update only one guide, replace 123 with its ID.

```sh
php bin/magento kramkit:blog:match-products
php bin/magento kramkit:blog:match-products --post-id=123
```

### Measure product visits and revenue

Enable **Article sales** only after reviewing consent requirements. Set a visit window between 1 and 168 hours. The default is 24 hours within the current shopping session. The last article that referred a reader to the same product in the same store is credited when the reader adds that product through Magento’s storefront cart. The session keeps up to 50 origins. Repeated visits to the same product from the same article within 30 minutes refresh the window without adding another visit.

Open **Insights → Sales from article links** and choose 7, 30, 90 or 365 days. The report shows the 50 leading visit records and up to 100 sales records. Compare order dates and visit dates separately. Net merchandise revenue is the invoiced row amount less invoiced discounts and refunded merchandise, plus refunded discounts. The calculation excludes shipping, tax and canceled orders. Currencies and store views stay separate. A single order can contribute lines to several articles.

The latest qualifying add credits the entire merged cart line. An attributed sale does not establish that the article caused a purchase. Custom carts, API-only checkouts and quote merges that replace item IDs may lose the origin. A daily job prunes unconverted lines after 30 days and attributed lines and visits after 366 days. Deleting a post also deletes its attribution records.

### Product and search pages

The product page can show articles linked to its SKU. The catalog results page can include matching blog articles. These placements and the CMS widget load via a same-origin request, so cached catalog pages never include personalized article HTML. JavaScript is required for these placements. The main article, search forms and pagination render on the server.

### CMS widget

Insert **KramKit Blog — Article selection** using the widget chooser. Choose latest, popular or featured articles, an optional term ID, a heading and a limit of 1–12. A category selection includes visible descendants. A CMS content example follows.

```text
{{widget type="KramKit\Blog\Block\Placement" title="Field notes" selection="featured" limit="3"}}
```

### Choose a placement

| Reader goal | Widget and inputs |
| --- | --- |
| Discover new articles | Use a hero to highlight one featured or pinned article. Use headlines for compact links. |
| Follow a sequence | Choose ordered series and its series ID, or hand-picked cards and a list of article IDs. |
| Explore expertise | Use author spotlight with an author ID, category navigation, topic cloud or monthly archive. |
| Find and follow the publication | Use blog search, an RSS link or recent discussion. Enable feeds and moderated comments for the corresponding widgets. |
| Buy items from an article | Use Shop the guide with one article ID. The article and its eligible products must be visible in the selected store view. |

Find a taxonomy ID in the edit URL under **KramKit Blog → Taxonomy**. Use the number after `/id/`. For a live page, check the results as a guest and in the intended customer group.

### Reading path

Choose **Reading path** in the CMS widget or Page Builder to guide readers through a set of articles in a specific order. Find the ID next to each URL key in **KramKit Blog → Articles**. Enter 1–12 different IDs separated by commas in **Article IDs in reading order**. This selection uses the ordered IDs and ignores the topic and count settings.

```text
{{widget type="KramKit\Blog\Block\Placement" title="Start a kitchen garden" selection="path" article_ids="18,7,23"}}
```

Replace the example IDs with your own. The widget skips articles unavailable to the current reader and recalculates the total time. An invalid list or a path with no visible articles leaves the placement empty.

Readers can tap **Read** to check off a step or tap it again to revisit the article. The bar counts completed steps. The time estimate adds up only the unread articles. For example, checking a two-minute article in a six-minute path leaves four minutes.

The browser normally remembers up to 150 article and revision identifiers per store. Reading the same revision in one path marks it in other paths in that store. A new revision starts unchecked. Progress is specific to the browser and does not follow a customer to another device.

If persistent storage is full, a notice tells the reader that progress is saved only in the current tab. Reloading that tab keeps the marks. If the browser also blocks tab storage, the checklist still works and warns the reader that reloading will reset unsaved changes.

### Page Builder

Use a role with **Pages → Save Page** and **Widgets** access under **Content → Elements**. The store must have Magento Page Builder enabled.

1. Open **Content → Pages**, edit a page and open **Edit with Page Builder**. Keep a test page disabled while you review it.
2. Expand **Add Content** and drag **KramKit Blog** into a row, column or tab. Hover over the block and select the gear icon.
3. In **Display**, choose **Reading path**. Enter the article IDs in reading order, for example `18,7,23`. Each ID must be a positive number and appear only once. To use a topic and article count instead, choose **Latest**, **Popular** or **Featured only**.
4. Select **Save** in the block settings. Check the order on the stage, close Page Builder and save the CMS page. Saving the block alone leaves the page changes pending.
5. Return to the Pages grid and reopen the page and block. Check the selection and IDs before publishing. To reorder the steps, edit the list and save both the block and the page again.

On the storefront each reader sees the steps available to their store and customer group. Edit the articles themselves in **KramKit Blog → Articles**.

All sixteen display choices share the same Page Builder form. For example, choose **Shop the guide** and enter one article ID, or choose **Author spotlight** and supply an author ID. The form hides unrelated fields.

### Hyvä CMS

When Hyvä CMS is installed, look for **KramKit Blog** in the **Content** component group. Choose a display, optionally enter a heading and supply the requested IDs. Save the parent page or block and verify it on the storefront. Test drag-and-drop, preview and reopening in the installed Liveview Editor before rollout. The Hyvä storefront theme alone does not include that editor.

## 5. Reader experience and discovery

The landing page prioritizes featured stories in the default view. Readers can search, browse terms, sort, open a monthly archive and follow a series. A detail page provides an outline, progress indicator, resume shortcut, reading list, estimated reading time, discussion and adjacent stories. A series panel on a detail page displays up to 100 entries of the first visible series. The series listing is paginated.

Saved articles and reading positions stay in browser storage for the current site. Up to 100 bookmarks can be kept. Readers can remove a bookmark or clear site data. A saved link can stop working when an article expires, its store changes or the reader signs out. Avoid saving private titles in shared browser profiles.

### Email subscriptions

The feature is off by default. Configure a sender and templates in **Article Email Subscriptions** and check Magento cron and mail delivery. Enable the feature per store view. Wait for the first five-minute cron cycle before scheduling the first announcement. That cycle establishes the start time and skips the archive.

A reader submits the signup form and confirms via a separate form within 24 hours. Every article email includes a link to a form for unsubscribing, even when new signups are off. Opening a link alone does not change subscription state.

Cron considers new public, indexable articles without a custom canonical and subscribers who confirmed before publication. Campaigns close after 24 hours. Set **Recipients per campaign per run** from 1 to 250. The store limit per run is four times that value. The default of 10 gives a theoretical maximum of 2,880 attempts per campaign and 11,520 per store in a full day. Check provider quotas and cron duration before raising the limit. Allow for retries and missed cron cycles. Size your audience accordingly. Preparation failures can retry. An uncertain mail handoff is never repeated automatically.

Configuration users can inspect confirmed and pending counts by store and the latest 20 campaigns in **Insights → Email subscriptions**. Check failures with your mail provider. Transport acceptance does not prove delivery to an inbox.

### Search and social sharing

Set automatic title and description patterns in **Search and social sharing**. Use `{title}`, `{summary}`, `{blog}`, `{author}`, `{category}` and `{store}`. A manually entered value takes priority. Automatic descriptions stop at 160 characters. Set a fallback image for articles without a cover.

Create each translation as its own article with a unique URL and the intended store assignment. Give the versions a shared translation key such as `weekend-walks`. The module emits reciprocal language links when two or more unambiguous active store locales have a public, indexable version. Check that the store locales differ, that each language has a single match and that the pages use their own canonical URLs.

### URL map

The examples assume the default root. Replace the sample keys with published article and term keys from your store.

| Path | Content |
| --- | --- |
| `/blog/` | Main listing |
| `/blog/?q=weekend&sort=popular` | Search results |
| `/blog/packing-for-a-weekend` | Article |
| `/blog/category/guides` | Category and descendants |
| `/blog/tag/hiking` | Tagged articles |
| `/blog/author/alex` | Author profile |
| `/blog/series/weekend-walks` | Ordered series |
| `/blog/archive/2026-12` | UTC publication month |
| `/blog/feed` | RSS 2.0 |
| `/blog/feed.json` | JSON Feed 1.1 |
| `/blog/sitemap.xml` | Blog sitemap |

Published articles provide metadata, Open Graph and Twitter Card properties, a canonical URL and BlogPosting structured data. Listing pages can include CollectionPage and ItemList data and links to adjacent pages. Search results, alternative sorting and restricted articles request no indexing. An old article slug redirects to the current address only when the target is visible to the reader.

The standalone sitemap includes the landing page, optional public topics and eligible articles. Above 10,000 URLs, the same address becomes a sitemap index linking to numbered files of up to 10,000 URLs each. Each public feed includes up to 30 summaries. The sitemap and feeds omit group-restricted, noindex and custom-canonical articles. Submit the blog sitemap separately. Review existing search integrations for overlapping canonical or structured data output before deploying.

## 6. Transfer content

Run commands from the Magento root with a local input file. Start with a preview and keep exported content outside public directories. An export includes unpublished material and editorial notes.

```sh
php bin/magento kramkit:blog:export var/editorial-backup.json
php bin/magento kramkit:blog:import var/editorial-backup.json
php bin/magento kramkit:blog:import var/editorial-backup.json --apply
```

The JSON archive transfers terms and current post content. Preview checks the structure, duplicate keys and referenced records. It reports proposed additions without writing. Apply runs the write rules in one transaction. Posts with existing slugs and terms with matching kind and slug remain unchanged. Internal references are remapped. JSON can preserve Published status, so reconcile store and customer group IDs first. Copy required media separately. Comments, counters, revision history and old URL redirects are outside the transfer.

For a local database migration, prepare a dedicated staging table or view with a unique `source_id` and a `title`. Preview a batch named `guides` with `php bin/magento kramkit:blog:import --batch guides --store default`. Keep the batch stable. Add `--apply` after review. Each batch supports up to 1,000 articles and 10 MiB.

External sources create drafts. Supported file inputs include CSV, WordPress WXR and REST exports, RSS 2.0, Atom, JSON Feed, Markdown, HTML, JSON Lines, Ghost and Shopify article JSON. Use the supported export shapes described in `docs/Transfer.md`. Use UTF-8. CSV requires **title** and optionally accepts **slug**, **excerpt** and **body**. WXR reads posts, tags, categories, author identifiers and HTTPS featured attachment references. It does not fetch files, recreate nested category relationships, import comments or populate complete author profiles.

```csv
title,slug,excerpt,body
"Packing for a weekend","packing-for-a-weekend","A short packing checklist.","<h2>Start here</h2><p>Lay out the essentials.</p>"
```

```sh
php bin/magento kramkit:blog:import var/articles.csv
php bin/magento kramkit:blog:import var/articles.csv --apply
php bin/magento kramkit:blog:import var/export.xml
```

Map custom CSV headers with `--column 'Headline=title'` and select a destination with `--store default`. Repeat `--url-map 'https://old.example/blog/=https://shop.example/guides/'` or `--media-map 'https://old.example/images/=https://cdn.example/guides/'` to rewrite directory prefixes. The importer never downloads media. Preview before using `--apply`.

The input cap is 10 MiB. For larger transfers, split sources into self-contained batches whose referenced records are included. Keep a database and media backup for full recovery.

## 7. Connect other applications

Send the following query to Magento’s GraphQL endpoint. Use the normal store header and, for signed-in audiences, the customer authorization context. The query accepts an exact slug, a search string up to 120 characters, a term ID, a featured flag and page sizes from 1 to 48.

```graphql
query Guides {
  kramKitBlog(search: "weekend", page: 1, page_size: 6) {
    total_count
    items {
      title
      slug
      url
      excerpt
      image_url
      reading_minutes
      terms { kind name url }
    }
  }
}
```

For a single article use `kramKitBlog(slug: "packing-for-a-weekend")` and request `body_html`. The top-level terms list contains visible taxonomy used by published articles. The article detail query `kramKitBlogArticle` includes headings, series, product summaries, approved comments and related reading. Use `kramKitBlogTerms` and `kramKitBlogSettings` for navigation. Signed-in customers can use `kramKitBlogLikeArticle` and `kramKitBlogSubmitComment`. Comments and replies enter moderation. Responses exclude internal notes, revision history, raw access lists and unpublished content.

### Editorial REST API

Grant a Magento integration the smallest set of blog permissions it needs. Use the REST base `/rest/default/V1/kramkit/blog` with `/articles`, `/terms` and `/comments`. Article operations include revision history and restore. Send the latest version for updates and deletes. On HTTP 409, fetch the current article and reconcile changes. Publishing requires its own permission. See `docs/API.md` in the package for route details, example bodies and GraphQL operations.

## 8. Verify and operate

1. Confirm the store root, configured title, menus and storefront CSS after cache cleaning. Verify the empty state and an article with no image.
2. Save an article, compare two versions, test a deliberately stale save on a development copy, and verify that the latest content survives.
3. Check one future post, one expired post, one restricted post and one store-specific post in every enabled theme. Test direct URLs, filters, a widget, GraphQL and feeds.
4. Verify a product link in both directions. Check an unavailable SKU, a parent category, an ordered series and a search with no results.
5. Submit and moderate a comment, then verify that another store view cannot see it. Confirm the configured roles using real accounts.
6. Test the sitemap, canonical URLs, redirects and metadata. Inspect the network response of the article selection endpoint if placements are empty.

### Faster fragment rendering

Under Reading and discovery, enable Render built-in blog fragments directly only after checking extensions that change article cards, widgets or reading paths. The setting is off by default. Built-in templates then use the Magento template engine without the block events and toHtml plugins. Overridden theme templates retain the standard block lifecycle. Compare the output for guests and signed-in readers, including restricted articles, product prices and any labels added by extensions. Turn the setting off if a customization is missing.

For the 1.3.1 upgrade, run the schema upgrade to create the publication order index. Rebuild generated classes, deploy the updated selection script for each active theme and locale, and clean the configuration, block and full page caches. Existing CMS content requires no editing.

### Cache behavior

Article selections load separately from product, search and CMS pages. Keep `/kkblog/index/strip/` and `/kkblog/index/widget/` private and uncached, including empty responses. The browser groups up to twelve compatible widgets and one reading path per request. A standalone path keeps its original endpoint. Preserve the full query string when forwarding these requests. From version 1.2.1, the selection response preserves `X-Magento-Vary` so Magento can reuse the parent page for the same store and customer context. To verify the change, open a product with article recommendations, let the request finish and revisit the product in the same browser session.

Magento’s block cache can reuse reading data for up to two minutes. Each store and customer group has a separate cache key. Saving or deleting an article or taxonomy entry changes the generation in the same database transaction. Scheduled publication and expiry shorten the lifetime. Results for arbitrary searches, popular sorting and deep pagination bypass this cache. Prices, approved comments, form keys and article like counts remain dynamic. Keep blog pages private at reverse proxies and clear caches after any out-of-band database import.

### Troubleshooting

| Symptom | First checks |
| --- | --- |
| A new widget returns 404 | Refresh generated code and clean Magento caches, including the compiled configuration that stores the action list. Check the widget request again. |
| The listing returns 404 | Check storefront enablement and the store URL key. Look for route conflicts. |
| An article is missing | Check status, UTC start and end times, assigned stores and groups, and the current customer session. |
| The menu points to the old root | Clean block and full page caches and invalidate external page caches. |
| Images are missing | Verify the media path, file permissions, external image origin, HTTPS and the store’s media URL. |
| Article suggestions are missing | Check JavaScript, the article’s visibility, SKU spelling and placement settings. |
| A save reports a conflict | Keep a copy of the changes, reload the article, compare the latest version and apply edits again. |
| Imports fail | Check the file format, size, URL keys, scope IDs, term hierarchy and references. Review the message before retrying. |

To pause publication, disable the storefront at the affected scope and clear page caches. Data stays in the database. For a rollback, follow the store’s release procedure with the previous code, a compatible database snapshot and matching media. Keep the module installed while retaining editorial data. Review database changes before disabling or removing a module and running a declarative schema upgrade.
