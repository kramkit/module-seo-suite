# KramKit SEO Suite verification

## Background duplicate repairs

Local checks on December 23, 2026 used Magento Open Source 2.4.9 and PHP 8.4.18.

- The queue prepared a preview for 1,053 CMS pages in a single duplicate group. One retained the original. The last of 43 preview pages contained two edits. CSV export contained 3,156 field changes and one header. A different owner could not read progress.
- The worker applied and restored 1,052 pages. Each selected field had 1,053 distinct values after application. Restoration matched the original values exactly. The cron entry point also completed the same workload in the cron area using an isolated transaction and test permissions.
- Pausing and resuming worked during scanning, application and restoration. A second plan stopped after 40 of 100 writes and restored precisely those 40 pages. Separate product and category tests recovered inherited values without adding unrelated overrides.
- An authenticated Admin session with a second factor checked the signed progress endpoint, preview, export, application and restoration. A stale preview stopped before application. A manual change blocked restoration and remained intact. The same plan completed restoration after the conflict was resolved.
- All 319 unit tests passed with 2,212 assertions. Separate checks covered JavaScript polling, syntax, Composer validation, Magento XML validation, isolated dependency compilation and installed assets for all seven Admin locales. Each translation dictionary has 1,134 phrases.

## Earlier duplicate repair and rollback checks

Local verification on December 22, 2026 used Magento Open Source 2.4.9 and PHP 8.4.18.

- An authenticated Admin session with a second factor filtered Page checks to duplicate titles and passed a selected CMS page to the repair form. Preview left the stored values unchanged. A plan for three CMS pages kept one original and made the three titles, descriptions and H1 headings unique within each field.
- Applying a stale preview failed. After a successful apply, an intervening manual edit blocked restoration without a partial rollback. Once the test value matched the applied plan again, restoration recovered the originals. Temporary pages, Admin credentials, plans and history rows were removed and the scoped configuration was restored.
- A product and a category shared inherited metadata. A full Magento entity save initially created unrelated store overrides. The corrected writer updates just the selected EAV fields. Both three-field round trips restored inheritance and all store-level catalog attribute values matched the baseline. A replacement rule prevented a proposed edit. A separate 550-page test verified the existing duplicate scan, pagination and export.
- A group larger than the former 1,000-page write limit included a protected member and a competing value beyond the limit. The planner used both when choosing the first batch. Unit coverage also includes mixed types with equal IDs, Unicode text, independent field groups, scope validation and collision handling.
- The module compiled in an isolated installation. All 313 unit tests passed with 2,193 assertions. Checks covered 357 PHP files and templates, JavaScript syntax, strict Composer validation and 50 Magento XML schemas. All seven deployed Admin locales matched the scripts and styles. All 160 JavaScript phrases resolved as expected. The six dictionaries contain 1,121 phrases each.

Run the catalog round trip in a disposable local developer installation with at least one visible product and category, default metadata settings and no overriding rules. It uses a database transaction and can invalidate caches.

~~~bash
php "$module/Test/Integration/Repairs.php" "$PWD" luma
~~~

## Catalog-wide duplicate checks

The December 22, 2026 catalog update ran on a local Magento Open Source 2.4.9 installation with PHP 8.4.18.

- The schema upgrade and status checks passed. The updated package compiled in an isolated installation. Strict Composer validation, 348 PHP and template syntax checks, 50 Magento XML schemas and JavaScript syntax checks passed. PHPUnit passed 294 tests with 1,152 assertions.
- An authenticated Admin session selected a single product. The draft comparison checked all 20 pages and found one group of four pages for each of title, description and heading. The group included a product, category, CMS page and the home page. The signed CSV download contained all 12 field memberships with matching counts, group identifiers and spreadsheet formula protection. The export file was removed after download.
- The Admin endpoint rejected incomplete, canceled and invalid scans, a changed rule list and a different store view. Store overview, Page checks and the audit command agreed on the saved data. The test account was removed and the scoped configuration restored.
- A transaction added 530 CMS fixtures. Both stored and proposed titles matched across the first and last fixtures. The scan checked 550 pages in seven steps. Group and member pagination, an export of 585 field memberships, owner isolation, expiry and cascading cleanup passed. Rollback removed the fixtures. A separate generated stream of 100,000 rows verified first and last membership in the stored metadata audit.
- A command showing just one product failed its duplicate title check on a pair of categories. A saved-rule export with no matches returned the summary alone. A proposed list matching all pages exported 60 memberships. Product price, attribute, category path and description tokens were also exercised.
- All seven deployed Admin locales matched the module scripts and styles. The 159 JavaScript source phrases resolved to their expected values. Each of the six dictionaries contains 1,093 phrases. Isolated DOM checks covered progress, cancellation, repeat scans, group and member navigation, stale responses, CSV downloads and escaped text.

