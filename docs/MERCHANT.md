# Storefront setup

## First run

1. Record the existing metadata and URLs of a category and its second page, a product, the home page, and a CMS page. Review Magento's indexing settings and the configuration of navigation modules.
2. Open **Marketing → KramKit SEO Suite → Store overview** and choose a store view. Review the totals for all visible pages and follow a finding to the affected entries. The overview requires SEO audit permission and is available before storefront SEO is enabled.
3. Open **Store rules** and choose the same store view. Select **Start here**, enable the module, and keep replacement of populated fields off. For category titles try `{name}[[ — page {page}]]`. For product titles try `{name}[[ — {attr.manufacturer}]] | {store}`.
4. Add an exact rule exception. Check the page with and without a UTM query. Warm the cache and check the title, description, visible H1, canonical, and robots again. Verify a different locale.
5. Open **Page checks** to review stored values and **Bulk changes** to plan bulk changes. Display rules change render-time content.

## Find settings

In **Store rules**, select a topic to show its configuration groups. **Page content** includes templates, page profiles, and FAQ. **URLs and indexing** includes redirects, canonicals, language alternatives, and sitemaps. **Structured data and AI** includes social metadata and LLMS. **Automation** covers drafts, scheduled template writes, notifications, and extension settings. Use **All settings** to see every group. Enter a name or term in **Find a setting** and open a result to jump to its field. Magento scope and inheritance controls apply throughout.

## Page rules

Choose a page type in the editor to see the fields it supports. For example, product image labels only appear for product rules or rules that match multiple page types. Campaign and brand rules require an exact path. When the filter JSON is invalid, correct it before saving. Use **Advanced JSON** for direct editing. Rules run in descending `priority` and ties retain list order. The first applicable rule supplies each field. In `missing` mode, an existing field is protected from lower rules too. Individual rules default to `replace`. The shared replacement switch only affects basic templates.

~~~json
[
  {"type":"product","sets":[4],"mode":"missing","priority":20,
   "title":"{name}[[ • {attr.brand|attr.manufacturer}]]","h1":"{name}",
   "description":"((Order||Choose)) {name} at {store}."},
  {"type":"category","path":"/shoes.html","title":"Sneakers[[ · page {page}]]"},
  {"type":"filtered","categories":[12],"filters":{"color":49},
   "title":"Blue sneakers","robots":"INDEX,FOLLOW","canonical":"/blue-shoes.html"},
  {"type":"landing","path":"/journal/running","title":"Running for beginners","h1":"About running"}
]
~~~

Substitute your IDs and paths. For exact `filters` matching, specify all active parameters. `*` accepts any value for that parameter. Supported page types are `product`, `category`, `filtered`, `cms`, `home`, `search`, `brand`, and `landing`. A third-party landing page requires an exact public path and a standard Magento Page result. The rule manages the existing page's title, indexing, social cards, and FAQ. Create the route independently.

Templates support `{name}`, `{store}`, `{website}`, `{id}`, `{url_key}`, `{meta_title}`, `{meta_description}`, `{meta_keywords}`, and `{description}`. Products add `{sku}`, `{short_description}`, `{price}`, `{currency}`, and `{attr.code}` for storefront-visible attributes identified by their Magento code. Catalog context adds `{category}` and `{path}`. Lists add `{filters}` and `{page}`. Double brackets omit a block when one of its variables is blank. A vertical bar inside a placeholder selects the first populated value. Use `((One||Two))` for a stable ID-based choice. Templates accept plain text and reject HTML and Magento directives.

`title`, `description`, `keywords`, and `h1` set metadata or the visible heading. `body` replaces the description or CMS body, `short` sets the product short description, and `alt` labels the primary gallery image. Use `gallery` for every image, with placeholders such as `{image.position}`, `{image.role}`, and `{image.label}`. Replacing `body` can hide existing Page Builder content on the storefront. Apply a saved plan to change `url_key`. Set the length limit to 0 to disable truncation. **Omit Magento Prefix and Suffix for Generated Titles** shows the generated title by itself.

### Matching conditions

Open **Matching conditions** to add criteria to a rule. Choose **Match all** to require every criterion or **Match any** to accept one or more. Select a field, comparison, and value for each row. These criteria refine the existing page type, path, entity IDs, attribute sets, assigned categories, and exact filter restrictions. For example, a product rule can target catalog items whose SKU starts with `BOOT-` or whose assigned categories include ID 12.

