// FillMeter del configuratore uPakk (e-commerce proprietario Astro + backend Core).
// Nessuna capacità, prezzo o tariffa qui: il backend calcola percentuale di riempimento e numero di colli.
// Soglie (handover §6): fino all'80% "ok" (Olive) · oltre 80% fino a 100% "warn" (Ambra) · oltre 100% "over" (Errore, divisione in più pacchi).

/** @param {unknown} fill @returns {'ok'|'warn'|'over'} */
export function meterState(fill) {
  let f = Number(fill);
  if (!Number.isFinite(f) || f < 0) f = 0;
  if (f > 100) return 'over';
  if (f > 80) return 'warn';
  return 'ok';
}

/**
 * @param {'ok'|'warn'|'over'} state
 * @param {unknown} packs numero di colli calcolato dal backend (minimo 2 quando "over")
 * @param {{ ok: string, warn: string, over: string }} msgs testi localizzati, {n} = numero di colli
 */
export function meterMessage(state, packs, msgs) {
  const n = Math.max(2, Math.floor(Number(packs) || 2));
  return (state === 'over' ? msgs.over : state === 'warn' ? msgs.warn : msgs.ok).replace('{n}', String(n));
}

/** Aggiorna un elemento [data-up-meter] già renderizzato da FillMeter.astro. */
export function updateMeter(el, fill, packs) {
  if (!el) return;
  const f = Math.max(0, Math.round(Number(fill) || 0));
  const state = meterState(f);
  el.dataset.fill = String(f);
  el.dataset.state = state;
  const bar = el.querySelector('.up-meter-fill');
  const val = el.querySelector('[data-up-meter-value]');
  const msg = el.querySelector('.up-meter-msg');
  const track = el.querySelector('.up-meter-track');
  if (bar) bar.style.width = `${Math.min(f, 100)}%`;
  if (val) val.textContent = `${f}%`;
  if (track) {
    track.setAttribute('aria-valuenow', String(Math.min(f, 100)));
    track.setAttribute('aria-valuetext', (el.dataset.msgValue || '{f}%').replace('{f}', String(f)));
  }
  if (msg) msg.textContent = meterMessage(state, packs ?? el.dataset.packs, { ok: el.dataset.msgOk || '', warn: el.dataset.msgWarn || '', over: el.dataset.msgOver || '' });
}

/** SizeSelector: radiogroup con frecce, Home/End, Spazio/Invio; emette l'evento "upakk:size". */
export function initSizes(group) {
  const radios = [...group.querySelectorAll('[role="radio"]')];
  if (group.getAttribute('aria-disabled') === 'true') return;
  const select = (r, focus) => {
    radios.forEach((x) => { const on = x === r; x.setAttribute('aria-checked', String(on)); x.tabIndex = on ? 0 : -1; });
    if (focus) r.focus();
    group.dispatchEvent(new CustomEvent('upakk:size', { bubbles: true, detail: { size: r.dataset.size } }));
  };
  radios.forEach((r, i) => {
    r.tabIndex = r.getAttribute('aria-checked') === 'true' ? 0 : -1;
    r.addEventListener('click', () => select(r, false));
    r.addEventListener('keydown', (e) => {
      const k = e.key;
      let n = null;
      if (k === 'ArrowRight' || k === 'ArrowDown') n = radios[(i + 1) % radios.length];
      else if (k === 'ArrowLeft' || k === 'ArrowUp') n = radios[(i - 1 + radios.length) % radios.length];
      else if (k === 'Home') n = radios[0];
      else if (k === 'End') n = radios[radios.length - 1];
      else if (k === ' ' || k === 'Enter') { e.preventDefault(); select(r, false); return; }
      if (n) { e.preventDefault(); select(n, true); }
    });
  });
}
