import { defineConfig } from 'astro/config';
import tpsTheme from '@edomea/tps-theme/integration';
// Astro statico: build in CI, mai sull'hosting condiviso.
export default defineConfig({
  site: process.env.PUBLIC_SITE_URL || 'https://upakk.com',
  output: 'static',
  // Tema base TPS: collega il tema al progetto (alias @project → src/).
  integrations: [tpsTheme()],
  trailingSlash: 'always',
  build: { inlineStylesheets: 'always', format: 'directory' }
});
