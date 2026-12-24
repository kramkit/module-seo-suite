# Links and redirects

Find the settings in **Stores → Configuration → KramKit → KramKit SEO Suite → Links and Redirects**. Magento's normal configuration inheritance applies. Enable the module for the intended store view.

## Manual redirects

**Enable Manual Redirects** controls both simple and advanced rules. Enter one rule per line. Use store-relative paths starting with `/`. Magento adds any subdirectory, `index.php`, and store code from the base URL.

~~~text
/old-jackets.html | /jackets.html | 301
/flash-sale | /offers | 302
~~~

Use 301 for a permanent move and 302 for a temporary redirect. Source matching is case-sensitive and preserves a trailing slash distinction. Source query parameters are omitted from the `Location` header. The module returns an empty body for eligible GET and HEAD requests outside AJAX. Reserved paths, invalid rules, duplicates, and cycles are rejected. If the target already has a native Magento redirect, the native router handles the request.

Advanced rules have seven fields.

~~~text
/seasonal-sale | category:42 | 302 | 90 | 2026-12-01 | 2027-01-15 | 1
product:OLD-SKU | product:NEW-SKU | 301 | 50 | | | 1
~~~

After the status code, enter priority from 0 to 100, first and last UTC dates, and enabled status. Empty dates leave the corresponding boundary open. Priority and status default to 50 and 1. Active advanced rules run in descending priority, followed by simple rules. The `product:SKU`, `category:ID`, and `cms:identifier` selectors resolve against the current store view. A source selector applies when Magento has a rewrite for that entity. For a URL without a rewrite, enter its path directly.

**Keep Redirect Sources after Deletion** (`links/keep_sources`) preserves public addresses when a product, category, or CMS page referenced by the source of a saved advanced rule is deleted. Those addresses can continue to match in the corresponding store view. Status, dates, and target come from the current rule. This feature starts disabled and can run independently of automatic deleted-product redirects.

In an advanced redirect or crosslink, use `external:https://shop.example.org/path` for an external target. Add `shop.example.org` to **Allowed External Domains** (`links/external_hosts`) for the store view. Separate exact domains by commas, whitespace, or line breaks. List subdomains individually. External targets must use HTTPS and omit credentials and explicit ports. Use a path for your own store. An empty allowlist disables external targets.

## Crosslinks

**Turn matched phrases into links** controls both simple and advanced rules. A simple rule links the named phrase to a store path.

~~~text
Touring backpacks | /touring-backpacks.html
~~~

Set limits from 0 to 50 separately for product descriptions, category descriptions, CMS pages, CMS blocks, and landing or brand content. An empty field uses the shared limit, initially three insertions per fragment. A value of 0 disables that scope. A shared limit of 0 disables all scopes. Product short and full descriptions count as separate fragments. The landing scope includes published `landing` and `brand` profiles, CMS pages with exact landing or brand rules, and the CMS block attached by such a rule. An entity's `links` exclusion disables crosslinks in its content.

Simple rules start enabled with one insertion per phrase per fragment and a priority of 50. In **Simple Crosslink**, adjust the limits and priority, set window and relationship attributes, or disable all simple rules. The module adds `noopener` to `_blank` targets. Advanced rules configure these settings per row.

Advanced rows have nine fields.

~~~text
Touring backpacks | category:42 | product:description,cms:page | 80 | 2 | @name | _blank | nofollow | /outlet
~~~

After phrase and target, specify content scopes, priority, per-rule limit, `title` attribute, target window, relationship attributes, and excluded exact paths. Use commas within lists. An empty scope uses the default content fields. Supported scopes include `product:description`, `product:short_description`, `product:attribute_code`, `product:*` for both descriptions, `category:description`, `cms:page`, `cms:block`, and `landing:content`. CMS rules still apply in their matching CMS fragments on landing pages, within the landing limit. A custom product attribute must render through Magento's Catalog Output helper. Use attributes whose templates allow HTML links.

Omitted priority and per-rule limit default to 50 and 1. A longer phrase wins at equal priority. `@name` uses the target entity name for the title. Allowed windows are `_self` and `_blank`, with automatic `noopener` on `_blank`. Supported relationships are `nofollow`, `noopener`, `noreferrer`, `sponsored`, and `ugc`. In an advanced rule, `outdoor+` matches continuations such as “outdoors.” A per-rule limit of 0 disables that rule.

A phrase must be contained in one text node. The module preserves surrounding markup bytes, existing links, attributes, and script contents. If the boundaries of nested markup are ambiguous, the module returns the original fragment. Links are inserted at render time.

## Deleted products

Enable automatic redirects for store views where retired product URLs should lead to categories. The module captures public URLs inside the native product deletion transaction. In `product` mode, the old URL's category context takes precedence. In `priority` mode, the configured active category takes precedence. If the preferred category is unavailable, the fallback is an active assigned category selected in ascending ID order. The category must belong to the store view's tree.

The redirect runs on Magento's standard 404 when the old URL is unused, the record is current, and the category is accessible. Select 301 or 302 and a retention period of 30–365 days. Retention is recorded on deletion. Cron clears expired records for enabled store views. The module relies on Magento's native entity deletion path. Direct SQL and some bulk import tools may bypass it.

Open **Marketing → KramKit SEO Suite → Retired product URLs** to filter captured paths by store view and state. Search by full or partial source path. The table counts GET and HEAD requests that Magento answered with the retired URL redirect, including repeated requests. The last response and expiry use UTC. Responses served from outside Magento may not appear in the count.

Open a path to switch it off or set a destination category in the same store view. A blank category uses the automatic destination. An unavailable or redirecting override prevents that retired redirect from firing. A native URL rewrite takes precedence if the old path is reused. Edits retain the existing expiry. Enable and disable apply to each record, while the feature switch still controls the entire store view. Removing a record requires confirmation and leaves native Magento rewrites and category records intact.

On a local Magento installation, `php Test/Integration/Retired.php MAGENTO_ROOT STORE_CODE CATEGORY_ID` inserts one test rewrite, verifies capture, redirect responses and counters, scope filtering, state and destination edits, and stale edit protection before removing and rolling back the fixture.

## CSV

`kramkit:seo:links` supports `redirects`, `keywords`, `advanced_redirects`, and `advanced_keywords`. Export writes the effective rules, including inheritance, to stdout. Validation reads a local CSV and checks all rows before import. Import with `--replace` replaces the full rule set in one store view. Every command requires an active store view code. Fields locked by deployment configuration are protected from imports.

~~~bash
bin/magento kramkit:seo:links export redirects --store=gb > redirects.csv
bin/magento kramkit:seo:links validate redirects --store=gb --file=redirects.csv
bin/magento kramkit:seo:links import redirects --store=gb --file=redirects.csv --replace
~~~

After rule changes, clean the affected full-page caches, including external Varnish or CDN caches where used. Once caches are warm, record the status, `Location`, and final response for each important URL.
