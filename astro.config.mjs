import { defineConfig } from 'astro/config';
// Astro statico: build in CI, mai sull'hosting condiviso.
export default defineConfig({
  site: process.env.PUBLIC_SITE_URL || 'https://upakk.com',
  output: 'static',
  trailingSlash: 'always',
  build: { inlineStylesheets: 'always', format: 'directory' }
});
