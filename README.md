# WP PDF Viewer

Self-hosted [Mozilla PDF.js](https://mozilla.github.io/pdf.js/) viewer for WordPress, with Media Library PDFs and deep links by page and section.

## Features

- Self-hosted PDF.js (no third-party viewer SaaS)
- Media Library attachment IDs (no manual PDF URLs required)
- Normal WordPress viewer page with `[wp_pdf_viewer]` (slug is editable)
- Deep links: `file`, `pdfpage`, `section`
- **Media → PDF URL Generator** to pick a file / page / section title and copy a shareable link
- Shortcode embeds on any page or post
- Section navigation with bookmark preference, text fallback, and highlight
- Conditional front-end asset loading
- Graceful handling for missing, non-PDF, scanned, and password-protected files

## Requirements

- WordPress 6.0+
- PHP 7.4+
- Modern browsers (Chrome 125+, Firefox ESR, Safari 18+ for PDF.js 6.5)

## Try it in WordPress Playground

[![Open in WordPress Playground](https://img.shields.io/badge/WordPress-Playground-3858e9?logo=wordpress&logoColor=white)](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/getneerajk/wp-pdf-viewer/main/blueprint.json)

[Open WP PDF Viewer in Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/getneerajk/wp-pdf-viewer/main/blueprint.json) — installs the plugin, activates it, logs you in, and opens **Media → PDF URL Generator**.

## Installation

1. Download the latest release ZIP from [Releases](https://github.com/getneerajk/wp-pdf-viewer/releases).
2. In WordPress go to **Plugins → Add New → Upload Plugin** and upload the ZIP, **or** unzip into `wp-content/plugins/wp-pdf-viewer/`.
3. Activate **WP PDF Viewer**.
4. A **PDF Viewer** page is created automatically (default slug `pdf-viewer`) with:

   ```
   [wp_pdf_viewer height="100vh"]
   ```

5. You may rename that page or change its slug anytime.

### Server note (`.mjs` MIME type)

PDF.js loads as ES modules (`.mjs`). Some Apache/XAMPP setups serve those without a JavaScript `Content-Type`, so the toolbar appears but the PDF never opens.

This plugin ships `pdfjs/.htaccess` to map `.mjs` → `text/javascript` when `AllowOverride` allows it.

On nginx, add something like:

```nginx
location ~* \.mjs$ { default_type text/javascript; }
```

## Usage

### Get a PDF attachment ID

1. Upload a PDF under **Media → Add New**.
2. Open the attachment. The ID is the `post` query argument in the admin URL (e.g. `post=123`).

### Viewer page (primary)

```
/pdf-viewer/?file=123
/pdf-viewer/?file=123&pdfpage=3
/pdf-viewer/?file=123&section=Why+did+this+happen
/pdf-viewer/?file=123&pdfpage=7&section=Why
```

Use `pdfpage` for the PDF page number. WordPress reserves `?page=` for multipage content and will strip it.

If you change the page slug to e.g. `docs`, use `/docs/?file=123` instead.

### Shortcode embeds

```
[wp_pdf_viewer file="123"]
[wp_pdf_viewer file="123" height="800px"]
[wp_pdf_viewer file="123" height="70vh" width="100%" page="2"]
[wp_pdf_viewer file="123" section="Introduction"]
```

Optional attributes: `file`, `height`, `width`, `page`, `section`, `title`.  
When an attribute is omitted, matching URL query args are used.

### PDF URL Generator

**Media → PDF URL Generator**

1. Select a PDF from the Media Library.
2. Optionally set a page number and section title.
3. Generate and copy the viewer URL (plus HTML / Markdown snippets).

The section title is added as `section=` so the viewer can jump to that heading.

### Viewer settings

**Settings → PDF Viewer**

Layout:

- **Default zoom** — Automatic, Page Fit, Page Width, Actual Size, or a percent
- **Viewer width** — `fit` (match rendered page), `100%`, or a CSS size like `900px`

Toolbar toggles:

- Find in document
- Page number (and previous/next)
- Zoom out / Zoom in / Zoom dropdown
- Highlight / Text / Draw
- Tools menu
- Print / Save (Download)

**Manage / Add pages** is always removed from the viewer.

## Section matching

1. `pdfpage` only → open that page  
2. `section` only → search bookmarks first, then page text  
3. both → prefer the section on/near the requested page  
4. no match → stay on the requested page (or page 1) and show a notice  

Partial titles work as case-insensitive substrings (not fuzzy keyword search). When several headings match, the highest-scoring / nearest match wins.

## Defaults

- Zoom: **Page Fit**
- Theme: **Light**
- Viewer width hugs the fitted page width on the front end

## Changelog

### 1.0.1

- Settings → PDF Viewer for default zoom, viewer width, and toolbar toggles
- Print and Save/Download toggles; Manage/Add pages always removed
- Width mode `fit` hugs the rendered page (shortcode `width` still overrides)

### 1.0.0

- Initial release with PDF.js 6.5.438, viewer page, shortcode, and deep links
- Media → PDF URL Generator
- Light theme and Apache `.mjs` MIME fix

## License

GPL-2.0-or-later

PDF.js is licensed under Apache-2.0 (Mozilla). See files under `pdfjs/` for third-party notices.
