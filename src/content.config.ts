import { defineCollection, z } from 'astro:content';
import { glob } from 'astro/loaders';

const blog = defineCollection({
  loader: glob({ pattern: '**/*.md', base: './src/content/blog' }),
  schema: z.object({
    title: z.string().max(70),
    description: z.string().max(160),
    published: z.coerce.date(),
    updated: z.coerce.date().optional(),
    author: z.string().default('Redazione UPAKK'),
    draft: z.boolean().default(true),
    // Testo breve pensato per la condivisione sui social (modulo social, fase successiva).
    social: z.string().max(280).optional()
  })
});

export const collections = { blog };
