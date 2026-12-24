# KramKit Blog API

## Storefront GraphQL

Send requests to Magento's `/graphql` endpoint. Use the Magento `Store` header for the store-view code and a Magento customer bearer token for customer-specific content. Guest requests use the guest customer group. Magento checks the customer's website when accounts are scoped to a website.

The storefront must be enabled for the store view. Every lookup applies store assignment, publication and expiry dates, and customer group rules. Related articles, series parts and chronological neighbors follow the same rules. Taxonomy contains enabled terms associated with visible articles and their enabled ancestors.

- `kramKitBlogSettings.design` returns the active listing key, translated label, cover style and repeating card styles. It returns `null` when the blog is disabled. Clients can render their own components with the same editorial settings.
- `kramKitBlogReadingPath` accepts 1–12 distinct positive article IDs in reading order. Unavailable articles are omitted. Positions start at 1 and time offsets start at 0. Durations are in whole minutes. No reading progress is sent to the server.
- `kramKitBlog` searches and lists articles. The existing `slug`, `search`, `term_id`, `featured`, `page`, and `page_size` arguments remain available. Use `term_ids` to require multiple term matches. Category matches include visible descendants. Additional filters include `archive_month` (UTC, `YYYY-MM`) and `product_sku` for products visible in the store catalog when product placement is enabled. Sort by `LATEST`, `OLDEST`, `POPULAR`, `FEATURED`, or `SERIES`.
- `kramKitBlogArticle` accepts one numeric `id` or one `slug`. A retired slug resolves to its visible article with the current slug and URL. An unavailable article returns `null`.
- `kramKitBlogTerms` accepts `kind`, `slug`, and `parent_id` filters. Use `parent_id: 0` for terms at the visible root. The term kinds are `CATEGORY`, `AUTHOR`, `TAG`, and `SERIES`.

### Reading paths in a headless storefront

Send the `Store` HTTP header with the store view code, for example `Store: default`. A website hostname alone can resolve to the default GraphQL store. Use an existing set of article IDs.

```graphql
query ReadingPath {
  kramKitBlogSettings { design { key label cover cards } }
  kramKitBlogReadingPath(article_ids: [18, 7, 23]) {
    total_count
    total_minutes
    steps {
      position
      starts_at_minute
      reading_minutes
      article { id title url image_url image_alt }
    }
  }
}
```

A reader who can see only the first and third articles receives two consecutive steps. Use the returned positions and durations for navigation and progress. Hide the placement when there are no steps.

### Other listing and article fields

Article and series pages accept 1–48 items, with 12 by default. Term and comment pages accept 1–100 items, with 25 by default. A page beyond the result count returns an empty list. `page_info` gives the requested page, page size and total number of pages.

Article details include sanitized HTML, an excerpt, metadata, ordered series installments and product summaries. Use `rendered_html` with `headings` for section links. The original `body_html` field continues to return saved sanitized HTML. Related articles and products appear in editorial order, with up to 100 assigned references considered per field. Product summaries provide the SKU, name, image URL and product URL. Comment results contain approved discussion from the current store view when discussion is enabled for the store. Closing an article to new comments preserves its approved history. A hidden parent hides its descendants. Render comment bodies and names as text.

```graphql
query Guides($term: Int!, $slug: String!) {
  guides: kramKitBlog(term_id: $term, search: "coffee", page_size: 6) {
    total_count
    page_info { current_page page_size total_pages }
    items { title slug excerpt url }
  }
  guide: kramKitBlogArticle(slug: $slug) {
    title
    canonical_url
    rendered_html
    headings { id text level }
    products { sku name image_url url }
    series_articles { items { title slug series_part } }
    comments { items { id parent_id name body } }
  }
}
```

### Blog settings and reader actions

Query `kramKitBlogSettings` with the same `Store` header as the article request. Guests can read the blog title, introduction, home URL, metadata and feature flags for the current store view. A disabled blog returns `enabled: false`, empty strings and false feature flags. Use `comments_enabled` with the article's `comments_open` field to decide when to show a comment form. Render the introduction and metadata as text.

```graphql
query BlogSettings {
  kramKitBlogSettings {
    enabled title intro url meta_title meta_description
    comments_enabled likes_enabled search_enabled product_links_enabled
  }
}
```

The following mutations require an authenticated customer and a published article visible to that customer in the selected store view. Use a Magento customer bearer token from a headless client. Submit `name` as the display name for an approved comment and `body` as UTF-8 text. Names accept up to 100 characters and bodies accept up to 4,000. Omit `parent_id` for a new comment. To reply, supply the ID of a visible approved comment on the same article and store view. Both submissions return `PENDING` and go through the editorial moderation queue. A customer can submit one comment or reply every 30 seconds across articles and store views.

```graphql
mutation SubmitComment($comment: KramKitBlogCommentInput!) {
  kramKitBlogSubmitComment(input: $comment) { status }
}
```

`kramKitBlogLikeArticle` increments the article's existing storefront like count. Each customer can add one GraphQL like per article across store views, regardless of device or token. Repeating the mutation returns `added: false` and the current total. The total includes likes submitted through the Magento storefront.

