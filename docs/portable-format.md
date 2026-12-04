# Portable content format (version 1)

`wp swp export <folder>` writes a site's content as files that need neither WordPress nor
this plugin to read. The same data will be served over an API for headless front ends, so
a front end built against one works against the other.

## Files

| File | What it holds |
|---|---|
| `site.json` | Name, language, front page, menus, design tokens (colours, font sizes, fonts, spacing, widths). `source` is the site it came from. |
| `index.json` | Every entry: id, type, path, title, modified date and its file. Also the template files. |
| `entries/<path>.json` | One page, post or other public item. See below. |
| `entries/<path>.html` | The page content as WordPress rendered it. |
| `entries/<path>.md` | The same content as Markdown. |
| `templates/*.json`, `parts/*.json` | The active block theme's templates and template parts, as block trees. |
| `styles/*.css` | The theme's generated styles, WordPress's block styles and this plugin's styles. |
| `media.json` | Every image, video and file the content refers to. `local` files have a `file` path under `media/` (copied with `--media`). |
| `redirects.json` | Old addresses WordPress knows about, as `from` and `to` paths. |
| `report.json` | Totals, and per page the things a new platform has to deal with (see Flags). |

`/` is `entries/index.json`; `/about/team/` is `entries/about/team.json`.

Only published content that is not password-protected is exported. Links and media that
point at the site itself are written root-relative (`/about/`), so the files are not tied
to a domain. Pass `--keep-urls` to keep full URLs.

## An entry

```json
{
  "format": 1,
  "id": 42, "type": "page", "slug": "about", "path": "/about/",
  "title": "About", "excerpt": "", "date": "…", "modified": "…", "author": "…",
  "parent": null, "template": null,
  "image": { "id": 7, "url": "…", "alt": "…", "mime": "image/png", "width": 640, "height": 360 },
  "terms": { "category": [{ "slug": "news", "name": "News" }] },
  "seo": { "title": "", "description": "", "canonical": "", "noindex": false },
  "blocks": [ … ],
  "html": "…", "markdown": "…",
  "flags": { "raw-html": 1 }
}
```

`seo` comes from Yoast, Rank Math, SEOPress or Genesis when one has a value. Empty means
"use the page's own title".

## A block

```json
{
  "name": "core/image",
  "attrs": { "url": "…", "alt": "A red barn", "caption": "…", "media": { "width": 640, "height": 360 } },
  "html": "<figure …>…</figure>",
  "children": [],
  "flags": []
}
```

- **`attrs`** holds every attribute of the block: the ones WordPress stores as JSON, the
  ones it keeps only in the saved HTML (a paragraph's text, a button's link, table cells),
  and the block's defaults. Text attributes can contain inline HTML such as `<strong>`
  and `<a>`.
- **`html`** is the block as WordPress renders it. It is present on every block without
  children and on every block WordPress renders on request, so a reader always has a
  fallback for a block it has no component for.
- **`children`** are the inner blocks. Synced patterns, template parts and navigation
  menus are expanded in place.
- A Query Loop has `attrs.posts`: the posts it shows, as data.

## Flags

A flag marks something that does not move by itself.

| Flag | Meaning |
|---|---|
| `raw-html` | A Custom HTML block or loose HTML. It can only be passed through as-is. |
| `raw-css` | A Custom HTML block that holds only `<style>` or stylesheet links: presentation, no content. |
| `shortcode` | A shortcode. `html` holds its output at export time. |
| `behaviour:form`, `behaviour:search`, `behaviour:comments`, `behaviour:login` | Something that needs a working replacement on the new platform. |
| `plugin-block` | A block that is not part of WordPress. Its `attrs` follow that block's `block.json`. |
| `unknown-block` | A block whose plugin is not active. Stored data is kept unchanged. |
| `context-query` | A Query Loop that follows the page it is on (an archive), so it has no fixed list of posts. |

## The same data over an API

For a headless front end the plugin can serve this format from WordPress. It is off until
you turn it on with `wp swp api enable` (or `define( 'SWP_PORTABLE_API', true );`).

| Request | Returns |
|---|---|
| `GET /wp-json/starterwp/v1/site` | `site.json` |
| `GET /wp-json/starterwp/v1/entries?type=page&page=1&per_page=100&modified_after=…` | The index, 100 at most per page, with `X-WP-Total` and `X-WP-TotalPages` headers |
| `GET /wp-json/starterwp/v1/entries/<id>` | One entry |
| `GET /wp-json/starterwp/v1/entry?path=/about/` | One entry, by its path |

It is read-only and serves only what an anonymous visitor can already see. A private,
password-protected or missing page all give the same 404. URLs are full by default; add
`?relative=1` for root-relative ones, as in an export.

## Checking an export

```
python3 tests/check-export.py <folder>
```

It reports any text, image or link that is on a rendered page but not in that page's
block data.
