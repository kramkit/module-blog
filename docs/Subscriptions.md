# Article email subscriptions

Enable **Stores → Configuration → General → KramKit Blog → Article Email Subscriptions → Enable Article Email Subscriptions** for the intended store view. The feature starts disabled and requires the storefront and Magento cron. Set a working sender identity under **Store Email Addresses**. The store can use the built-in templates or choose templates made through **Marketing → Communications → Email Templates**. Keep the confirmation URL in the confirmation template and the unsubscribe URL in the article template.

The blog listing and article pages show a signup form. Shoppers enter an email address and agree to receive new article emails. They must open the confirmation link and submit the confirmation form within 24 hours. An existing or rate-limited signup gets the same acknowledgment as a new one. Signup is limited to 12 requests per source and store per hour with at least 20 minutes between confirmation emails to the same address.

An article email contains the article title, a short summary, a link to the store view and an unsubscribe link. The HTTPS settings and email delivery are provided by Magento. A subscriber can follow the link and unsubscribe after the blog or the feature has been disabled. Following the link alone does not change subscription state. The action requires form submission, so email link scanners do not silently confirm or unsubscribe a shopper.

## Campaign behavior

The first cron run after activation establishes the store's starting point. Later runs discover newly published articles in that store. Schedule the first announcement after cron has established the starting point. Campaigns skip drafts, future or expired articles, articles restricted to any customer group, articles excluded from public discovery, and articles published more than 24 hours ago. Subscribers must have confirmed before the publication time. The job rechecks the article's status and visibility before handoff.

Each store has a separate campaign per article. Use **Recipients per campaign per run** to set a batch size from 1 to 250 for each store view. Each five-minute run attempts that many recipients per campaign and up to four times that number across the store. The defaults are 10 and 40. Check cron duration, provider quotas and audience size before raising the limit. Campaigns close after 24 hours even if delivery is incomplete. Suspending the feature cancels open work when cron observes the change. A later cron run starts from a fresh activation point. Disabling the feature retains confirmed subscriptions.

The queue retries message preparation up to three times. It records progress before handing a message to Magento's mail transport. A transport exception or process interruption after that point can leave delivery unconfirmed. The queue skips that handoff on the next run to avoid a duplicate email. A transport acceptance counts as handed off for delivery. Mailbox receipt depends on the configured mail service.

With the configuration permission, open **Insights → Email subscriptions** to check pending and confirmed signups per store. Review accepted and unconfirmed counts for the last 20 campaigns without displaying addresses.

## Subscription data

The module stores the address, store view, consent text version, request time and confirmation time. It keeps a one-way hash of the single-use confirmation token and an encrypted copy and lookup hash of the unsubscribe token. Cron removes expired pending requests and old keyed rate counters in batches. Unsubscribing removes the address and its token records. Campaign rows retain only progress and aggregate counts until their article or store is deleted.

On a development instance with two store views, run `php app/code/KramKit/Blog/Test/Subscriptions.php --local` from the Magento root. The test uses disposable rows in a rolled-back transaction and a fake mail transport.
