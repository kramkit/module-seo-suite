# Frequently asked questions

In the SEO configuration, open **Shopper help and answers** and turn on **Enable Managed FAQ** for the intended store view. The public landing page, search, shopper questions, voting, and JSON-LD have individual switches and start disabled. The current settings apply to Hyvä and Luma through native Magento templates.

## Create and place blocks

1. In **Marketing → KramKit SEO Suite → Help library**, create an active question and one or more answers. Both record types can be reused across blocks.
2. Create an active block. Under **Question and Answer Pairs**, select **Add pair**. Choose a recent question and answer or enter their IDs. The lookup links open the full lists. Set the sort order and use **Visible** to control visibility. For several answers, reuse the question in another pair. Lower sort orders appear first. Without JavaScript, enter one `question ID:answer ID:sort order:enabled` record per line, for example `12:24:10:1`.
3. In **Page Assignments**, add products (`product:123`), categories (`category:45`), CMS pages (`cms:6`), or exact paths (`path:/shipping`). Use `path:/checkout/cart` for the cart. For the standalone FAQ page, choose **Show on FAQ Landing Page**.
4. Select the visibility scope of the block and its records. **All Store Views** makes them available on every enabled view. Expand **Store translations** and enter a localized title, question, or answer in the field for each store view. A blank field uses the record’s original text.
5. For other CMS content, insert a **KramKit FAQ Block** widget with the block ID. When FAQ JSON-LD is enabled, widgets, assigned blocks and the FAQ landing page publish their visible pairs. Repeated questions on the same page share one entry with distinct answers in display order. Legacy path questions also join the same FAQPage. Headless results include page assignments and do not render CMS widgets.

When you start a record from a filtered list, the selected store becomes its initial scope. A rejected save returns your entries for correction, including unsaved translations and pair IDs. The help library has separate lists of blocks, questions, and answers. Filter by status, store view, text, ID, or block assignment. Viewing requires **View FAQ** and editing requires **Manage FAQ**. Deleting a block removes its assignments and preserves reusable questions and answers in the library. Deleting a question or answer removes its pairs. The storefront renders all FAQ text as plain text.

## FAQ landing page and moderation

When enabled, the page is available at `/kramkitseo/faq/index` in the current store view. It supports a block filter, pagination, and optional search of localized questions and answers. Add a native Magento URL rewrite for an alternate path. Accordion settings control which section opens first, whether multiple sections can open together, and how many answers appear before **More Answers**. JSON-LD uses the same visible pairs as the accordion.

**Ask a Question** opens a separate form with the page context. After a validation error, the form keeps the original page context. Submitted questions appear in **Question library → Pending Review**. Editors can revise the question, create or select an answer, assign the pair to a block, and publish the question by setting it active. Shoppers can mark an answer helpful or unhelpful. Voting again in the same browser session updates the previous vote for that store view.

## Translation drafts

Enable **Enable FAQ Translation Drafts** for the intended view and configure the approved provider in **Content Suggestions**. In a saved block, question, or answer form, select a target store view and choose **Generate FAQ Translation Draft**. The request sends the text of one record and the locale. The draft fills the target store view’s field in **Store translations** for review. Save the form separately to publish the edit. This translation action is available on demand.

## REST

- `GET /rest/<store>/V1/kramkit-seo/faq/<product|category|cms>/<id>` returns visible questions and answers for the entity in the current store view.
- `GET /rest/V1/kramkit-seo/faq-admin/<group|question|answer>/<id>` returns an Admin record as JSON.
- `PUT` to the same Admin URL saves the record. Use ID `0` to create one. Pass `record` as a string containing the JSON object, for example `{"record":"{\"content\":\"How does delivery work?\",\"store_id\":0,\"status\":\"active\"}"}`. For blocks, `content` contains the title and `items` and `targets` accept the same multiline values as the form. To set localized text through REST, use the `translations` JSON object keyed by store view ID, for example `"translations":{"2":"Payment and delivery"}` inside the record.
- `DELETE` on the Admin URL deletes the record. Admin operations use the Magento **View FAQ** and **Manage FAQ** permissions.

## Assign blocks in native Magento forms

Open **Shopper help and answers** in the product, category, or CMS page editor and select blocks. Each form has its own configuration switch and requires **Manage FAQ**. Product and category forms support specific store views. A nonempty selection overrides the entity's default assignment. Clearing it restores inheritance. The CMS form edits the page's default assignment. Limit CMS visibility through the store scope of the block or its records.

The central editor manages default assignments in **Page Assignments**. Store view assignments created in the product or category forms remain available in those forms.

## Transfer pairs with CSV

~~~bash
bin/magento kramkit:seo:faq:transfer export --store=gb > faq-gb.csv
bin/magento kramkit:seo:faq:transfer import --store=gb --file=faq-gb.csv
bin/magento kramkit:seo:faq:transfer import --store=gb --file=faq-gb.csv --apply
~~~

The CSV supports `block_name`, `question`, `answer`, and optional `sort_order` columns. Use `--store=0` for the default scope. Without `--apply`, the command validates every row and reports the numbers of pairs and blocks. Repeated imports reuse an existing block with the same name and scope, active records with the same text, and existing pairs. Assign new blocks to pages separately.

The export contains active pairs with their effective text and order in the selected store. Use the Admin forms and REST API to transfer assignments or manage statuses. The CSV format escapes cells that resemble spreadsheet formulas. Import restores the original text from files in that format.

## Additional display and translation settings

You can expand all questions and answers by default. In that mode, the one-open-section limit is disabled. The cache setting controls how long the assembled page FAQ is stored in seconds. Set it to 0 to disable the dedicated result cache. Saving a record or assignment invalidates this cache.

FAQ settings can override the translation model, temperature, token budget, prompt template, and system context. The provider and key come from the approved **Content Suggestions** configuration. An empty model inherits the provider model. The template must include `{{language}}` and `{{content}}`. Temperature optionally passes a value from 0 to 2 to compatible models. The response budget is 16–4,096 tokens.

For multiple records, check the selection first, then request drafts.

~~~bash
bin/magento kramkit:seo:faq:translate --store=gb --kind=question --ids=12,15
bin/magento kramkit:seo:faq:translate --store=gb --kind=question --ids=12,15 --request --output=faq-gb.jsonl
~~~

Each run selects up to 25 records of one type. Without `--request`, the command checks only the selection. With `--request`, each result or error is written as a separate JSON line in a new private file. To publish, review the draft and enter it in the record's translation field. Completed drafts remain in the file if another request fails.

Use `GET /rest/gb/V1/kramkit-seo/faq/block/12` for an active block. Admin `GET /rest/V1/kramkit-seo/faq-admin/question` accepts `page`, `search`, `status`, `storeId`, and `group`, and returns a JSON string containing `rows` and `has_next`. `POST` to that path accepts `record` as a JSON string for a new entry. Replace `question` with `group` or `answer` as needed. Lists require view permission and creation and edits require manage permission.