Run the fixture test only in a disposable local developer installation. It rolls back the database transaction, but auto-increment counters can advance. The large generated stream measures the stored audit. Production scan time and database space depend on store size, rules and concurrent users.

~~~bash
php "$module/Test/Integration/Impact.php" "$PWD" luma
~~~

## Earlier product conditions and rule impact checks

The December 22, 2026 follow-up used Magento Open Source 2.4.9 and PHP 8.4.18. Dependency compilation ran in an isolated copy. The local installation served Hyvä and Luma using separate store views.

- The updated unit suite passed 292 tests with 1,135 assertions. Additional checks covered 343 PHP files and templates, 50 Magento XML schemas, JavaScript syntax and strict Composer validation.
- An authenticated Admin HTTP session with two-factor login loaded store-specific attribute choices. The first request to the new preview route returned 404 due to a stale Magento action list. After refreshing the action list, the complete retry passed. Refresh the Magento cache after installing new controllers.
- A draft combined a base price threshold of 20.00 with a selected attribute option. Products at the threshold matched the inclusive comparison. A higher-weight rule with an exclusive comparison and another with a different option did not match. The preview showed the winning rule, the other matching rule and the new NOINDEX. Invalid input was rejected. The preview left the database and storefront results unchanged.
- Saving through Admin changed the target view's title and robots directive on the storefront and in GraphQL. The other view retained its baseline. Restoring inheritance recovered the original configuration. Temporary user, permission, session and two-factor records were removed.
- In both views, XML eligibility, the rich XML export and the LLMS collector excluded the selected product and kept the control product using in-memory configuration. The command-line comparison covered product pagination, categories, CMS pages, duplicate titles, failure on overlap and rejected check names.
- Each of the six translation dictionaries includes 1,072 source phrases. A shared translation key initially changed the product attribute label in four locales. After using a more specific label, all 139 JavaScript phrases and deployed module assets matched expectations in all seven Admin locales.
- Isolated DOM checks covered scoped labels, inheritance, validation, rule links, protected CSV cells, pagination and clearing obsolete responses. That earlier version compared titles within a batch. The catalog update above supersedes this limit. It does not evaluate filtered navigation, theme decoration or every browser and role combination.

## Earlier December 22, 2026 checks

The updated module was installed on Magento Open Source 2.4.9 with PHP 8.4.18. The schema upgrade and dependency compilation completed. Local checks used two store views with Hyvä Default and Luma.

- All 279 unit tests passed with 1,085 assertions. The package passed strict Composer validation, PHP and JavaScript syntax checks, and validation against 50 Magento XML schemas.
- An authenticated HTTP session with two-factor login completed 24 checks. The store view accepted a combined SKU, URL path and store rule. The product title and custom JSON-LD appeared on the storefront and in GraphQL. A category stayed unchanged. Invalid markup was rejected and restoring inheritance removed the scoped values.
- The retired URL grid showed a recorded response. The session tested category reassignment, disabling and enabling, stale changes, an invalid destination and confirmed removal. Transactional fixtures verified HEAD responses and expiry in both views.
- A CMS page with two widgets and one assigned FAQ block rendered one distinct question in one FAQPage on initial and repeated requests. Turning off FAQ markup kept all three visible blocks. The article and read-aloud selectors remained present in both themes.
- Standard, batch and rich sitemap exports excluded a selected product by SKU and store while retaining a control product. A generated stream of 50,001 URLs produced parts with 50,000 and 1 URL. A separate 30,000-URL stream reached the byte limit first, producing parts with 28,391 and 1,609 URLs. Both indexes and every part passed validation. Remote write failures used a simulated storage driver.
- Admin assets were deployed for all seven locales. The deployed scripts and styles matched source files. All 90 collected JavaScript phrases resolved as expected in each locale. Isolated editor tests checked condition grouping, incomplete terms, conflict warnings, inherited fields and example insertion. These checks do not establish visual layout quality on every screen size.

