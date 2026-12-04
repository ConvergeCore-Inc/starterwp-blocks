#!/usr/bin/env node
/**
 * Checks block markup with WordPress's own block validator.
 *
 *   node tests/validate-blocks.cjs --wp=/path/to/wordpress [--json=report.json] [--allow-unregistered=a/b,c/d] <dir-or-file>...
 *
 * Loads the block editor scripts that ship with that WordPress install into a headless DOM, registers the core
 * blocks and this plugin's blocks, parses each .html file and reports every block the editor would flag as
 * "unexpected or invalid content". Exits 1 if any block is invalid or unregistered, or if any HTML sits outside a block.
 */
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const vm = require('vm');
const { JSDOM, VirtualConsole } = require('jsdom');

const args = process.argv.slice(2);
const wpArg = args.find((a) => a.startsWith('--wp='));
const jsonOut = (args.find((a) => a.startsWith('--json=')) || '').slice(7);
const targets = args.filter((a) => !a.startsWith('--'));
// Blocks from other plugins that are not installed in the test site, e.g. --allow-unregistered=gravityforms/form
const allowed = new Set((args.find((a) => a.startsWith('--allow-unregistered=')) || '').slice(21).split(',').filter(Boolean));
if (!wpArg || !targets.length) {
	console.error('Usage: node tests/validate-blocks.cjs --wp=/path/to/wordpress [--json=report.json] <dir-or-file>...');
	process.exit(2);
}
const wp = path.resolve(wpArg.slice(5));
const inc = path.join(wp, 'wp-includes');

// ---- which scripts to load, in dependency order -------------------------------------------------------------
const deps = JSON.parse(execFileSync('php', ['-r', 'echo json_encode(include $argv[1]);', path.join(inc, 'assets/script-loader-packages.php')], { maxBuffer: 1 << 26 }));
const vendor = { react: 'react.js', 'react-dom': 'react-dom.js', 'react-jsx-runtime': 'react-jsx-runtime.js', lodash: 'lodash.js', moment: 'moment.js' };
const fileFor = (handle) => {
	if (vendor[handle]) return path.join(inc, 'js/dist/vendor', vendor[handle]);
	if (handle.startsWith('wp-') && handle !== 'wp-polyfill') return path.join(inc, 'js/dist', handle.slice(3) + '.js');
	return null;
};
const order = [];
const seen = new Set();
const visit = (handle) => {
	if (seen.has(handle)) return;
	seen.add(handle);
	const file = fileFor(handle);
	if (!file || !fs.existsSync(file)) return;
	const key = handle.startsWith('wp-') ? handle.slice(3) + '.js' : null;
	const list = key && deps[key] ? deps[key].dependencies || [] : [];
	if (handle === 'react-dom' || handle === 'react-jsx-runtime') visit('react');
	list.forEach(visit);
	order.push(file);
};
visit('wp-block-library');

// ---- headless DOM ------------------------------------------------------------------------------------------
const virtualConsole = new VirtualConsole(); // swallow the editor's console noise
const dom = new JSDOM('<!doctype html><html><head></head><body></body></html>', { url: 'http://example.test/wp-admin/', runScripts: 'outside-only', pretendToBeVisual: true, virtualConsole });
const win = dom.window;
const noopObserver = class { observe() {} unobserve() {} disconnect() {} takeRecords() { return []; } };
win.matchMedia = win.matchMedia || (() => ({ matches: false, media: '', addListener() {}, removeListener() {}, addEventListener() {}, removeEventListener() {}, dispatchEvent() { return false; } }));
win.ResizeObserver = win.ResizeObserver || noopObserver;
win.IntersectionObserver = win.IntersectionObserver || noopObserver;
win.requestIdleCallback = win.requestIdleCallback || ((cb) => win.setTimeout(() => cb({ didTimeout: false, timeRemaining: () => 50 }), 0));
win.cancelIdleCallback = win.cancelIdleCallback || ((id) => win.clearTimeout(id));
win.CSS = win.CSS || {};
win.CSS.supports = win.CSS.supports || (() => false);
win.CSS.escape = win.CSS.escape || ((s) => String(s));
win.scrollTo = () => {};
// jsdom leaves these out; the editor scripts expect them as in a browser.
for (const name of ['TextEncoder', 'TextDecoder', 'structuredClone', 'ReadableStream', 'WritableStream', 'TransformStream', 'BroadcastChannel', 'MessageChannel']) {
	if (typeof win[name] === 'undefined' && typeof globalThis[name] !== 'undefined') win[name] = globalThis[name];
}
win.wp = win.wp || {};

const context = dom.getInternalVMContext();
for (const file of order) {
	try {
		// Run as a classic script (not eval) so top-level declarations become globals, as they do in a browser.
		new vm.Script(fs.readFileSync(file, 'utf8'), { filename: file }).runInContext(context);
	} catch (e) {
		console.error('Failed to load ' + path.relative(wp, file) + ': ' + (e && e.message));
		process.exit(2);
	}
}
const { blocks, blockLibrary } = win.wp;
if (!blocks || !blockLibrary) {
	console.error('The block editor scripts did not load.');
	process.exit(2);
}
blockLibrary.registerCoreBlocks();

