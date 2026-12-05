import { defineCollection, z } from 'astro:content';
import { glob } from 'astro/loaders';
import { tpsSource } from '@edomea/tps-theme/lib/content-source';
import { blogSchema, pageSchema, translationSchema, translatedExtras, extras, tpsType } from '@edomea/tps-theme/contract';
import rules from '../tps/plugins/tps-newsletter-social/channels.json';
import catalog from '../backend/commerce/catalog.json';

const blog = defineCollection({
  loader: tpsSource('blog'),
  // Tipo comune del contratto TPS; per uPakk l'autore predefinito è la redazione.
  schema: blogSchema.extend({ author: z.string().default('Redazione uPakk') })
});

const ch = rules.channels;
const packIds = catalog.packs.map((p) => p.id) as [string, ...string[]];
const hashtag = z.string().regex(/^#?[\p{L}\p{N}_]{1,100}$/u, 'Hashtag senza spazi né punteggiatura');

/**
 * Campagne del Social Studio: una landing sul sito + varianti per canale.
 * Flusso: bozza → in_revisione → approvata → pubblicata (→ ritirata). Solo l'amministratore approva e pubblica.
 */
const campagne = defineCollection({
  loader: glob({ pattern: '**/*.md', base: './src/content/campagne' }),
  schema: z.object({
    title: z.string().min(4).max(70),
    summary: z.string().min(20).max(160),
    payoff: z.string().max(60).optional(),
    status: z.enum(['bozza', 'in_revisione', 'approvata', 'pubblicata', 'ritirata']).default('bozza'),
    example: z.boolean().default(false),
    published: z.coerce.date().optional(),
    author: z.string().default('Redazione uPakk'),
    cover: z.string().regex(/^\/[a-z0-9/_.-]+\.(svg|png|jpe?g|webp)$/i).optional(),
    cover_alt: z.string().max(160).default(''),
    packs: z.array(z.enum(packIds)).max(4).default([]),
    utm_campaign: z.string().regex(/^[a-z0-9-]{3,40}$/),
    channels: z.object({
      instagram: z.object({
        caption: z.string().max(ch.instagram.hard_max),
        hashtags: z.array(hashtag).max(ch.instagram.hashtags_max).default([]),
        format: z.enum(['feed', 'carousel', 'reel', 'story']).default('feed'),
        media: z.array(z.string()).default([])
      }).optional(),
      facebook: z.object({ text: z.string().max(ch.facebook.hard_max) }).optional(),
      tiktok: z.object({
        caption: z.string().max(ch.tiktok.hard_max),
        format: z.enum(['video', 'photo']).default('video'),
        media: z.array(z.string()).default([])
      }).optional(),
      whatsapp: z.object({ text: z.string().max(ch.whatsapp.hard_max) }).optional()
    }).default({})
  }).refine((d) => !d.cover || d.cover_alt.length > 0, { message: 'Immagine di copertina senza testo alternativo', path: ['cover_alt'] })
});

/**
 * Traduzioni dei contenuti (blog, campagne). Percorso: translations/<kind>/<lang>/<id-sorgente>.md
 * source_hash = sha256 del file italiano tradotto: se cambia, la traduzione è "da aggiornare".
 * machine = traduzione automatica; reviewed = rivista da una persona.
 */
const translations = defineCollection({
  // Le traduzioni delle campagne restano Markdown anche quando la sorgente è il TPS Content Editor.
  loader: tpsSource('translations', { keepMarkdown: 'campagne/**/*.md' }),
  schema: translationSchema(['blog', 'campagne', 'ricette', 'dispensa', 'calabria', 'pages'], ['en', 'es', 'fr', 'pl'], {
    // Pagine e articoli con blocchi (contratto 1.1): titolo in pagina e blocchi tradotti.
    ...translatedExtras,
    summary: z.string().max(200).optional(),
    payoff: z.string().max(80).optional(),
    cover_alt: z.string().max(200).optional(),
    social: z.string().max(300).optional(),
    // Indirizzo nella lingua (articoli Calabria, dispensa): se manca vale lo slug italiano. Il cambio crea un 301 (build).
    slug: z.string().regex(/^[a-z0-9]+(?:-[a-z0-9]+)*$/).max(80).optional(),
    // Ricette e dispensa: campi testuali tradotti (quantità comprese); numeri, foto e collegamenti restano quelli italiani.
    nome: z.string().optional(),
    zona: z.string().optional(),
    stagione: z.string().optional(),
    conservazione: z.string().optional(),
    ingredienti: z.array(z.object({ nome: z.string(), qta: z.string() })).optional(),
    da_casa: z.array(z.string()).optional(),
    passi: z.array(z.string()).optional()
  })
});

/**
 * Ricette della cucina calabrese (divulgazione). Solo ingredienti a lunga conservazione: il lettore aggiunge
 * a casa al massimo quanto elencato in "da_casa". Il corpo markdown racconta storia, consigli e varianti.
 */
const ricette = defineCollection({
  loader: tpsSource('ricette'),
  schema: tpsType('ricette', z.object({
    title: z.string().max(70),
    description: z.string().max(160),
    published: z.coerce.date(),
    draft: z.boolean().default(false),
    foto: z.string().optional(),
    tipo: z.enum(['primo', 'zuppa', 'piatto unico', 'senza cottura', 'pane e forno', 'dolce']),
    zona: z.string(),
    stagione: z.string(),
    persone: z.number().int().min(1).max(12),
    difficolta: z.enum(['facile', 'media', 'impegnativa']),
    ammollo_ore: z.number().min(0).default(0),
    preparazione_min: z.number().int().min(0),
    cottura_min: z.number().int().min(0),
    ingredienti: z.array(z.object({ nome: z.string(), qta: z.string(), dispensa: z.string().optional() })).min(2),
    da_casa: z.array(z.string()).default([]),
    passi: z.array(z.string()).min(2),
    correlate: z.array(z.string()).default([]),
    // Sarà la ricetta di uno chef: nome e città, dopo l'accordo scritto.
    chef: z.string().optional()
  }), { label: 'Ricetta', titleField: 'title', translatable: ['title', 'description', 'zona', 'stagione', 'ingredienti', 'da_casa', 'passi'] })
});

/** La dispensa: schede dei prodotti a lunga conservazione che entrano nelle ricette. */
const dispensa = defineCollection({
  loader: tpsSource('dispensa'),
  schema: tpsType('dispensa', z.object({
    title: z.string().max(70),
    nome: z.string(),
    description: z.string().max(160),
    categoria: z.enum(['Legumi secchi', 'Spezie ed erbe', 'Forno e pasta secca', 'Conserve', 'Frutta secca e dolci']),
    foto: z.string().optional(),
    zona: z.string(),
    conservazione: z.string(),
    ordine: z.number().default(50)
  }), { label: 'Ingrediente della dispensa', titleField: 'nome', translatable: ['title', 'nome', 'description', 'zona', 'conservazione'] })
});

/**
 * Il portale sulla Calabria: tradizioni, luoghi da visitare, storia, calabresi nel mondo, vivere in Calabria.
 * Fatti verificabili; per norme e procedure (fisco, cittadinanza) solo il quadro generale con rimando alle fonti ufficiali.
 */
const calabria = defineCollection({
  loader: tpsSource('calabria'),
  schema: tpsType('calabria', z.object({
    title: z.string().max(80),
    description: z.string().max(160),
    sezione: z.enum(['tradizioni', 'luoghi', 'percorsi', 'storia', 'nel-mondo', 'vivere']),
    published: z.coerce.date(),
    updated: z.coerce.date().optional(),
    foto: z.string().optional(),
    draft: z.boolean().default(false),
    // Articoli con informazioni che cambiano nel tempo (norme, procedure): data di verifica mostrata in pagina.
    verificato: z.coerce.date().optional(),
    correlate: z.array(z.string()).default([]),
    // Foto, gallerie, video e script aggiuntivi inseriti dal TPS Content Editor (contratto 1.1).
    ...extras
  }), { label: 'Articolo Calabria', titleField: 'title', translatable: ['title', 'description', 'blocks'] })
});

/** Pagine libere multilingua create nel TPS Content Editor (indirizzo /<slug>/ in ogni lingua). */
const pages = defineCollection({
  loader: tpsSource('pages'),
  schema: tpsType('pages', pageSchema, { label: 'Pagina', titleField: 'title', translatable: ['title', 'description', 'h1', 'blocks'] })
});

export const collections = { blog, campagne, translations, ricette, dispensa, calabria, pages };
