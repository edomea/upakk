/*
 * TPS Core — editor dei contenuti con Decap CMS (MIT). Nessun GitHub: un backend "tps" che parla con il Core
 * (./?editor_api=1, sessione del pannello operativo, token CSRF in header). Vedi backend/content/content-editor.php.
 *
 * - Contenuti: un file JSON per contenuto con tutte le lingue (i18n single_file). Eliminazione solo per gli amministratori
 *   (decisione del titolare del 04/12/2026); per cambiare indirizzo c'è il campo "Indirizzo" (redirect 301).
 * - Pulsanti: "Salva" e "Salva e crea nuovo"; "Duplica" e "Salva e duplica" sono tolti.
 * - Anteprima: la pagina vera del sito con i dati del modulo (backend/content/content-preview.php), in ogni lingua.
 * - Revisione: il Core rifiuta un salvataggio fatto su una versione vecchia; qui si tiene la revisione di ogni contenuto.
 * - Foto: widget "tps-photo" (foto del sito + foto caricate, con anteprima e caricamento con testo alternativo).
 */
(function () {
  'use strict';
  var me = document.currentScript;
  var API = me.getAttribute('data-api');
  var CSRF = me.getAttribute('data-csrf');
  var START = me.getAttribute('data-start') || '#/';
  var revs = {};

  function fail(res, body) {
    var msg = (body && body.error) || ('errore ' + res.status);
    if (res.status === 401 || res.status === 403 && /sessione/.test(msg)) msg += ' — apri di nuovo il pannello in un\'altra scheda e accedi: le modifiche restano nel backup locale dell\'editor.';
    var e = new Error(msg);
    e.status = res.status;
    e.errors = body && body.errors;
    throw e;
  }
  function api(op, payload) {
    var body = JSON.stringify(Object.assign({ op: op }, payload || {}));
    return fetch(API, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-TPS-CSRF': CSRF }, body: body })
      .then(function (res) {
        return res.text().then(function (t) {
          var j = null;
          try { j = JSON.parse(t); } catch (e) { j = { error: res.ok ? 'risposta non valida' : 'sessione scaduta: accedi di nuovo al pannello' }; }
          if (!res.ok || !j || j.error) return fail(res.ok ? { status: 401 } : res, j);
          return j;
        });
      });
  }
  function upload(file, meta) {
    var fd = new FormData();
    fd.append('file', file);
    Object.keys(meta).forEach(function (k) { fd.append(k, meta[k]); });
    return fetch(API, { method: 'POST', credentials: 'same-origin', headers: { 'X-TPS-CSRF': CSRF }, body: fd })
      .then(function (res) { return res.json().catch(function () { return { error: 'sessione scaduta: accedi di nuovo al pannello' }; }).then(function (j) { if (!res.ok || j.error) fail(res, j); return j.media; }); });
  }
  function remember(path, raw) {
    try { var d = JSON.parse(raw); var src = Object.keys(d)[0]; for (var k in d) if (d[k] && d[k]._rev !== undefined) src = k; revs[path] = d[src]._rev; } catch (e) { /* niente */ }
    return raw;
  }
  var defaultLocale = 'it';
  function withRev(path, raw) {
    if (revs[path] === undefined) return raw;
    var d = JSON.parse(raw);
    // Anche per un contenuto appena creato (Decap non ha ancora il campo nascosto): la revisione la tiene il backend.
    d[defaultLocale] = d[defaultLocale] || {};
    d[defaultLocale]._rev = revs[path];
    return JSON.stringify(d);
  }
  function asMedia(m) { return { id: m.path, name: m.name, size: m.size, path: m.path, url: m.url, displayURL: m.url }; }

  function askMeta(file) {
    var image = /^image\//.test(file.type);
    var alt = image ? window.prompt('Descrivi la foto in poche parole (testo alternativo, da 3 a 200 caratteri):', '') : '';
    if (image && (alt === null || alt.trim().length < 3)) return null;
    if (!window.confirm('Confermi di avere i diritti per pubblicare questo file (foto tua o con licenza che lo permette)?')) return null;
    return { alt: (alt || '').trim(), rights: '1' };
  }

  function TpsBackend(config) { this.config = config; }
  TpsBackend.prototype = {
    isGitBackend: function () { return false; },
    status: function () { return Promise.resolve({ auth: { status: true }, api: { status: true, statusPage: '' } }); },
    authComponent: function () {
      return window.createClass({
        componentDidMount: function () { this.props.onLogin({}); },
        render: function () { return window.h('p', { className: 'tps-editor-wait' }, 'Accesso in corso…'); },
      });
    },
    restoreUser: function () { return this.authenticate(); },
    authenticate: function () { return api('me').then(function (u) { return { name: u.name, login: u.login, avatar_url: '' }; }); },
    logout: function () { window.location.href = './?section=home'; return null; },
    getToken: function () { return Promise.resolve(''); },
    entriesByFolder: function (folder) {
      return api('entries', { type: folder }).then(function (r) {
        return r.entries.map(function (e) { return { file: { path: e.path, id: e.path }, data: remember(e.path, e.raw) }; });
      });
    },
    allEntriesByFolder: function (folder) { return this.entriesByFolder(folder); },
    entriesByFiles: function (files) { var self = this; return Promise.all(files.map(function (f) { return self.getEntry(f.path); })); },
    getEntry: function (path) {
      return api('entry', { path: path }).then(function (e) {
        if (e.missing) { var nf = new Error('File not found'); nf.status = 404; throw nf; } // Decap: indirizzo libero
        return { file: { path: e.path, id: e.path }, data: remember(e.path, e.raw) };
      });
    },
    persistEntry: function (entry) {
      var f = entry.dataFiles[0];
      return api('save', { path: f.path, raw: withRev(f.path, f.raw), newPath: f.newPath || '' }).then(function (r) {
        remember(r.path, r.raw);
        if (r.renamed) {
          // Indirizzo cambiato: si riapre il contenuto al nuovo indirizzo.
          setTimeout(function () { window.location.hash = '#/collections/' + r.path.split('/')[0] + '/entries/' + r.renamed; window.location.reload(); }, 600);
        }
        return r;
      });
    },
    deleteFiles: function (paths) {
      return Promise.all(paths.map(function (p) {
        if (/^media\//.test(p)) return api('media_delete', { path: p });
        // Doppione? L'indirizzo della pagina eliminata può portare a quella che resta (redirect 301).
        var to = window.prompt('Se questa pagina è un doppione, scrivi l\'indirizzo della pagina che resta (per esempio fileja-alla-nduja): '
          + 'chi apre il vecchio indirizzo, Google compreso, arriverà lì con un redirect 301.\n\nLascia vuoto per eliminare e basta.', '');
        if (to === null) return Promise.reject(new Error('Eliminazione annullata.'));
        return api('delete', { path: p, redirect: to.trim() }).then(function (r) { delete revs[p]; return r; });
      }));
    },
    getMedia: function () { return api('media').then(function (r) { return r.media.map(asMedia); }); },
    getMediaFile: function (path) {
      return api('media').then(function (r) {
        var m = r.media.filter(function (x) { return x.path === path; })[0];
        if (!m) throw new Error('file non trovato: ' + path);
        return asMedia(m);
      });
    },
    getMediaDisplayURL: function (url) { return Promise.resolve(url); },
    persistMedia: function (asset) {
      var file = asset.fileObj;
      var meta = askMeta(file);
      if (!meta) return Promise.reject(new Error('Caricamento annullato.'));
      return upload(file, meta).then(asMedia);
    },
    getDeployPreview: function () { return Promise.resolve(null); },
    unpublishedEntries: function () { return Promise.resolve([]); },
    traverseCursor: function () { return Promise.resolve({ entries: [], cursor: null }); },
  };

  // ---------------------------------------------------------------- widget delle foto

  var photos = null;
  function loadPhotos(force) {
    if (!photos || force) photos = api('photos').then(function (r) { return r.photos; });
    return photos;
  }
  var h = function () { return window.h.apply(null, arguments); };

  var PhotoControl = window.createClass({
    getInitialState: function () { return { list: [], q: '', open: false, busy: false, err: '' }; },
    componentDidMount: function () { var self = this; loadPhotos().then(function (l) { self.setState({ list: l }); }).catch(function (e) { self.setState({ err: e.message }); }); },
    pick: function (id) { this.props.onChange(id); this.setState({ open: false, q: '' }); },
    upload: function (ev) {
      var self = this; var file = ev.target.files && ev.target.files[0];
      ev.target.value = '';
      if (!file) return;
      var meta = askMeta(file);
      if (!meta) return;
      self.setState({ busy: true, err: '' });
      upload(file, meta).then(function (m) { return loadPhotos(true).then(function (l) { self.setState({ list: l, busy: false }); self.pick(m.id); }); })
        .catch(function (e) { self.setState({ busy: false, err: e.message }); });
    },
    render: function () {
      var self = this, v = this.props.value || '', q = this.state.q.toLowerCase();
      var cur = this.state.list.filter(function (p) { return p.id === v; })[0];
      var shown = this.state.list.filter(function (p) { return !q || p.id.indexOf(q) >= 0 || (p.alt || '').toLowerCase().indexOf(q) >= 0; }).slice(0, 60);
      return h('div', { className: 'tps-photo ' + (this.props.classNameWrapper || ''), id: this.props.forID },
        h('div', { className: 'tps-photo-current' },
          cur && cur.src ? h('img', { src: cur.src, alt: cur.alt || '' }) : h('span', { className: 'tps-photo-empty' }, v ? 'Foto "' + v + '" (anteprima non disponibile)' : 'Nessuna foto'),
          h('div', null,
            h('strong', null, v || '—'), cur && cur.alt ? h('p', null, cur.alt) : null,
            h('button', { type: 'button', onClick: function () { self.setState({ open: !self.state.open }); } }, this.state.open ? 'Chiudi' : (v ? 'Sostituisci' : 'Scegli una foto')),
            v ? h('button', { type: 'button', onClick: function () { self.pick(''); } }, 'Togli') : null,
            h('label', { className: 'tps-photo-upload' }, this.state.busy ? 'Caricamento…' : 'Carica una foto tua', h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', onChange: this.upload, disabled: this.state.busy })))),
        this.state.err ? h('p', { className: 'tps-photo-err', role: 'alert' }, this.state.err) : null,
        this.state.open ? h('div', { className: 'tps-photo-picker' },
          h('input', { type: 'search', placeholder: 'Cerca per nome o descrizione…', value: this.state.q, onChange: function (e) { self.setState({ q: e.target.value }); } }),
          h('ul', null, shown.map(function (p) {
            return h('li', { key: p.id }, h('button', { type: 'button', className: p.id === v ? 'is-current' : '', onClick: function () { self.pick(p.id); }, title: p.alt },
              p.src ? h('img', { src: p.src, alt: '', loading: 'lazy' }) : h('span', null, '?'), h('span', null, p.id + (p.own ? ' · tua' : ''))));
          }))) : null);
    },
  });
  var PhotoPreview = window.createClass({
    render: function () { return this.props.value ? h('p', null, 'Foto: ' + this.props.value) : null; },
  });

  // ---------------------------------------------------------------- anteprima vera

  function entryRaw(entry) {
    var doc = {};
    var data = entry.get('data');
    doc[defaultLocale] = data && data.toJS ? data.toJS() : {};
    var i18n = entry.get('i18n');
    if (i18n && i18n.forEach) i18n.forEach(function (v, l) { if (l !== defaultLocale) { var d = v && v.get && v.get('data'); doc[l] = d && d.toJS ? d.toJS() : {}; } });
    return JSON.stringify(doc);
  }
  var SitePreview = window.createClass({
    getInitialState: function () { return { url: '', lang: defaultLocale, langs: [defaultLocale], err: '', busy: false }; },
    componentDidMount: function () { this.load(); },
    componentDidUpdate: function (prev) { if (prev.entry !== this.props.entry) this.schedule(); },
    componentWillUnmount: function () { clearTimeout(this.timer); this.gone = true; },
    schedule: function () { var self = this; clearTimeout(this.timer); this.timer = setTimeout(function () { self.load(); }, 700); },
    load: function (lang) {
      var self = this, e = this.props.entry;
      var want = lang || this.state.lang;
      var raw = entryRaw(e);
      if (raw === this.lastRaw && want === this.lastLang) return;
      this.lastRaw = raw; this.lastLang = want;
      this.setState({ busy: true });
      api('preview', { type: this.props.collection.get('name'), slug: e.get('slug') || '', raw: raw, lang: want })
        .then(function (r) { if (!self.gone) self.setState({ url: new URL(r.url, window.location.href).href, lang: r.lang, langs: r.langs, err: '', busy: false }); })
        .catch(function (err) { if (!self.gone) self.setState({ err: err.message, busy: false }); });
    },
    render: function () {
      var self = this;
      return h('div', { style: { display: 'flex', flexDirection: 'column', height: '100vh', margin: '-8px', font: '13px/1.3 system-ui,sans-serif' } },
        h('div', { style: { display: 'flex', gap: '6px', alignItems: 'center', padding: '6px 8px', background: '#f3f4f6', borderBottom: '1px solid #ddd' } },
          h('strong', null, 'Anteprima nel sito'),
          this.state.langs.map(function (l) {
            return h('button', { key: l, type: 'button', onClick: function () { self.setState({ lang: l }); self.load(l); },
              style: { padding: '3px 9px', borderRadius: '4px', border: '1px solid #c7c7cf', cursor: 'pointer', background: l === self.state.lang ? '#1f2937' : '#fff', color: l === self.state.lang ? '#fff' : '#111' } }, l.toUpperCase());
          }),
          this.state.busy ? h('span', { style: { color: '#6b7280' } }, 'aggiornamento…') : null,
          this.state.url ? h('a', { href: this.state.url, target: '_blank', rel: 'noopener', style: { marginLeft: 'auto' } }, 'Apri in una scheda ↗') : null),
        this.state.err ? h('p', { role: 'alert', style: { color: '#b91c1c', padding: '12px' } }, 'Anteprima non disponibile: ' + this.state.err) : null,
        this.state.url ? h('iframe', { src: this.state.url, title: 'Anteprima della pagina nel sito', style: { flex: '1', width: '100%', border: '0', background: '#fff' } }) : null);
    },
  });

  // Pulsanti del menu "Salva": restano "Salva ora" e "Salva e crea nuovo"; "Duplica" e "Salva e duplica" si tolgono.
  var HIDE_XPATH = "//*[normalize-space(text())='Salva e duplica' or normalize-space(text())='Duplica']";
  var hideQueued = false;
  function hideDuplicate() {
    if (hideQueued) return;
    hideQueued = true;
    window.requestAnimationFrame(function () {
      hideQueued = false;
      var r = document.evaluate(HIDE_XPATH, document.body, null, XPathResult.ORDERED_NODE_SNAPSHOT_TYPE, null);
      for (var i = 0; i < r.snapshotLength; i++) {
        var el = r.snapshotItem(i);
        var item = (el.closest && el.closest('[role="menuitem"]')) || el;
        if (item.style.display !== 'none') item.style.display = 'none';
      }
    });
  }

  // ---------------------------------------------------------------- avvio

  // Nel pannello "pubblicare" lo decide il campo Stato: i pulsanti di Decap salvano e basta.
  function localeOverrides() {
    var it = window.CMS.getLocale && window.CMS.getLocale('it');
    if (!it || !it.editor || !it.editor.editorToolbar) return;
    var t = it.editor.editorToolbar;
    Object.assign(t, { publishing: 'Salvataggio in corso…', publish: 'Salva', published: 'Salvato', publishNow: 'Salva ora',
      publishAndCreateNew: 'Salva e crea nuovo', publishAndDuplicate: 'Salva e duplica', duplicate: 'Duplica', deleteEntry: 'Elimina', deletePublishedEntry: 'Elimina' });
    if (it.editor.editorInterface) it.editor.editorInterface.togglePreview = 'Anteprima nel sito';
    window.CMS.registerLocale('it', it);
  }
  // Sezione Media del pannello: si apre la libreria dei media di Decap (pulsante "Media" in alto).
  function openMediaWhenReady(tries) {
    var el = Array.prototype.filter.call(document.querySelectorAll('header button, header a'), function (b) { return b.textContent.trim() === 'Media'; })[0];
    if (el) { el.click(); return; }
    if (tries > 0) setTimeout(function () { openMediaWhenReady(tries - 1); }, 300);
  }

  window.CMS.registerBackend('tps', TpsBackend);
  window.CMS.registerWidget('tps-photo', PhotoControl, PhotoPreview);
  localeOverrides();
  var media = START === '#/media';
  if (!window.location.hash || window.location.hash === '#/' || window.location.hash === '#/media') window.location.hash = media ? '#/' : START;
  api('config').then(function (r) {
    defaultLocale = (r.config.i18n && r.config.i18n.default_locale) || 'it';
    window.CMS.init({ config: r.config });
    r.config.collections.forEach(function (c) { window.CMS.registerPreviewTemplate(c.name, SitePreview); });
    new MutationObserver(hideDuplicate).observe(document.body, { childList: true, subtree: true });
    if (media) openMediaWhenReady(40);
  })
    .catch(function (e) { document.body.insertAdjacentHTML('beforeend', '<p class="tps-editor-error" role="alert"></p>'); document.querySelector('.tps-editor-error').textContent = 'Editor non disponibile: ' + e.message; });
})();
