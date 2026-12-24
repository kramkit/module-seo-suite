# Structured data, social cards, and analytics

Find basic switches under **Stores → Configuration → KramKit → SEO Suite → Structured Data and Social Cards**. Additional profiles under **Advanced Structured Data and Social Cards** inherit per store view. An empty JSON profile uses the basic configuration. Explicit `false` disables the corresponding feature. Save validation rejects unknown fields and incorrect value types.

## Website and seller

WebSite supports a custom name, description, default image, Facebook App ID, and Schema.org SearchAction for native Magento search. A seller profile can generate Organization, OnlineStore, LocalBusiness, or a supported store subtype. You can limit it to the home page and include contact details, address, price range, external profiles, and opening hours.

~~~json
{
  "enabled": true,
  "type": "LocalBusiness",
  "scope": "all",
  "name": "Example Store",
  "country": "GB",
  "location": "London",
  "street": "15 Example Street",
  "postal_code": "SW1A 1AA",
  "opening_hours": ["Mo-Fr 09:00-18:00"],
  "same_as": ["https://example.org/store"]
}
~~~

Use the store's public address and contact details. The publisher and seller reference the same stable organization ID.

## Products and variants

**Legacy Product Attribute Mapping** and the advanced product profile map Schema.org properties to Magento attributes visible on the storefront. Select SKU and description sources, description length, model, productID, condition, sameAs, category, related products, measurements, and additional PropertyValue fields. GTIN validation checks digit length and check digit. Numeric measurements need an explicit unit. Choose `base`, `small_image`, `thumbnail`, or the first gallery image. The basic gallery switch can add all eligible images. Video records are omitted from `image`.

~~~json
{
  "image": "small_image",
  "attributes": {"brand":"manufacturer","gtin":"ean","color":"color"},
  "description_attribute": "short_description",
  "category": "deepest",
  "related": true,
  "measurements": {"height":{"attribute":"height_cm","unit":"CMT"}},
  "properties": {"Series":"series"},
  "condition_attribute": "condition",
  "condition_map": {"10":"new","11":"refurbished"},
  "variant_mapping": {"color":"color","size":"size"},
  "variant_mode": "group",
  "include_unavailable": false
}
~~~

When configurable variants are enabled, `group` mode creates ProductGroup if at least two eligible children and one variation property exist. `aggregate` uses a valid price range and `multiple` lists separate offers for eligible children. If the variant limit is exceeded, the module omits counts and ranges based on incomplete data. Variant URLs use Magento's fragment format, which selects the option combination in native Luma and Hyvä. Indexing individual variants may require a separate store URL strategy.

Prices come from the final offer in the current currency. A configurable, grouped, or bundle parent price does not represent all variants. MSI provides availability for the website's stock. Choose `legacy`, `omit`, or explicit `out_of_stock` handling for MSI lookup errors. Before enabling, compare visible price and availability for the customer group served by the page.

Reviews are scoped to the store and to approved records. The review profile controls scale, limit, and whether to include individual reviews. Duplicate microdata removal starts disabled. It applies to native Product attributes on the body and to the default rating block after the corresponding JSON-LD is added. Visible reviews remain on the page.

## Shipping and returns

Set the shipping countries, fixed rate or range, zero price or a public free shipping attribute, handling and transit times, working days, and cutoff time. Currency comes from the offer. Shipping details apply to physical simple products with a configured rate. Enter policies the merchant can honor.

~~~json
{
  "enabled": true,
  "countries": ["GB"],
  "cost": 5,
  "free_attribute": "seo_free_shipping",
  "handling_min": 1,
  "handling_max": 2,
  "transit_min": 1,
  "transit_max": 3,
  "business_days": ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday"],
  "cutoff": "15:00+00:00"
}
~~~

The return profile uses merchant-confirmed countries, a policy of `finite`, `unlimited`, or `not_permitted`, methods of `mail`, `store`, or `kiosk`, and applicable fees. In `finite` mode set `days`. If `fees` is `shipping`, set `shipping_fee`. To read a JSON policy from a public product attribute, use `{"enabled":true,"source":"attribute","attribute":"return_policy"}`. The basic Shipping and Returns JSON applies if the corresponding advanced profile is empty.

## Categories, landing pages, FAQ, and breadcrumbs

