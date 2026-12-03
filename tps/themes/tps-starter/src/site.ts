// Dati del titolare del sito: i soli da cambiare per un nuovo progetto (insieme a src/tps.config.ts).
export const env: 'production' | 'staging' = import.meta.env.PUBLIC_DEPLOY_ENV === 'production' ? 'production' : 'staging';
export const site = {
  name: 'Progetto TPS',
  owner: 'Nome Azienda S.r.l.',
  ownerAddress: 'Via Esempio 1, 00100 Città (XX), Italia',
  vat: '',
  developer: { name: 'Trasys S.r.l.', url: 'https://trasys.it' },
  origin: 'Città',
  email: 'info@example.com',
  social: { instagram: '', facebook: '', tiktok: '' }
};
