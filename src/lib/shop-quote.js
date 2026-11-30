// Stima nel browser del preventivo del pacco uPakk su misura. Specchio di backend/commerce/shop-core.php (shopQuote):
// il backend resta l'autorità e ricalcola tutto prima del pagamento. Parità verificata da tests/fixtures/shop-quotes.json.

export const BOX_ORDER = ['regular', 'medium', 'XL'];

export function boxInner(c, box, cc) {
  const b = c.capacity.boxes.find((x) => x.id === box);
  const outer = c.capacity.country_overrides?.[cc]?.[box]?.outer_mm ?? b.outer_mm;
  const w = 2 * c.capacity.wall_mm;
  const inner = outer.map((v) => Math.max(0, v - w)).sort((a, z) => z - a);
  const mm3 = inner[0] * inner[1] * inner[2];
  return { dims: inner, usable_ml: Math.floor((mm3 * (100 - c.capacity.reserve_pct)) / 100000), max_g: b.max_g, packaging_g: b.packaging_g };
}

export function itemMl(p, c) {
  const [a, b, h] = p.size_mm;
  const f = p.fragile ? Math.round(c.capacity.fragile_factor * 1000) : 1000;
  return Math.floor((a * b * h * f + 999999) / 1000000);
}

const fitsDims = (size, inner) => {
  const s = [...size].sort((a, z) => z - a);
  return s[0] <= inner[0] && s[1] <= inner[1] && s[2] <= inner[2];
};

/** @param {object} c shop.json @param {{type:'recipe'|'product', id:string, qty:number}[]} lines @param {Record<string,number>|null} stock pezzi vendibili per SKU */
export function quote(c, lines, cc, env = 'staging', stock = null) {
  const products = Object.fromEntries(c.products.map((p) => [p.id, p]));
  const recipes = Object.fromEntries(c.recipes.map((r) => [r.id, r]));
  const reasons = []; const outLines = []; const skus = new Map(); let subtotal = 0; let confirmed = true;
  for (const l of lines) {
    const item = l.type === 'recipe' ? recipes[l.id] : products[l.id];
    if (!item || !item.purchasable) { reasons.push({ code: 'unavailable', type: l.type, id: l.id }); continue; }
    if (env === 'production' && !item.price_confirmed) { reasons.push({ code: 'unconfirmed', type: l.type, id: l.id }); continue; }
    confirmed = confirmed && item.price_confirmed;
    subtotal += item.price_cents * l.qty;
    outLines.push({ type: l.type, id: l.id, qty: l.qty, unit_cents: item.price_cents, total_cents: item.price_cents * l.qty, ...(l.type === 'recipe' ? { bom_version: item.bom_version } : {}) });
    const bom = l.type === 'recipe' ? item.bom : [{ sku: item.id, qty: 1 }];
    for (const b of bom) {
      if (!skus.has(b.sku)) skus.set(b.sku, { sku: b.sku, qty: 0, from: [] });
      const s = skus.get(b.sku);
      s.qty += b.qty * l.qty;
      s.from.push({ type: l.type, id: l.id, qty: b.qty * l.qty });
    }
  }
  if (stock) for (const s of skus.values()) {
    if ((products[s.sku].stock_mode ?? 'free') !== 'lots') continue;
    const have = stock[s.sku] ?? 0;
    if (s.qty > have) reasons.push({ code: 'stock', id: s.sku, available: have });
  }
  let volume = 0; let weight = 0;
  for (const s of skus.values()) { volume += itemMl(products[s.sku], c) * s.qty; weight += products[s.sku].gross_g * s.qty; }
  const largest = BOX_ORDER[BOX_ORDER.length - 1];
  let box = null;
  for (const id of BOX_ORDER) {
    const inn = boxInner(c, id, cc);
    if (volume > inn.usable_ml || weight + inn.packaging_g > inn.max_g) continue;
    if ([...skus.values()].some((s) => !fitsDims(products[s.sku].size_mm, inn.dims))) continue;
    box = id; break;
  }
  const big = boxInner(c, largest, cc);
  if (!skus.size && !reasons.length) reasons.push({ code: 'empty' });
  if (skus.size && box === null) {
    if (volume > big.usable_ml) reasons.push({ code: 'volume', over_ml: volume - big.usable_ml });
    if (weight + big.packaging_g > big.max_g) reasons.push({ code: 'weight', over_g: weight + big.packaging_g - big.max_g });
    for (const s of skus.values()) if (!fitsDims(products[s.sku].size_mm, big.dims)) reasons.push({ code: 'dimension', id: s.sku });
  }
  const shipBox = box ?? largest;
  const shipping = c.shipping.cents?.[cc]?.[shipBox] ?? null;
  if (shipping === null) reasons.push({ code: 'country', cc });
  confirmed = confirmed && !!c.shipping.confirmed && !!c.capacity.confirmed;
  if (env === 'production' && !confirmed && skus.size) reasons.push({ code: 'unconfirmed_rules' });
  return {
    ok: !reasons.length && box !== null,
    country: cc,
    lines: outLines,
    skus: [...skus.values()],
    volume_ml: volume,
    usable_ml: big.usable_ml,
    residual_ml: big.usable_ml - volume,
    fill_pct: big.usable_ml > 0 ? Math.round((volume * 100) / big.usable_ml) : 0,
    gross_g: weight,
    box,
    shops_only: [...skus.values()].some((s) => !!products[s.sku].heat_sensitive),
    subtotal_cents: subtotal,
    shipping_cents: shipping ?? 0,
    total_cents: subtotal + (shipping ?? 0),
    confirmed,
    reasons
  };
}