Set `pages` by type. Supported types are `category`, `filtered`, `landing`, `brand`, `cms`, and `home`. An item list includes only products visible in the current list and in the displayed order. List offers start disabled. Category and landing page profiles skip graphs on NOINDEX pages by default. The graph includes available dates, breadcrumbs, and the visible FAQ pairs supplied by the page.

~~~json
{
  "category": {"enabled":true,"description":true,"items":true,"limit":12},
  "landing": {"enabled":true,"noindex_restriction":true}
}
~~~

Page FAQ takes precedence over the legacy FAQ map. An explicitly empty list disables that fallback for the response. The visible FAQ and graph use the same text cleanup. BreadcrumbList positions start at 1 and follow supplied breadcrumbs or Magento's current context.

## Open Graph and X

Profiles are available for `product`, `category`, `filtered`, `landing`, `brand`, `cms`, and `home`. Each can set its own switch, title and description attributes, description limit, and image source or explicit URL. X supports site and creator handles. When enabled for the product profile, it replaces Magento's product Open Graph tags and uses the available price. Open Graph tags use the `property` attribute. [Open Graph Protocol](https://ogp.me/)

~~~json
{
  "product": {"enabled":true,"title_attribute":"name","description_attribute":"short_description","description_limit":160,"image":"thumbnail"},
  "category": {"enabled":false}
}
~~~

## Optional analytics actions

The profile requires the store-level switch and a matching page type configuration. The storefront sends only a content type and technical ID to the existing data layer. A `click` uses GA4 `select_content`. A `view` uses `kramkit_content_view`. [GA4 event reference](https://developers.google.com/analytics/devguides/collection/ga4/reference/events?client_type=gtm)

~~~json
{"enabled":true,"product":{"enabled":true,"selector":".description","action":"click"}}
~~~

The store's CMP sets `window.kramkitAnalyticsConsent = true` after consent, resets it to `false` on withdrawal, and notifies the script with `kramkit:analytics-consent`. The script uses the store's existing data layer and container configuration.

## Verification

In Luma and Hyvä, compare the markup for a simple product, configurable group, filtered category, and CMS page against the visible page. On a page with two prices, check the currency, active offer, and dates. [Product variants](https://developers.google.com/search/docs/appearance/structured-data/product-variants), [Merchant listings](https://developers.google.com/search/docs/appearance/structured-data/merchant-listing)

## Custom structured data

In **Custom structured data**, select **Insert an article example** with an empty field or enter an object of named rules. The summary shows the targets as you type. Save validation checks the structure. Inspect the published page and confirm that all facts and selectors match visible content.

~~~json
{
  "guide": {
    "types": ["cms"],
    "paths": ["/guides/*", "/buying-guide"],
    "node": {
      "@type": "Article",
      "headline": "{{title}}",
      "url": "{{url}}",
      "publisher": {"@type": "Organization", "name": "{{store}}"}
    },
    "speakable": ["h1", ".intro"]
  },
  "product-summary": {
    "types": ["product"],
    "speakable": ["h1", "#overview .summary"]
  }
}
~~~

- Choose at least one of `product`, `category`, `filtered`, `home`, `cms`, `landing`, `brand` and `search`. Omit paths to match all pages of those types. Paths are store-relative and case-sensitive. A final `*` matches a prefix. A query string is not part of the path.
- Each new node gets an ID based on the public URL and rule name. Choose a lowercase name starting with a letter, using letters, digits and hyphens, up to 48 characters. Use up to 32 rules per store profile.
- Set `"replace": true` only when supplying a complete replacement for an automatic node of the same type. The first matching replacement keeps its original ID and replaces all its other properties. If that node is absent, the replacement is skipped. Check prices, availability and variants before replacing product data.
- Use `{{title}}`, `{{description}}`, `{{image}}`, `{{url}}`, `{{store}}` and `{{sku}}` in text values. If a referenced value is unavailable the node is omitted. The module supplies the context and identifiers. Use the help library for FAQPage.
- Use `speakable` on its own or with a node. Provide up to ten simple CSS selectors per rule using element names, classes, IDs and descendants. Matching selectors are combined on the page node. This describes text suitable for reading aloud. It does not play audio.
- The storefront and GraphQL use the same rules. A malformed imported profile leaves automatic data intact. Clear the full-page cache after publishing changes.
