# StarterWP Blocks: rules for anyone (or any AI session) changing this plugin

StarterWP Blocks is one plugin shared by every site that uses it. It provides custom
blocks and a converter that turns Beaver Builder and Beaver Themer layouts into block
markup. Sites currently using or adopting it: Dash Construction, verge.io.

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

- Beaver Builder data (`_fl_builder_data` and related meta) is never modified.
- Every conversion must be revertible with `wp swp-bb revert`.
- A module the converter cannot handle is reported and replaced with a visible
  placeholder. Content is never dropped silently.
- Output must be the markup the block editor itself would save. If the editor would
  show "this block contains unexpected or invalid content" for it, it is a bug.
- Prefer real core blocks over a Custom HTML block. Custom HTML is the fallback.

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

- `php -l` passes on every PHP file.
- `node --check` passes on every JavaScript file.
- Every `block.json` is valid JSON.
- Bump `Version` in `starterwp-blocks.php` and `SWP_BLOCKS_VERSION` together when
  behaviour changes.

## Module coverage

Handled by the converter today: `heading`, `rich-text`, `photo`, `button`, `html`,
`icon`, `icon-group`, `photo-gallery`, `gallery`, `content-slider`, `accordion`,
`advanced-accordion`, `uabb-faq`, `adv-testimonials`, `uabb-wp-forms-styler`,
`menu`, `uabb-advanced-menu`, `separator`, `uabb-separator`.

Needed for verge.io and not yet handled: `uabb-gravity-form`, `spacer-gap`,
`list-icon`, `list`, `info-list`, `video`, `uabb-video`, `advanced-separator`,
`cta`, `callout`, `image-icon`, `post-grid`, `blog-posts`, `fl-post-content`,
`uabb-image-carousel`, `uabb-table`. Row and column margins are also not carried
over yet.

If you start on any of these, say so in your pull request title so two sessions do
not build the same handler.
