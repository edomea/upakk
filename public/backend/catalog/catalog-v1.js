// Anagrafica prodotti: durante le richieste all'assistente AI (fino a un minuto) il pulsante mostra l'attesa ed evita doppi invii.
document.addEventListener('submit', (e) => {
  const form = e.target;
  if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-ai')) return;
  const btn = form.querySelector('button[name="action"]');
  if (!btn) return;
  if (form.dataset.busy === '1') { e.preventDefault(); return; }
  form.dataset.busy = '1';
  // Il valore dell'azione deve arrivare al server anche con il pulsante disattivato.
  const hidden = document.createElement('input');
  hidden.type = 'hidden'; hidden.name = 'action'; hidden.value = btn.value;
  form.appendChild(hidden);
  btn.disabled = true;
  btn.textContent = form.getAttribute('data-ai') || 'Attendi…';
  const status = form.querySelector('[data-ai-status]');
  if (status) status.hidden = false;
});
