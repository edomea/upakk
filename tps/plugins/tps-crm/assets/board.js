/* TPS CRM — Bacheca: trascina una scheda in un'altra colonna per cambiarne la fase.
   Invia il modulo nascosto #crm-board-move (stessa azione p_crm_stage dei pulsanti "Sposta", con CSRF). */
(function () {
  'use strict';
  var form = document.getElementById('crm-board-move');
  if (!form) return;
  var dragged = null;
  document.querySelectorAll('.crm-card').forEach(function (card) {
    card.addEventListener('dragstart', function (e) {
      dragged = card;
      card.classList.add('is-dragging');
      if (e.dataTransfer) { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', card.getAttribute('data-lead') || ''); }
    });
    card.addEventListener('dragend', function () { card.classList.remove('is-dragging'); dragged = null; });
  });
  document.querySelectorAll('.crm-col').forEach(function (col) {
    col.addEventListener('dragover', function (e) { if (dragged) { e.preventDefault(); col.classList.add('crm-over'); } });
    col.addEventListener('dragleave', function () { col.classList.remove('crm-over'); });
    col.addEventListener('drop', function (e) {
      e.preventDefault();
      col.classList.remove('crm-over');
      if (!dragged) return;
      var from = dragged.closest('.crm-col');
      var stage = col.getAttribute('data-stage') || '';
      if (!stage || (from && from.getAttribute('data-stage') === stage)) return;
      col.querySelector('ul').appendChild(dragged);
      form.elements.lead.value = dragged.getAttribute('data-lead') || '';
      form.elements.stage.value = stage;
      form.submit();
    });
  });
})();
