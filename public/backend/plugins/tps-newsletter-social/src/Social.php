<?php
declare(strict_types=1);
/**
 * TPS Newsletter e Social — connettore social: validazione del pacchetto e piano di pubblicazione in DRY-RUN.
 * (Spostato da backend/social/social-core.php il 03/12/2026, contenuto invariato salvo il percorso delle regole.)
 *
 * Contratto in ingresso: "upakk.social-package/1", prodotto dal Social Studio (src/social/campaign.ts → toPackage).
 * Questo file NON effettua chiamate di rete e NON contiene token: restituisce le richieste che verrebbero inviate
 * (con segnaposto {token:...}) perché l'amministratore possa verificarle. La pubblicazione reale resta bloccata
 * finché non ci sono: credenziali in config privata, app Meta/TikTok approvate, approvazione per revisione,
 * coda idempotente con audit (vedi docs/social-tool.md e README del plugin).
 */

const SOCIAL_SCHEMA = 'upakk.social-package/1';

/** @return array<string,mixed> */
function socialRules(?string $path = null): array
{
    $path ??= dirname(__DIR__) . '/channels.json';
    $raw = file_get_contents($path);
    if ($raw === false) throw new RuntimeException('Regole canali non leggibili');
    $rules = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($rules['channels'] ?? null)) throw new RuntimeException('Regole canali non valide');
    return $rules;
}

/** Lunghezza in code point Unicode, come nello Studio. */
function socialLength(string $s): int
{
    return mb_strlen($s, 'UTF-8');
}

function socialIsSiteUrl(string $url, string $siteHost): bool
{
    $p = parse_url($url);
    return is_array($p) && ($p['scheme'] ?? '') === 'https' && strtolower($p['host'] ?? '') === strtolower($siteHost)
        && !isset($p['user']) && !isset($p['pass']) && !isset($p['port']);
}

/**
 * Valida il pacchetto e restituisce la versione normalizzata. Ogni errore è un'eccezione con messaggio leggibile.
 * @param array<string,mixed> $pkg
 * @param array<string,mixed> $rules
 * @return array<string,mixed>
 */
function socialValidatePackage(array $pkg, array $rules, string $siteHost): array
{
    if (($pkg['schema'] ?? null) !== SOCIAL_SCHEMA) throw new InvalidArgumentException('Schema del pacchetto non riconosciuto');
    $c = $pkg['campaign'] ?? null;
    if (!is_array($c)) throw new InvalidArgumentException('Campagna mancante');
    $slug = (string)($c['slug'] ?? '');
    $utm = (string)($c['utm_campaign'] ?? '');
    if (!preg_match('/^[a-z0-9-]{3,40}$/D', $slug)) throw new InvalidArgumentException('Slug campagna non valido');
    if (!preg_match('/^[a-z0-9-]{3,40}$/D', $utm)) throw new InvalidArgumentException('Codice UTM non valido');
    $title = trim((string)($c['title'] ?? ''));
    if (socialLength($title) < 4 || socialLength($title) > 70) throw new InvalidArgumentException('Titolo campagna non valido');
    $landing = (string)($c['landing'] ?? '');
    if (!socialIsSiteUrl($landing, $siteHost) || parse_url($landing, PHP_URL_PATH) !== "/campagne/$slug/")
        throw new InvalidArgumentException('Landing fuori dal sito o non coerente con lo slug');

    $posts = $pkg['posts'] ?? null;
    if (!is_array($posts) || $posts === [] || count($posts) > count($rules['channels'])) throw new InvalidArgumentException('Nessun post o troppi post');
    $seen = [];
    $out = [];
    foreach ($posts as $post) {
        if (!is_array($post)) throw new InvalidArgumentException('Post non valido');
        $ch = (string)($post['channel'] ?? '');
        $rule = $rules['channels'][$ch] ?? null;
        if (!is_array($rule)) throw new InvalidArgumentException("Canale sconosciuto: $ch");
        if (isset($seen[$ch])) throw new InvalidArgumentException("Canale duplicato: $ch");
        $seen[$ch] = true;
        $text = (string)($post['text'] ?? '');
        if (!mb_check_encoding($text, 'UTF-8')) throw new InvalidArgumentException("$ch: testo non UTF-8");
        $len = socialLength($text);
        if ($len === 0 || $len > (int)$rule['hard_max']) throw new InvalidArgumentException("$ch: lunghezza $len fuori limite");
        if ($ch === 'instagram') {
            preg_match_all('/(?<![\p{L}\p{N}_])#[\p{L}\p{N}_]+/u', $text, $m);
            if (count($m[0]) > (int)$rule['hashtags_max']) throw new InvalidArgumentException('instagram: troppi hashtag');
        }
        $format = $post['format'] ?? null;
        if (isset($rule['formats'])) {
            if (!in_array($format, $rule['formats'], true)) throw new InvalidArgumentException("$ch: formato non valido");
        } elseif ($format !== null) {
            throw new InvalidArgumentException("$ch: formato non previsto");
        }
        $media = $post['media'] ?? [];
        if (!is_array($media) || count($media) > 10) throw new InvalidArgumentException("$ch: media non validi");
        foreach ($media as $u) {
            if (!is_string($u) || !socialIsSiteUrl($u, $siteHost)) throw new InvalidArgumentException("$ch: i media devono essere URL https del sito");
        }
        if (!empty($rule['media_required']) && $media === []) throw new InvalidArgumentException("$ch: media obbligatorio");
        $link = (string)($post['link'] ?? '');
        if (!socialIsSiteUrl($link, $siteHost)) throw new InvalidArgumentException("$ch: link fuori dal sito");
        parse_str((string)parse_url($link, PHP_URL_QUERY), $q);
        if (($q['utm_source'] ?? '') !== $ch || ($q['utm_campaign'] ?? '') !== $utm) throw new InvalidArgumentException("$ch: UTM non coerenti");
        $out[] = ['channel' => $ch, 'text' => $text, 'format' => $format, 'media' => array_values($media), 'link' => $link];
    }
    return ['schema' => SOCIAL_SCHEMA, 'campaign' => ['slug' => $slug, 'title' => $title, 'utm_campaign' => $utm, 'landing' => $landing], 'posts' => $out];
}

