# KramKit Blog HTTP performance

Release 1.3.1 reduces the work for article selections and lets one reading path load with the other widgets. Full page timings still depend heavily on the Magento installation and theme.

## What changed

On two local storefronts, the median paired change with direct rendering ranged from -7.6% to -6.4% across eight fragment cases. The standard block lifecycle produced -0.3% to +0.2% on the same index. For full article and category pages the paired change was 0.0% to +0.1%. These results do not establish a general full page speedup.

The previous 2.6% to 11.4% increases came from separate 1.2.3 and 1.3.0 HTTP rounds on a shared developer host. The original measurements had no control route or controller entry timestamps. They cannot identify a single historical cause. This test compares the archived 1.3.0 code with 1.3.1. No 1.2.3 installation was available for a new direct comparison.

In one warm Hyvä selection profile, a block observer used about 6.6 ms. The direct path loaded 302 fewer PHP files in the instrumented request, including the effect of deferring catalog construction. Other Magento installations can have a different set of observers. Both rendering modes keep store, customer group, publication window, template validation and private response checks.

## Three simultaneous requests

Each round sent the same guest URL to three local PHP workers at once. The request order rotated through all six permutations. Each theme and route has 42 observations for each version or mode after two warm-ups. Both code versions used the upgraded database index. The test isolates PHP changes and does not count the SQL gain from installing the index.

All timings are milliseconds. Standard uses normal block events. Direct uses the optional setting. Paired change is the median of the percentage changes for corresponding requests against 1.3.0. It can differ from comparing the two independent medians. A negative change is faster. The p95 is the nearest-rank 95th percentile.

### Hyvä

| Route | 1.3.0 | Standard | Direct | Paired standard | Paired direct | p95 old | p95 standard | p95 direct |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Article | 197.33 | 197.78 | 199.45 | 0.0% | 0.0% | 229.82 | 234.38 | 231.04 |
| Category | 200.06 | 200.39 | 199.74 | 0.0% | +0.1% | 253.20 | 245.68 | 245.99 |
| Reading path | 104.25 | 101.09 | 94.13 | -0.3% | -7.6% | 149.00 | 131.73 | 121.99 |
| Latest | 101.96 | 101.85 | 95.52 | +0.1% | -6.8% | 118.14 | 116.34 | 106.92 |
| Product links | 102.95 | 102.96 | 95.08 | 0.0% | -6.7% | 118.50 | 119.12 | 113.57 |
| Search | 102.42 | 102.22 | 96.33 | 0.0% | -6.6% | 119.67 | 120.11 | 114.54 |
| Account login | 190.56 | 189.11 | 189.42 | -0.2% | +0.1% | 222.66 | 223.48 | 223.89 |

### Luma

| Route | 1.3.0 | Standard | Direct | Paired standard | Paired direct | p95 old | p95 standard | p95 direct |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Article | 171.35 | 172.14 | 171.44 | 0.0% | 0.0% | 236.66 | 246.08 | 238.58 |
| Category | 172.06 | 172.45 | 171.99 | +0.1% | 0.0% | 214.70 | 229.44 | 216.64 |
| Reading path | 100.94 | 101.28 | 94.13 | +0.2% | -7.2% | 132.64 | 133.24 | 122.51 |
| Latest | 99.58 | 100.89 | 93.61 | +0.1% | -6.8% | 122.88 | 123.00 | 112.34 |
| Product links | 100.99 | 101.25 | 94.90 | +0.2% | -7.3% | 126.93 | 130.79 | 121.69 |
| Search | 102.27 | 102.56 | 95.69 | 0.0% | -6.4% | 123.94 | 135.55 | 118.40 |
| Account login | 173.23 | 172.62 | 172.00 | -0.1% | -0.1% | 199.01 | 199.62 | 194.69 |

## Alternating versions

A second design sent up to three requests for different routes, then replayed that group on the other version. The next round reversed version order. Each theme and route has 60 observations per version. The account login control uses the same Magento storefront and does not run the blog controller.

### Hyvä

