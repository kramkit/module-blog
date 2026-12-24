# KramKit Blog verification

The reference store ran Magento Open Source 2.4.9 in developer mode with PHP 8.4.18 and two websites using Hyvä and Luma. These observations describe a local installation. Production performance depends on the theme, catalog, active extensions, cache, database, network and host.

## 1.3.1 performance and compatibility

The [HTTP measurements](Performance.md) cover the normal installation, alternating rounds and concurrent requests for the same URL on Hyvä and Luma. They include the account login control and the cost of obtaining a reading path with twelve distinct widgets. The bundled HTTP runner checks the guest routes on a loopback store and writes CSV to standard output. Its sample configuration is in the measurement report.

- The active developer installation used direct rendering after a separate run with standard block events. Both runs passed 208 widget checks, 22 reading path checks and the response suite. The response suite covers disabled module output, a theme override, store configuration, cache headers and the vary cookie.
- A public CMS page on both store views loaded the reading path with all twelve distinct widgets in a single request. A second headline placement shared the same entry. The three public steps kept their order. A fourth, restricted step stayed hidden. Chromium checked widgets at 390 and 1366 pixels and reading progress at 320, 390 and 1366 pixels. A keyboard toggle survived a reload. The limited-storage and unavailable-storage cases passed. With a simulated HTTP 500 on the combined response, both themes made exactly one fallback path request. All three steps appeared and the checked step persisted after reloading.
- A separate 120-article publication test measured one query for a warm listing, two for a warm article and five for uncached search. Live reactions changed without a cache flush. Unpublishing and scheduled expiration removed previously cached articles. All test records were removed.
- The scheduler test uses a mock transport. It checks grouping, separate store parameters, long URLs, multiple paths, an old endpoint, errors and ineligible cross-origin URLs. Run it with the following command from the Magento root.

```sh
node app/code/KramKit/Blog/Test/SelectionRequests.cjs
```

## 1.3.0 automated acceptance

A temporary, scoped Magento Admin user signed in through the standard password and Google OTP forms on a loopback test instance. The provider was configured for that process only. The test used the real local catalog, article repository, CMS blocks and storefronts. No participant usability scores were collected.

- Product suggestions matched a compound SKU while editing a shared article. The operator accepted one suggestion, linked a CMS block, saved and checked the reopened article. The SKU and identifier both persisted. The store view panel created a Luma draft from the shared article. The new editor showed its draft status and offered the publisher switch. The draft stayed unpublished. Separate rollback tests exercised the confirmed switch, stale versions, overlaps and role restrictions.
- The published shared article returned the linked visual body on Hyvä and the original article with its heading list on Luma. Both displayed the chosen product. Disabled and missing blocks fell back to the text in the integration test. The Magento permission checks cover both normal saves and revision restores.
- On a separate disabled CMS page, the operator dragged a new KramKit Blog block into a Page Builder row, selected **Shop the guide**, set one article ID and saved both the block and the page. Reopening the page showed the chosen mode, ID and limit of three. The page stayed disabled. Filtering that saved directive returned the correct product in both views. The test exposed reuse of the first store’s endpoint in a long-lived PHP process. Both selection blocks now pass the active store ID when generating their URLs. A regression test switches from one store to the other and back.
- A public test page rendered a reading path, duplicate headlines, a hero, author spotlight, category tree, series, archive, topic links, RSS, curated cards, blog search and a shop product. The empty discussion collapsed. The twelve distinct widget configurations shared a single HTTP request. Both headline placements used the same entry in that response. The Reading path loaded separately. Guest users saw three ordered steps and the group-only article stayed out of the results.
- Chromium exercised both themes at 390 and 1,366 CSS pixels. Keyboard activation opened the hero and submitted a stable search URL. The checklist survived reloads. No unexpected HTTP or JavaScript errors or horizontal overflow were observed in the widget suite. A solitary product image initially expanded to desktop page width. The final test checks its width against 320 pixels. The separate Reading path suite also ran at 320 pixels and simulated quota and storage failures on both themes.
- A stale Magento action list caused initial 404 responses from the new endpoint. Cleaning the compiled configuration resolved them. Real catalog tests also exposed a multi-term SQL expression issue, fixed and covered by a regression check. Automatic results are persisted by store. The refresh command updates the selected post without changing the article version.
- The Magento widget suite completed 198 checks, the visual content suite 32, the stored product suite 23 and the Page Builder Admin suite 30. The JavaScript suite used the installed Page Builder directive converter and exercised every display mode. Product ranking, article visibility, editions, API, subscription, transfer, layout and editorial regression tests ran separately.
- The licensed Hyvä CMS Liveview Editor was unavailable. The test validated the declaration, shared options and all sixteen template outputs using Magento. Verify the actual Liveview panel, preview and save cycle before rollout. The [editor script](EditorValidation.md) is for future sessions with people. See [performance measurements](Performance.md) for the application and HTTP results.