/** Impronta della revisione: ogni modifica al pacchetto invalida approvazioni e chiavi di idempotenza. */
function socialRevisionHash(array $normalized): string
{
    return hash('sha256', json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
}

function socialIdempotencyKey(string $revisionHash, string $channel): string
{
    return hash('sha256', "upakk-social|$revisionHash|$channel");
}

/**
 * Piano di richieste per un post. Nessun token: solo segnaposto risolti dal futuro dispatcher lato server.
 * @param array<string,mixed> $post
 * @param array{graph_version:string,facebook_page_id?:string,instagram_user_id?:string,tiktok_audited?:bool} $cfg
 * @return list<array<string,mixed>>
 */
function socialPlan(array $post, array $cfg): array
{
    $v = $cfg['graph_version'] ?? '';
    if (!preg_match('/^v\d{1,3}\.0$/D', $v)) throw new InvalidArgumentException('Versione Graph API mancante o non valida');
    $graph = "https://graph.facebook.com/$v";
    $text = $post['text'];
    $media = $post['media'];
    switch ($post['channel']) {
        case 'facebook':
            $page = $cfg['facebook_page_id'] ?? throw new InvalidArgumentException('ID Pagina Facebook non configurato');
            return [['step' => 'publish', 'method' => 'POST', 'url' => "$graph/$page/feed", 'auth' => '{token:meta_page}',
                'body' => ['message' => $text, 'link' => $post['link']]]];
        case 'instagram':
            $ig = $cfg['instagram_user_id'] ?? throw new InvalidArgumentException('ID account Instagram non configurato');
            $fmt = $post['format'];
            $isVideo = static fn(string $u): bool => (bool)preg_match('/\.(mp4|mov)$/i', (string)parse_url($u, PHP_URL_PATH));
            $steps = [];
            if ($fmt === 'carousel') {
                if (count($media) < 2) throw new InvalidArgumentException('instagram: il carosello richiede almeno 2 media');
                foreach ($media as $i => $u) {
                    $steps[] = ['step' => "child_$i", 'method' => 'POST', 'url' => "$graph/$ig/media", 'auth' => '{token:meta_ig}',
                        'body' => ($isVideo($u) ? ['media_type' => 'VIDEO', 'video_url' => $u] : ['image_url' => $u]) + ['is_carousel_item' => true]];
                }
                $children = implode(',', array_map(static fn($i) => "{result:child_$i.id}", array_keys($media)));
                $steps[] = ['step' => 'container', 'method' => 'POST', 'url' => "$graph/$ig/media", 'auth' => '{token:meta_ig}',
                    'body' => ['media_type' => 'CAROUSEL', 'children' => $children, 'caption' => $text]];
            } else {
                $u = $media[0];
                $body = match ($fmt) {
                    'reel' => ['media_type' => 'REELS', 'video_url' => $u, 'caption' => $text],
                    'story' => ($isVideo($u) ? ['media_type' => 'STORIES', 'video_url' => $u] : ['media_type' => 'STORIES', 'image_url' => $u]),
                    default => ['image_url' => $u, 'caption' => $text],
                };
                $steps[] = ['step' => 'container', 'method' => 'POST', 'url' => "$graph/$ig/media", 'auth' => '{token:meta_ig}', 'body' => $body];
            }
            $steps[] = ['step' => 'status', 'method' => 'GET', 'url' => "$graph/{result:container.id}?fields=status_code", 'auth' => '{token:meta_ig}', 'until' => 'FINISHED'];
            $steps[] = ['step' => 'publish', 'method' => 'POST', 'url' => "$graph/$ig/media_publish", 'auth' => '{token:meta_ig}',
                'body' => ['creation_id' => '{result:container.id}']];
            return $steps;
        case 'tiktok':
            // Client non sottoposto ad audit: TikTok consente solo post privati (SELF_ONLY).
            $privacy = !empty($cfg['tiktok_audited']) ? '{creator_choice}' : 'SELF_ONLY';
            $api = 'https://open.tiktokapis.com/v2/post/publish';
            $steps = [['step' => 'creator_info', 'method' => 'POST', 'url' => 'https://open.tiktokapis.com/v2/post/publish/creator_info/query/', 'auth' => '{token:tiktok_user}']];
            if ($post['format'] === 'photo') {
                $steps[] = ['step' => 'publish', 'method' => 'POST', 'url' => "$api/content/init/", 'auth' => '{token:tiktok_user}', 'body' => [
                    'post_info' => ['title' => mb_substr($text, 0, 90, 'UTF-8'), 'description' => $text, 'privacy_level' => $privacy],
                    'source_info' => ['source' => 'PULL_FROM_URL', 'photo_images' => $media, 'photo_cover_index' => 0],
                    'post_mode' => 'DIRECT_POST', 'media_type' => 'PHOTO']];
            } else {
                $steps[] = ['step' => 'publish', 'method' => 'POST', 'url' => "$api/video/init/", 'auth' => '{token:tiktok_user}', 'body' => [
                    'post_info' => ['title' => $text, 'privacy_level' => $privacy],
                    'source_info' => ['source' => 'PULL_FROM_URL', 'video_url' => $media[0]]]];
            }
            $steps[] = ['step' => 'status', 'method' => 'POST', 'url' => "$api/status/fetch/", 'auth' => '{token:tiktok_user}', 'body' => ['publish_id' => '{result:publish.publish_id}']];
            return $steps;
        case 'whatsapp':
            // Nessuna API ufficiale per i Canali: condivisione manuale dal Social Studio.
            return [['step' => 'manual', 'method' => 'LINK', 'url' => 'https://wa.me/?text=' . rawurlencode($text)]];
    }
    throw new InvalidArgumentException('Canale non gestito');
}

/**
 * Piano completo in dry-run. $live=true non è ancora supportato e fallisce sempre.
 * @return array<string,mixed>
 */
function socialDispatch(array $pkg, array $rules, string $siteHost, array $cfg, bool $live = false): array
{
    if ($live) throw new LogicException('Pubblicazione reale non abilitata: solo dry-run');
    $n = socialValidatePackage($pkg, $rules, $siteHost);
    $rev = socialRevisionHash($n);
    $jobs = [];
    foreach ($n['posts'] as $post) {
        $jobs[] = ['channel' => $post['channel'], 'idempotency_key' => socialIdempotencyKey($rev, $post['channel']),
            'mode' => $post['channel'] === 'whatsapp' ? 'manual' : 'api', 'requests' => socialPlan($post, $cfg)];
    }
    return ['dry_run' => true, 'campaign' => $n['campaign']['slug'], 'revision' => $rev, 'jobs' => $jobs];
}
