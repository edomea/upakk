// TPS Content Editor — editor visivo dei blocchi e degli script. Senza JavaScript resta il campo JSON, che funziona lo stesso.
(() => {
  'use strict';
  const el = (tag, attrs = {}, ...kids) => {
    const n = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) { if (k === 'text') n.textContent = v; else if (v !== undefined && v !== null && v !== false) n.setAttribute(k, v === true ? '' : v); }
    for (const c of kids) if (c) n.append(c);
    return n;
  };
  const BLOCKS = {
    text: { label: 'Testo', fields: [['md', 'Testo (Markdown)', 'area', true]] },
    photo: { label: 'Foto', fields: [['photo', 'Id della foto', 'photo', true], ['caption', 'Didascalia', 'text'], ['wide', 'A tutta larghezza', 'bool']] },
    gallery: { label: 'Galleria', fields: [['photos', 'Id delle foto (uno per riga, da 2 a 24)', 'lines', true], ['caption', 'Didascalia', 'text']] },
    youtube: { label: 'YouTube', fields: [['id', 'Indirizzo o codice del video YouTube', 'yt', true], ['title', 'Titolo del video', 'text', true], ['caption', 'Didascalia', 'text'], ['start', 'Inizia dal secondo', 'int']] },
    vimeo: { label: 'Vimeo', fields: [['id', 'Indirizzo o numero del video Vimeo', 'vimeo', true], ['title', 'Titolo del video', 'text', true], ['caption', 'Didascalia', 'text']] },
    video: { label: 'Video caricato', fields: [['src', 'File video (/media/... dalla sezione Media, o https://...mp4)', 'video', true], ['title', 'Titolo del video', 'text', true], ['caption', 'Didascalia', 'text'], ['poster', 'Foto di anteprima (id)', 'photo']] }
  };
  const SCRIPTS = {
    src: { label: 'Script esterno', fields: [['src', 'Indirizzo https dello script', 'text', true], ['placement', 'Posizione', 'place'], ['async', 'async', 'bool'], ['defer', 'defer', 'bool'], ['module', 'Modulo (type="module")', 'bool']] },
    inline: { label: 'Codice', fields: [['code', 'Codice JavaScript (senza <script>)', 'area', true], ['placement', 'Posizione', 'place'], ['module', 'Modulo (type="module")', 'bool']] }
  };
  const ytId = (v) => (v.match(/(?:youtu\.be\/|v=|embed\/|shorts\/)([A-Za-z0-9_-]{11})/) || [])[1] || v.trim();
  const vimeoId = (v) => (v.match(/vimeo\.com\/(?:video\/)?(\d{6,12})/) || [])[1] || v.trim();

  function editor(ta) {
    const isBlocks = ta.dataset.ceJson === 'blocks';
    const DEF = isBlocks ? BLOCKS : SCRIPTS;
    const key = isBlocks ? 'type' : 'kind';
    let items;
    try { items = JSON.parse(ta.value || '[]'); if (!Array.isArray(items)) throw 0; } catch { return; }
    const box = el('div', { class: 'ce-blocks' });
    const sync = () => { ta.value = JSON.stringify(items, null, 2); };
    const render = () => {
      box.replaceChildren();
      items.forEach((it, i) => {
        const d = DEF[it[key]];
        if (!d) { box.append(el('p', { text: `Elemento ${i + 1}: tipo sconosciuto (modificalo nel JSON).` })); return; }
        const up = el('button', { type: 'button', title: 'Su', text: '↑' }); up.onclick = () => { if (i) { [items[i - 1], items[i]] = [items[i], items[i - 1]]; sync(); render(); } };
        const dn = el('button', { type: 'button', title: 'Giù', text: '↓' }); dn.onclick = () => { if (i < items.length - 1) { [items[i + 1], items[i]] = [items[i], items[i + 1]]; sync(); render(); } };
        const rm = el('button', { type: 'button', title: 'Elimina', text: '✕' }); rm.onclick = () => { if (confirm('Eliminare questo elemento?')) { items.splice(i, 1); sync(); render(); } };
        const card = el('div', { class: 'ce-block' }, el('div', { class: 'ce-block-head' }, el('strong', { text: `${i + 1}. ${d.label}` }), el('span', {}, up, dn, rm)));
        for (const [f, label, kind, req] of d.fields) {
          let input;
          const v = it[f];
          if (kind === 'area') input = el('textarea', { required: req }, ), input.value = v ?? '';
          else if (kind === 'bool') input = el('input', { type: 'checkbox' }), input.checked = !!v;
          else if (kind === 'lines') input = el('textarea', { rows: 4, required: req }), input.value = (v || []).join('\n');
          else if (kind === 'place') { input = el('select', {}, el('option', { value: 'body', text: 'in fondo alla pagina' }), el('option', { value: 'head', text: 'nel <head>' })); input.value = v || 'body'; }
          else input = el('input', { type: kind === 'int' ? 'number' : 'text', min: kind === 'int' ? 0 : undefined, required: req, list: kind === 'photo' ? 'ce-photos' : kind === 'video' ? 'ce-videos' : undefined }), input.value = v ?? '';
          const set = () => {
            let val = kind === 'bool' ? input.checked : input.value;
            if (kind === 'lines') val = input.value.split('\n').map((s) => s.trim()).filter(Boolean);
            if (kind === 'int') val = input.value === '' ? undefined : parseInt(input.value, 10);
            if (kind === 'yt') val = ytId(input.value);
            if (kind === 'vimeo') val = vimeoId(input.value);
            if (val === '' || val === false || val === undefined || (Array.isArray(val) && !val.length && !req)) delete it[f]; else it[f] = val;
            sync();
          };
          input.addEventListener(kind === 'bool' || kind === 'place' ? 'change' : 'input', set);
          if (kind === 'yt' || kind === 'vimeo') input.addEventListener('change', () => { input.value = it[f] || ''; });
          card.append(kind === 'bool' ? el('label', { class: 'staff-check' }, input, ' ' + label) : el('label', {}, label + (req ? ' *' : ''), input));
        }
        box.append(card);
      });
    };
    const add = el('div', { class: 'ce-add' });
    for (const [t, d] of Object.entries(DEF)) {
      const b = el('button', { type: 'button', text: '+ ' + d.label });
      b.onclick = () => { items.push(isBlocks ? { [key]: t } : { [key]: t, placement: 'body' }); sync(); render(); box.lastElementChild?.querySelector('input,textarea')?.focus(); };
      add.append(b);
    }
    const raw = el('button', { type: 'button', class: 'ce-raw-toggle', text: 'Mostra il JSON' });
    raw.onclick = () => { ta.hidden = !ta.hidden; raw.textContent = ta.hidden ? 'Mostra il JSON' : 'Nascondi il JSON'; if (ta.hidden) { try { items = JSON.parse(ta.value || '[]'); render(); } catch { alert('JSON non valido: correggilo prima di nasconderlo.'); ta.hidden = false; } } };
    ta.hidden = true;
    ta.after(box, add, raw);
    sync(); render();
  }
  document.querySelectorAll('textarea[data-ce-json]').forEach(editor);

  // Slug dal titolo (solo per i contenuti nuovi, finché non lo si scrive a mano).
  const slug = document.querySelector('[data-ce-slug]');
  const title = document.querySelector('input[name="f[title]"], input[name="f[nome]"]');
  if (slug && title) {
    let manual = false;
    slug.addEventListener('input', () => { manual = true; });
    title.addEventListener('input', () => {
      if (manual) return;
      slug.value = title.value.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 80);
    });
  }
  // Contatore dei caratteri per titoli e descrizioni.
  document.querySelectorAll('input[data-ce-count][maxlength], textarea[maxlength]').forEach((i) => {
    const c = el('span', { class: 'ce-count' });
    const upd = () => { c.textContent = `${i.value.length}/${i.maxLength}`; c.classList.toggle('over', i.value.length > i.maxLength); };
    i.after(c); i.addEventListener('input', upd); upd();
  });
})();
