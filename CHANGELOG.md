# KramKit Blog release notes

## 1.3.2-rc.1

Category filters keep their display order while avoiding repeated visits to categories reached through multiple branches.

Use the normal Magento deployment process and clean the affected caches. Verify this prerelease in staging.

## 1.3.1

- Added an index on status, publication time and article ID so recent results can be read in stable order without sorting all matches.
- Combined the reading cache generation and live reaction lookup. Included term usage in the navigation query, skipped navigation for missing article slugs and looked up a translation family once across store views.
- Deferred catalog initialization until a product is requested. Prices, visibility, comments and customer-specific output remain live.
- Added optional direct rendering for standalone fragments. Existing stores keep the normal block lifecycle by default. Overridden theme templates always retain it.
- Allowed one reading path to share a private HTTP response with up to twelve compatible widgets. A standalone path still uses the original URL. Added audience, fallback, mobile, request count and cache checks.

## 1.3.0

- Added related product suggestions with a per-store preview, matching words and individual or bulk acceptance. Optional automatic matches are stored when the article is saved and can be rebuilt with `kramkit:blog:match-products`.
- Added store view edition drafts, conflict checks for overlapping schedules, and a publisher-confirmed switch of shared coverage. An edition keeps a separate URL and revision history.
- Added twelve CMS widgets and made all sixteen display modes available in the Page Builder form. Added a Hyvä CMS component declaration and support for store-specific CMS block bodies, with the original article retained as a fallback.
- Reduced database queries for reading paths and article selections. Identical concurrent widget loads share a result and up to twelve distinct widgets can share a request. Each placement still has independent controls.
- Added automated Magento and browser checks, a performance report and an editor usability script.

Upgrade the declarative schema for `visual_block` and `kramkit_blog_product_match`. Rebuild generated code and static assets and clean configuration, compiled configuration, layout, block and full page caches. Existing articles use their original bodies. Product matching is opt-in. Test visual editing in the installed CMS before rollout.

## 1.2.3

- Fixed silent loss of Reading path progress when the browser runs out of local storage. If session storage works, the current tab keeps the marks through reloads. A visible notice explains the limit when storage is restricted.
- Kept the progress bar in sync with the checklist during rapid changes. Returning from an article through browser history refreshes the saved state.
- Added a browser test for published CMS pages, touch controls, reloads and storage failures. Extended the Magento checks for revised articles and store-specific progress.

Deploy the updated storefront JavaScript and CSS for every active theme and locale, then clean Magento caches. Existing progress keys and the database schema are unchanged.

## 1.2.2

- Fixed the Page Builder settings dialog and its connection to the selected block. Saving and reopening a CMS page preserves the reading order.
- Made the block easier to select on the stage. The preview shows the ordered IDs and the form shows only the controls for the chosen selection.
- Added inline validation for empty, duplicate, malformed and oversized ID lists. The form and widget generator use the same validation rules.
- Registered the Hyvä background loading attribute on Page Builder `div` containers so a row or column can pass CMS validation.
- Added an Admin integration test for the layout, form provider, field configuration and HTML validator.

Refresh dependency injection, deploy Admin static files for each active locale and clean the configuration, layout and block caches. Reload open Page Builder editors after saving any work. No schema change is required.

## 1.2.1

- Fixed article selections that could remove the Magento page cache cookie on a secondary store view. Empty and populated selections now preserve the page context and remain private and uncached.
- Added regression tests for product recommendations and the normal page cache handling of unrelated responses.

Regenerate dependency injection classes and clean Magento caches during the upgrade. This patch changes no database schema or storefront asset.

## 1.2.0

- Added ordered reading paths with visible reading times, checkboxes and browser progress for CMS and Page Builder placements. Existing automatic selections keep their layout.
- Displayed article IDs alongside URL keys in the article library.
- Added a storefront GraphQL query for ordered steps and cumulative reading times. Headless clients can also request the configured cover and listing styles.
- Registered the four placement data attributes for Page Builder containers during CMS validation.

Refresh configuration and layout caches, dependency injection and static assets during deployment. This release adds no database tables.

## 1.1.0

- Expanded the storefront to 28 listing designs with a visual configuration picker. Added a Page Builder article selection.
- Added a block editor, editing history, local suggestions and optional text and cover assistance with a separate permission.
- Added automated metadata, social cards, language links, topic sitemap entries and automatic sitemap splitting, collection markup and paging links.
- Added opt-in product visit measurement and invoiced revenue reporting with discount and refund handling.
- Added confirmed article subscriptions, rate controls, configurable campaign batches, reporting and unsubscribe.
- Added REST management services and extended GraphQL discovery, discussion and engagement.
- Added column, store and URL mappings and imports from database staging batches, feeds, Markdown, HTML, JSON Lines and structured CMS exports.
- Precomputed reading time and automatic excerpts and introduced store and audience-specific reading data caching.

Run the schema upgrade and regenerate dependency injection and static assets during the release. The upgrade backfills summaries in batches. External writing, subscriptions and revenue attribution are opt-in.

## 1.0.0

- Added an editorial workspace, audience-aware publication, deadline calendar, article version history and review reports.
- Added shoppable articles, product links, CMS and search placements, three discovery layouts and a responsive reader.
- Added threaded moderation, reading reminders stored in the browser, public discovery feeds, article markup and GraphQL reads.
- Added a preview-first migration workflow for existing content.

See the [handbook](docs/Handbook.md) for operational boundaries and rollout checks.