Temporary records and accounts were removed and the scoped configuration was restored.

## December 21, 2026 environment

The local installation used Magento Open Source 2.4.9, PHP 8.4.18, Hyvä Default 1.5.7, and Magento Luma. The two local store views used different base URLs. The counts below are for a fixture catalog. The checks establish coverage for the scenarios listed.

## Authenticated Admin and storefront checks

| Check | Verified result |
| --- | --- |
| Source | Composer strict validation, PHP syntax including templates, all 48 Magento XML schemas and JavaScript syntax passed |
| PHPUnit 12.5.50 | 254 tests and 976 assertions passed |
| Settings | Signed in with password and a second factor. Verified all 272 fields across 23 groups. Default, website and store scopes loaded. Restored all 262 store fields through inheritance on Luma |
| Languages | Checked the authenticated navigation and configuration form in en_US, nl_NL, de_DE, fr_FR, es_ES, it_IT and pt_PT. Each translation file has 972 entries including 955 phrases collected by Magento. All 66 translated JavaScript strings matched deployed assets |
| Browser | Opened the module pages in an authenticated session. Checked search by click and keyboard, page-specific rule controls, malformed JSON, draft field choices, store selection in the FAQ editor and panels in the native product, category and CMS editors |
| Restricted role | Checked five read-only views. Confirmed that editing FAQ records, requesting drafts, publishing documents and opening settings were unavailable from their controls. Tested draft publication permissions separately in PHPUnit |
| Admin actions | Executed all 20 module actions through authenticated HTTP requests using Magento form keys. The scenarios below describe the operations and boundaries |
| Storefront | Saved 47 base settings and 18 additional settings for each view through Admin. The storefront and advanced fixture suites passed on Hyvä and Luma. Checked metadata, pagination, redirects, internal links, product variants, bilingual FAQ, delivery and returns, HTML sitemaps, REST, GraphQL, gzip and ETag handling |
| Recovery | Checked rejection of malformed settings, a second application of a consumed preview, and an expired form key. Recovered FAQ text and translations after a rejected edit. Verified that a rejected shopper question retained its product and displayed the draft only once |
| Cleanup | Restored scoped configuration, catalog values, publication data and statistics. Removed the temporary FAQ records, saved views, plans, test accounts and limited role |

### Admin workflows

- **Store overview and Page checks** — viewed the sample, created and removed a saved view, exported a scoped CSV, previewed changes without writing, applied them and verified the restored values.
- **Bulk changes** — generated a product plan, exported its CSV, applied it and restored the original title.
- **Help library** — added, localized and edited reusable entries. Assigned a collection to a category and product. Checked the translation provider warning, delete confirmation and deletion.
- **Writing queue** — checked the disabled-provider warning, queued both operations, supplied a local response for review, rejected an invalid selection, published a choice and discarded another draft. The separate draft integration test verified store isolation and rollback.
- **AI files** — previewed and published the summary, full document and manifest. Retrieved the public files and checked their content.
- **Notices and feedback** — refreshed notices and verified that a missing confirmation stopped delivery. The current run sent no email and made no external AI requests.
- **Store rules** — saved valid scoped settings and rejected malformed rules, redirect targets, sitemap paths and audit ranges. Both native XML generators produced 17 URLs on the Luma fixture. The retired URL test checked redirect capture, HEAD responses, expiry and rollback in both views.

## Historical scenario results

