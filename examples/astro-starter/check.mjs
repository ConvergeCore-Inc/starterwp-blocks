// After `npm run build`: is every piece of text of every exported page in the page this site built for it?
import fs from 'node:fs';
import path from 'node:path';

const root = path.resolve(process.env.SWP_EXPORT || './export');
const index = JSON.parse(fs.readFileSync(path.join(root, 'index.json'), 'utf8'));
const decode = (s) => s.replace(/&#(\d+);/g, (_, n) => String.fromCodePoint(+n)).replace(/&#x([0-9a-f]+);/gi, (_, n) => String.fromCodePoint(parseInt(n, 16)))
	.replace(/&nbsp;/g, ' ').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&#0?39;|&apos;/g, "'");
// WordPress prettifies quotes, dashes and ellipses when it renders a page, so those are compared in plain form.
const plain = (s) => s.replace(/[\u2018\u2019\u2032]/g, "'").replace(/[\u201c\u201d\u2033]/g, '"').replace(/[\u2013\u2014]/g, '-').replace(/\u2026/g, '...').replace(/\u00d7/g, 'x').replace(/\u00a0/g, ' ');
const norm = (s) => plain(decode(decode(s))).replace(/\s+/g, ' ').trim().toLowerCase();
const texts = (html) => html.replace(/<(script|style|svg|template|noscript)\b[\s\S]*?<\/\1>/gi, ' ').split(/<[^>]+>/).map(norm).filter(Boolean);
let pages = 0, pieces = 0, missing = 0, unbuilt = 0;
const examples = [];
for (const item of index.entries) {
	if (!item.path.startsWith('/') || item.path.includes('?')) continue;
	const built = path.join('dist', item.path, 'index.html');
	if (!fs.existsSync(built)) { unbuilt++; examples.push(`not built: ${item.path}`); continue; }
	const page = norm(fs.readFileSync(built, 'utf8').replace(/<(script|style|svg|template|noscript)\b[\s\S]*?<\/\1>/gi, ' ').replace(/<[^>]+>/g, ' '));
	pages++;
	for (const piece of texts(fs.readFileSync(path.join(root, item.file.replace(/\.json$/, '.html')), 'utf8'))) {
		pieces++;
		if (!page.includes(piece)) { missing++; if (examples.length < 15) examples.push(`${item.path}: ${piece.slice(0, 80)}`); }
	}
}
console.log(`${pages} pages built, ${unbuilt} not built | ${pieces} pieces of text, ${missing} missing`);
examples.forEach((e) => console.log('  ' + e));
process.exit(missing || unbuilt ? 1 : 0);