~~~json
{
  "type": "product",
  "conditions": {
    "match": "any",
    "terms": [
      {"field": "sku", "op": "starts", "value": "BOOT-"},
      {"field": "category", "op": "eq", "value": 12}
    ]
  },
  "title": "{name} · Hiking collection"
}
~~~

SKU and URL path comparisons are case sensitive. Enter a store-relative path beginning with `/` and positive IDs for entities, attribute sets, categories, and store views. A category comparison tests membership in the assigned categories for a product and the current category ID for a category page. A criterion fails when its value is unavailable, including for **Does not equal**. Use URL path or store view criteria for exact campaign, brand, and search rules. Up to 24 criteria per rule are supported.

Product rules can compare a public catalog attribute or the catalog base price. Choose an attribute and select its localized option when available. The editor loads complete option lists within a shared budget of 1,500 labels. For larger lists and custom sources, enter the Magento option ID. In JSON use the stored option ID or `0` and `1` for Yes/No fields. A multiselect comparison checks whether the selected options include the entered ID. Text comparisons are case sensitive. Ordered comparisons require decimal values. The attribute list includes supported public catalog fields and eligible custom attributes exposed through storefront visibility, filters, or product listings.

Enter base price in the catalog's base currency as a decimal such as `40.00`. The catalog price scope determines the value for each website. The comparison uses the base value before promotions, tax, currency conversion, and customer pricing. Products with no stored base price fail a price criterion. In Advanced JSON, use string values for attributes and base price.

~~~json
{
  "type": "product",
  "conditions": {
    "match": "all",
    "terms": [
      {"field": "attribute", "code": "color", "op": "eq", "value": "14"},
      {"field": "price", "op": "gte", "value": "40.00"}
    ]
  },
  "title": "{name} · Hiking collection"
}
~~~

The editor warns when rules with identical selectors set the same field. Check priorities and preview planned changes before applying them. The same criteria apply to published metadata, GraphQL output, scheduled writes, automatic language alternates, XML sitemap eligibility, and LLMS indexing eligibility.

### Preview rule impact

Open **Store rules**, edit the rule list and expand **Preview rule impact**. Select a store view and a page type. Either enter up to 20 comma-separated IDs or leave the field empty to examine visible pages in ID order. Choose **Compare rules**. The preview needs both the configuration permission and **View SEO Audit**. It does not save rules, change catalog data, or request external services.

