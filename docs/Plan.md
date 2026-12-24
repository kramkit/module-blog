# KramKit Blog delivery plan

## Product goal

Help a merchant publish useful guides, connect them to products and keep information accurate over time. Readers should be able to discover, save, resume and discuss a guide on the phone they shop with.

## Build and verification order

1. **Publishing rules.** Create the module, configuration, permissions and schema. Enforce UTC publication windows, store and audience scope, URL uniqueness, safe content, edit conflicts and recoverable revisions. Check each boundary with fixtures.
2. **Editorial workspace.** Support drafting, review, preview, duplication, scheduling, taxonomy, bulk operations, revision recovery and discussion moderation. Surface due reviews and prevent an editor from accidentally overwriting a newer version.
3. **Reading and discovery.** Build a responsive journal, search, archive, category tree, authors, tags, ordered series and a focused reading experience. Add progress, bookmarks, article navigation, discussion, sharing and commerce links. Verify with and without imagery on Hyvä and Luma.
4. **Distribution.** Add store-scoped metadata, article markup, redirects, XML and JSON syndication, an XML sitemap, GraphQL reads, CMS placement, catalog search and product links. Check that audience restrictions also apply to secondary surfaces.
5. **Migration and release.** Provide a preview-first import and export workflow. Test on a local Magento installation with a second website, review language, package integrity and installation instructions. Record actual verification and limitations.

## Expansion and acceptance plan

1. Measure the installed baseline on a disposable two-store development site. Use the same fixtures, warm-up, concurrency and correctness assertions after integration.
2. Build structural reading layouts and keep existing saved selections valid. Exercise mobile navigation, saved articles, headings, product links and keyboard controls.
3. Build an accessible visual editor that round-trips supported HTML. Integrate article selection with Page Builder and keep a plain HTML workflow.
4. Offer opt-in assisted writing with role controls and explicit editorial approval. Verify the disabled path and a simulated provider without transmitting merchant content.
5. Automate metadata, language alternates, discovery links and structured data. Check visibility at publication, expiry and store boundaries.
6. Connect product visits to invoiced revenue with a bounded attribution window, reporting permissions, currency separation and refund handling.
7. Add store-specific confirmed subscriptions, unsubscribe and scheduled delivery. Test timing, retries and duplicate suppression using a recording transport.
8. Extend REST and GraphQL coverage, validate permissions and preserve existing queries. Expand migration inputs with preview, validation and duplicate handling.
9. Re-run local functional and load checks. Review the installed copy, document measured results, verify the archive against the source and record remaining acceptance work.

## Release 1.3.0

1. Reuse 120 fixed articles on two storefronts. Record old and new fragment query counts, response equivalence, elapsed time and HTTP variability.
2. Move optional product ranking to editorial writes. Verify preview, manual ordering, stored scope, price hydration and refresh without an editorial revision.
3. Create and review a dedicated edition without changing storefront coverage. Test conflicts, authorization and atomic switching. Keep a safe fallback for store-specific CMS content.
4. Extend Magento widget placement and Page Builder. Validate conditional inputs, guest exclusions and reading progress on both mobile and desktop. Check the Hyvä component configuration and renderer separately from licensed editor acceptance.
5. Refresh installed copies, validate package structure and publish repeatable automated tests and a facilitator script. Record human observations only after a real session.

## Release 1.3.1

1. Measure the installed release on two themes and include a control page outside the blog. Split the time at controller dispatch.
2. Check index selection, cache hits, publication cutoffs, group visibility, store editions and compatibility with block extensions.
3. Compare the same set of widgets and one reading path on both storefronts. Require identical fragments and retained progress.
4. Repeat the HTTP measurements with balanced request order. Keep the unfiltered data, including slow responses, and report the limits of the test.
