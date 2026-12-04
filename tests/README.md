# Converter tests

These check that the converter's output is markup the block editor accepts, on real Beaver
Builder layouts, without touching a live site. They are development tools and are not needed
on a site that only uses the plugin.

## What you need

- A throwaway WordPress install with WP-CLI and this plugin active. Its `home` option must be
  `http://example.test`; the importer refuses to run anywhere else.
- An export bundle of Beaver Builder layouts (`_bundle.json.gz`). Bundles hold client content,
  so keep them out of this repository.
- Node 18 or newer. Run `npm install` in this folder once.
- For icons to convert, the throwaway site needs the same Font Awesome files the real site has
  (`bb-plugin/fonts/fontawesome/` and `bb-ultimate-addon/modules/uabb-svg-animator/assets/lib/svg-icons/`).

## Run

```
wp eval-file tests/import-layouts.php /path/to/_bundle.json.gz
wp eval-file tests/convert-all.php /tmp/converted
node tests/validate-blocks.cjs --wp=/path/to/wordpress /tmp/converted
```

1. `import-layouts.php` creates the posts, Themer layouts and saved templates from the bundle,
   with their Beaver Builder data.
2. `convert-all.php` converts every layout without saving and writes one `.html` file per
   layout plus `summary.json` (unconverted modules, notes, empty layouts, errors).
3. `validate-blocks.cjs` loads the block editor scripts from that WordPress install, parses
   every file with `wp.blocks.parse()` and lists each block the editor would mark as invalid.
   It exits 1 if a block is invalid or unregistered, or if any HTML sits outside a block. Use
   `--allow-unregistered=gravityforms/form` for blocks from plugins the test site lacks.

A change to the converter is ready when the validator reports 0 invalid and the list of
unconverted modules in `summary.json` has not grown.

`tools/validate-in-editor.py` (if present) is the companion check: it opens the real editor
in a browser against a site whose pages have already been converted and saved.

## Portable export

```
wp eval-file tests/check-portable-fixture.php     # known answers for the resolver
wp swp export /tmp/export && python3 tests/check-export.py /tmp/export
```

The first runs the resolver on `tests/fixtures/core-blocks.html` and compares with the
expected values. The second checks a whole export: every piece of text, image and link on
each rendered page must also be in that page's block data.

## Module parity

```
wp eval-file tests/module-parity.php /tmp/parity
node tests/validate-blocks.cjs --wp=/path/to/wordpress /tmp/parity
```

Needs Beaver Builder and the add-ons active on the throwaway site. For each registered
module it fills the text fields with marker words, renders the module with Beaver Builder
and with the converter, and fails if Beaver Builder shows a marker the blocks do not.

## Blocks

```
wp eval-file tests/check-blocks.php
```

Renders every block from the example in its `block.json` and fails on a PHP notice, an
inline script, or a `block.json` without a title, description, example or defaults.

## Eject

```
wp eval-file tests/check-eject.php /tmp/eject
node tests/validate-blocks.cjs --wp=/path/to/wordpress /tmp/eject
```

Ejects a page holding one of every block of this plugin and checks that nothing of the
plugin is left, that the text is still there, and that the result is valid block markup.

## HTML modules

```
wp eval-file tests/check-html-modules.php /tmp/html-modules
node tests/validate-blocks.cjs --wp=/path/to/wordpress /tmp/html-modules
```

Converts every Beaver Builder HTML module on the site and fails if any text was lost or
reordered. Add `content` as a second argument to test that mode.

## Menu shortcodes

```
wp eval-file tests/check-menu-shortcode.php /tmp/menu
node tests/validate-blocks.cjs --wp=/path/to/wordpress /tmp/menu
```

Builds a mega menu the way UberMenu stores one (icons, custom content, rows, columns, a
segment, an automatic post list), converts its shortcode and checks the Mega Menu block:
its markup, its look read from a stylesheet, its rendering, export and eject. Everything
it creates is removed afterwards. UberMenu itself does not need to be installed.

Icons that exist only in a newer or paid icon set are converted when the set's `svgs`
folder is in `wp-content/uploads/fontawesome/` (or named with the
`swp_bb_icon_svg_folders` filter); otherwise each one is reported as unconverted.

## Slideshow backgrounds and testimonial carousels

```
wp eval-file tests/check-slideshow-carousel.php /tmp/slideshow
node tests/validate-blocks.cjs --wp=/path/to/wordpress /tmp/slideshow
```

Builds a Beaver Builder page with a slideshow row background (Ken Burns) and both testimonial
slider modules, converts it and checks the Slideshow Background and Carousel blocks: their
settings, rendering without JavaScript, export and eject. Beaver Builder does not need to
be active.
