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
| Reference front end | Astro first, in a separate repository. It reads the exported files. |
| Custom HTML blocks from Beaver Builder | Convert simple ones to real blocks; report the rest as `raw-html`. |
| Minimum WordPress version | Raise it to the first release with the core Tabs block when the Tabs mappings are built. Tabs, Accordion and Icon are core in 7.1.5. |
| Core Icon and Accordion | Use them for new conversions. Pages already converted are left as they are. |
| Beaver Builder's own form modules | No form processor in this plugin. They become a placeholder with a note to rebuild in the site's form plugin. |
| WooCommerce, Events Calendar, BigCommerce, EDD modules | Built when a site needs them. |
| Hover and motion modules | Built as custom blocks whose content is complete without JavaScript. |

## Order of work

| # | Work | Status |
|---|---|---|
| 1 | Portable format, resolver, `wp swp export`, checks | Done |
| 2 | The same data over a read-only REST API (public content only) | Done |
| 3 | Astro reference front end that rebuilds a site from an export | |
| 4 | Coverage manifest for all 177 modules, `wp swp-bb coverage`, per-module fixtures | |
| 5 | Core-block mappings for the remaining Beaver Builder and Ultimate Addons modules | |
| 6 | Themer: post modules, layouts to block templates, field connections | |
| 7 | Custom blocks: carousel, counter, progress bar, countdown, map, share buttons, star rating, table of contents | |
| 8 | Custom blocks: modal, hover card, before/after, hotspots, timeline | |
| 9 | Row and column features; saved rows to synced patterns | |
| 10 | Eject (custom blocks to core blocks) and a "Leave WordPress" checklist | |
| 11 | Forms, commerce and events modules, per site | |

## Module inventory

Counted from Beaver Builder 2.10.2, Beaver Themer 1.5.2.4 and Ultimate Addons 1.37.9:
42 + 15 (+46 Themer add-on modules) + 74 = 177 module types. 35 are handled; see
`CLAUDE.md` for the list.

## What every converter change must pass

- 0 invalid blocks in `tests/validate-blocks.cjs`.
- All module text present in the output.
- Revert, and backup then restore, leave the site byte-identical.
- `tests/check-export.py` reports nothing missing for the converted pages.
