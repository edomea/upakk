<?php
declare(strict_types=1);
// Plugin di prova del TPS Plugin Runtime: sezione, azione, cron, servizio e migrazioni. Solo per i test.
return static function (TwcPluginApi $tps): void {
    $t = $tps->table('greetings');
    $tps->migrate(1, static fn(PDO $db) => $db->exec("CREATE TABLE IF NOT EXISTS $t (id INTEGER PRIMARY KEY, msg TEXT NOT NULL)"));
    $tps->section('saluti', 'Saluti', 'plugins.manage', static function () use ($tps, $t): string {
        $n = (int)$tps->db()->query("SELECT COUNT(*) FROM $t")->fetchColumn();
        return '<p>Saluti salvati: ' . $n . '</p>';
    });
    $tps->action('hello_save', 'plugins.manage', static function (array $post) use ($tps, $t): string {
        $tps->db()->prepare("INSERT INTO $t (msg) VALUES (?)")->execute([mb_substr((string)($post['msg'] ?? ''), 0, 100)]);
        return 'Saluto salvato.';
    }, reauth: false);
    $tps->cron('conta', 'hourly', static function () use ($tps): void { file_put_contents($tps->dataDir() . '/cron.txt', (string)time()); });
    $tps->service('hello.greeter', static fn() => static fn(string $n) => 'Ciao ' . $n);
};
