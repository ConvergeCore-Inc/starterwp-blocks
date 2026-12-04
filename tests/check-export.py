#!/usr/bin/env python3
"""
Checks an export written by `wp swp export`: is everything on each rendered page also in its structured data?

    python3 tests/check-export.py /path/to/export

For every entry it takes the rendered page (the .html file, produced by WordPress's own renderer) and looks for
each piece of text, each image and each link in the block tree of the .json file. Text is looked for first in
block attributes alone. Blocks WordPress renders on request, plugin blocks and raw HTML are allowed to carry
their content in their rendered `html` instead; the summary shows how much relies on that, per block type.
Exits 1 if anything on a page is in neither place.
"""
import collections, html, json, os, re, sys
from html.parser import HTMLParser

SKIP = {'script', 'style', 'noscript', 'template', 'svg'}


def norm(text):
    text = html.unescape(html.unescape(text))
    for a, b in (('’', "'"), ('‘', "'"), ('“', '"'), ('”', '"'), ('–', '-'), ('—', '-'), (' ', ' '), ('…', '...'), ('′', "'"), ('″', '"')):
        text = text.replace(a, b)
    return re.sub(r'\s+', ' ', text).strip().lower()


class Page(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.texts, self.urls, self.skip = [], set(), 0

    def handle_starttag(self, tag, attrs):
        if tag in SKIP:
            self.skip += 1
        a = dict(attrs)
        if tag == 'img' and a.get('src'):
            self.urls.add(a['src'])
        if tag == 'a' and a.get('href') and not a['href'].startswith('#'):
            self.urls.add(a['href'])
        if tag in ('video', 'audio', 'source', 'iframe') and a.get('src'):
            self.urls.add(a['src'])

    def handle_endtag(self, tag):
        if tag in SKIP and self.skip:
            self.skip -= 1

    def handle_data(self, data):
        if not self.skip and norm(data):
            self.texts.append(norm(data))


def strings(value, out):
    if isinstance(value, str):
        out.append(value)
    elif isinstance(value, dict):
        for v in value.values():
            strings(v, out)
    elif isinstance(value, list):
        for v in value:
            strings(v, out)


def text_of(markup):
    p = Page(); p.feed(markup); return ' '.join(p.texts)


def main(root):
    index = json.load(open(os.path.join(root, 'index.json')))
    totals = collections.Counter(); via_html = collections.Counter(); missing = []
    for item in index['entries']:
        entry = json.load(open(os.path.join(root, item['file'])))
        page = Page(); page.feed(open(os.path.join(root, item['file'][:-5] + '.html'), encoding='utf-8').read())
        attr_strings, html_strings = [], []
        owners = []  # (block name, normalised text of its html)

        def walk(blocks):
            for b in blocks:
                strings(b.get('attrs', {}), attr_strings)
                if 'html' in b:
                    html_strings.append(b['html']); owners.append((b['name'], norm(text_of(b['html']))))
                walk(b.get('children', []))
        walk(entry['blocks'])
        attr_text = norm(' '.join(text_of(s) if '<' in s else s for s in attr_strings))
        html_text = ' '.join(t for _, t in owners)
        urls_blob = html.unescape(' '.join(attr_strings + html_strings))
        totals['entries'] += 1
        for t in page.texts:
            totals['text'] += 1
            if t in attr_text:
                continue
            if t in html_text:
                totals['text_via_html'] += 1
                via_html[next((n for n, o in owners if t in o), '?')] += 1
            else:
                totals['text_missing'] += 1; missing.append((item['path'], 'text', t[:90]))
        for u in page.urls:
            totals['urls'] += 1
            if u not in urls_blob and html.unescape(u) not in urls_blob:
                totals['urls_missing'] += 1; missing.append((item['path'], 'url', u[:120]))
        for key in ('format', 'id', 'type', 'path', 'title', 'blocks', 'html', 'markdown', 'flags', 'seo'):
            if key not in entry:
                totals['shape_errors'] += 1; missing.append((item['path'], 'shape', 'no "%s"' % key))
        if page.texts and len(norm(entry['markdown'])) < 0.5 * len(' '.join(page.texts)):
            totals['thin_markdown'] += 1
    print('%(entries)d entries | %(text)d pieces of text, %(text_via_html)d only in rendered html, %(text_missing)d missing | %(urls)d links and media, %(urls_missing)d missing' % collections.defaultdict(int, totals))
    if totals['thin_markdown']:
        print('%d entries have a Markdown copy under half the length of their text' % totals['thin_markdown'])
    if via_html:
        print('text carried only by rendered html, by block:', dict(via_html.most_common()))
    for m in missing[:25]:
        print('  MISSING', m)
    return 1 if missing else 0


if __name__ == '__main__':
    if len(sys.argv) != 2:
        sys.exit(__doc__)
    sys.exit(main(sys.argv[1]))
