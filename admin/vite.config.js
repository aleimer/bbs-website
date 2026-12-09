import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';

// The admin is served from /admin/ next to its API at /admin/api/.
// `npm run build` writes to dist/ and scripts/publish.mjs copies it to public/admin/.
export default defineConfig({
  base: '/admin/',
  // Absolute URLs like /logo.svg belong to the website, not to the admin bundle.
  plugins: [vue({ template: { transformAssetUrls: { includeAbsolute: false } } })],
  build: { outDir: 'dist', emptyOutDir: true, chunkSizeWarningLimit: 2000 },
  // `npm run dev` (hot reload): http://localhost:5173/admin/ – API calls go to the web container.
  server: { host: true, port: 5173, proxy: { '/admin/api': 'http://web:8080' } },
});
