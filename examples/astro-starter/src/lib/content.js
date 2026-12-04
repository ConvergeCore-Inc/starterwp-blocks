// Reads a folder written by `wp swp export`. Set SWP_EXPORT to its path; the default is ./export.
import fs from 'node:fs';
import path from 'node:path';

export const root = path.resolve(process.env.SWP_EXPORT || './export');
const read = (file) => JSON.parse(fs.readFileSync(path.join(root, file), 'utf8'));
const text = (file) => { try { return fs.readFileSync(path.join(root, file), 'utf8'); } catch { return ''; } };

export const site = read('site.json');
export const index = read('index.json');
export const entry = (file) => read(file);
export const part = (slug) => { try { return read(`parts/${slug}.json`).blocks; } catch { return []; } };
export const styles = ['styles/block-library.css', 'styles/global.css', 'styles/starterwp-blocks.css'].map(text).join('\n');
