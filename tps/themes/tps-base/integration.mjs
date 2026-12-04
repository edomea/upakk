// Integrazione Astro del tema TPS: collega il tema al progetto.
// "@project/..." punta alla cartella src/ del progetto: il tema legge da lì configurazione (tps.config.ts), testi e dati.
// Uso in astro.config.mjs:  import tpsTheme from '@edomea/tps-theme/integration';  integrations: [tpsTheme()]
import { fileURLToPath } from 'node:url';

export default function tpsTheme() {
  return {
    name: '@edomea/tps-theme',
    hooks: {
      'astro:config:setup': ({ config, updateConfig, injectRoute }) => {
        updateConfig({ vite: { resolve: { alias: { '@project': fileURLToPath(new URL('./src', config.root)) } } } });
        // Dati dei modelli per il generatore del TPS Core (fase 2): solo nelle build di pubblicazione (TPS_MODELS=1).
        // I modelli stessi escono dalla rotta del progetto (models/paths.ts), per avere gli stessi stili delle pagine.
        if (process.env.TPS_MODELS === '1') {
          injectRoute({ pattern: '/_tps/modelli/index.json', entrypoint: new URL('./models/index.json.ts', import.meta.url) });
        }
      }
    }
  };
}
