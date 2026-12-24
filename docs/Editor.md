# Article editor and writing tools

## Build the article

Open an article in **Content → Elements → KramKit Blog**. Choose a block type and select **Add block** to insert it at the end. Selecting an existing block's label or entering its fields places the next block after it. Select the active label again to insert at the end. Use **Move up** and **Move down** to change the reading order. **Duplicate**, **Remove**, **Undo**, and **Redo** work in the browser until you leave the editor.

Use paragraphs and headings for the reading structure. Select text in a paragraph, heading, quote or list item to format it with bold, italics or a link. The **Article outline** links to heading blocks. Choose a button link for an action such as viewing a collection or reading another article. For images, upload a supported file or enter an image address, add a caption if useful, and write alternative text for informative images. Use **Show image preview** to check the selected image in its block.

Use **HTML** when editing a table, nested layout, or the complete article source. The block editor keeps markup outside its visual patterns in editable HTML blocks and preserves untouched fragments when switching modes. Very large articles open in HTML mode. Magento validates and cleans supported HTML at save time. Imported articles and existing articles use the same body field and preview. Use **Preview edits** to check the draft, then save to create a revision. The editor offers recent unsaved fields from this browser if the page closes before a successful save.

## Use writing tools locally

**Start an outline** opens a three-heading starter template. **Extract an excerpt** and **Extract a search description** create candidates from the opening text of the draft. Review and edit the suggestion before applying it. These tools run in the browser without an account or API request.

## Configure the optional AI writing assistant

In **Stores → Configuration → General → KramKit Blog → Writing assistant**, enable external suggestions at the default scope. Enter the complete public HTTPS Chat Completions endpoint on port 443, the provider's model identifier and a bearer API key. Use a provider that accepts `model`, `messages`, `max_completion_tokens`, and non-streaming requests, and returns text at `choices[0].message.content`. Magento stores the key with its encrypted configuration backend. Keep the environment key out of shared configuration and grant **Request external writing suggestions** only to editors authorized to share article text. Editing requires the normal Studio permissions. Editing a published article also requires publishing permission.

To request a suggestion, choose a task and enter the text to share. **Copy article text here** fills the share field with the article title and plain text for review. Edit that field to limit what you share. Selecting **Send text for a suggestion** sends its current text and the task to the displayed provider. Review the provider's data terms before sending unpublished material. The module sends no article data automatically, and it keeps provider responses out of article revisions and local recovery unless an editor applies the suggestion to the article.

Outline and rewrite suggestions insert headings or paragraphs at the current block insertion position, or at the end in HTML mode. Title, excerpt and search description suggestions ask before replacing a populated field. Editorial review returns notes for the editor to read. Text suggestions open as plain text that you can edit, copy or close. Use **Save article** to persist your accepted edits.

## Suggest a cover image

In the same configuration group, enable **Cover image suggestions** and enter a separate **Cover image model identifier**. The image generation path defaults to `/v1/images/generations` and uses the chat provider's HTTPS host and API key. The endpoint must accept a JSON request with `model`, `prompt` and `n` set to 1, and its normal response must include inline base64 at `data[0].b64_json`. Supported results are JPEG, PNG and WebP up to 4 MiB and 2,048 pixels per side. The module never follows image URLs from the provider.

Choose **Suggest a cover image**, review the text to share and select **Send text to generate a cover preview**. The provider may charge for generation even when you discard the result. Inspect the preview in the editor and select **Use as cover image** to upload it to your Magento media directory and update the cover path in the form. Review the alternative text, then save the article to keep the change. Closing the preview before applying it leaves the cover and media directory untouched.

If a request fails, check the endpoint, model, key and provider quota. The module uses a bounded HTTPS connection, resolves public addresses before requesting and does not follow redirects. Local writing tools remain available during provider outages.
