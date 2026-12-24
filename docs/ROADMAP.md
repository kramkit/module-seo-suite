# Merchant operations checklist

## Prepare a store view

1. Install on a test copy and back up the database. Confirm Magento cron is running and give staff the Admin permissions they need. Follow the [installation steps](../README.md#installation).
2. Open **Store overview** for the target view and inspect **Page checks**. Record the current metadata, canonicals, redirects, and sitemap for representative products, categories, and CMS pages. See [SEO audit and metadata editing](AUDIT.md).
3. Open **Store rules** and enable the storefront features you need. Verify title, description, H1, canonical, robots, and alternate language links for ordinary and filtered pages. Check another locale to confirm scope and inheritance. See [storefront setup](MERCHANT.md).
4. Confirm which extension handles category routes and check pagination, existing redirects, and the storefront cache. See [category URL controls](URL.md) and [redirects](LINKS.md).

## Review and publish

1. Use [Preview rule impact](MERCHANT.md#preview-rule-impact) to inspect duplicate groups for the selected store view. Export matching pages and review any repeated title, description or heading before saving. Review edited metadata in the grid. For bulk template writes, download and retain the preview and plan before you apply it. Review any changes to shared CMS pages, image labels, or URL keys. See [template plans](TEMPLATES.md).
2. Confirm that FAQ blocks, localized text, and landing pages appear on the intended views. Review external text suggestions before you publish them. See [FAQ](FAQ.md), [landing profiles](LANDING.md), and [content drafts](DRAFTS.md).
3. Check structured data and social tags against the rendered page. Verify prices, availability, and shipping and return details. See [structured data](MARKUP.md).
4. Publish enabled LLMS documents and verify the public URLs. Regenerate the sitemap afterward if it lists those documents. Validate the sitemap against the store’s actual URLs. See [LLMS documents](LLMS.md) and [sitemaps](SITEMAP.md).

## Maintain after deployment

- Repeat storefront checks after changes to catalog visibility, routing, theme, or store scope. Review scheduled template and publication jobs and follow up on errors.
- Undo a bulk write with its saved plan. Follow the [rollback instructions](../README.md#upgrade-and-rollback) for package or schema reversals.
- Review [historical verification and coverage limits](VERIFICATION.md) when planning checks for your own themes and integrations.
