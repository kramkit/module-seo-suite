# Save SEO template values to Magento

SEO rules can apply to stored product, category, and CMS page data. Preview leaves the database unchanged. Writing requires the module and **Saved Template Values → Allow Applying Reviewed Template Plans** to be enabled for the store view.

## Fix duplicate metadata

1. Open **Marketing → KramKit SEO Suite → Page checks**. Choose an active store view, set **Finding** to **Duplicate** and select **Show Results**. Narrow the report by type, field or search text if needed. Tick the pages you want to change. Leave the boxes empty to include all matching pages across the report. Choose **Fix duplicate metadata**.
2. In **Bulk changes**, check the store view and scope. The **Selected pages** input preserves mixed selections such as `product:8,category:4,cms:3`. Use a single page type for a list of numeric IDs. All filters work together. Choose titles, descriptions, H1 headings or a combination. Names, keyword lists and URLs are outside this repair operation.
3. Choose **Stored metadata** for saved fields. Choose **Values with saved rules** to include fallback titles and headings and the results of the store's saved SEO rules. From **Preview rule impact**, **Review duplicates with saved rules** opens that mode in a new tab. Draft rules remain in the editor. Resolve duplicates caused by an overriding rule by editing that rule.
4. Choose **Add page name** for a readable suffix. When the original already contains the name, or the suggestion is taken, the planner tries the identifier. **Add identifier** starts with the SKU or URL key. Long or missing identifiers fall back to the entity ID. The planner shortens the original as needed to fit the field and configuration limits. It checks each suggestion against stored and resolved values across the store and earlier suggestions in the same plan.
5. Choose **Preview duplicate fixes**. Magento cron scans the store and prepares suggestions in the background. You can close the page. Return through **Bulk changes → Recent repair plans** with the same Admin account or use **Open Plan** with the saved ID.
6. In **Preview**, review paths, saved values, effective values and proposed text. Use **Next** and **Previous** to browse the plan in groups of 25 pages. **Download Preview CSV** includes all changes. For different suggestions or a smaller selection, adjust the filters and preview again. The preview leaves the catalog unchanged.
7. Choose **Apply Saved Plan** to approve the entire preview, including pages outside the current view. The worker checks the catalog and saved rules again before starting writes. If the check fails, review a fresh preview. After application, choose **Review duplicate findings** for stored values and check the storefront.
8. To undo the plan, choose **Restore Values from This Plan**. The worker reverses all committed changes in the plan, starting with the latest batch. It removes overrides it created for inherited fields. Restore remains available after bulk writes are disabled. Once restored, create a new preview to repeat the operation.

### Progress and recovery

The repair queue uses the default Magento cron group. The job `kramkit_seo_repair_queue` is scheduled every minute independently of the scheduled template rules. If progress stands still, check Magento cron and its schedule history. The counter shows how many visible pages have been scanned. Once the total for a phase is known, the progress bar shows the completed share of that phase. **Applied** counts pages that still have changes from this plan. **Restored** counts pages already returned to their original state.

- **Pause** stops the job at a checkpoint. Choose **Resume** to continue scanning, planning or applying. A paused verification restarts from the beginning of the catalog.
- Each write batch commits up to 40 pages together with its checkpoint. After an interruption the next cron run continues from the last committed checkpoint. A failed batch leaves prior batches intact.
- To undo a partial application, pause the job and choose **Restore Values from This Plan**. The same action is available after a failed application with committed changes. It never writes to the unprocessed part of the plan.
- A later edit, a change in store assignments or a missing page can stop a batch. Review the affected page before continuing. To continue a paused or failed restore, resolve any conflict with the reviewed values first and choose **Restore Values from This Plan** again. Keep a copy of later manual edits that you intend to retain.

The scan includes all visible products, categories and CMS pages in the selected store view. A single repair plan can cover the entire catalog. Every group retains at least one original. An unselected or protected page takes precedence as the original. Otherwise, the first visible product, category or CMS entry in that order and ascending ID is retained. Shared CMS pages and values controlled by replacement rules are protected. A partial selection or multiple protected pages can leave duplicates. The preview counts retained and skipped fields within the selection.

