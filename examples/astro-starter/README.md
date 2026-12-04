# Astro starter for a StarterWP Blocks export

Builds a static site from the files `wp swp export` writes. WordPress is not needed to
build it or to run it. It is the reference reader for `docs/portable-format.md`: if this
starter cannot rebuild a page, the format is missing something.

## Use

```
wp swp export ~/site-export --media          # on the WordPress site
cd examples/astro-starter
npm install
SWP_EXPORT=~/site-export npm run build       # writes dist/
SWP_EXPORT=~/site-export npm run check       # every exported page's text must be in the built page
```

Copy the export's `media/` folder to `public/wp-content/uploads/` so image paths resolve.
Without `SWP_EXPORT` the starter reads `./export`.

## How it renders a page

- `src/components/Block.astro` builds paragraphs, headings, lists, images, buttons,
  separators, spacers, quotes, details, columns and groups from block attributes alone.
- `src/lib/style.js` turns colour, spacing and layout attributes into classes and inline
  styles. WordPress generates these on each request, so a front end has to.
- Every other block uses the rendered `html` the export carries. Replace that fallback
  with your own component block by block.
- `src/layouts/Page.astro` wraps a page in the exported header and footer template parts
  and loads the exported styles.

## What it does not do

Forms, search, comments and shortcodes do not work on a static site. `report.json` in the
export lists where they are. Archive pages (blog index, categories) are not generated.

To build against a live site, read `docs/portable-format.md`: the API returns the same
data, so `src/lib/content.js` is the only file to change.
