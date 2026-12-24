# KramKit SEO Suite sitemaps

In **Stores → Configuration → KramKit → KramKit SEO Suite → Store directory and XML feeds**, enable the module and select the maps for the intended store view.

## HTML sitemap

The route is `kramkitseo/map/index` relative to the store base URL. Categories, products, and CMS pages have separate sections with 50 entries per page. Configuration can hide sections, limit depth from the store's root category, sort by name or ID, show links to other active views on that website, and customize the title and metadata. Product inclusion follows website assignment, status, and public visibility. CMS inclusion follows active status and store assignment, with Magento system pages excluded. Invalid pages or sections and disabled sitemaps return 404.

Enter extra links one per line as `path or URL | label`. Use current store paths or absolute HTTP(S) URLs. Exclude specific IDs in store configuration or add the `html` exclusion in the entity editor. The HTML sitemap reads current catalog and CMS data at request time.

## Native Magento XML sitemap

Create and generate maps under **Marketing → SEO & Search → Site Map**. Rules apply to native manual and cron generation in Standard and Batch mode. Magento settings still control type, file size and path, splitting, and product images.

For extra URLs or path exclusions, enter one relative path per line. The leading slash is optional and a lone slash selects the home page. With `https://shop.example/gb/` as the store base, enter `/delivery.html` for `https://shop.example/gb/delivery.html`. Case and trailing slashes matter. Query strings, fragments, external addresses, templates, and relative directory navigation are rejected. An exclusion takes precedence over an extra URL.

Entities whose final robots directive is `NOINDEX` or whose explicit canonical URL differs from their own are skipped in Standard, Batch, and rich exports. The store view's entity **Meta Robots** and **Canonical URL** fields have first precedence, followed by page rules. Without a robots directive, the first matching path mask or the native store default applies. Rules can use type, entity ID, product attribute set, and assigned categories. A self-canonical URL remains eligible.

These checks cover the home page and additional URLs that resolve to a native product, category, CMS route, or URL Rewrite record. Other additional addresses are checked against rules and path masks. Explicitly exclude a third-party route or redirected address by path as needed.

ID-based exclusions remove the corresponding entities from automatic inclusion. The `xml` exclusion also applies to the home page and recognized additional URLs. You can omit products that are unsalable in the website stock according to MSI, and include category images. Regenerate maps after changing the settings.

Additional URLs share a store-level priority and change frequency. Empty fields use `0.5` and `weekly`. Priority accepts values from `0` through `1` and is rounded to one decimal place in XML. Standard, Batch, and rich exports use the same settings. If an extra URL also comes from a native source, the native entry takes precedence, including its priority and frequency.

HTML and XML use configured hierarchical CMS paths and trailing slash rules. Magento's native XML generator writes a slash on the home URL. The rich export uses the configured home-page slash policy. With the LLMS sitemap option on, the sitemap adds current published document URLs for the view.

Each supported blog provider has a separate switch. Depending on the installed provider and version, the XML feed can include the blog index, published posts, categories, tags, topics, authors and static pages. The adapter uses the provider’s public interface or sitemap aggregator. Blog URLs pass the XML filters and share the extra URL settings. These integrations were absent from the local test installation. Verify the generated sitemap against your installed version and store view.

## Rich XML export with hreflang and video

Enable **Extend Magento XML Sitemap**, **Enable Rich XML Export**, and the relevant hreflang and video settings. Export for the selected store view.

~~~sh
bin/magento kramkit:seo:sitemap:export --store=gb > sitemap-rich.xml
~~~

The export uses public entities and the native XML filters. Hreflang comes from SEO Suite language groups and store mappings. The rich export also checks automatic canonical-store and parent-product selections when enabled. Standard and Batch check canonicals from entity fields and page rules. Video entries use enabled Magento media gallery records with an image, title, description, and YouTube or Vimeo URL.

Confirm exit code 0 before publishing. The command first creates a complete temporary XML file, then writes it to stdout. Use published mode for an export that exceeds the single-file limits of 50,000 URLs or 50 MiB. A failed stdout export leaves the redirected output empty. Native sitemaps can continue to publish at their existing paths.

### Publication, scheduling, and validation

Enable **Publish Rich XML Sitemap**. The published file uses the stable path `sitemap/kramkit/rich-<store-id>.xml` relative to Magento media storage. The command reports the public URL for the selected store view. A small export places a single URL set there. A larger export puts a sitemap index at the same address. It links to versioned parts of at most 50,000 URLs and 50 MiB each.

~~~sh
bin/magento kramkit:seo:sitemap:export --store=gb --publish
bin/magento kramkit:seo:sitemap:export --store=gb --validate
~~~

The generator validates each part and publishes the index after every part is available. If validation or a part upload fails, the current live index remains available. A subsequent publication prunes older inactive parts after 24 hours while keeping the latest generation. `--validate` reads the published files from Magento storage and verifies that the index references only parts for the selected store. It checks XML structure, size, count, and URL membership without requesting the storefront over HTTP. Cron checks refresh eligibility every 15 minutes. A blank interval uses 24 hours and `0` leaves publication manual. For multiple nodes, use a shared Magento lock provider and storage readable by your web nodes.

Local publication uses Magento's media directory. Optionally publish through the Magento Remote Storage driver and use a store media URL that serves files from that storage. Native Standard and Batch sitemaps keep their Magento Remote Storage integration. Optional XSL rendering is available for rich XML. On publication, the XSL is placed alongside the sitemap. Stdout exports link to the module's static asset. The native generator supports automatic file splitting for large catalogs.

The local integration check exercises both native generators and pagination.

~~~sh
php Test/Integration/Maps.php /path/to/local-magento gb
~~~

Use an active local store view with XML rules enabled. The test reads current settings, creates files in a temporary tree, and rolls back test sitemap records.
