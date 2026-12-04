# StarterWP Blocks: rules for anyone (or any AI session) changing this plugin

StarterWP Blocks is one plugin shared by every site that uses it. It provides custom
blocks and a converter that turns Beaver Builder and Beaver Themer layouts into block
markup. Sites currently using or adopting it: Dash Construction, verge.io.

## What this plugin is for

Content must be able to leave: first Beaver Builder, then the WordPress theme (a headless
front end), then WordPress itself. `docs/ROADMAP.md` has the stages, the decisions already
made and the order of work. Read it before starting something new.

## Where changes are made

- This repository is the only source of truth.
- Never edit a copy installed under a site's `wp-content/plugins/`. Change it here,
  then deploy the result to the site.
- One branch per piece of work, opened as a pull request against `main`. Do not push
  to `main` directly.
- Pull before you start. More than one session may be working on this plugin at once.

## One plugin, no forks

- No site-specific copies and no site-specific branches that live forever.
- If a site needs different behaviour, add a filter, an option or a new module
  handler. Do not special-case a site by name in shared code.

## Converter rules

- Converting never modifies Beaver Builder data (`_fl_builder_data` and related meta).
- Every conversion must be revertible with `wp swp-bb revert`.
- The only code that removes Beaver Builder data is the finish step in
  `includes/class-swp-bb-cleanup.php` ("Leave Beaver Builder", `wp swp-bb finalize`).
  It runs only when a person confirms it, refuses while pages are unconverted unless
  forced, and everything it removes must be covered by `export` and come back with
  `restore`. If you add a kind of data to remove, add it to both.
- A module the converter cannot handle is reported and replaced with a visible
  placeholder. Content is never dropped silently.
- Output must be the markup the block editor itself would save. If the editor would
  show "this block contains unexpected or invalid content" for it, it is a bug.
- Prefer real core blocks over a Custom HTML block. Custom HTML is the fallback.

## Portability rules

- Use core blocks. A custom block needs a reason written in its pull request: what no
  core block or composition of core blocks can do.
- Every block the converter emits must come through `wp swp export` with its content in
  `attrs` (`docs/portable-format.md`). `tests/check-export.py` checks this.
- Content must not exist only as raw HTML where a real block could hold it. Custom HTML
  is flagged `raw-html` in every export.
- A custom block's HTML must be complete without JavaScript, because its rendered HTML is
  the fallback for any reader that has no component for it.
- If you change the export format in a way that would break a reader, raise
  `SWP_Portable::FORMAT` and update `docs/portable-format.md`.

## Block rules

These keep the blocks easy for both people and AI agents to read and edit.

- Custom blocks are rendered by PHP (`render.php`) and store their content as
  attributes. They do not save HTML into the post.
- Every `block.json` has a clear `title` and `description`, typed attributes with
  defaults (and `enum` where only certain values are valid), and an `example`.
- All content is present in the server-rendered HTML. Nothing a reader needs may
  depend on JavaScript running.
- Use semantic elements: real headings in order, lists, tables, `details` for
  accordions, `figure` for media.

## Before committing

`tools/check.sh` runs all of these:

- `php -l` passes on every PHP file.
- `node --check` passes on every JavaScript file.
- Every `block.json` is valid JSON.
- Bump `Version` in `starterwp-blocks.php` and `SWP_BLOCKS_VERSION` together when
  behaviour changes.

## Releases

- Sites update from GitHub Releases (`includes/updater.php`). Pushing a tag `v<Version>`
  on `main` publishes one; see the README.
- A release reaches every site that uses the plugin. Tag one only when the repository
  owner asks for it.
- The release zip is built by `tools/build-zip.sh`. Files that must not ship are listed
  in `.gitattributes`.

## Module coverage

Handled by the converter today: `heading`, `rich-text`, `photo`, `button`, `html`,
`icon`, `icon-group`, `photo-gallery`, `gallery`, `content-slider`, `accordion`,
`advanced-accordion`, `uabb-faq`, `adv-testimonials`, `uabb-wp-forms-styler`,
`menu`, `uabb-advanced-menu`, `separator`, `uabb-separator`, `uabb-gravity-form`,
`spacer-gap`, `list-icon`, `list`, `info-list`, `video`, `uabb-video`,
`advanced-separator`, `cta`, `callout`, `image-icon`, `post-grid`, `blog-posts`,
`fl-post-content`, `uabb-image-carousel`, `uabb-table`. Row top and bottom margins
and column gutters are carried over.

New handlers go in `includes/trait-swp-bb-extra-modules.php`, one method per module,
wired up in `extra_module()`.

Known approximations, each reported in the conversion notes: icon lists and info
lists lose their custom bullet icons, image carousels become galleries, post lists
become Query Loops with a standard card, and button icons are dropped. Font Awesome
6 icons with no Font Awesome 5 equivalent are reported as unconverted.

Before opening a pull request that touches the converter, run the checks in
`tests/README.md`.

If you start on a new module handler, say so in your pull request title so two sessions do
not build the same handler.
