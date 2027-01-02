# KramKit Blog

> [Guided demo](https://kramkit.com/extensions/blog/#demo) · [Screenshots](https://kramkit.com/extensions/blog/#extension-screenshots-title) · [Installation](https://kramkit.com/extensions/blog/#installation) · [Check compatibility](https://kramkit.com/tools/compatibility/) · [Request a free assessment](https://kramkit.com/assessment/?service=install&module=blog)

## 1.3.2-rc.1 · Staging release

Category filters keep their display order while avoiding repeated visits to categories reached through multiple branches.

Test on a staging copy before production use. Use the normal Magento deployment process and clean the affected caches.

A Magento editorial workspace and storefront for product guides, news and ordered reading series.

## Start here

Version 1.3.1 adds an index for chronological reads, reduces database round trips and combines one reading path with compatible widget requests. Run the normal schema upgrade, rebuild generated classes, deploy the updated selection script and clean full page and configuration caches. The optional **Render built-in blog fragments directly** setting starts disabled. See the [performance report](docs/Performance.md) for measurements and compatibility checks.

Version 1.3.0 adds store view editions, optional product matching, CMS block bodies and twelve more Magento widgets. Upgrades add a CMS block identifier and a store-scoped product match table. Run the database upgrade, rebuild generated classes, deploy assets for every active theme and locale, and clean Magento caches including compiled configuration. Automatic matching starts disabled.

The package root is the module root. For a manual installation, extract the package to `app/code/KramKit/Blog`. Verify that `registration.php` is directly inside that directory. Use the store's supported PHP version and its usual change window. Back up the database and media first.

```sh
php bin/magento module:enable KramKit_Blog
php bin/magento setup:upgrade
php bin/magento setup:di:compile
php bin/magento setup:static-content:deploy -f en_US
php bin/magento cache:clean
```

Open **Content → Elements → KramKit Blog**. Create a category and author in **Taxonomy**, then write and preview an article. Open **Stores → Configuration → General → KramKit Blog**, check the store scope and URL key, and enable the storefront. Fresh installations start with the storefront disabled. The default listing is `/blog/`.

## What ships

- An article library, a publication calendar, review deadlines, lifecycle filters, authoring controls, local recovery, bulk actions, revision comparison, restore and role-based permissions.
- Nested categories, tags, authors, ordered series, store assignments, customer group visibility, publication and expiration in UTC.
- 28 responsive listing designs with a visual configuration picker, a reading list, section navigation, reading progress, search, archive, article recommendations, moderated replies and likes.
- An accessible block editor, source editing, local writing tools and optional AI text and cover suggestions with explicit review.
- Ordered reading paths in CMS widgets, Page Builder and GraphQL, with an interactive checklist on the Magento storefront.
- Store view edition drafts and a publisher-confirmed switch from shared to dedicated coverage.
- Product suggestions from article text, optional stored matches by store view, manual ordering and optional product visit and invoice attribution.
- Thirteen Magento widgets, sixteen Page Builder display modes, a Hyvä CMS component declaration and store-specific visual bodies via CMS blocks.
- Confirmed subscriptions, store-specific campaigns, delivery progress and unsubscribe controls.
- Metadata rules, language links, canonical URLs, redirects, structured data, RSS, JSON Feed and an XML sitemap.
- Editorial REST services and storefront GraphQL including authenticated reader actions.
- Native export and preview-first import from database staging batches and 12 file formats, including archives, feeds, CMS exports, HTML and Markdown.

Email campaigns, attribution and external writing assistance start disabled. Only the optional AI feature needs a provider account and API key.

## Guidance and checks

- [Merchant and developer handbook](docs/Handbook.md)
- [Store view editions](docs/Editions.md)
- [Product suggestions and automatic matching](docs/ProductMatches.md)
- [CMS widgets](docs/Widgets.md)
- [Visual publishing and Hyvä CMS](docs/VisualContent.md)
- [Editor usability session script](docs/EditorValidation.md)
- [Performance measurements](docs/Performance.md)
- [Visual editor and writing assistant](docs/Editor.md)
- [Design catalog](docs/Layouts.md)
- [Email subscriptions](docs/Subscriptions.md)
- [REST and GraphQL](docs/API.md)
- [Content transfer](docs/Transfer.md)
- [Delivery plan](docs/Plan.md)
- [Release notes](CHANGELOG.md)
- [Verification and remaining acceptance](docs/Verification.md)

The reference environment is Magento Open Source 2.4.9 with PHP 8.4. Check your storefront, cache configuration, permissions and exact Magento dependency versions before release. The package declares PHP and module requirements in `composer.json`.

```sh
# Run from the Magento development root
php app/code/KramKit/Blog/Test/Transfer/transfer.php
php app/code/KramKit/Blog/Test/Integration.php --local
php app/code/KramKit/Blog/Test/Staging.php --local
php app/code/KramKit/Blog/Test/EditorialWorkflow.php --local
php app/code/KramKit/Blog/Test/ApiIntegration.php --local
php app/code/KramKit/Blog/Test/ReadingPath.php --local
php app/code/KramKit/Blog/Test/Widgets.php --local
node app/code/KramKit/Blog/Test/SelectionRequests.cjs
php app/code/KramKit/Blog/Test/Editions.php --local
php app/code/KramKit/Blog/Test/VisualContent.php --local
php app/code/KramKit/Blog/Test/ProductMatches.php
# With a development store view ID and a visible product SKU
php app/code/KramKit/Blog/Test/ProductMatches.php --local-catalog "$STORE_ID" "$SKU"
php app/code/KramKit/Blog/Test/StoredProducts.php --local "$STORE_ID" "$SKU"
# With Magento Page Builder enabled
node app/code/KramKit/Blog/Test/PageBuilderModes.cjs
php app/code/KramKit/Blog/Test/PageBuilder.php --local
vendor/bin/phpunit --no-configuration --do-not-cache-result --bootstrap app/bootstrap.php app/code/KramKit/Blog/Test/FragmentResponseTest.php
php app/code/KramKit/Blog/Test/GraphActions.php --local
php app/code/KramKit/Blog/Test/Commerce.php --local
php app/code/KramKit/Blog/Test/Subscriptions.php --local
php app/code/KramKit/Blog/Test/Benchmark.php --local
php app/code/KramKit/Blog/Test/Design.php
php app/code/KramKit/Blog/Test/Assistant.php
```

The integration suite uses a database transaction on a development installation. Two store views exercise cross-store isolation. It creates temporary rows, rolls them back and checks for residue. Use a disposable test database because database sequences can still advance.

Follow the [widget and Reading path browser checks](docs/Verification.md) on a development storefront. Playwright and Chromium are test tools and are unnecessary on the live store.

## License

MIT. See [LICENSE](LICENSE).
