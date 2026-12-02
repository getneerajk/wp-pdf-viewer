=== WP PDF Viewer ===
Contributors: getneerajk
Tags: pdf, pdf.js, viewer, embed, shortcode
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Self-hosted Mozilla PDF.js viewer with Media Library support and deep linking by page and section.

== Description ==

WP PDF Viewer embeds Mozilla PDF.js on your WordPress site. On activation it creates a normal WordPress page (default slug `pdf-viewer`) containing the viewer shortcode. You can rename that page or change its slug anytime.

= Features =

* Self-hosted PDF.js (no third-party viewer SaaS)
* Media Library attachment IDs (no manual PDF URLs)
* Normal WordPress viewer page with `[wp_pdf_viewer]` (slug is editable)
* Deep links via URL query args: `file`, `pdfpage`, `section`
* **Media → PDF URL Generator** to pick a file/page/title and copy a shareable link
* Shortcode embeds on any other page or post
* Exact-position section scrolling and highlighting
* Prefers PDF bookmarks / named destinations when available
* Conditional asset loading
* Graceful error handling for missing, non-PDF, scanned, and password-protected files
* Settings → PDF Viewer for default zoom, viewer width, and toolbar toggles (including Print and Save)

= Shortcode =

On the viewer page (file comes from the URL):

`[wp_pdf_viewer height="100vh"]`

Embedded with a fixed document:

`[wp_pdf_viewer file="123" height="800px" width="100%"]`

Optional attributes: `file`, `height`, `width`, `page`, `section`.
When an attribute is omitted, matching URL query args are used.

= Deep linking examples =

Assuming the viewer page slug is `pdf-viewer` (changeable):

* `/pdf-viewer/?file=123`
* `/pdf-viewer/?file=123&pdfpage=3`
* `/pdf-viewer/?file=123&section=Why+did+this+happen`
* `/pdf-viewer/?file=123&pdfpage=7&section=Why`

Use `pdfpage` for the PDF page number. WordPress reserves `?page=` for multipage content.

== Installation ==

1. Upload the `wp-pdf-viewer` folder to `/wp-content/plugins/`.
2. Activate the plugin through the Plugins screen.
3. A **PDF Viewer** page is created automatically with the shortcode. Edit that page to change its title or slug.
4. Upload a PDF to the Media Library and note its attachment ID.
5. Open `/{your-page-slug}/?file={ID}` or embed `[wp_pdf_viewer file="{ID}"]` elsewhere.
6. Or use **Media → PDF URL Generator** to build and copy viewer links.

== Frequently Asked Questions ==

= Can I change /pdf-viewer/ to another URL? =

Yes. Edit the WordPress page and change its slug/permalink. Deep links should use the new page URL plus `?file=…`.

= How do I find a PDF attachment ID? =

Open the PDF in the Media Library. The ID is in the URL (`post=123`) or in the attachment details screen.

= Why must the PDF be on the same domain? =

PDF.js blocks cross-origin file URLs in the generic viewer for security. Use Media Library uploads on the same site origin.

= Do scanned PDFs support section links? =

Not until text is extractable. The viewer shows a clear message when no text is available. OCR can be added later.

== Changelog ==

= 1.0.1 =
* Settings → PDF Viewer: default zoom, viewer width, and toolbar toggles.
* Toggle Print and Save/Download; Manage/Add pages remains removed.
* Width `fit` hugs the rendered page; shortcode `width` still overrides when set.

= 1.0.0 =
* Initial release: PDF.js 6.5.438 viewer, WordPress page + shortcode, page/section deep links.
* Media → PDF URL Generator for shareable links.
* Light theme, Page Fit default, and Apache `.mjs` MIME fix.
