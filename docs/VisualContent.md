# Visual publishing

## Use a store-specific CMS block for the article body

1. Create a block in **Content → Elements → Blocks**. Choose a stable identifier such as `coastal-walk.body`. Select the store views where the visual body should appear. Use the block editor available on the installation, including Page Builder or Hyvä CMS where enabled.
2. Keep a complete, readable version in the Blog article editor. It supplies the summary, estimated reading time, search, preview, feeds, article API content and text used to match products. It also appears on the storefront if the selected block is empty, disabled, missing or unavailable for the current view.
3. In **Visual article body**, select or enter the identifier and save the article. The list suggests up to 100 active blocks. Any supported identifier can be entered directly. The saved panel links to matching block records, including disabled ones. Clear the identifier and save to return to the ordinary article body.
4. Open the public article in each intended view. Keep the visual content in sync with the text. When the block supplies the body, the article hides the heading list generated from the fallback text. Navigation, product links and discussion still belong to the article.

An editor needs Magento Blocks permission to change the binding. Blog saves and restores without that permission preserve the current link. Article revisions store the identifier. They cannot roll back edits made separately to the block. A block change can affect several published articles immediately. Use separate blocks when revisions must be released independently. Avoid circular includes. A CMS block can also be reused outside the article, so review every placement of restricted content.

## Hyvä CMS component

The module follows the [Hyvä CMS component declaration schema](https://docs.hyva.io/hyva-commerce/features/cms/component-declaration-schema.html) and declares **KramKit Blog** in the **Content** component group using `etc/hyva_cms/components.json`. With Hyvä CMS installed, refresh configuration caches and add the component to a CMS page or block. Select a display, enter the applicable IDs and optionally set a heading. A Reading path or editor’s picks uses ordered article IDs. Shop the guide needs an article ID. A series or author spotlight needs its corresponding taxonomy ID.

The component uses the same server-side option source as Page Builder. Its outer element holds an audience-aware widget placement. The browser requests the current reader's result from the storefront. An empty or invalid selection can leave a blank placement. Check the published result as a guest and as an eligible customer.

The visual article workflow uses Magento CMS blocks. Articles continue to have their own Blog editor, schedule, permissions and revisions. The local automated suite validates declaration loading, the option source, Magento template output and the native CMS block fallback. A separate acceptance run in a licensed Liveview Editor is needed to verify the component panel, drag-and-drop, preview, save and reopen.

## Development checks

Run these commands from a development installation with two active store views and Magento Page Builder.

```sh
php app/code/KramKit/Blog/Test/VisualContent.php --local
php app/code/KramKit/Blog/Test/EditorialWorkflow.php --local
php app/code/KramKit/Blog/Test/PageBuilder.php --local
node app/code/KramKit/Blog/Test/PageBuilderModes.cjs
```