The final browser run exercised all twelve distinct widget configurations through one grouped request on each theme. The separate Reading path kept its own request and controls. The merchant handbook and session worksheet were exercised at 390 and 1,366 pixels. The worksheet timer and outcome counter worked, and a simulated export contained seven task rows and one header.

After logout, the temporary role, account, provider configuration, sessions, CMS pages, block, articles, revisions, product assignments, matches and taxonomy records were removed. The checked test URLs returned 404 on both stores. Both blog landing pages returned 200.

### Repeat the widget browser checks

On a disposable two-theme store, publish a CMS page with one reading path containing three visible articles and one restricted article. Add two identical headline widgets and one populated widget of each of the other types listed above. Use one eligible product in the shop widget. Keep feeds and linked products enabled. Install Playwright and Chromium in the test environment. Provide the public CMS page URLs as arguments.

```sh
node app/code/KramKit/Blog/Test/WidgetStorefront.cjs "$HYVA_CMS_URL" "$LUMA_CMS_URL"
```

The test denies resources from other origins. Serve static assets from the corresponding local store origin. Use the same URLs with the separate Reading path test below.

## Published Reading path in 1.2.3

One active CMS page with a Page Builder row and a KramKit Blog placement was published on the local Hyvä and Luma storefronts. The configured order included three public articles and one restricted to a customer group. Guest requests returned only the three public steps, in the intended order, with reading times of one, two and three minutes.

- Chromium passed ten scenarios across both themes. Each theme ran at 1,366 pixels with mouse and keyboard, at 390 and 320 pixels with touch emulation, and at 390 pixels with two storage failure modes. These were browser simulations on a development machine.
- Marking the middle step showed one of three read and four minutes left. Reloading, opening an article and returning preserved the selection. Completion, unchecking and clearing persisted after reloads. The links, labels, progress bar and checkboxes fit at both mobile widths.
- Normal progress synchronized between tabs. The first run exposed silent loss on a failed local storage write. With the fix, the current tab preserved marks across reloads and displayed a notice. When both storage areas were blocked the checklist warned about the reset and remained usable until reload.
- Clearing two saved marks after a simulated quota failure left both unchecked after reload. A damaged storage record was replaced on the next change. With normal storage, the corrected marks survived closing the original tab and opening another.
- A separate simulation blocked both browser storage APIs for the entire site. Both themes logged storage errors even on homepages without a reading path. Luma reported errors in its storage and customer data scripts. The Hyvä error had no usable stack trace. Normal browsing and the quota test produced no such errors.
- The CMS page reached a full page cache hit on each store. The separate article responses stayed private with `no-store`, preserved the Magento vary cookie and contained no restricted title. All three article links returned HTTP 200 on each storefront.
- The Magento reading path suite passed 22 checks, including revision changes. The Page Builder suite passed 16 checks. The fragment response suite passed two tests with 23 assertions.
- The test page, store associations, four articles and their revisions were removed. Both storefronts returned HTTP 404 for the page and the three previously accessible article URLs.

### Repeat the published page test

On a development store, publish a CMS page with one reading path and at least three guest-visible articles. Use a different duration for each article and add a restricted article between them. Open the public page as a guest to check the expected order, access rules and total time. Supply the actual page URLs to the test.

Use Node.js with the `playwright` package and Chromium available in the test environment. From the Magento root, run the following command with the two page URLs in the environment variables.

```sh
node app/code/KramKit/Blog/Test/ReadingPathStorefront.cjs "$HYVA_CMS_URL" "$LUMA_CMS_URL"
```

The test uses fresh browser contexts and simulates failures only for the reading progress key. After testing, remove temporary pages and articles from the development store.

## Page Builder in 1.2.2

The local Admin test used a temporary editor with two-factor authentication. A disabled CMS page for all store views contained one KramKit Blog block in a column. After each save, the editor returned to the Pages grid, reopened the page and inspected the block settings.

