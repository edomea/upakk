// Collezioni del progetto: il contratto dei contenuti TPS (blog + traduzioni) garantisce la compatibilità con TPS Content Editor.
import { defineCollection } from 'astro:content';
import { glob } from 'astro/loaders';
import { blogSchema, translationSchema } from '@edomea/tps-theme/contract';

const blog = defineCollection({ loader: glob({ pattern: '**/*.md', base: './src/content/blog' }), schema: blogSchema });
const translations = defineCollection({
  loader: glob({ pattern: '**/*.md', base: './src/content/translations' }),
  schema: translationSchema(['blog'], ['en'], {})
});

export const collections = { blog, translations };
