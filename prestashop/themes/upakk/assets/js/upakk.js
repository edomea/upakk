/*
 * uPakk — comportamenti del configuratore nel tema PrestaShop.
 * Nessuna capacità, prezzo o tariffa è scritta qui: il modulo configuratore (backend) calcola
 * percentuale di riempimento e numero di colli e li passa nei data-attribute o con upakk.meter.update().
 *
 * <div class="up-meter" data-up-meter data-fill="62" data-packs="1"> … </div>
 * Stati: fino all'80% "ok" (Olive) · oltre 80% fino a 100% "warn" (Ambra) · oltre 100% "over" (Errore, divisione in più pacchi).
 */
(function (global) {
  'use strict';

  function meterState(fill) {
    var f = Number(fill);
    if (!isFinite(f) || f < 0) f = 0;
    if (f > 100) return 'over';
    if (f > 80) return 'warn';
    return 'ok';
  }

  // Messaggi nelle lingue del negozio (lingua dall'attributo lang della pagina, impostato da PrestaShop).
  var MESSAGES = {
    it: { over: 'Oltre l\'XL: l\'ordine si divide in {n} pacchi. Puoi continuare ad aggiungere.', warn: 'Quasi pieno: resta poco spazio in questo pacco.', ok: 'C\'è ancora spazio: aggiungi pure.', value: '{f}% dello spazio' },
    en: { over: 'Beyond XL: your order will be split into {n} boxes. You can keep adding.', warn: 'Almost full: little room left in this box.', ok: 'There\'s still room: keep adding.', value: '{f}% of the space' },
    es: { over: 'Más allá del XL: el pedido se divide en {n} paquetes. Puedes seguir añadiendo.', warn: 'Casi lleno: queda poco espacio en este paquete.', ok: 'Todavía hay sitio: sigue añadiendo.', value: '{f} % del espacio' },
    fr: { over: 'Au-delà du XL : la commande est répartie en {n} colis. Tu peux continuer à ajouter.', warn: 'Presque plein : il reste peu de place dans ce colis.', ok: 'Il reste de la place : continue d\'ajouter.', value: '{f} % de l\'espace' },
    pl: { over: 'Powyżej XL: zamówienie zostanie podzielone na {n} paczki. Możesz dalej dodawać.', warn: 'Prawie pełna: w tej paczce zostało mało miejsca.', ok: 'Jest jeszcze miejsce: dodawaj dalej.', value: '{f}% miejsca' }
  };
  function lang() {
    var l = (typeof document !== 'undefined' && document.documentElement.lang || 'it').slice(0, 2).toLowerCase();
    return MESSAGES[l] ? l : 'it';
  }

  function meterMessage(state, packs, l) {
    var n = Math.max(2, Math.floor(Number(packs) || 2));
    var m = MESSAGES[l && MESSAGES[l] ? l : lang()];
    var text = state === 'over' ? m.over : state === 'warn' ? m.warn : m.ok;
    if (state === 'over' && (l || lang()) === 'pl' && n >= 5) text = text.replace('{n} paczki', '{n} paczek');
    return text.replace('{n}', String(n));
  }

  function update(el, fill, packs) {
    if (!el) return;
    var f = Math.max(0, Math.round(Number(fill) || 0));
    var state = meterState(f);
    el.dataset.fill = String(f);
    el.dataset.state = state;
    var bar = el.querySelector('.up-meter-fill');
    var val = el.querySelector('[data-up-meter-value]');
    var msg = el.querySelector('.up-meter-msg');
    var track = el.querySelector('.up-meter-track');
    if (bar) bar.style.width = Math.min(f, 100) + '%';
    if (val) val.textContent = f + '%';
    if (track) {
      track.setAttribute('role', 'meter');
      track.setAttribute('aria-valuemin', '0');
      track.setAttribute('aria-valuemax', '100');
      track.setAttribute('aria-valuenow', String(Math.min(f, 100)));
      track.setAttribute('aria-valuetext', MESSAGES[lang()].value.replace('{f}', String(f)));
    }
    if (msg) {
      msg.setAttribute('aria-live', 'polite');
      msg.textContent = meterMessage(state, packs || el.dataset.packs);
    }
  }

  // SizeSelector: radiogroup con frecce, Home/End, Spazio/Invio
  function initSizes(group) {
    var radios = Array.prototype.slice.call(group.querySelectorAll('[role="radio"]'));
    function select(r, focus) {
      radios.forEach(function (x) {
        var on = x === r;
        x.setAttribute('aria-checked', String(on));
        x.tabIndex = on ? 0 : -1;
      });
      if (focus) r.focus();
      group.dispatchEvent(new CustomEvent('upakk:size', { bubbles: true, detail: { size: r.dataset.size } }));
    }
    radios.forEach(function (r, i) {
      r.tabIndex = r.getAttribute('aria-checked') === 'true' ? 0 : -1;
      r.addEventListener('click', function () { select(r, false); });
      r.addEventListener('keydown', function (e) {
        var k = e.key, n = null;
        if (k === 'ArrowRight' || k === 'ArrowDown') n = radios[(i + 1) % radios.length];
        else if (k === 'ArrowLeft' || k === 'ArrowUp') n = radios[(i - 1 + radios.length) % radios.length];
        else if (k === 'Home') n = radios[0];
        else if (k === 'End') n = radios[radios.length - 1];
        else if (k === ' ' || k === 'Enter') { e.preventDefault(); select(r, false); return; }
        if (n) { e.preventDefault(); select(n, true); }
      });
    });
  }

  var api = { meterState: meterState, meterMessage: meterMessage, messages: MESSAGES, meter: { update: update } };
  if (typeof module !== 'undefined' && module.exports) { module.exports = api; return; }
  global.upakk = api;

  function init() {
    Array.prototype.forEach.call(document.querySelectorAll('[data-up-meter]'), function (el) { update(el, el.dataset.fill, el.dataset.packs); });
    Array.prototype.forEach.call(document.querySelectorAll('.up-sizes[role="radiogroup"]'), initSizes);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})(typeof window !== 'undefined' ? window : globalThis);
