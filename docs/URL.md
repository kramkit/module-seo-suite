# Category URLs and breadcrumbs

Both features start disabled. Configure them by store view in **Stores → Configuration → KramKit → KramKit SEO Suite → Category URLs and Breadcrumbs**.

## Filter and pagination URLs

Enable friendly URLs for filters and pagination independently. The module converts recognized Magento attribute parameters into segments of an existing category URL. Define an option alias as `attribute code | option ID | URL alias`. Without an alias, the ID remains in the URL. Use different markers for filters and pagination. Their defaults are `l` and `p`.

~~~text
color | 49 | blue
size | 25 | medium
~~~

A configured category can offer the following equivalent addresses.

~~~text
/gear/shoes.html?color=49&size=25&p=3
/gear/shoes.html/l/color/blue/size/medium/p/3
~~~

On navigation, the module verifies the base path against a native category URL rewrite in the current store view and restores the Magento parameters internally. The native controller, layered navigation, and pager load the category and apply filters. An existing Magento rewrite takes precedence over the friendly route. Unrecognized values, sorting, page size, and campaign parameters remain in the query. Single filter selections and valid price ranges are converted. A multi-selection parameter from a third-party filter retains its original format.

When adopting friendly addresses, turn on query URL redirects to return 301 for GET and HEAD on valid legacy addresses. The first page opens at the base URL. To retire friendly addresses, enable reverse redirects and retain the old markers and aliases. This stops new friendly URL generation and returns 301 to the equivalent native query URL. When switching stores, Magento resolves the category's base URL to the localized rewrite and clears filter and pagination state.

KramKit Layer Navigation takes precedence when enabled for the store view. For other extensions that manage category routing, set **Leave category URLs to another extension** to **Yes** at the appropriate store scope. This pauses KramKit filter and pagination rewrites and redirects while preserving saved URL rules. Search routes, third-party collections, and categories without a public URL rewrite retain their native formats. Clean Magento FPC and the relevant external caches after configuration changes.

## Product breadcrumbs

Enable product breadcrumb selection and choose `native`, `shortest`, or `longest`. In `native` mode, Magento's path is used unless a priority category is set. The other modes choose the shortest or longest eligible assigned category path in the current store tree. Categories with an inactive ancestor are skipped.

Priority from 0 to 100 takes precedence over path length. For ties, the current category wins, then the smaller category ID. Enter one priority rule per line.

~~~text
42 | 80
108 | 30
~~~

The module supplies the server-selected trail to Magento's standard breadcrumbs block. When Luma or Hyvä normally resolves product breadcrumbs on the client, the active theme's standard template renders the selected server path. Magento remains the source of product URLs and category assignments.

## Canonical paths and hierarchy

Use the primary product rewrite, the longest or shortest path, or choose by category depth. Parent product selection supports configurable, grouped, and bundle types. The first eligible parent is the one with the lowest ID. Check its status, visibility, and website assignment. To switch domains, enter the target store view code or base URL. Restrict language alternatives by page type with a map such as `{"en-GB":["product","category"]}`.

Trailing slash policies for the home page and other paths are independent. The directory policy adds a slash to directory-style URLs and removes it from filenames with extensions. Enable 301 redirects separately for GET and HEAD on product, category, and CMS pages. Query parameters are preserved. Check the result against web server redirect rules.

Adobe Commerce supports CMS hierarchy at the store view, website, or shared scope. Automatic mode considers `website_root`. Choose the shortest or longest available path. The manual map, such as `{"4":["/about/team","/company/about/team"]}`, takes precedence and is available in Magento Open Source. Configured paths must already resolve in the selected store view.