| Check | Result and coverage |
| --- | --- |
| Composer install, schema, DI, cache, and store scope | Schema current and Admin settings and menu rendered. Disabling the second view restored its previous title and returned 404 for its custom documents, while preserving the first view's configuration |
| Product, category, filters, home, CMS, body template, and landing | Compared title and H1, cleanup, empty values, alternatives, and exact paths. Checked a third-party page rule with a separate Magento controller. Fixture products used placeholder images |
| Self-referencing URLs, UTM, search, one option, two options in one filter, and two filters | One canonical per managed page, sorted filter parameters, and alternate links for self, counterpart, and x-default. NOINDEX or another canonical on the second view removed the automatic alternate |
| Rendered JSON-LD and meta tags, social cards, FAQ, and variant matrix | Simple offer included 15 EUR, correct SKU, and InStock. ProductGroup listed multiple variants. Microdata and JSON-LD shared the identifier, and there was one `og:title`. External certification and a production review dataset remain outside the verified coverage |
| Redirects and automatic crosslinks | HEAD returned 301 and 302 with configured targets. CSV passed export, validation, import, and comparison. Cycles and targets outside the host allowlist were rejected. Deleted URL capture and expiry used a synthetic rewrite |
| Three HTML sections, Standard, Batch, and rich XML | Each view had 17 URLs including a test addition and 48 alternate links in rich XML. Blocked and NOINDEX URLs were excluded. A deliberate test URL returned 404. After removal, 16 of 16 URLs passed per view |
| CLI, report, filters, individual limits, and bulk edits | Initial audit found 80 issues across two views. A dedicated profile exercised keywords and lengths. A transaction wrote three rows, including shared CMS metadata and product and category scope isolation, then rolled back |
| Product, category, and CMS plans, and URL changes | First apply changed one row per entity type. Reapplying changed zero. Restoring reproduced CSV and plan values except for the new preview timestamp. Verified updated and restored product rewrite through a cron rule and mail through a test transport |
| Queue, option review, stale input, and disabled actions | Sample values round-tripped through encryption in both key fields. A real database and simulated provider verified approval, rejection, disabled-state protection, separate store scope, ID normalization, and rollback. OpenAI Responses API checks separately covered title generation and FAQ translation |
| Short and full LLMS, manifest, statistics, and robots.txt | Read both files, compared SHA-256, and obtained 200 and ETag 304. Checked HEAD and counters separately. Documents came from stored snapshots |
| Friendly filter URLs, pagination, and changes of URL mode | Verified coexistence with Layer Navigation and the native module handler separately. The latter returned 301 to a friendly URL, 200 at the target, 404 for unknown alias, and 301 back to native query form |
| GraphQL, two stores, inaccessible ID, and extra route | Checked nested product, category, and CMS fields, routes, FAQ, and document URLs. Commercial blog integration and actual Adobe Commerce hierarchy remain open |
| Browser, HTTP, templates, localization, and package contents | Each theme displayed two distinct pages of six products, yielding all 12. Rechecked after fixing premature counting. Verified the cache, static JS, former translations, and package integrity |
| FAQ library, permissions, and API | Opened answers and searched in the two store locales in browsers. Public data followed store scope and anonymous Admin REST returned 401. A transaction checked assignments, moderation, vote replacement, repeat CSV import, and edits |
| Brand and landing page profiles | CLI created a four-section CMS page. The target view returned 200 and the other returned 404. Repeated preview showed no changes. Removed the fixture page |
| Database revisions | Retained multibyte document text across blocks totaling 120,003 bytes, the previous revision, and an update signal received during generation. HTTP checks covered Link, JSON-LD, gzip, and 304 |
| Admin notices | Enabled package descriptions. Repeated check yielded one Inbox entry. The `dev-main` version skipped comparison. Verified email rendering and data sent to the test mail transport |

## Additional Magento checks

