import { defineConfig } from 'astro/config';

// Pages keep the paths they had in WordPress ("/about/"), so links and redirects carry over.
export default defineConfig({ trailingSlash: 'always', build: { format: 'directory' } });
