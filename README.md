# StarterWP Blocks

Custom blocks for Starter WP sites, plus a converter that moves a site off Beaver
Builder and Beaver Themer onto the block editor and a block theme.

## What it includes

- **Blocks:** content slider, icon, copyright, countdown, counter, progress bars, map, star rating, share links,
  table of contents, hover card, before/after image, image hotspots, rotating text, mega menu (a bar whose items open panels made of any blocks), slideshow background (a section over fading images, with an optional slow zoom), carousel (the blocks inside it, one at a time). All server-rendered, and
  complete without JavaScript.
- **Export:** `wp swp export` writes the site's content as portable files.
- **Converter:** turns Beaver Builder layouts into core block markup, and Themer
  headers and footers into template parts. Beaver Builder data is left untouched, so
  any page can be restored.

## Using the converter

In wp-admin: Tools → Beaver Builder to Blocks.

With WP-CLI:

```
wp swp-bb list                 # Beaver Builder content and whether it is converted
wp swp-bb preview <id>         # print the block markup for one layout, save nothing
wp swp-bb convert <id>...      # convert specific posts (or --all)
wp swp-bb revert <id>...       # restore posts to Beaver Builder (or --all)
wp swp-bb themer <id>           # header/footer/part → template part; other layouts → block template
wp swp-bb coverage              # which modules this site uses and whether each is handled
```

Activate the site's block theme before converting, so colours map to its palette.

## Leaving Beaver Builder

Converting keeps all Beaver Builder data, so pages can be restored. When the converted
site is accepted, finish the migration at the bottom of Tools → Beaver Builder to Blocks,
or with WP-CLI:

```
wp swp-bb status                                  # is the site ready, and what would be removed
wp swp-bb finalize --backup=~/bb-backup.jsonl.gz  # write a backup, then remove the data
wp swp-bb restore ~/bb-backup.jsonl.gz            # put a backup back
```

Finishing permanently removes the Beaver Builder layout data and undo data from every
page and, unless you choose to keep them, saved templates, Themer layouts, Beaver
Builder's settings and its cached files. Page content, template parts and everything else
are left alone. It refuses to run while Beaver Builder pages are still unconverted unless
forced. Afterwards the Tools page disappears and `revert` no longer works; the backup file
is the way back. Keep the backup outside the web root: it contains page content.

The Beaver Builder plugins themselves are not deactivated or deleted. Do that yourself
once you have checked the site.

## Checking converted content

`tools/validate-in-editor.py` opens the real block editor of a development copy of a site
and reports any block the editor would flag as invalid or not recognise:

```
pip install playwright && playwright install chromium
WP_USER=admin WP_PASS='...' python3 tools/validate-in-editor.py https://site.test [--ids 3,8] [--insecure]
```

Run it after converting. Anything it reports is a converter bug (see `CLAUDE.md`).

## Taking content out of WordPress

```
wp swp export ~/site-export --media
```

writes every published page as structured JSON, HTML and Markdown, with menus, design
tokens, templates, styles, redirects and the media files. The files need neither WordPress
nor this plugin to read. `docs/portable-format.md` describes the format and
`docs/ROADMAP.md` where this is going. `examples/astro-starter/` builds a static site from an export.

Two more commands help before a move:

```
wp swp report            # what would not move by itself: forms, shortcodes, raw HTML, plugin blocks
wp swp eject --all       # replace this plugin's own blocks with core blocks (undo: wp swp eject --undo)
```

After an eject, content no longer needs this plugin. Anything a block computed on each page
view (the year, time left, the list of headings) is frozen at its value on that day.

## Updates

Sites get updates from this repository's GitHub Releases. The plugin checks for a newer
release about every six hours and the update then appears on the Plugins screen like any
other. A site needs version 1.2.0 or later installed once by hand (upload the zip from the
latest release); after that it updates itself.

To publish a release, once the version bump is merged to `main`:

```
git checkout main && git pull
git tag v1.2.0          # must match Version in starterwp-blocks.php
git push origin v1.2.0
```

The Release workflow runs the checks, builds `starterwp-blocks.zip` and publishes it. It
refuses a tag that does not match the plugin version or is not on `main`.

## Contributing

See `CLAUDE.md`. It applies to people and to AI sessions alike.