// This plugin's blocks are rendered by PHP, so they save nothing; one that holds other blocks saves only those.
const blocksDir = path.join(__dirname, '..', 'blocks');
for (const name of fs.existsSync(blocksDir) ? fs.readdirSync(blocksDir) : []) {
	const metaFile = path.join(blocksDir, name, 'block.json');
	if (!fs.existsSync(metaFile)) continue;
	const meta = JSON.parse(fs.readFileSync(metaFile, 'utf8'));
	if (!blocks.getBlockType(meta.name)) {
		blocks.registerBlockType(meta.name, { apiVersion: meta.apiVersion || 3, title: meta.title || meta.name, category: meta.category || 'widgets', attributes: meta.attributes || {}, supports: meta.supports || {}, edit: () => null,
			save: (fs.existsSync(path.join(blocksDir, name, 'render.php')) && fs.readFileSync(path.join(blocksDir, name, 'render.php'), 'utf8').includes('$content')) ? () => win.wp.element.createElement(win.wp.blockEditor.InnerBlocks.Content) : () => null });
	}
}

// ---- validate ----------------------------------------------------------------------------------------------
const files = [];
for (const t of targets) {
	const stat = fs.statSync(t);
	if (stat.isDirectory()) fs.readdirSync(t).filter((f) => f.endsWith('.html')).sort().forEach((f) => files.push(path.join(t, f)));
	else files.push(t);
}
const fmt = (issue) => {
	const a = issue.args || [];
	// The summary issue carries the markup the editor expected (args[2]) and what was saved (args[3]).
	if (typeof a[0] === 'string' && a[0].startsWith('Block validation failed') && a.length >= 4) {
		// Arguments after the message are: block name, block type object, expected markup, saved markup.
		const strings = a.slice(1).filter((v) => typeof v === 'string');
		return 'expected: ' + String(strings[strings.length - 2] || '').replace(/\s+/g, ' ').slice(0, 700);
	}
	let i = 1;
	const msg = String(a[0] || '').replace(/%[sdo]/g, () => { const v = a[i++]; return typeof v === 'string' ? v : JSON.stringify(v); });
	return msg.replace(/\s+/g, ' ').slice(0, 300);
};
const explain = (b) => {
	const issues = (b.validationIssues || []).map(fmt).filter(Boolean);
	const expected = issues.filter((m) => m.startsWith('expected: ')).slice(-1)[0] || '';
	const reason = issues.filter((m) => !m.startsWith('expected: ')).slice(0, 2).join(' | ');
	return { reason, expected };
};
const report = { files: files.length, blocks: 0, invalid: 0, missing: 0, freeform: 0, byBlock: {}, missingNames: {}, failures: [] };
for (const file of files) {
	const html = fs.readFileSync(file, 'utf8');
	if (!html.trim()) continue;
	let parsed;
	try {
		parsed = blocks.parse(html);
	} catch (e) {
		report.failures.push({ file: path.basename(file), block: '(parse error)', reason: String(e && e.message).slice(0, 300), expected: '', saved: '' });
		report.invalid++;
		continue;
	}
	const walk = (b) => {
		report.blocks++;
		const loose = b.name === 'core/freeform' || (b.name === 'core/missing' && !b.attributes.originalName);
		if (loose) {
			// Text or HTML that is not inside any block.
			if (String(b.originalContent || b.attributes.originalUndelimitedContent || b.attributes.content || '').trim()) report.freeform++;
		} else if (b.name === 'core/missing') {
			const n = b.attributes.originalName;
			if (!allowed.has(n)) { report.missing++; report.missingNames[n] = (report.missingNames[n] || 0) + 1; }
		}
		if (b.isValid === false) {
			report.invalid++;
			report.byBlock[b.name] = (report.byBlock[b.name] || 0) + 1;
			if (report.failures.length < 400) report.failures.push({ file: path.basename(file), block: b.name, ...explain(b), saved: String(b.originalContent || '').replace(/\s+/g, ' ').slice(0, 700) });
		}
		(b.innerBlocks || []).forEach(walk);
	};
	parsed.forEach(walk);
}
if (jsonOut) fs.writeFileSync(jsonOut, JSON.stringify(report, null, 2));
console.log(`${report.files} files, ${report.blocks} blocks: ${report.invalid} invalid, ${report.missing} unregistered, ${report.freeform} loose HTML outside blocks`);
if (report.invalid) console.log('invalid by block: ' + JSON.stringify(report.byBlock));
if (report.missing) console.log('unregistered: ' + JSON.stringify(report.missingNames));
const shown = new Set();
for (const f of report.failures) {
	const key = f.block + '|' + f.reason.slice(0, 80);
	if (shown.has(key) || shown.size >= 14) continue;
	shown.add(key);
	console.log(`\n[${f.block}] ${f.file}\n  why:      ${f.reason}\n  expected: ${f.expected.replace(/^expected: /, '').slice(0, 420)}\n  saved:    ${f.saved.slice(0, 420)}`);
}
process.exit(report.invalid || report.missing || report.freeform ? 1 : 0);