- The preview evaluates the current rule list as a replacement for the selected view's saved list. Other configuration values come from the saved store scope. At website or default scope, verify inheritance for the chosen view separately. When storefront SEO is off, the comparison assumes it is on.
- Expand a page to see current and proposed titles, descriptions, headings, keywords, canonical URLs, robots directives, CMS block references and product markup settings. A rule number takes you back to that rule in the editor. Numbers follow the original list. The effective rule comes first, even when its weight moves it ahead of an earlier rule.
- Review overlaps, newly introduced NOINDEX, canonical changes and duplicate metadata. A skipped value can mean that the field already has text, a template rendered empty, a page override has priority or the canonical link was suppressed. An overlap is informational when the precedence is intentional.
- **Compare rules** scans the entire selected store view in steps. The counter shows progress. **Cancel scan** discards unfinished work. Page type, IDs and pagination only control the detailed page list. You can switch between products, categories and CMS pages without repeating the scan.
- Under **Duplicate metadata in this store view**, choose a field to see groups ordered by size. Select a value to browse every matching page. Open a page to see how the rules produced that value. A group of four means four pages in total, including the current page. Page details show up to three examples and a link to the full list.
- The check compares nonempty titles, meta descriptions and H1 headings separately across all three page types. It uses full values, collapses whitespace, folds Unicode case and normalizes equivalent Unicode characters when the intl extension is available. The comparison includes existing duplicates that the proposed rules leave unchanged.
- **Review duplicates with saved rules** opens a [repair preview](TEMPLATES.md#fix-duplicate-metadata) for the selected store view in a separate tab. Unsaved rule changes stay in this editor.
- **Export all duplicates (CSV)** includes one row per page and repeated field, with the path, group identifier, count and a 160-character excerpt. **Export CSV** in **Page results** downloads the displayed pages with before and after values shortened to 2,048 characters. Group identifiers are local to the scan. Unavailable IDs appear separately.
- Editing rules or switching store views clears the comparison. Use **Scan again** after a catalog update. The scan reads pages over time and allows other editors to keep working. If a reviewed value changed, repeat the comparison. A scan expires one hour after its last processing step. Magento cron removes expired scans every 15 minutes. Temporary data includes paths, IDs, value fingerprints and excerpts. Access is tied to the Admin user, store view and rule list.
- The comparison uses the first, unfiltered page of each entity and the SEO values before theme decoration. The CMS selection includes the configured home page. To verify HTML, filters, paginated results, redirects and theme behavior, follow the [storefront checks](AUDIT.md). Use [bulk previews](TEMPLATES.md) for stored descriptions, URL keys and gallery labels.

### Check release rules from the command line

Save the complete proposed rule array as a local UTF-8 JSON file. For example, use the following list to preview a new product title and inspect any changes to indexing.

~~~json
[
  {
    "type": "product",
    "conditions": {"match": "all", "terms": [
      {"field": "price", "op": "gte", "value": "40.00"},
      {"field": "sku", "op": "starts", "value": "BOOT-"}
    ]},
    "title": "{name} · Hiking collection"
  }
]
~~~

~~~bash
bin/magento kramkit:seo:rules:check --store=default --type=product --file=rules.json --limit=100 --fail-on=noindex,canonical
~~~

The command prints one JSON record per displayed page and a summary. For detailed changes, select **product**, **category** or **cms** and 1 to 250 pages per request. The default is 50. Add **--details** for current and proposed values and rule positions. Continue with the returned nonzero cursor, for example **--after=217**. Zero ends this page list.

Each invocation checks the whole store view for duplicates. The summary distinguishes the page list (`checked`, `changed`, `warnings`, `failed`, `next`) from store-wide results (`catalog_checked`, `duplicate_totals`, `catalog_failures`). To export all matching pages in one run, use **--duplicates**. The first example checks saved rules. The second checks a proposed rule list and fails on duplicate titles, descriptions or H1 headings.

~~~bash
bin/magento kramkit:seo:rules:check --store=default --duplicates > duplicates.jsonl
bin/magento kramkit:seo:rules:check --store=default --duplicates --file=rules.json --fail-on=duplicate,duplicate_description,duplicate_h1
~~~

Each export line identifies a page, field, group and total group size. The `value` property is a 160-character excerpt. The last line contains the summary even when there are no duplicates. Omit **--type**, **--after**, **--limit** and **--details** in export mode. For very large reports, redirect the command output to a file.

All three duplicate flags apply to the entire store view in either mode, even when the displayed page list is clean. In page mode you can also check **noindex**, **canonical**, **blocked** and **overlap** for the listed pages. Exit code 0 means the selected checks passed, 1 indicates a selected finding or an empty scope, and 2 indicates invalid input. An empty JSON array previews removal of the entire rule list. These commands do not publish changes.

## Indexing and alternate languages

In product, category, and CMS editors, you can specify robots, canonical, and exclusions from HTML, XML, and LLMS. Products and categories have a separate H1 field. Entity fields take precedence for indexing, followed by rules, path masks, and defaults. A mask can use `{"/sale/*":"NOINDEX,FOLLOW"}`. Check the configured pagination and the separate prev/next setting. Canonicals exclude UTM and arbitrary query parameters. A self-canonical filtered page uses active filters in stable order. When another extension handles category routing, use the [category URL controls](URL.md#filter-and-pagination-urls) to assign ownership for the selected store view.

For automatic alternate matching, enter the active store codes for each locale, for example `{"en-US":"us","en-GB":"gb","x-default":"gb"}`. Catalog entities match by ID. CMS pages match by identifier or optionally by ID. Set the website scope and verify alternate pages are available. For different entities or paths, use the same manual group in each participating view.

~~~json
[{"en-US":"https://shop.example/us/jogging","en-GB":"https://shop.example/gb/running","x-default":"https://shop.example/gb/running"}]
~~~

Manual groups take precedence. Verify external alternate URLs separately. For a cross-domain canonical, specify an absolute URL or the target store code. A linked simple product can use a public configurable parent's canonical. For multiple eligible parents, the smallest ID wins.

## Structured data and social cards

WebSite and its publisher, pages, products, variants, reviews, Open Graph, and X have separate settings. Override product JSON-LD with a rule such as `{"type":"product","ids":[42],"product_schema":"disable"}` or set the value to `enable`. Both verified themes already generate product Open Graph. **Use Page Metadata for Product Open Graph** can replace those tags. Product microdata and JSON-LD share either Magento's standard body itemid or a common generated ID. Review the theme for other schema sources.

- Map schema properties to visible attributes with `{"brand":"manufacturer","gtin13":"ean","color":"color","width":"product_width"}`. Set units with `{"width":"CMT"}`. The product graph can include all gallery images.
- Compare offer prices and stock with the storefront. A special price expiry is included if the end date is available and the special price matches the active price. ProductGroup represents eligible variant combinations.
- Enter current shipping and returns policies. A shipping example is `{"shippingDestination":{"@type":"DefinedRegion","addressCountry":"GB"},"shippingRate":{"@type":"MonetaryAmount","value":5,"currency":"GBP"}}`. The module checks nested JSON syntax. The merchant verifies the business terms.
- Visible FAQ and its graph share content. A legacy map example is `{"/delivery":{"When do orders ship?":"On business days."}}`.

## GraphQL

Send the query to `/graphql` with the selected store view in the `Store` HTTP header. Substitute existing IDs. `PRODUCT`, `CATEGORY`, and `CMS` return public entity data within the requested store. Sitemap sections are `PRODUCTS`, `CATEGORIES`, and `PAGES`.

~~~graphql
{
  kramkitSeo(entity: PRODUCT, id: 1) {
    title description keywords heading robots canonical alternates { language url }
  }
  kramkitSeoSitemap(section: PRODUCTS, page: 1) {
    current_page total_pages items { title url }
  }
}
~~~

The client renders the returned metadata in HTML. For a category, pass the actual page number and selected public options. The module validates attribute codes and option values against EAV.

~~~graphql
{
  kramkitSeo(entity: CATEGORY, id: 3, page: 2, filters: [{code:"color", value:"10,11"}]) {
    title heading robots canonical breadcrumbs { title url }
    json_ld social { name value } questions { question answer }
  }
  kramkitSeoRoute(path:"/delivery") { title canonical cms_block }
  kramkitSeoFaq(search:"delivery", page:1) { questions { question answers { id text } } has_next }
  kramkitSeoDocuments
  cmsPage(identifier:"delivery") { kramkit_seo { title canonical } }
}
~~~

`ProductInterface` and `CategoryInterface` also expose `kramkit_seo`. Parse `json_ld` as JSON and serialize it safely when embedding it in your HTML. The actual list depends on client sorting and pagination. Headless clients should build ItemList from the products they display. Pass local paths without query strings to the route query. KramKit uses its own query names.

## Combined filters and titles

**Multiple Filter Rule Matching** requires an exact set by default. If no full rule matches, the first or last matching single-filter rule can be used. Navigation order controls precedence on the storefront and input order controls it in the API. At equal priority, an exact option wins over a wildcard. Place `{page}` and `{filters}` separately at the start or end of individual fields.

**Robots by Attribute** accepts a mapping such as `{"color[]":"NOINDEX,FOLLOW","size":"NOINDEX,NOFOLLOW"}`. `[]` matches multiple selected options of one attribute. A specific page rule takes precedence. In **Actions without Title Prefix or Suffix**, list full Magento action names one per line. For utility pages, **Robots by Storefront Action** supports rules such as `{"customer_account_login":"NOINDEX,NOFOLLOW"}`. Only NOINDEX directives are allowed for these actions.

## KramKit extensions, notices, and feedback

The default-scope **KramKit Extensions** section shows active modules and available Composer versions. **Load Local Package Descriptions** reads descriptions from installed packages. **Approved Notices** accepts notices reviewed by the store owner. The following sample version is for testing on a copy.

~~~json
[
  {"kind":"update","module":"KramKit_SeoSuite","version":"99.0.0","title":"Test update","description":"Verify compatibility on a separate copy."},
  {"kind":"offer","module":"KramKit_SeoSuite","title":"Training","description":"Template configuration training is available."}
]
~~~

Update notifications and offers have separate switches. A new version must exceed the known installed version. Optional URLs must be simple HTTPS paths on kramkit.com or www.kramkit.com. A notice list allows up to 100 records and 128 KiB. Admin sign-in or **Refresh Approved Notices** starts the check. Magento Inbox deduplicates equal titles with the same URL. Packages require a separate installation. The store owner maintains the approved local list.

For feedback, enter the **Extension Feedback Recipient** and save. Open **Review Extension Notices and Feedback** in the extension list. Select a module, enter a rating from 1 to 5, a contact address, and up to 3,000 characters of text. Check and confirm the recipient address. **Send Feedback** uses Magento's mail transport and the General Contact sender. The message contains the selected module name and local version, rating, contact address, and feedback. If the recipient changes while the form is open, submission is blocked. An empty recipient disables feedback.
