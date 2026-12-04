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
- A block that holds other blocks (`starterwp/menu`, `starterwp/menu-item`,
  `starterwp/slideshow`, `starterwp/carousel`) saves only those inner blocks, never
  markup of its own. Its `render.php` prints `$content`, and its editor is in
  `assets/editor.js`.
- Every `block.json` has a clear `title` and `description`, typed attributes with
  defaults (and `enum` where only certain values are valid), and an `example`.
- All content is present in the server-rendered HTML. Nothing a reader needs may
  depend on JavaScript running.
- Use semantic elements: real headings in order, lists, tables, `details` for
  accordions, `figure` for media.
- A new block needs only a folder in `blocks/` with `block.json`, `render.php` and
  optional `style.css` and `view.js`. It is registered automatically and gets a
  generated editor (live preview plus a settings panel built from its attributes). Write
  editor code in `assets/editor.js` only when that is not enough.
- A `view.js` may only enhance HTML that is already complete. `tests/check-blocks.php`
  must pass.
- Every block needs a core-block equivalent in `includes/class-swp-eject.php` and an
  entry in `tests/fixtures/own-blocks.html`. `tests/check-eject.php` fails when a block
  has neither.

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

`docs/COVERAGE.md` lists every Beaver Builder, Beaver Themer and Ultimate Addons module
with its status and plan. `wp swp-bb coverage` shows what a given site uses.

Where handlers live, one method per module:

- `includes/class-swp-bb-converter.php`: the original set, wired in `module()`.
- `includes/trait-swp-bb-extra-modules.php`: wired in `extra_module()`.
- `includes/trait-swp-bb-core-modules.php`: modules that map to core blocks, wired in
  `core_module()`. Put new core mappings here.
- `includes/trait-swp-bb-themer.php`: Themer modules, field connections, layouts.
- `includes/trait-swp-bb-html.php`: hand-written HTML modules.
- `includes/trait-swp-bb-menus.php`: menu-plugin shortcodes. UberMenu becomes the Mega Menu
  block with its look read from the old CSS; Max Mega Menu becomes core Navigation.

Things a conversion cannot keep are written to the conversion notes, never dropped
silently: custom bullet icons, image and post carousels (they become galleries or Query
Loops; testimonial sliders become the Carousel block), button icons, device frames, schema markup of how-to steps.

`tests/module-parity.php` renders every module with Beaver Builder and with the converter
and fails if Beaver Builder shows text the blocks do not. Run it, and
`tests/validate-blocks.cjs` on its output, for every handler you add or change.

Before opening a pull request that touches the converter, run the checks in
`tests/README.md`.

If you start on a new module handler, say so in your pull request title so two sessions do
not build the same handler.
