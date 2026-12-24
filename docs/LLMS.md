# LLMS documents

Enable KramKit SEO Suite and **Publish llms.txt** for the intended store view. Separate switches publish `llms-full.txt` and `.well-known/llms-manifest.json`. Paths are relative to the store base URL. Disabled documents and missing or outdated snapshots return 404.

## Document contents

The module covers categories, products, and CMS pages in the current Magento Open Source storefront. Configuration can disable sections, edit the introduction and contact text, add Markdown, cap section lengths, and exclude unsalable products or selected IDs. Set the `llms` exclusion in an entity editor as needed. Add manual entries as one `relative URL | title` pair per line. **Use Only Manual Links** publishes those entries alone. Use public page URLs.

The short document includes links and summaries. The full version can also include SKU, indexed base price for guests, availability from the website's stock, and image URL. Prices use the base currency and can differ from shopper totals after tax or conversion. Automatic descriptions remove scripts, style blocks, markup, and unexpanded CMS directives. Additional Markdown is published as entered.

## Publication and requests

~~~sh
bin/magento kramkit:seo:llms:generate --store=gb
~~~

Omit `--store` to refresh all enabled views. The cron schedule in **File contents and delivery** controls refresh checks. The default refresh interval is 24 hours. Run manual generation after an urgent product removal or inclusion change. Documents and their manifest are saved in one transaction in `kramkit_seo_publication` and `kramkit_seo_publication_state`. The current and previous revisions are retained. Generators use Magento's lock provider. Shared statistics require a shared `var/kramkit_seo/llms` directory across nodes.

The routes support GET, HEAD, and ETag revalidation. Documents use UTF-8 plain text. The UTF-8 JSON manifest contains document URLs, sizes, and checksums. The web server can compress responses. Static files and web server rules can handle the routes before Magento sees them.

The robots option adds comments with published document URLs to Magento's dynamic robots.txt while retaining the existing directives. The statistics option counts GET and HEAD requests, 200 and 304 responses, and recognized User-Agent families by UTC date. It retains 31 days per store by default and can be set up to 365 days. Counters omit IP addresses and raw User-Agent strings. Clients self-identify by User-Agent. CDN-served requests that bypass Magento and some concurrent requests can be absent from the counters.

~~~sh
bin/magento kramkit:seo:llms:stats --store=gb
~~~

Document generation uses local Magento data and requires no provider key. The documents are public, so include only public material in Markdown and manual links.

## Review changes and request counts

In **Marketing → KramKit SEO Suite → AI files**, select the store view and file. Open **Published Version** to read the current snapshot or **Preview Changes** to generate a preview from current catalog data. **Changed Lines** shows the added and removed counts and lists the first 100 unique nonempty lines of each change type. **Daily Requests** shows recorded HTTP 200 and 304 counts by UTC date when statistics are enabled. Expand its **Details** to view the underlying aggregates. **Publish All Documents** requires publication permission.

~~~bash
bin/magento kramkit:seo:llms:inspect --store=gb
bin/magento kramkit:seo:llms:inspect --store=gb --preview --file=llms-full.txt
bin/magento kramkit:seo:llms:inspect --store=gb --export --file=llms.txt
~~~

After the rollback window, `--remove-legacy` removes the old snapshot from `var` only when a valid newer publication exists with the matching filenames. Keep a backup before removal.

Each section can have its own heading and limit. The short and full versions have separate description sources and limits. List public product attributes separated by commas. You can also configure sorting, category titles, and the text for unavailable products. Change-based updates queue a store view when an entity is saved or deleted. A new signal that arrives during generation is retained for the next cycle. If Magento CatalogPermissions is installed, publication requires explicit confirmation of a permissions review. Verify guest access to each section first.

Enable the discovery channels you need. Managed page responses can include a `Link` header with both text URLs and JSON-LD `Dataset` nodes. The rich sitemap and robots.txt reference only current publications. Regenerate the documents before the sitemap when the published contents change. Gzip respects the client's `Accept-Encoding` header.
