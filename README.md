# StarterWP Blocks

Custom blocks for Starter WP sites, plus a converter that moves a site off Beaver
Builder and Beaver Themer onto the block editor and a block theme.

## What it includes

- **Blocks:** content slider, icon, copyright. All server-rendered.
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
wp swp-bb themer <id> --slug=header --area=header
```

Activate the site's block theme before converting, so colours map to its palette.

## Checking converted content

`tools/validate-in-editor.py` opens the real block editor of a development copy of a site
and reports any block the editor would flag as invalid or not recognise:

```
pip install playwright && playwright install chromium
WP_USER=admin WP_PASS='...' python3 tools/validate-in-editor.py https://site.test [--ids 3,8] [--insecure]
```

Run it after converting. Anything it reports is a converter bug (see `CLAUDE.md`).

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
