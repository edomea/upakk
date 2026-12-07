import { defineConfig } from 'astro/config';
import tpsTheme from '@edomea/tps-theme/integration';
import shopLinks from '@edomea/tps-theme/commerce/shop-links.mjs';
// Astro statico: build in CI, mai sull'hosting condiviso.
export default defineConfig({
  site: process.env.PUBLIC_SITE_URL || 'https://upakk.com',
  output: 'static',
  // Tema base TPS: collega il tema al progetto (alias @project → src/).
  // Collegamenti nel testo verso lo shop (dopo la build, solo con lo shop acceso).
  integrations: [tpsTheme(), shopLinks()],
  trailingSlash: 'always',
  build: { inlineStylesheets: 'always', format: 'directory' }
});
