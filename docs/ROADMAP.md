# Roadmap

## Principle

Content this plugin touches must be able to leave. There are three stages, and a site can
stop at any of them:

1. **Beaver Builder to Gutenberg blocks.** The converter, then "Leave Beaver Builder".
2. **WordPress theme to a headless front end** (Astro, Next.js). Content as structured
   data over an API.
3. **WordPress to anywhere.** The same structured data as files.

Stages 2 and 3 share one format (`docs/portable-format.md`), so a front end built in stage
2 keeps working in stage 3 by reading files instead of the API.

## Decisions made

| Question | Decision |
|---|---|
| Use an existing block-data plugin or our own resolver? | Our own, limited to the blocks the converter emits. A plugin about leaving should not depend on another vendor's plugin. |
| Reference front end | Astro first. It reads the exported files. It lives in `examples/astro-starter/` so it is tested with the format; it can move to its own repository later. |
| Custom HTML blocks from Beaver Builder | Headings, paragraphs, lists, images and wrappers become core blocks that keep their class names. Whatever cannot be a block without losing something stays Custom HTML and is reported as `raw-html`. Converting elements with inline styles is opt-in (`content` mode) because it changes how they look. |
| Minimum WordPress version | Unchanged. Tabs use the core Tabs block where WordPress has it and fall back to Details blocks where it does not. |
| Core Icon and Accordion | The core Icon block only accepts icons from WordPress's own set, so it cannot hold Font Awesome or Ultimate Addons icons; the `starterwp/icon` block stays. Accordions stay as Details blocks, which work on every supported version. |
| Beaver Builder's own form modules | No form processor in this plugin. They become a placeholder with a note to rebuild in the site's form plugin. |
| WooCommerce, Events Calendar, BigCommerce, EDD modules | Built when a site needs them. |
| Hover and motion modules | Built as custom blocks whose content is complete without JavaScript. |

## Order of work

| # | Work | Status |
|---|---|---|
| 1 | Portable format, resolver, `wp swp export`, checks | Done |
| 2 | The same data over a read-only REST API (public content only) | Done |
| 3 | Astro reference front end that rebuilds a site from an export | Done, in `examples/astro-starter/` |
| 4 | Coverage manifest (`docs/COVERAGE.md`), `wp swp-bb coverage`, per-module parity test | Done |
| 5 | Core-block mappings for the remaining Beaver Builder and Ultimate Addons modules | Done |
| 6 | Themer: post modules, layouts to block templates, field connections | Done, except connections to custom fields and inline `[wpbb …]` shortcodes, which are reported |
| 7 | Custom blocks: counter, progress bars, countdown, map, share links, star rating, table of contents | Done. The carousel was dropped: sliders become galleries, quote lists or Query Loops |
| 8 | Custom blocks: hover card, before/after, hotspots, rotating text. Pop-ups and off-canvas panels became core Details blocks; timeline is a core composition | Done |
| 9 | Row and column features; saved rows to synced patterns | |
| 10 | Eject (custom blocks to core blocks) and a "Leave WordPress" checklist | Done: `wp swp eject`, `wp swp report` |
| 10b | Hand-written HTML modules to real blocks, where nothing is lost | Done. `swp_bb_html_conversion` filter: `lossless` (default), `content`, `off` |
| 11 | Forms, commerce and events modules, per site | |
| 12 | UberMenu and Max Mega Menu shortcodes | Done. An UberMenu menu becomes the `starterwp/menu` block (Mega Menu): a bar of `starterwp/menu-item` blocks whose panels are ordinary blocks (grids of links with icons and descriptions, Query Loops), with the look read from the old menu's CSS. It does not need UberMenu. Widget areas, tab groups and automatic term lists are reported. Max Mega Menu becomes a core Navigation block |
| 13 | Slideshow row backgrounds and testimonial sliders | Done. A row with a slideshow background becomes `starterwp/slideshow` (fade or Ken Burns zoom, overlay, speed, random order) holding the row's content. Testimonial sliders (Beaver Builder and Ultimate Addons) become `starterwp/carousel` with their autoplay, timing, transition, dots and arrows |

## Module inventory

Counted from Beaver Builder 2.10.2, Beaver Themer 1.5.2.4 and Ultimate Addons 1.37.9:
42 + 15 (+46 Themer add-on modules) + 74 = 177 module types. `docs/COVERAGE.md` has the
status of each.

## What every converter change must pass

- 0 invalid blocks in `tests/validate-blocks.cjs`.
- All module text present in the output.
- Revert, and backup then restore, leave the site byte-identical.
- `tests/check-export.py` reports nothing missing for the converted pages.