- Added two temporary gallery records to one product. A cron-enabled plan saved both labels in one store view. Reapply made zero changes. Restore reestablished inheritance and preserved the base values and other store view.
- The default-scope category grid excluded roots. Applying a preview required confirmation. After confirmation, a shared meta title was written and read back. Created, updated, and deleted a private view through Magento UI Bookmark. Rolled back the transactions.
- ItemList matched the six cards on each of the two pages in both themes. Verified a single FAQPage, shipping at 5 EUR, a 14-day return policy, social tags, and configured analytics script loading. Analytics traffic remained local.
- Verified a 302 Location on an allowed external host without requesting the destination, and a 404 for a different host. Verified public source retention on deletion, 301 preserving a pagination parameter, login page robots, and precedence of an explicit filter rule.
- Published a rich sitemap with 19 URLs and XSL to local media storage, retrieved it over HTTP, and compared file bytes. For CMS Hierarchy, tested SQL against temporary tables modeling the store, website, and default scopes of Adobe Commerce on Open Source.

## OpenAI Responses API check

On December 21, 2026, the module's installed clients sent two requests to `gpt-6-luna` with `store=false`. Both returned HTTP 200 and a `completed` status. Inputs used a fictional product. The process received the key in memory. This check did not write to the Magento catalog or configuration.

The `meta_title` request used 89 input and 104 output tokens. The module parsed JSON and accepted two distinct titles of up to 65 characters with the correct name and capacity. In English, they read “Lito thermos, 500 ml — blue” and “Blue 500 ml Lito thermos.”

The FAQ translation used 62 input and 64 output tokens. The source question was “Is the thermos dishwasher safe?” The translated question in the second store locale retained that meaning and passed the module's validation. These are historical API results. The English migration replaced localized fixtures without repeating paid provider calls.

## Repeat the checks

With the module installed through Composer, run from the test Magento root after compilation.

~~~bash
module=vendor/kramkit/module-seo-suite
php vendor/bin/phpunit --do-not-cache-result --bootstrap vendor/autoload.php "$module/Test/Unit"
bin/magento setup:db:status
bin/magento kramkit:seo:audit --format=json
~~~

The following commands expect a dedicated sample environment. Set up active stores `default` (ID 1, Hyvä, port 8184) and `luma` (ID 2, Luma, port 8185) on `local.magento2` mapped to `127.0.0.1`. Category 3 is KramKit Trail with 12 products, six per page. Product 1 is KramKit Trail Amber Narrow. The `kk_tone` and `kk_fit` filters, two configurable products, and the privacy policy page use paths defined in the tests. Settings in `Test/Integration/storefront.json` are relative to `kramkit_seo` and use example language tags. Apply them to the test installation separately. For a different catalog, use `verify` with your expectations.

~~~bash
php "$module/Test/Integration/Drafts.php" "$PWD"
for store in default luma
do
  php "$module/Test/Integration/Maps.php" "$PWD" "$store"
  php "$module/Test/Integration/Retired.php" "$PWD" "$store" 3
  bin/magento kramkit:seo:llms:generate --store="$store"
done
python3 "$module/Test/Integration/Storefront.py"
~~~

For the advanced scenario, add `Test/Integration/advanced.json` to the fixtures. Create an active default-scope **Trail questions** block, enable it on the FAQ page, and assign it to `category:3` and `product:1`. Add “How do I choose my width?” with “Check the width guide.” Set the second view's question to “How do I choose a width?” and its answer to “Check the width chart.” Regenerate both views' documents, run the command below, then remove the test records and restore previous settings.

~~~bash
python3 -B "$module/Test/Integration/Advanced.py"
~~~

## Coverage limits and follow-up checks

- For external integrations, use Adobe Commerce with CMS Hierarchy, the supported blog providers enabled in your store, and test Magento Remote Storage. Compare visibility, URLs, and sitemap contents per view. Verify republishing and recovery from a failed write.
- Gemini requests, queue processing against a live provider, and delivery to external mail recipients remain open. Those checks require dedicated credentials and agreed limits. The live provider checks above used sample content.
- Before deploying to another store, repeat checks on its themes, catalog size, locales, and Admin roles. The complete browser role matrix, multi-node cache behavior and load testing remain open.