| Route | 1.3.0 | 1.3.1 direct | Median change | Paired change | p95 old | p95 direct |
| --- | --- | --- | --- | --- | --- | --- |
| Article | 212.19 | 214.59 | +1.1% | -0.8% | 387.23 | 409.35 |
| Category | 207.17 | 205.57 | -0.8% | -0.6% | 383.16 | 414.92 |
| Reading path | 107.95 | 98.92 | -8.4% | -7.4% | 210.48 | 220.46 |
| Latest | 106.79 | 101.23 | -5.2% | -5.2% | 203.58 | 193.52 |
| Product links | 112.47 | 99.30 | -11.7% | -9.7% | 190.70 | 200.47 |
| Search | 108.25 | 101.86 | -5.9% | -6.6% | 185.79 | 171.52 |
| Account login | 200.72 | 201.91 | +0.6% | +0.6% | 355.71 | 408.45 |

### Luma

| Route | 1.3.0 | 1.3.1 direct | Median change | Paired change | p95 old | p95 direct |
| --- | --- | --- | --- | --- | --- | --- |
| Article | 184.16 | 178.08 | -3.3% | -0.3% | 360.38 | 393.65 |
| Category | 180.75 | 175.18 | -3.1% | +0.2% | 295.20 | 390.89 |
| Reading path | 107.61 | 100.48 | -6.6% | -7.1% | 184.51 | 197.16 |
| Latest | 111.31 | 101.27 | -9.0% | -7.5% | 212.38 | 232.35 |
| Product links | 108.06 | 99.21 | -8.2% | -5.8% | 191.53 | 164.34 |
| Search | 108.37 | 102.77 | -5.2% | -5.9% | 151.41 | 192.19 |
| Account login | 184.38 | 186.08 | +0.9% | +2.2% | 369.96 | 392.39 |

The slowest alternating blog request took 10,935.28 ms. The temporary server timer recorded 10,671.63 ms before loading the blog controller. This includes PHP startup, Magento initialization and routing inside the worker. Other requests stalled at the same time. The data cannot distinguish contention for CPU, storage or shared services. No slow responses were removed.

## Installed storefront checks

The usual storefront URLs were measured before and after the code and schema update, with 40 visits per route and theme in each window. The two windows were separated in time. Their route order and host load differed. The control route also changed, so these raw differences should not be attributed entirely to the module.

| Theme and route | Before | After | Change | p95 before | p95 after |
| --- | --- | --- | --- | --- | --- |
| Hyvä / Article | 200.09 | 204.43 | +2.2% | 225.27 | 279.32 |
| Hyvä / Category | 194.76 | 204.88 | +5.2% | 231.95 | 298.67 |
| Hyvä / Reading path | 98.49 | 95.83 | -2.7% | 113.25 | 142.34 |
| Hyvä / Latest | 104.71 | 96.76 | -7.6% | 115.58 | 138.33 |
| Hyvä / Product links | 102.79 | 97.22 | -5.4% | 128.35 | 132.91 |
| Hyvä / Search | 105.11 | 98.72 | -6.1% | 120.19 | 138.96 |
| Hyvä / Account login | 188.66 | 198.82 | +5.4% | 218.01 | 289.06 |
| Luma / Article | 167.11 | 181.36 | +8.5% | 213.90 | 260.74 |
| Luma / Category | 174.13 | 177.30 | +1.8% | 210.41 | 240.15 |
| Luma / Reading path | 100.64 | 96.57 | -4.0% | 128.74 | 134.90 |
| Luma / Latest | 101.52 | 98.52 | -3.0% | 113.50 | 140.92 |
| Luma / Product links | 101.68 | 98.55 | -3.1% | 118.27 | 138.51 |
| Luma / Search | 104.86 | 94.27 | -10.1% | 120.99 | 139.96 |
| Luma / Account login | 174.11 | 185.57 | +6.6% | 196.47 | 254.90 |

## Reading path with widgets

The same browser session requested twelve distinct widgets and one reading path. The earlier workflow started two requests concurrently. The new workflow requested one JSON response. This separate experiment used 1.3.1 with direct rendering for both cases and compared the decoded HTML of all thirteen entries, including an empty discussion. Each theme had two warm-up pairs and twenty alternating timed pairs. Every pair matched.

| Theme | Two requests | One request | Median change | p95 two | p95 one |
| --- | --- | --- | --- | --- | --- |
| Hyvä | 145.12 | 112.70 | -22.3% | 173.20 | 127.24 |
| Luma | 150.85 | 113.27 | -24.9% | 187.17 | 125.03 |

This measures time until all fragments have arrived and been decoded. A slow widget can delay the path in a combined response. No measurement here estimates the first visible card or the full browser load time.

## Database and controllers

