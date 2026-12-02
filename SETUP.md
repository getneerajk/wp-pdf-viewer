# WP PDF Viewer — Setup & Examples

## Requirements

- WordPress 6.0+
- PHP 7.4+
- Modern browsers (Chrome 125+, Firefox ESR, Safari 18+ for PDF.js 6.5)

## Server note (`.mjs` MIME type)

PDF.js loads as ES modules (`.mjs`). Apache/XAMPP often serves those without a JavaScript `Content-Type`, so the viewer toolbar appears but the PDF never opens.

This plugin ships `pdfjs/.htaccess` to map `.mjs` → `text/javascript`. That works when `AllowOverride` permits it (default for `/opt/lampp/htdocs`).

On nginx, add something like:

```nginx
types { application/javascript mjs; }
# or inside server/location:
location ~* \.mjs$ { default_type text/javascript; }
```

## Install

1. Copy the `wp-pdf-viewer` directory into `wp-content/plugins/`, **or** upload `wp-pdf-viewer.zip` via **Plugins → Add New → Upload Plugin**.
2. Activate **WP PDF Viewer**.
3. The plugin creates a normal WordPress page titled **PDF Viewer** (slug `pdf-viewer`) whose content is:

   ```
   [wp_pdf_viewer height="100vh"]
   ```

4. You may rename the page or change its slug in **Pages** — there is no custom rewrite endpoint.

## Get a PDF attachment ID

1. Upload a PDF under **Media → Add New**.
2. Open the attachment. The ID is the `post` query argument in the admin URL, e.g. `post=123`.

## PDF URL Generator (admin)

Go to **Media → PDF URL Generator**:

1. Select a PDF from the Media Library.
2. Optionally enter a page number and link title.
3. Click **Generate URL** and copy the viewer link (also HTML / Markdown snippets).

## Viewer page (primary usage)

Open the WordPress page and pass the document in the query string:

```
https://example.com/pdf-viewer/?file=123
https://example.com/pdf-viewer/?file=123&pdfpage=3
https://example.com/pdf-viewer/?file=123&section=Why+did+this+happen
https://example.com/pdf-viewer/?file=123&pdfpage=7&section=Why
```

Use `pdfpage` (not `page`) for the PDF page number — WordPress reserves `?page=` for multipage posts/pages and will strip it.

If you change the page slug to e.g. `docs`, use `/docs/?file=123` instead.

The shortcode on that page does **not** need a hard-coded `file` attribute; it reads `file`, `pdfpage`, and `section` from the URL.

## Shortcode embeds (other pages)

```
[wp_pdf_viewer file="123"]
[wp_pdf_viewer file="123" height="800px"]
[wp_pdf_viewer file="123" height="70vh" width="100%" page="2"]
[wp_pdf_viewer file="123" section="Introduction"]
```

If `page` / `section` are omitted from the shortcode, matching URL query args on the host page are still applied.

## Navigation rules

1. `page` only → open that page  
2. `section` only → search the whole document (bookmarks first, then text)  
3. both → prefer the section on/near the requested page  
4. no match → stay on the requested page (or page 1) and show a notice  

## Architecture notes

| Path | Role |
|------|------|
| `wp-pdf-viewer.php` | Bootstrap + activation (creates WP page) |
| `includes/class-spv-viewer-page.php` | Tracks the editable WP page ID / permalink |
| `includes/class-spv-shortcode.php` | Renders the viewer from attrs + URL params |
| `pdfjs/` | Mozilla PDF.js 6.5.438 (+ `spv-bridge.mjs`) |
| `assets/` | Parent-page CSS/JS |

Private document storage can later replace `SPV_Document::get_public_url()` (or the `spv_document_url` filter) without changing the viewer UI.

## Packaging

From the parent of the plugin folder:

```bash
zip -r wp-pdf-viewer.zip wp-pdf-viewer \
  -x "wp-pdf-viewer/.git/*" \
  -x "wp-pdf-viewer/**/*.map" \
  -x "wp-pdf-viewer/**/.DS_Store" \
  -x "wp-pdf-viewer/wp-pdf-viewer.zip"
```
