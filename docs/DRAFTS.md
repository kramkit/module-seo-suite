# Content drafts and editorial review

## Enable content suggestions

Enable **Content Suggestions** for the intended store view. Select OpenAI or Gemini and enter an available model ID and the provider key in Magento's secure field. Account for request and retry costs. Magento marks the keys sensitive and encrypts them with its standard configuration backend. External requests start disabled.

In **Marketing → KramKit SEO Suite → Writing queue**, select a store view, entity type, field, and generation or improvement. Enter up to 25 IDs. The request includes the locale, entity name, allowed additional fields, and editorial instructions. Improvement requests also include the current field value. Review the source content before enabling the feature. By default, Magento cron takes up to five ready requests every five minutes. Provider failures may require another run. Stalled requests that may have incurred a charge are marked failed and do not retry automatically.

Editors compare suggestions against the original and can approve one or discard them. Publication rechecks the original field value and requires the module and drafts feature to remain enabled. Publishing from the writing queue also requires Edit SEO Fields. Product and category descriptions require the matching Magento catalog permission. A reviewer without these permissions can still discard a draft. The retention setting determines when ready and completed records are removed. Its default is 30 days.

Use five numeric cron fields with wildcards, ranges, lists, and steps for both schedules. The worker can retry HTTP 429, 502, 503, and 504 within the configured attempt limit. The delay increases with each attempt up to **Maximum Retry Delay**. For HTTP 429 the worker also checks the quota wait period from the request's creation. The cron schedule determines the next worker run. Leave temperature empty for models that do not support it.

## Field editorial settings

In **Content Suggestions → Field Editorial Settings (JSON)**, set editorial options for a store view. Magento applies its regular configuration inheritance. Set the store view scope for a specific locale or the website scope for views that share requirements.

The object is keyed by entity type (`product` or `category`), then operation (`generate` or `improve`), then field code. Each field accepts three optional properties.

| Key | Purpose |
| --- | --- |
| `guidance` | Editorial instructions of up to 2,500 characters. An empty string clears inherited guidance for this combination. |
| `max_length` | Maximum text length in characters, from 1 to the field's limit. The request and response validation both use this limit. |
| `variants` | Number of options per request, from 1 to 5. Only valid, distinct responses are available to review. |

~~~json
{
  "product": {
    "generate": {
      "meta_title": {
        "guidance": "Name the product and model. Write in English.",
        "max_length": 60,
        "variants": 3
      }
    },
    "improve": {
      "meta_description": {
        "max_length": 160
      }
    }
  },
  "category": {
    "improve": {
      "description": {
        "guidance": "Explain what shoppers will find in this category.",
        "max_length": 800,
        "variants": 2
      }
    }
  }
}
~~~

| Field | Maximum length |
| --- | ---: |
| `meta_title`, `meta_description`, `h1` | 255 |
| `meta_keywords` | 1,000 |
| `description` | 5,000 |
| `short_description` | 1,500, products only |

Omitted settings inherit **Editorial Guidance**, **Suggestions per Request**, or the standard length limit for the field. Leave the JSON field empty or enter `{}` to inherit all defaults. Enter limits and option counts as JSON integers. Admin validates structure, keys, and bounds before saving.

The worker reads the current store configuration before requesting suggestions. Previously prepared options remain available for review. Selecting an option and publishing it are separate Admin actions.
