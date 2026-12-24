# Brand and landing page CMS profiles

In **Stores → Configuration → KramKit → KramKit SEO Suite → Landing and Brand Profiles**, select a store view and enable profiles. Each profile creates or updates a native Magento CMS page assigned to one store view. After publishing, the page opens at its configured path and follows Magento and SEO Suite CMS rules. A profile supplies editorial content for a brand or curated landing page. Configure product selection, the brand directory, filter navigation, and automatic menu links separately.

~~~json
[
  {
    "type": "landing",
    "key": "city-bikes",
    "name": "City bikes",
    "title": "{name}",
    "url_key": "guides/{id}",
    "h1": "{name} for everyday rides",
    "meta_title": "{name} at {store}",
    "meta_description": "Tips for choosing a bicycle for city riding.",
    "sections": [
      {"heading": "Choose a frame", "text": "Consider your riding position and trip length."},
      {"heading": "Accessories", "text": "Check for mounts for mudguards and a rack."}
    ],
    "publish": false
  }
]
~~~

`type` accepts `brand` or `landing`. The combination of `type` and `key` is the profile's stable identity for that store view. `name` supplies `{name}` and `key` supplies `{id}`. Templates also support `{store}` and `{website}`, and after resolving the path, `{path}` and `{url_key}`. Magento transliterates URL segments. You can define `h1`, `meta_title`, `meta_description`, `meta_keywords`, and up to four sections with `text` and optional `heading`. Text is escaped before CMS storage. Use `publish: true` to publish. Otherwise, the profile creates a draft.

## Preview and apply

~~~sh
bin/magento kramkit:seo:landing-templates --store=gb --profile=/path/to/profiles.json
bin/magento kramkit:seo:landing-templates --store=gb --profile=/path/to/profiles.json --apply
~~~

Preview returns JSON with the action (`create`, `update`, or `unchanged`), path, title, metadata, and section HTML. `--apply` rechecks conflicts and saves all changes in one CMS transaction. With no `--profile`, the command reads **Landing and Brand Profiles JSON** from the selected store configuration. Each run accepts a JSON file up to 256 KiB and up to 100 profiles. After editing a path, verify the new URL and add a redirect from the old URL if needed.

## Scheduling and page ownership

Validate the JSON with the CLI, then turn on **Apply Profiles on Schedule** for the store view. At 17 minutes past each hour, Magento cron reads the configured plan and creates or updates pages within that store view. Magento logs errors with the store view. Removing a profile from the plan leaves its CMS page available in Magento.

The module rejects URL conflicts with existing CMS pages, Magento routes, or URL rewrites. A comment at the start of the CMS content records the store view, type, key, and fingerprint of managed fields. Manual changes to the title, content, metadata, URL, publication status, layout, or store assignments stop the plan for that store view. To maintain a page manually, remove its profile from the plan. To keep it managed, edit the JSON and preview the plan again. Publication is limited to users with Magento configuration permissions or CLI access.
