# Related products from article content

In Blog Studio, open an editable article and choose a preview store view under **Related products**. Select **Suggest products from article** to match the current title, excerpt, and body against product names and SKUs in that store. The editor displays ranked suggestions with their SKUs and matching words. Use the individual **Add** buttons or **Add all suggestions** to append products to the existing selection, then save the article. Requesting suggestions alone has no effect on the saved article. Preview requires Blog Studio edit permission and Magento catalog product access. For an article with several store views, select each preview store to inspect its own catalog.

## Automatic storefront matches

**Suggest products from article content** is off by default. Enable it at the applicable store scope under the Blog reading settings, and keep **Show linked products in articles** enabled. The automatic limit defaults to 4 per article and store view and accepts values from 1 to 12. Manually linked products keep their editorial order and precede the automatic matches. A selected product appears at most once. Magento supplies product URLs and prices at display time.

Saving a post refreshes matches for its active, enabled store views. Matches are stored by article and store view. To refresh older articles after enabling the feature, or after changing catalog names, SKUs, website assignments or visibility, run this from the Magento installation root:

```sh
bin/magento kramkit:blog:match-products
bin/magento kramkit:blog:match-products --post-id=123
```

The first command processes articles in batches. The second refreshes one article. A refresh updates the match list without creating an editorial revision. If another editor changes an article during the refresh, the command preserves their write and reports the skipped article for a retry.

Matching uses Unicode words from the title, excerpt, and the first 64 KiB of article HTML. Title and excerpt matches carry more weight. A product can also score for an explicit SKU or product name. A store-scoped catalog query returns at most 96 candidates for ranking. The catalog query can still scan and sort a larger number of records. Measure save time on a representative catalog and schedule bulk refreshes for quiet periods. Matching uses the product name and SKU, so synonyms, misspellings, and product descriptions can require manual selection. An unavailable product is omitted on the storefront. Refresh the matches to replace vacated automatic positions.