- The first three-article path and a second order both persisted. The CMS initially warned about a restricted attribute. The same warning occurred on a row without the blog block. The validator accepted the complete page after registering the Hyvä `data-background-lazy-load` attribute for `div` elements.
- With the final form, switching to **Latest** exchanged the ID list for topic and count controls. Returning to **Reading path** restored the IDs. Duplicate and empty lists blocked the block save with inline errors.
- A third order and a single-article path both saved without warnings. Reopening restored the selection and exact IDs. The saved Page Builder attributes and widget directive agreed.
- The CMS filter rendered the stored content for both store views. HTTP requests to the resulting Hyvä and Luma selection URLs returned the expected steps in order. The page itself remained disabled. The editor signed out and the test page, articles, account and role were removed.

Run `php app/code/KramKit/Blog/Test/PageBuilder.php --local` from the development store root with Page Builder enabled. The 16 checks cover the Admin layout, form provider, field bindings, input rules and CMS validation. The reading path suite passed 19 checks. The fragment response suite passed two tests with 23 assertions.

## Article selections in 1.2.1

Run this test from the Magento development root after refreshing the module and generated classes.

```sh
vendor/bin/phpunit --no-configuration --do-not-cache-result --bootstrap app/bootstrap.php app/code/KramKit/Blog/Test/FragmentResponseTest.php
```

The test renders disabled, empty and populated product selections with the Magento page cache plugin. It checks the response headers and HTML, protects the page context and verifies that ordinary raw responses still use Magento’s vary handling. It needs no article writes.

For a storefront check, enable full page caching and open a product with a Blog placement in a fresh guest session. Wait for the selection request to finish and revisit the same product. Check the following on each store view.

- The `kkblog/index/strip` response is private and marked `no-store`, including for an empty selection. It never sets or deletes `X-Magento-Vary`.
- If the page set a vary cookie, the next document request sends it unchanged. The default store context can have no cookie.
- When the document is cacheable and warmed, check for a repeat `HIT` in `X-Magento-Cache-Debug` where available. Inspect other background requests if the cookie disappears.
- Verify automatic suggestions, search and ordered reading paths with visible and restricted articles. Keep store and customer group filters in place.

## Reading paths in 1.2.0

- On the refreshed local installation, 30 API checks and 19 reading path checks passed. These covered ordered results, design metadata, time offsets, invalid lists, visibility rules, CMS directive rendering, Page Builder markup validation and compatibility with automatic recommendations. Test records were rolled back.
- Requests to the Hyvä and Luma storefronts and GraphQL verified the same store-specific result. A three-ID selection produced two visible articles in the first store and no steps in the second. The first run omitted the GraphQL store header, so both GraphQL requests used the default store. Passing each store code explicitly resolved the mismatch. The HTTP fixtures were removed.
- In a browser with sample content, marking a three-minute article reduced the remaining estimate from 12 to 9 minutes. The selection survived reload. Marking all steps completed the path, and clearing them restored the original estimate. Text and controls fit a 390-pixel container.
- Initial coverage included directive serialization and reopening with the converter and Magento widget generator. The authenticated CMS page checks are recorded under 1.2.2.

## Installation and functional checks for 1.1.0

- The native schema upgrade and Magento database status check passed. Dependency injection compilation passed in an isolated Magento copy with the blog enabled. An earlier full-stack build had failed on an unrelated controller. A new copy with the current local extension set then compiled successfully. The configuration, routes, ACL, widgets, cron definitions, email templates, GraphQL schema and Page Builder content type loaded. The XML schema check covered 31 files. PHP, template, JavaScript and Composer validation passed.
- The core integration suite passed 29 checks. The editorial controller suite exercised draft creation, publication, revision restoration, duplication, review and deletion under simulated roles. The API suite passed 21 checks, and 32 more covered GraphQL actions, sign-in rules, duplicate likes, moderation and rate limits.
- A 55-assertion HTTP run used both storefronts. It checked public and restricted articles, article and collection metadata, feeds, sitemap, GraphQL, denied guest access to editorial REST, and unpublishing a previously cached article. Test records were removed.
- Browser checks on rendered templates covered the 28 listing choices and article pages at 390 and 1,440 pixels. No horizontal overflow was observed in the 112 sample renders. Selection, editing, reordering, undo, redo, source switching and preview were exercised on rendered controls. These checks do not measure usability with real merchants.
- The article selection widget and both email templates rendered for both stores. Fake transports covered consent, expiration, unsubscribe, retries, configurable batching, duplicate suppression and uncertain handoffs. No campaign or assistant requests were sent to an external provider.
- The commerce and discovery suite passed 18 checks. It exercised linked products, simulated cart and order events, net invoice totals, locale links, visibility and sitemap splitting. The split test used two URLs per file and verified the concatenated sequence against the single-file sitemap. Order data was isolated in temporary tables.
- All 12 file format parsers and the Magento CLI preview passed. A connection-local staging table verified preview, scoped draft import, duplicate suppression, a rejected ambiguous source and unchanged source data. The assistant used a simulated provider for text and cover checks.
- The offline handbook includes eight linked sections and two embedded illustrations. The release check compares every archive entry with its source and checks language, local links, templates and JSON.

