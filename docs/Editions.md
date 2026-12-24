# Store view editions

Open a saved article in Blog Studio and use **Store view editions** to see which articles cover each store view. A store row shows the Magento store code, configured locale and editorial status. Shared coverage means the article is assigned to all store views or to several explicitly selected views. These assignments are separate from customer-group visibility and the Blog enabled setting.

## Prepare a localized draft

1. Save any source changes you want to copy. In **Store view editions**, choose a target and select **Create edition draft**.
2. Translate the copied title, excerpt, article body, SEO text and image description. Review the URL key, media, assigned categories and other terms, product SKUs and related articles for the target storefront.
3. Save the edition and review it in Preview. Review customer groups and indexing settings before publication.

The draft is assigned only to its target store view. It starts with a unique URL key and its own revision history. The source and edition share a translation key, which identifies their family. If the source uses a visual CMS block, the edition starts with the article body. Choose a CMS block for the target store view in the edition editor if needed. The draft keeps the restrictive customer-group and indexing settings of its source, and starts with its own publication and review dates, featured setting and canonical URL. Storefront coverage stays the same when you create a draft. If the source needs its first translation key, assigning it creates a source revision. A publisher must perform that first step for an article in Published status.

Select an existing dedicated edition from the store row when one already covers the target. An archived edition can also be reopened and revised. Multiple active store views can use the same locale and have separate articles. Language alternate links require a unique eligible live version for each locale, plus Blog and language alternates enabled in those store views. Customer-group restrictions, custom canonical URLs and exclusion from indexing can prevent alternate links.

## Publish an edition

For a store view with no overlapping published or scheduled coverage in the family, publish the edition through the article editor as usual.

If a shared live article currently covers the target store view, a publisher can use **Switch published coverage** from the saved edition. This action publishes a draft or an article in review immediately and removes the target from the shared article in the same transaction. The confirmation names the affected store and shared article. The shared article keeps its other assignments. Coverage formerly set to **All Store Views** becomes an explicit list of the other existing views, including inactive views. Assign future store views manually. The previous article URL stops opening in the switched store. If an old URL must be kept, arrange the storefront redirect before switching.

Immediate switching requires a single target with Blog enabled, a shared live article that can keep at least one other store view, empty publication and expiration dates on the edition, and unrestricted customer groups on both articles. For restricted audiences, scheduling or more complex scope changes, review the family’s publication windows and adjust the articles’ publication settings and store view assignments explicitly. Saves reject conflicting published or scheduled coverage for one store view in the same family. Publication windows can meet at the outgoing article’s expiration time.

## Local verification

Use a development Magento root with at least two active store views and an installed KramKit Blog module. Adjust the script path if the module is installed through Composer.

```sh
php app/code/KramKit/Blog/Test/Editions.php --local
```

The script exercises draft copying, version checks, role enforcement, publication conflicts, restricted audiences, coverage switching, and reciprocal language links. It rolls back its fixture records.