A database execution plan on 120 articles showed a sort on the latest and matching article queries. The new index on status, publication time and ID let MySQL walk rows in reverse order and stop after six matches. A search with no match still examines the eligible text. The new index consumes storage and adds work to writes.

These controller timings use a connection-local copy of the article table with the corresponding release indexes. Four rounds per release and theme ran four warm-ups and 80 timed calls per fragment, then a separate SQL count. The table shows medians across the four round medians. Each corresponding response had the same complete SHA-256 digest. The controllers run in a warm PHP process, which excludes most request startup costs.

| Theme and route | 1.3.0 | 1.3.1 direct | Change | SQL calls |
| --- | --- | --- | --- | --- |
| Hyvä / Reading path | 0.828 | 0.770 | -7.1% | 1 → 1 |
| Hyvä / Latest | 1.565 | 1.107 | -29.3% | 2 → 2 |
| Hyvä / Product links | 1.951 | 1.324 | -32.1% | 2 → 2 |
| Hyvä / Search | 6.210 | 1.668 | -73.1% | 2 → 2 |
| Luma / Reading path | 1.286 | 0.750 | -41.7% | 1 → 1 |
| Luma / Latest | 2.240 | 1.157 | -48.3% | 2 → 2 |
| Luma / Product links | 1.996 | 1.369 | -31.4% | 2 → 2 |
| Luma / Search | 5.333 | 1.714 | -67.9% | 2 → 2 |

The article cache checks the content generation and live likes in one query. Product pricing and discussion still resolve on each request. Navigation loads term usage with the term list. A missing article no longer loads the archive or navigation. Language links use at most one query for an entire translation family. The standard and direct modes share these changes.

## Deployment and reproduction

Run the Magento schema upgrade, rebuild generated classes, deploy current static assets and clean the configuration, block and full page caches. The optional switch is under Stores → Configuration → General → KramKit Blog → Reading and discovery → Render built-in blog fragments directly. It starts disabled. Check customer groups, prices and store-specific labels before turning it on for a store view.

Direct rendering uses the Magento file validator and template engine on the bundled fragment templates. It skips generic block events and toHtml plugins. Keep the standard mode if an extension depends on those hooks. Theme overrides retain normal rendering. Both modes return private, non-cacheable HTML or JSON. Never enable a shared cache on the two fragment endpoints.

This test used Magento Open Source 2.4.9 in developer mode, PHP 8.4.18, MySQL 8.4, nginx and PHP-FPM. Both themes used the same 120 shared posts, four terms, one restricted post, 24 SKU assignments and 40 titles containing the search word. A test-only PHP entry point selected the archived or updated module classes and the corresponding catalog injection inside one private worker pool. All requests followed normal Magento routing. Timers were only enabled on the isolated test server. No profiling endpoint is part of the package.

The measurements CSV also retains a preliminary 12-round pilot before the index change and a 60-round preflight with the new index before finalizing the opt-in switch. These are separate from the final comparisons. The installed runs used the normal store ports. Fragment headers, store links, guest exclusions and exact card order were checked throughout. Article and category pages were checked for their blog container, private response and canonical route. Form keys and other dynamic page content make whole-page digests vary.

To repeat the installed checks, use a disposable HTTP storefront on loopback. Collect an article slug, category slug, visible product SKU and search term that each yield the required results. Provide six matching cards for latest, product and search. Set the ordered article IDs and the expected visible subset for the guest. The example uses two store views with the same blog root. Replace the values in a local fixture file before running the commands from the Magento root.

```json
{
  "stores": {"Hyvä": "http://store.test:8184/", "Luma": "http://store.test:8185/"},
  "root": "blog", "article": "walk-day-6", "category": "field-guides",
  "sku": "TRAIL-01", "query": "coastal",
  "ids": [1, 2, 3, 4, 5, 6], "visible": [1, 3, 4, 5, 6]
}
```

```sh
node app/code/KramKit/Blog/Test/HttpBenchmark.cjs --local /tmp/fixture.json 40 > /tmp/storefront.csv
php app/code/KramKit/Blog/Test/FragmentBenchmark.php --local 1 1,2,3,4,5,6 5 TRAIL-01 coastal
```

The Node.js runner uses up to three concurrent connections, repeats a fixed shuffle, checks the responses and records timings after two warm-ups. It uses no external packages. Repeat with each installed version in alternating order. Monitor the control route. The runner does not switch releases, change configuration or create fixtures. Guest visits can increment view counters. Use a representative catalog and production-mode staging environment for capacity planning.
