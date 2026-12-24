# KramKit SEO Suite

KramKit SEO Suite is a Magento Open Source module for metadata, canonical and alternate URLs, indexing, structured data, crosslinks, and redirects. Bulk changes support preview and restoration. The package is MIT-licensed. Local features require no external service account.

## Installation

Verified with Magento Open Source 2.4.9, PHP 8.4, Hyvä, and Luma. See `composer.json` for dependency versions. Start with a test copy and a database backup. Use one installation method.

**ZIP.** Extract the archive to `app/code/KramKit/SeoSuite`. Verify that `registration.php` is directly inside that directory. Confirm that dependencies such as MSI, GraphQL, Review, Sitemap, and Swatches are installed.

**Composer.** For a local package, extract the files outside `app/code`, for example to `packages/KramKit_SeoSuite`. Run these commands from the Magento root.

~~~bash
composer config repositories.kramkit-seo '{"type":"path","url":"packages/KramKit_SeoSuite","options":{"symlink":false,"versions":{"kramkit/module-seo-suite":"dev-main"}}}'
composer require kramkit/module-seo-suite:dev-main
~~~

Follow Magento's usual deployment procedure for your installed themes and locales. This example deploys US English in production mode.

~~~bash
bin/magento module:enable KramKit_SeoSuite
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento setup:static-content:deploy en_US
bin/magento cache:clean
bin/magento setup:db:status
bin/magento module:status KramKit_SeoSuite
~~~

Configure Magento cron for queues, scheduled plans, and document refreshes. Sign out of Admin and sign back in to load permissions. In **Stores → Configuration → KramKit → KramKit SEO Suite**, select a single store view. The main switch starts disabled. Once enabled, verify rendered HTML and HTTP statuses before running bulk changes. Assign one owner to each metadata type and route.

## Quick start

Open **Marketing → KramKit SEO Suite → Store overview** and choose a store view. The overview reads stored metadata across all visible products, categories and CMS pages in the selected store view. Every member of a duplicate group counts, including the first one. It is available before you enable storefront SEO and requires the SEO audit permission. Open **Page checks** for full results or **Metadata Grid** to review individual entries.

In **Page checks**, choose **Duplicate**, select pages and open [Fix duplicate metadata](docs/TEMPLATES.md#fix-duplicate-metadata). Preview the full store or a filtered selection in one background job. Check the titles, descriptions and headings in the paginated preview or full CSV before applying them. **Recent repair plans** shows progress and lets the same administrator pause a run or restore all committed changes, including inherited values, even after a partial application.

Open **Store rules**, pick a topic or enter a term in **Find a setting**, and configure the selected store view. The [storefront guide](docs/MERCHANT.md#first-run) walks through a first deployment.

Use **Matching conditions** to narrow a rule by SKU, catalog price, product attribute, store view or page path. [Preview rule impact](docs/MERCHANT.md#preview-rule-impact) compares unsaved rules on real pages. It checks every visible page in the store view for matching titles, descriptions and H1 headings. Open a group to review its pages or export all matches to CSV. For releases, [check a local rule list](docs/MERCHANT.md#check-release-rules-from-the-command-line) and flag unexpected indexing changes. Under **Custom structured data**, insert an example and replace its paths and selectors with those used by your theme. For removed catalog items, open **Retired product URLs** to review traffic and adjust the destination category.

Magento uses English source strings. The package includes interface dictionaries for Dutch (`nl_NL`), German (`de_DE`), French (`fr_FR`), Spanish (`es_ES`), Italian (`it_IT`), and Portuguese (`pt_PT`). Set the appropriate Admin or storefront locale and include it in your static content deployment. Manage catalog and FAQ text in the relevant store views.

## Guides

- [Store setup, templates, indexing, JSON-LD, and GraphQL](docs/MERCHANT.md)
- [Templates, preview, apply, and restore](docs/TEMPLATES.md)
- [Audit and metadata editing grid](docs/AUDIT.md)
- [Content drafts and editorial review](docs/DRAFTS.md)
- [Redirects and crosslinks](docs/LINKS.md)
- [Category URLs and breadcrumbs](docs/URL.md)
- [Sitemaps](docs/SITEMAP.md)
- [LLMS document publication](docs/LLMS.md)
- [Structured data, social metadata, and analytics events](docs/MARKUP.md)
- [FAQ, translations, and REST](docs/FAQ.md)
- [Brand and landing pages](docs/LANDING.md)
- [Merchant operations checklist](docs/ROADMAP.md)
- [Verification record and coverage limits](docs/VERIFICATION.md)

## Upgrade and rollback

Run **setup:upgrade** before using the updated Admin tools. Keep the default Magento cron group running for background repairs. Back up `kramkit_seo_repair_run`, `kramkit_seo_repair_page` and `kramkit_seo_repair_value` with the catalog database. These tables hold checkpoints, previous values and the temporary duplicate index. Preserve private files in `var/kramkit-seo/templates` for standard templates and older repairs. The tables `kramkit_seo_impact_scan` and `kramkit_seo_impact_value` hold expiring rule comparisons. Keep Magento cron running for cleanup. Recompile dependency injection and deploy the updated Admin assets. Existing captured product paths stay active and start with zero recorded responses. Grant **Retired product URLs** to reviewers and **Manage retired product URLs** to editors. Existing configuration paths are unchanged. Refresh static files and translations for each enabled locale. Publishing a draft requires Edit SEO Fields and, for descriptions, the corresponding Magento catalog permission. After upgrading, follow the standard deployment steps for schema and dependency changes. If you already publish LLMS documents, generate them for each enabled store view and check the public URLs. The current version reads documents from the database. Keep the legacy files in `var` for the rollback window.

Keep the previous code, configuration, and a database backup. Replace the package, run deployment, and repeat verification. Pause any active duplicate repairs from their plans. To disable storefront processing, turn off **Enable KramKit SEO Suite** at the relevant scopes. Clean Magento and external caches and regenerate the published XML sitemaps. Previously written catalog fields, files, Magento URL history, and external copies of documents remain available.

Restore duplicate repairs from **Recent repair plans** before removing the repair tables. Restore standard template changes from their plan files. Undo overlapping plans in reverse order. For other changes, use your catalog history or a backup. Preserve the data you need before removing the package. Other schema changes include the `kramkit_seo_deleted_redirect` and `kramkit_seo_draft` tables, three `cms_page` columns, and product and category EAV attributes. Check dependencies and rehearse restoration on a copy before rolling back the schema. To pause temporarily, disable the features in configuration.