## Performance measurements for 1.0 and 1.1

### Reader service

The paired test alternated KramKit Blog 1.0 and 1.1 in the same Magento process against the same upgraded database. It used 120 articles with 10,685-byte HTML bodies and a 12-part series. Each route had four warm-ups and 80 timed samples per release. The SQL profile sampled a warmed call. Times cover the reader service, excluding page rendering, PHP startup, transport and browser work.

| Route | SQL calls 1.0 → 1.1 | Median ms 1.0 → 1.1 | p95 ms 1.0 → 1.1 |
| --- | --- | --- | --- |
| Category | 7 → 1 | 11.821 → 0.863 | 48.731 → 4.121 |
| Article | 20 → 3 | 29.688 → 2.173 | 140.232 → 13.560 |
| Search | 7 → 6 | 14.879 → 9.464 | 34.903 → 24.646 |

The 1.1 reader bypasses its data cache inside a transaction, during search, after page ten and for popular or oldest sorting. An independent transaction-only run counted 6, 12 and 6 SQL calls respectively. Repeating with published fixtures confirmed 1, 3 and 6. Withdrawing, restricting and expiring test content invalidated access. The fixture contained no linked product prices or large discussion threads.

### Storefront HTTP

A four-client loopback run requested a Hyvä category and article 24 times each after warm-up. Every response was checked for the expected article text. These two sequential runs occurred under different machine loads, with concurrent build activity during the later run. They cannot isolate the effect of this module.

| Release | Responses/s | Category median / p95 ms | Article median / p95 ms |
| --- | --- | --- | --- |
| 1.0 | 22.24 | 155.77 / 221.56 | 164.76 / 243.61 |
| 1.1 | 5.57 | 678.14 / 972.44 | 680.84 / 885.87 |

A second test ran both releases side by side. Two isolated PHP 8.4 loopback workers used the same Magento and Hyvä versions, the same database and separate warmed caches. Other extensions from this vendor were excluded from both workers. The client alternated the order of the two releases on each pass. It sent one request at a time, read the complete HTML and checked for expected content. Each route received four warm-ups and 32 measured requests per release.

| Route | Median ms 1.0 → 1.1 | p95 ms 1.0 → 1.1 | Faster 1.1 responses |
| --- | --- | --- | --- |
| Category | 248.30 → 248.09 | 381.58 → 389.34 | 15 of 32 |
| Article | 287.62 → 244.82 | 466.48 → 504.52 | 24 of 32 |

The article median fell by 14.9%. The category median was effectively unchanged. The slowest requests remained variable and p95 increased on both routes. A sample of 32 puts p95 at the second slowest observation. The paired test shows an improvement for typical article requests in this environment. It does not show a consistent reduction in end-to-end latency across the store.

### Reproduce the service checks

Run the following commands from the root of a disposable development store. Use an isolated site with no customers, mail delivery or external consumers. The first command rolls back the rows. The second explicitly publishes fixtures, checks visibility changes and removes its own records. Auto-increment values can advance. The supplied test uses five warm-ups and 60 samples per route on the installed version.

```sh
php app/code/KramKit/Blog/Test/Benchmark.php --local
php app/code/KramKit/Blog/Test/Benchmark.php --local --publish-fixtures --disposable
```

## Remaining acceptance

Before deployment, repeat the Page Builder workflow with the target store's roles and theme. Exercise publishing permissions, form keys, media and revision recovery. Verify authenticated API calls over HTTP, the real email transport, provider quotas and content review with a test account. Check the target store's product pricing, invoice and credit memo flow, consent policy, reverse proxy and cache invalidation. An API-only checkout may omit the Magento cart events used for attribution.

Repeat the load test with representative content, a production-mode build and comparable server resources. Check both cold and warm caches, authenticated groups, concurrent readers and mobile browser performance. These tests do not establish a production capacity limit or an advantage over a different product.
