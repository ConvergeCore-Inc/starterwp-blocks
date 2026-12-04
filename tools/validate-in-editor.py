#!/usr/bin/env python3
"""
Checks converted content with the block editor's own parser and validator.

Opens the real block editor of a WordPress site in headless Chromium, fetches the saved
content of pages, posts and template parts over the REST API, runs wp.blocks.parse() on it and
reports every block the editor would flag ("This block contains unexpected or invalid content")
or does not recognise (core/missing). CLAUDE.md treats either as a converter bug.

Usage:
    pip install playwright && playwright install chromium
    WP_USER=admin WP_PASS='...' python3 tools/validate-in-editor.py https://site.test
    WP_USER=admin WP_PASS='...' python3 tools/validate-in-editor.py https://site.test --ids 3,8,21

By default every page and post with content, and every template part of the active theme, is
checked. Run it against a development or staging copy with a test account.
Exit code 1 if any block is invalid.
"""

import argparse
import os
import sys

from playwright.sync_api import sync_playwright

CHECK_JS = """
async ({ ids }) => {
  const walk = (blocks, acc, path) => blocks.forEach((b, i) => {
    const here = `${path}/${b.name.replace('core/', '')}[${i}]`;
    if (b.name === 'core/missing') {
      acc.push({ path: here, issues: [`unknown block type: ${b.attributes.originalName}`] });
    } else if (!b.isValid) {
      acc.push({ path: here, issues: (b.validationIssues || []).map(v => (v.args || []).slice(1).map(a => (typeof a === 'string' ? a : JSON.stringify(a)).slice(0, 200)).join(' | ')).slice(0, 3) });
    }
    walk(b.innerBlocks || [], acc, here);
  });
  const count = bs => bs.reduce((n, b) => n + 1 + count(b.innerBlocks || []), 0);
  const items = [];
  const collect = async (type, label) => {
    for (let page = 1; ; page++) {
      let batch;
      try { batch = await wp.apiFetch({ path: `/wp/v2/${type}?context=edit&per_page=100&page=${page}&status=any` }); } catch (e) { break; }
      if (!batch.length) break;
      batch.forEach(x => items.push({ label, id: x.wp_id || x.id, title: (x.title && (x.title.raw ?? x.title.rendered)) || x.slug, raw: x.content.raw || '' }));
      if (batch.length < 100) break;
    }
  };
  await collect('pages', 'page');
  await collect('posts', 'post');
  await collect('template-parts', 'template part');
  const out = [];
  for (const it of items) {
    if (ids.length && !ids.includes(it.id)) continue;
    if (!it.raw.includes('<!-- wp:')) continue;
    const blocks = wp.blocks.parse(it.raw);
    const bad = [];
    walk(blocks, bad, '');
    out.push({ ...it, raw: undefined, blocks: count(blocks), bad });
  }
  return out;
}
"""


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("site", help="Site URL, e.g. https://dashconstruction.local")
    ap.add_argument("--ids", default="", help="Comma-separated post / template-part IDs to check (default: all)")
    ap.add_argument("--insecure", action="store_true", help="Accept self-signed HTTPS certificates (local sites)")
    args = ap.parse_args()
    user, password = os.environ.get("WP_USER"), os.environ.get("WP_PASS")
    if not user or not password:
        print("Set WP_USER and WP_PASS for an account that can edit pages.", file=sys.stderr)
        return 2
    site = args.site.rstrip("/")
    ids = [int(x) for x in args.ids.split(",") if x.strip()]

    with sync_playwright() as p:
        browser = p.chromium.launch()
        page = browser.new_page(ignore_https_errors=args.insecure)
        page.goto(f"{site}/wp-login.php")
        page.fill("#user_login", user)
        page.fill("#user_pass", password)
        page.click("#wp-submit")
        page.wait_for_load_state("networkidle")
        page.goto(f"{site}/wp-admin/post-new.php?post_type=page", timeout=180_000)
        page.wait_for_function("window.wp && wp.blocks && wp.blocks.getBlockTypes().length > 40 && typeof wp.apiFetch === 'function'", timeout=180_000)
        results = page.evaluate(CHECK_JS, {"ids": ids})
        browser.close()

    total_blocks = sum(r["blocks"] for r in results)
    total_bad = sum(len(r["bad"]) for r in results)
    for r in results:
        print(f"{r['label']} #{r['id']} {r['title']!r}: {r['blocks']} blocks, {len(r['bad'])} invalid")
        for b in r["bad"][:10]:
            print(f"    {b['path']}")
            for issue in b["issues"]:
                print(f"        {issue}")
    print(f"\n{len(results)} items, {total_blocks} blocks, {total_bad} invalid")
    return 1 if total_bad else 0


if __name__ == "__main__":
    sys.exit(main())
