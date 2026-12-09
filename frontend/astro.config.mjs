// Astro builds TEMPLATES, not final pages.
// Pages in src/pages/templates/ and src/pages/snippets/ contain placeholders
// ({{name}} = escaped text, {{{name}}} = raw HTML) that the PHP generator fills
// with content from SQLite. See scripts/export-templates.mjs.
import { defineConfig } from 'astro/config';
import vue from '@astrojs/vue';

export default defineConfig({
  integrations: [vue()],
  build: { format: 'file' },
});
