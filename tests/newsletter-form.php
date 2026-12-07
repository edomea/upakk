<?php
declare(strict_types=1);
// Modulo newsletter del tema: con il campo nascosto name="action" la proprietà form.action restituisce il campo e non
// l'indirizzo. L'invio deve leggere l'attributo (difetto trovato il 07/12/2026: nessuna iscrizione possibile dal sito).
$src = (string)file_get_contents(__DIR__ . '/../tps/themes/tps-base/components/NewsletterForm.astro');
if (str_contains($src, 'name="action"') && preg_match('/fetch\(\s*f\.action\b/', $src)) throw new RuntimeException('FAIL: il modulo invia a f.action');
if (!str_contains($src, "fetch(f.getAttribute('action')")) throw new RuntimeException("FAIL: il modulo deve inviare a f.getAttribute('action')");
echo "Modulo newsletter: invio all'indirizzo del modulo (non al campo action) — OK\n";