Repair previews require **View SEO Audit** and **Preview SEO Template Plans**. Applying and restoring also require **Edit SEO Fields**. The worker checks the owner's access again as it processes each batch. The storefront module and **Allow Applying Reviewed Template Plans** must be enabled to apply. The last ten plans are listed per administrator. Older IDs remain usable while their records exist. Back up the database to preserve the plan history, changes and rollback data. For plans created before background repairs were installed, also keep `var/kramkit-seo/templates/admin-<id>` private and persistent across releases and Admin nodes. The CSV is for review. Restoration uses the original server-side plan.

## Standard template plans in the CLI

~~~bash
bin/magento kramkit:seo:templates --store=gb --type=product --ids=42,43 --plan=seo-gb.json > seo-gb.csv
bin/magento kramkit:seo:templates --store=gb --apply --plan=seo-gb.json
bin/magento kramkit:seo:templates --store=gb --restore --plan=seo-gb.json
~~~

Add `--attribute-set=4` to filter products or `--fill-only` to fill empty fields. Without `--plan`, preview writes CSV only. Existing plan files are protected from overwrites. A plan contains the store view, base URL, date, previous and proposed values, and inheritance information. Plans are readable by the file owner. Keep them until the storefront changes have been verified. Each preview covers up to 1,000 changed entities. Use filters to create plans for the remaining entities.

Apply and restore use the saved plan. Reapplying recognizes values that already match. Restore checks that the field still matches the applied value. If source data changes, the primary image file changes, or an entity leaves the selected store view, the operation aborts and rolls back. Apply and restore share a per-store lock with the cron worker. Restore remains available after saved updates are disabled.

## Supported fields

- Meta title, description, and keywords, and a separate H1. Product and category H1 uses the module's store-scoped attribute. CMS H1 uses `content_heading`.
- Full description, product short description, and CMS body. Generated content is HTML-escaped before storage.
- Primary product image label and labels for individual gallery images. The `alt` field supplies the primary image label, and the `gallery` template can refine it. Gallery writes target the selected store view and preserve its current positions and visibility.
- Product, category, and single-store CMS URL keys for existing addresses. The module checks for path conflicts and saves through Magento. Magento manages associated rewrites and history. The plan restores the previous key and its scope state, and Magento manages the redirect history.
- Shared CMS pages are skipped by default. `--allow-shared-cms` explicitly permits shared text and metadata changes across assigned views. If assignments change, the plan cannot be applied or restored. URLs are excluded for shared pages, the configured home page, and the error page.

## Gallery labels

A product rule can render a separate label for each image. The placeholders `{image.position}`, `{image.role}`, `{image.roles}`, `{image.label}`, and `{image.file}` use the current image. The `missing` mode and `--fill-only` skip images with an existing label. Set `"cron": true` to include the rule in scheduled runs.

~~~json
{"type":"product","ids":[42],"gallery":"{name} · photo {image.position}[[ ({image.label})]]","mode":"missing","cron":true}
~~~

Preview and CSV identify additional images as `gallery:ID:/file.jpg`. Apply verifies the image's product assignment, file, position, roles, and previous label. Restore verifies the file and applied label. Restore reestablishes prior inheritance or saves the previous explicit store label. If the default label changed and inheriting it would produce an unexpected value, restoration rolls back. Older `alt` plans can still be applied and restored.

## Standard template plans in Admin and cron

In **Marketing → KramKit SEO Suite → Bulk changes**, select the store view and filters, preview the results, or download the full CSV. Reopen a saved plan ID from the same Admin account. **Preview SEO Template Plans** grants preview and CSV access. Applying or restoring also requires **Edit SEO Fields**. Descriptions, images, and URL edits require separate selections in preview and native edit permissions for the entities.

Scheduled writes follow **When to apply changes (cron)** for enabled store views and rules with `"cron": true`. Before writing, cron saves a restore file in `var/kramkit-seo/templates`. The log records its path, store view, changed entity count, and cache refresh outcome. Scheduled runs process only CMS pages assigned to one specific view.

## Error notifications

In **Scheduled job alerts**, turn on **Email Scheduled Template Errors** and enter one recipient. Select a Magento sender identity for the view. With no selection, it uses **General Contact**. The setting inherits through Magento configuration and starts disabled.

Email is sent only when an enabled scheduled update fails, including cases where values were written but cache refresh failed. The message includes the store name and ID. Technical details are logged in Magento. Successful runs, empty plans, and skips for a busy store produce no email.
