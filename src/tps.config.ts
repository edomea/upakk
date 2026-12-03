// Configurazione del tema TPS per uPakk: identità, marchio, menu e piè di pagina. Solo dati: la grafica è nel tema.
import { getCollection } from 'astro:content';
import { defineTheme } from '@edomea/tps-theme/config';
import { site, env, vetrina, whatsappLink } from './site';
import { visibleCampaigns } from './social/visibility';
import { type Lang, dict, fmt, href } from './i18n/config';

export default defineTheme<Lang>({
  env,
  site,
  brand: {
    logo: '/brand/upakk-logo.svg', logoHeader: { width: 150, height: 50 }, logoFooter: { width: 168, height: 56 },
    ogImage: '/og-upakk.png', themeColor: '#FAF6EF', photoFallback: '/illustrations/pacco-ricette.svg'
  },
  // Fase di divulgazione (01/12/2026): menu su ricette, dispensa, Calabria, progetto e racconti; pacchi, shop e ritiro restano nel footer.
  async nav(lang) {
    const t = dict(lang).chrome.nav;
    const hasCampaigns = (await visibleCampaigns()).length > 0;
    // I racconti compaiono nel menu solo se ce n'è almeno uno pubblicato (in produzione le bozze non esistono).
    const hasStories = (await getCollection('blog', ({ data }) => env !== 'production' || !data.draft)).length > 0;
    return [[href(lang, 'recipes'), t.recipes], [href(lang, 'pantry'), t.pantry], [href(lang, 'calabria'), t.calabria], [href(lang, 'project'), t.project],
      ...(hasStories ? [[href(lang, 'blog'), t.blog] as [string, string]] : []),
      ...(hasCampaigns && !vetrina ? [[href(lang, 'campaigns'), t.campaigns] as [string, string]] : [])];
  },
  whatsapp: (lang) => (vetrina ? null : whatsappLink(fmt(dict(lang).home.waText, { brand: site.name }))),
  footerLinks(lang) {
    const t = dict(lang).chrome;
    return [[
      { href: href(lang, 'recipes'), label: t.footer.recipes },
      { href: href(lang, 'pantry'), label: t.footer.pantry },
      { href: href(lang, 'calabria'), label: t.footer.calabria },
      { href: href(lang, 'project'), label: t.footer.project },
      { href: href(lang, 'newsletter'), label: t.footer.newsletter }
    ], vetrina ? [] : [
      { href: href(lang, 'shop'), label: t.footer.shop, note: `(${t.footer.soon})` },
      { href: href(lang, 'packs'), label: t.footer.packs },
      { href: href(lang, 'pickup'), label: t.nav.pickup },
      { href: href(lang, 'how'), label: t.footer.shipping },
      { href: href(lang, 'terms'), label: t.footer.terms }
    ], [
      { href: href(lang, 'privacy'), label: t.footer.privacy },
      { href: href(lang, 'credits'), label: t.footer.credits }
    ]];
  },
  cookieScript: '/upk-avviso-v3.js'
});
