// Configurazione del tema TPS: marchio, menu, piè di pagina. Solo dati.
import { defineTheme } from '@edomea/tps-theme/config';
import { site, env } from './site';
import { type Lang, dict, href } from './i18n/config';

export default defineTheme<Lang>({
  env,
  site,
  brand: {
    logo: '/brand/logo.svg', logoHeader: { width: 150, height: 50 }, logoFooter: { width: 168, height: 56 },
    ogImage: '/brand/og.png', themeColor: '#F7F7F4', photoFallback: '/brand/segnaposto.svg'
  },
  nav: (lang) => [[href(lang, 'blog'), dict(lang).chrome.nav.blog], [href(lang, 'newsletter'), dict(lang).chrome.nav.newsletter]],
  footerLinks(lang) {
    const t = dict(lang).chrome.footer;
    return [
      [{ href: href(lang, 'blog'), label: t.blog }, { href: href(lang, 'newsletter'), label: t.newsletter }],
      [{ href: href(lang, 'privacy'), label: t.privacy }, { href: href(lang, 'credits'), label: t.credits }]
    ];
  },
  cookieScript: '/tps-avviso.js'
});
