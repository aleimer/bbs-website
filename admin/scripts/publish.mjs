// Copies the built admin (dist/) to public/admin/, replacing the previous build.
// public/admin/api/ (PHP) and public/admin/.htaccess are left untouched.
import { cp, readdir, rm } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const here = path.dirname(fileURLToPath(import.meta.url));
const dist = path.resolve(here, '../dist');
const target = path.resolve(here, '../../public/admin');

await rm(path.join(target, 'assets'), { recursive: true, force: true });
await rm(path.join(target, 'index.html'), { force: true });
for (const entry of await readdir(dist)) {
  await cp(path.join(dist, entry), path.join(target, entry), { recursive: true });
}
console.log('Admin published to public/admin/');
