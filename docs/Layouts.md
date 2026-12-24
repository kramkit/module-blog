# Storefront layouts

Open **Stores → Configuration → General → KramKit Blog → Publication → Listing design** and select a layout for the active configuration scope. Store views can inherit the website setting or choose their own edition. Open **Compare listing designs** to select a preview tile or use the native menu. Changing the design retains published articles, article URLs, taxonomy and existing bookmarks. If a configuration import supplies an unavailable layout key, the storefront uses Journal with lead story.

These descriptions use typical layouts at wide container sizes. At narrower widths, spreads reduce their columns and keep articles in the order returned by the selected sort. Every layout supports search, taxonomy, archives and paging.

| Layout | Article listing |
|---|---|
| Journal with lead story | First story in a wide image and text split on the main page, followed by standard cards. |
| Card grid | Equal image cards with summaries and bylines. |
| Reading list | Single column of wide rows with an image at the start. |
| Broadsheet | A large lead beside a stack of text briefs, with double rules between spreads. |
| Portrait gallery | Tall images with editorial captions and bylines. |
| Contact sheet | A dense grid of square thumbnails with title captions. |
| Lookbook | Full rows alternating between image and story panels. |
| Longform | Centered introductions followed by wide images in a single continuous column. |
| Notebook | A narrow stack of ruled notes with inset portrait thumbnails. |
| Atlas | Full-width landscape banners with overlapping caption panels, alternating with pairs of image cards. |
| Digest | Pairs of illustrated stories followed by a row of concise text briefs. |
| Article index | Text-only records with title, topic and byline fields aligned in columns. |
| Publication timeline | Text entries placed against a continuous rule with published dates at the start. |
| Reading room | A large text feature on a paper panel followed by narrow ruled briefs. |
| Panorama | Paired large landscape photographs with matching caption bands. |
| Collections | A wide introduction and up to three supporting illustrations on a shared paper surface. |
| Periodical | A text feature between two portrait stories inside a ruled spread. |
| News wire | Dense, typographic columns of concise text stories. |
| Editorial strips | Shallow landscape strips in rows interrupted by a full-width feature. |
| Mosaic | A large image feature, smaller thumbnail stories and a closing pair of wide captions. |
| Bulletin board | Inset photographs and text briefs in paired tiles. |
| Print cabinet | Square images set into individually framed prints. |
| Dispatches | Compact text cards with their published date in a separate band. |
| Field folio | Wide illustrated entries accompanied by smaller stories in a side panel. |
| Essay shelf | Single text column with complete summaries and rules between entries. |
| Cover story | A cover feature and up to four text stories sharing a ruled surface. |
| Postcards | Pairs of cards split between an image and a ruled message panel. |
| Almanac | A pair of dated entries next to a single illustrated entry. |

Article pages inherit each edition's typography, palette and cover composition. Cover forms include full-width panoramas, split portraits, centered headlines, framed covers and compact text headers. Bookmarks, the table of contents, reading progress, related posts and article products stay available when configured. Choosing a text-only listing keeps any article cover available on the article page.

For image-led layouts, use images with their main subject near the center and write meaningful alternative text when the image conveys information. The storefront crops thumbnails to the selected proportions and uses built-in decorative patterns when an article has no image.

To check the registry and storefront markup with local PHP, run `php modules/KramKit_Blog/Test/Design.php` from the source workspace or `php app/code/KramKit/Blog/Test/Design.php` from a Magento development root.
