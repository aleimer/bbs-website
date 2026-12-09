// Moves the Astro build output to where the PHP generator expects it:
//   dist/templates/*.html  -> backend/templates/*.html
//   dist/snippets/*.html   -> backend/templates/snippets/*.html
//   everything else        -> public/ (CSS/JS in _astro/, favicon, ...)
// Then the PHP generator must run once so pages pick up the new templates.
import { cp, readdir, rm, mkdir } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const dist = path.join(root, 'frontend/dist');
const templates = path.join(root, 'backend/templates');
const pub = path.join(root, 'public');

await rm(templates, { recursive: true, force: true });
await mkdir(path.join(templates, 'snippets'), { recursive: true });

for (const [from, to] of [['templates', templates], ['snippets', path.join(templates, 'snippets')]]) {
  for (const f of await readdir(path.join(dist, from))) {
    if (f.endsWith('.html')) await cp(path.join(dist, from, f), path.join(to, f));
  }
}

// Old hashed assets are replaced completely; other public files are kept.
await rm(path.join(pub, '_astro'), { recursive: true, force: true });
for (const entry of await readdir(dist)) {
  if (entry === 'templates' || entry === 'snippets') continue;
  await cp(path.join(dist, entry), path.join(pub, entry), { recursive: true });
}

console.log('Templates exported to backend/templates, assets to public/');
