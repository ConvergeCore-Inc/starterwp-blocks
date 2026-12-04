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

## Contributing

See `CLAUDE.md`. It applies to people and to AI sessions alike.