```graphql
mutation LikeArticle($id: Int!) {
  kramKitBlogLikeArticle(article_id: $id) { added like_count }
}
```

## Editorial REST

Send requests to `/rest/<store_code>/V1/kramkit/blog` with a Magento admin or integration credential and the resources listed below. Use Magento's configured authentication for integrations. The REST API manages editorial content across stores and includes unpublished records, editorial notes and revisions. Use the GraphQL API for storefront reads.

| Method and path | Operation | Magento resource |
| --- | --- | --- |
| `GET /articles` | List articles. Optional `page`, `pageSize`, `status`, `search`, `storeId`, `termId`. | Studio |
| `GET /articles/{id}` | Read an article and its version. | Studio |
| `POST /articles` | Create an article. | Studio, Publish when published |
| `PUT /articles/{id}` | Update supplied fields. Requires the current `article.version`. | Studio, Publish when editing or setting published status |
| `DELETE /articles/{id}?version={version}` | Delete the specified version. | Delete, Publish when published |
| `GET /articles/{id}/revisions` | Read summaries newest first. Optional `page` and `pageSize`. | Studio |
| `GET /articles/{id}/revisions/{revision}` | Read an editorial snapshot. | Studio |
| `POST /articles/{id}/revisions/{revision}/restore` | Restore a snapshot as a new revision. Send the current `version`. | Studio, Publish when the current or restored status is published |
| `GET /terms` | List taxonomy. Optional `page`, `pageSize`, `kind`. | Terms |
| `GET /terms/{id}` | Read one term. | Terms |
| `POST /terms` | Create a category, tag, author or series. | Terms |
| `PUT /terms/{id}` | Edit a term. | Terms |
| `DELETE /terms/{id}` | Delete an unassigned term with no children. | Terms and Delete |
| `GET /comments` | Read the moderation queue. Optional `page`, `pageSize`, `status`, `articleId`, `storeId`. | Moderate |
| `GET /comments/{id}` | Read a comment. | Moderate |
| `PUT /comments/{id}` | Replace `name` and `body`. | Moderate |
| `POST /comments/{id}/status` | Set status to `pending`, `approved`, or `rejected`. | Moderate |
| `POST /comments/{id}/replies` | Add an approved reply with `name` and `body` beneath an approved comment. | Moderate |
| `DELETE /comments/{id}` | Delete a comment after removing its replies. | Moderate |

Pages default to 25 items and accept up to 100. List responses provide `items` and `total_count`. The revision summary endpoint returns the requested page as an array. Article list statuses include `draft`, `review`, `published`, `archived`, `live`, `scheduled`, `expired`, `expiring`, and `due`. For article lists, `storeId=0` selects records assigned to all store views. A nonzero store ID includes records assigned to that store and to all stores.

Create or update articles with an `article` object and taxonomy entries with a `term` object. Omitted and null update fields retain their existing values. Use an empty string to clear an optional date or string, and an empty array to clear a list. Use UTC for dates. Store IDs use Magento's numeric values, with `[0]` assigning a record to all store views. An empty set of group IDs exposes a published article to all customer groups. Use group ID `0` to explicitly include guests in a restricted audience. Set an optional `translation_key` to link authored translations according to the store's alternate-link settings.

A draft creation payload can contain a title, editorial HTML, and store assignments.

```json
{
  "article": {
    "title": "Choosing a coffee grinder",
    "slug": "choosing-a-coffee-grinder",
    "body": "<h2>Start with your brewing method</h2><p>Match the grind to the brew.</p>",
    "status": "draft",
    "store_ids": [1],
    "translation_key": "grinder-guide",
    "allow_comments": false
  }
}
```

When updating, send the last version returned by the API inside the article object.

```json
{
  "article": {
    "version": 1,
    "status": "published",
    "publish_at": "2027-01-18 09:00:00"
  }
}
```

A stale article update, restore or deletion returns HTTP 409. Fetch the current article and reconcile your changes before retrying. Magento reports missing resources as 404, permission failures as 401 or 403, and invalid input as 400. Each successful article write returns the resulting article and the new version. Editorial replies and successful delete operations return `true`.

## Development verification

Run the following command from a disposable local Magento development installation with the module installed.

```sh
php app/code/KramKit/Blog/Test/ApiIntegration.php --local
php app/code/KramKit/Blog/Test/GraphActions.php --local
```

The tests use Magento's service-contract input and output processors, GraphQL schema and query processor, and disposable database transactions. `GraphActions.php` exercises storefront settings and customer actions with customer and guest GraphQL contexts. Before rollout, use a dedicated authorized Magento integration to check HTTP routing and token permissions.

## Visual content and automatic products

Storefront article HTML and heading fields in the API describe the article editor text. A linked CMS block can provide different, store-specific HTML in the Magento storefront. Keep the text complete for headless clients, feeds and search. The CMS block identifier is managed through the permission-checked Admin editor.

When automatic matching is enabled, GraphQL product fields include the stored matches after manual choices and use current Magento product visibility and prices. The article SKU filter also considers automatic positions within the configured limit. A new recommendation is visible after the article is saved or the product matches are refreshed.
