# SEO audit and metadata editing

## Command line

~~~bash
bin/magento kramkit:seo:audit
bin/magento kramkit:seo:audit --store=gb
bin/magento kramkit:seo:audit --store=2 --format=json > seo-gb.json
~~~

With no `--store`, the command audits all active store views. Select a specific view by code or ID. An unknown code, inactive store, or Admin store returns exit code 2. The command returns success when it finds issues. An execution error returns 1 and is logged in Magento. JSON output is a complete array of findings, or `[]` when there are none.

Each finding includes the store, entity type and ID, field, and issue code. Length findings include the measured length and bounds. Duplicate findings include the first other matching entity as `first_entity_type` and `first_entity_id`. JSON also includes `duplicate_count`, the total number of pages in the group. The audit reads batches of 500 rows and keeps one store's fingerprints in memory. It replays rows from a temporary stream after finding all groups.

## Coverage

The audit reads stored Magento data. It checks website assignments, product status and visibility, category status and membership in the store's category tree, and CMS page status. A CMS page assigned to the store takes precedence over a global page with the same identifier. For products and categories, the store view value takes precedence even when empty. The URL check uses the primary nonredirecting product or category path in `url_rewrite` and the CMS page identifier.

| Field | Length in characters |
| --- | --- |
| Meta title | 30–60 |
| Meta description | 70–160 |
| Name and explicit heading | Up to 70 |
| URL path | Up to 100 |

In **Stores → Configuration → KramKit → KramKit SEO Suite → Page checks**, configure each field's limits by store view. Enter a `minimum-maximum` range such as `20-75`. An empty setting uses the defaults. **Use Website** and **Use Default** restore inheritance. A minimum of 0 disables short-value findings. The empty-field check still applies.

**Check the keyword list** adds this field to the report, field filter, and CLI for the selected store view. Its initial range is 1–255 characters and can be customized. Meta keywords remain editable and exportable as metadata regardless of the audit setting.

The audit detects empty values, lengths outside the configured bounds, and duplicate values within a field. It collapses whitespace and case-folds Unicode text while preserving URL case. Duplicates can span entity types within a store view. Every page in a duplicate group has a finding for that field, including the first page encountered. Verify templates, rendered HTML, HTTP availability, and indexing directives separately from the stored-value audit.

## Admin

**Marketing → KramKit SEO Suite → Store overview** checks all visible products, categories, and CMS pages in the selected active store view. It groups pages by issue and entity type, counting each page once per issue. Select an issue or type to open the corresponding Page checks results. The overview requires SEO audit permission and works while storefront SEO is disabled.

Open **Marketing → KramKit SEO Suite → Page checks**, choose a store view, and select **Show Results**. **Findings** supports filtering by entity type, field, and issue, and searching by ID, name, path, or metadata. The report builds duplicate groups across all visible pages in the selected store view before applying filters and pagination. A category finding can therefore reference a product or CMS page even when the report displays only categories. Each duplicate finding shows the full group size and a matching page. The entity name opens the native Magento editor for roles with access. **Export CSV** includes every row matching the filters and provides the full group size in `duplicate_count` for duplicate findings. Values that resemble spreadsheet formulas receive a text prefix.

Choose **Fix duplicate metadata** to [preview and restore duplicate repairs](TEMPLATES.md#fix-duplicate-metadata). The report compares explicit product and category H1 overrides with CMS headings. A missing catalog H1 override inherits the name. Use **Values with saved rules** in Bulk changes to check those fallback headings too.

**Metadata Grid** also shows entities with no findings. Select the category type to see category ID, depth, and name. Edit the meta title, description, or keywords in the relevant rows, select them, and choose **Preview Changes**. Compare the old and new values, then choose **Apply Previewed Changes**. Each batch supports up to 25 selected rows.

Use a row’s **Search preview** to see an illustrative listing from the URL, title, and description in the grid, including unsaved edits. Toggle **Mobile width** to check a narrower layout. The counters show title and description lengths against the store view’s configured audit ranges. Search engines can display different text. To save metadata, use the separate **Preview Changes** action.

Choose **Default Category Values (All Store Views)** to view and export default metadata for all categories from level 2, including inactive categories across every catalog tree. Writes at Magento scope 0 require separate confirmation on the preview screen. Store views without a field override inherit the updated value. Select a specific store view for category paths and audit findings.

In **Saved Grid Views**, enter a name and select **Save Current View**. The saved view captures the store or default category scope, mode, entity type, issue, and field. It opens on the first page. Search text, metadata values, and row selection are omitted. Each administrator sees their own views. Saving again with the same name updates the view.

Manual grid edits require edit permission, a valid form key, and a single-use preview in the current Admin session. A preview expires after 10 minutes. If a field changes after the preview or an entity leaves the selected scope, the whole batch rolls back. An empty value saved in a product or category store view becomes an explicit override. Edit global and website-scoped attributes in their native editors. CMS fields belong to the page, so a page assigned to multiple views requires confirmation of the shared impact.

After writing, the module refreshes affected entity cache tags and updates the search index where needed. The status message distinguishes cache or indexing failures from the write result.

## Verify published HTML

The `verify` command performs guest GET requests against an existing store view and inspects the server response before JavaScript runs. Pass a local `urlset` XML file to verify sitemap entries. If Magento generates a sitemap index, run the check for each child file.

~~~bash
bin/magento kramkit:seo:verify --store=gb --path=/delivery
bin/magento kramkit:seo:verify --store=gb --sitemap=pub/sitemap.xml --offset=0 --limit=100
~~~

Requests are limited to public paths at the store base URL without query strings. The command uses no authentication and follows no redirects. The report emits one JSON object per line. Position and total count allow batching. The default is 100 pages and the limit is 1,000 per run. Responses are limited to 5 MiB. A nonzero exit code indicates a verification or page issue.

Check for HTTP errors, unexpected canonical URLs, missing or duplicate title, H1, or canonical tags, NOINDEX, duplicate language tags, missing self-links within language groups, and malformed JSON-LD. These checks assume the pages are intended for indexing. For a deliberate 301, keep the redirect and remove its source from the sitemap.
