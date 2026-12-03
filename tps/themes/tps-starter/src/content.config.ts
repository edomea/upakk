// Collezioni del progetto: il contratto dei contenuti TPS garantisce la compatibilità con TPS Content Editor.
// tpsSource(): Markdown in src/content/<tipo>/ oppure, con TPS_CONTENT_SOURCE=export, l'export del Content Editor.
import { defineCollection } from 'astro:content';
import { tpsSource } from '@edomea/tps-theme/lib/content-source';
import { blogSchema, pageSchema, translationSchema, translatedExtras, tpsType } from '@edomea/tps-theme/contract';

const blog = defineCollection({ loader: tpsSource('blog'), schema: tpsType('blog', blogSchema, { label: 'Racconti', titleField: 'title', translatable: ['title', 'description', 'social', 'blocks'] }) });
const pages = defineCollection({ loader: tpsSource('pages'), schema: tpsType('pages', pageSchema, { label: 'Pagine', titleField: 'title', translatable: ['title', 'description', 'h1', 'blocks'] }) });
const translations = defineCollection({
  loader: tpsSource('translations'),
  schema: translationSchema(['blog', 'pages'], ['en'], { social: blogSchema.shape.social, ...translatedExtras })
});

export const collections = { blog, pages, translations };
