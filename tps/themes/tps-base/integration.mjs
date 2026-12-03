// Integrazione Astro del tema TPS: collega il tema al progetto.
// "@project/..." punta alla cartella src/ del progetto: il tema legge da lì configurazione (tps.config.ts), testi e dati.
// Uso in astro.config.mjs:  import tpsTheme from '@edomea/tps-theme/integration';  integrations: [tpsTheme()]
import { fileURLToPath } from 'node:url';

export default function tpsTheme() {
  return {
    name: '@edomea/tps-theme',
    hooks: {
      'astro:config:setup': ({ config, updateConfig }) => {
        updateConfig({ vite: { resolve: { alias: { '@project': fileURLToPath(new URL('./src', config.root)) } } } });
      }
    }
  };
}
