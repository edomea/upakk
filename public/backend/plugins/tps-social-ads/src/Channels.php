<?php
declare(strict_types=1);
/**
 * TPS Social & Ads — registro dei canali (progetto §7): cosa serve per collegarli, in quale fase si attivano, cosa fanno.
 * I riferimenti alle API vanno ricontrollati sulla documentazione ufficiale al momento di ogni fase (versioni e permessi cambiano).
 */
final class TpsSocialChannels
{
    /** Versione delle API Meta con cui si sviluppa (Graph/Marketing API v26, luglio 2026). */
    public const META_GRAPH_VERSION = 'v26.0';

    /** @var array<string,array{label:string,group:string,does:string,phase:string,fields:array<string,array{label:string,pattern:string,hint:string}>,token:string,scopes:list<string>,notes:string}> */
    public const ALL = [
        'facebook' => [
            'label' => 'Facebook (Pagina)', 'group' => 'Meta', 'does' => 'Post organici sulla Pagina, statistiche dei post', 'phase' => 'S1',
            'fields' => ['page_id' => ['label' => 'ID della Pagina', 'pattern' => '/^[0-9]{5,25}$/D', 'hint' => 'Numero, da Meta Business Suite → Impostazioni → Pagina']],
            'token' => 'Token di Pagina di un utente di sistema del Business Manager',
            'scopes' => ['pages_show_list', 'pages_read_engagement', 'pages_manage_posts'],
            'notes' => 'I gruppi Facebook non sono pubblicabili via API: restano manuali.',
        ],
        'instagram' => [
            'label' => 'Instagram (account professionale)', 'group' => 'Meta', 'does' => 'Post, caroselli, reel e storie; statistiche', 'phase' => 'S1',
            'fields' => ['ig_user_id' => ['label' => 'ID dell\'account Instagram professionale', 'pattern' => '/^[0-9]{5,25}$/D', 'hint' => 'Numero dell\'account collegato alla Pagina']],
            'token' => 'Token di un utente di sistema con accesso all\'account Instagram',
            'scopes' => ['instagram_basic', 'instagram_content_publish', 'pages_show_list'],
            'notes' => 'Le foto devono essere JPEG su un indirizzo https pubblico; il limite di post per 24 ore si legge dall\'API (content_publishing_limit).',
        ],
        'meta_leads' => [
            'label' => 'Meta Lead Ads (moduli istantanei)', 'group' => 'Meta', 'does' => 'Lead dai moduli di Facebook e Instagram direttamente nel CRM', 'phase' => 'S2',
            'fields' => ['page_id' => ['label' => 'ID della Pagina che riceve i lead', 'pattern' => '/^[0-9]{5,25}$/D', 'hint' => 'La stessa Pagina degli annunci']],
            'token' => 'Token di Pagina con permesso di lettura dei lead',
            'scopes' => ['leads_retrieval', 'pages_manage_ads', 'pages_show_list'],
            'notes' => 'Il webhook porta solo l\'ID del lead: i dati si leggono con l\'API, più un recupero periodico per non perderne (i lead scadono dopo 90 giorni).',
        ],
        'whatsapp' => [
            'label' => 'WhatsApp Business (Cloud API)', 'group' => 'Meta', 'does' => 'Messaggi con i clienti, template, conversazioni dagli annunci Click-to-WhatsApp', 'phase' => 'S3',
            'fields' => [
                'waba_id' => ['label' => 'ID dell\'account WhatsApp Business', 'pattern' => '/^[0-9]{5,25}$/D', 'hint' => 'WhatsApp Manager → Impostazioni dell\'account'],
                'phone_number_id' => ['label' => 'ID del numero di telefono', 'pattern' => '/^[0-9]{5,25}$/D', 'hint' => 'Non è il numero: è l\'ID che Meta assegna al numero'],
            ],
            'token' => 'Token di un utente di sistema con accesso all\'account WhatsApp',
            'scopes' => ['whatsapp_business_messaging', 'whatsapp_business_management'],
            'notes' => 'Messaggi a pagamento per messaggio consegnato; fuori dalla finestra di 24 ore solo template approvati; i Canali WhatsApp non hanno API.',
        ],
        'meta_ads' => [
            'label' => 'Meta Ads (account pubblicitario)', 'group' => 'Meta', 'does' => 'Sponsorizzazioni su Facebook, Instagram e WhatsApp; spesa e risultati', 'phase' => 'S4',
            'fields' => [
                'ad_account_id' => ['label' => 'ID dell\'account pubblicitario', 'pattern' => '/^act_[0-9]{5,25}$/D', 'hint' => 'Nella forma act_1234567890'],
                'dataset_id' => ['label' => 'ID del Pixel / dataset (Conversions API), facoltativo', 'pattern' => '/^([0-9]{5,25})?$/D', 'hint' => 'Gestione eventi → Origini dati'],
            ],
            'token' => 'Token di un utente di sistema con accesso all\'account pubblicitario',
            'scopes' => ['ads_management', 'ads_read', 'business_management'],
            'notes' => 'Le campagne si creano in pausa e partono solo dopo l\'approvazione della spesa. Serve il livello di accesso alla Marketing API.',
        ],
        'tiktok' => [
            'label' => 'TikTok (account Business)', 'group' => 'TikTok', 'does' => 'Pubblicazione di video e foto', 'phase' => 'S5',
            'fields' => ['open_id' => ['label' => 'Open ID dell\'account autorizzato', 'pattern' => '/^[A-Za-z0-9_.-]{8,128}$/D', 'hint' => 'Restituito dall\'autorizzazione Login Kit']],
            'token' => 'Token utente dell\'app Trasys (Login Kit, permesso video.publish)',
            'scopes' => ['user.info.basic', 'video.publish'],
            'notes' => 'Finché l\'app non supera l\'audit di TikTok i post restano privati: il connettore lo impone.',
        ],
        'tiktok_ads' => [
            'label' => 'TikTok Ads (Lead Generation e campagne)', 'group' => 'TikTok', 'does' => 'Campagne e lead dai moduli istantanei', 'phase' => 'S5',
            'fields' => ['advertiser_id' => ['label' => 'ID dell\'inserzionista', 'pattern' => '/^[0-9]{5,25}$/D', 'hint' => 'TikTok Ads Manager → account']],
            'token' => 'Token dell\'API for Business',
            'scopes' => ['Ads Management', 'Lead Generation'],
            'notes' => 'I lead arrivano con webhook nel CRM.',
        ],
        'pinterest' => [
            'label' => 'Pinterest', 'group' => 'Altri', 'does' => 'Pin di ricette e pacchi; annunci', 'phase' => 'S7',
            'fields' => ['board_id' => ['label' => 'ID della bacheca principale', 'pattern' => '/^[0-9]{5,25}$/D', 'hint' => 'Dalla API o dall\'indirizzo della bacheca']],
            'token' => 'Token OAuth dell\'app Pinterest (API v5)',
            'scopes' => ['boards:read', 'pins:write', 'ads:read'],
            'notes' => 'Canale consigliato per ricette e prodotti: contenuti che durano nel tempo.',
        ],
        'threads' => [
            'label' => 'Threads', 'group' => 'Altri', 'does' => 'Post brevi con link', 'phase' => 'S7',
            'fields' => ['threads_user_id' => ['label' => 'ID utente Threads', 'pattern' => '/^[0-9]{5,25}$/D', 'hint' => 'Stessa app Meta']],
            'token' => 'Token Threads dell\'app Meta',
            'scopes' => ['threads_basic', 'threads_content_publish'],
            'notes' => '',
        ],
        'youtube' => [
            'label' => 'YouTube Shorts', 'group' => 'Altri', 'does' => 'Riuso dei video verticali', 'phase' => 'S7',
            'fields' => ['channel_id' => ['label' => 'ID del canale', 'pattern' => '/^UC[A-Za-z0-9_-]{22}$/D', 'hint' => 'Inizia con UC']],
            'token' => 'Token OAuth Google (YouTube Data API)',
            'scopes' => ['youtube.upload'],
            'notes' => '',
        ],
    ];

    /** Limiti dei testi dei post (caratteri): tecnici delle piattaforme. */
    public const RULES = ['facebook' => ['hard_max' => 63206], 'instagram' => ['hard_max' => 2200]];

    /** Fasi del progetto (docs/tps/SOCIAL-ADS-CRM.md §8). */
    public const PHASES = [
        'S0' => 'Base: account, permessi, collegamenti sicuri', 'C1' => 'CRM di base', 'S1' => 'Pubblicazione Facebook e Instagram',
        'S2' => 'Meta Lead Ads nel CRM', 'S3' => 'WhatsApp: messaggi e Click-to-WhatsApp', 'S4' => 'Advertising Manager Meta',
        'S5' => 'TikTok', 'S6' => 'Risultati unificati e Radar', 'S7' => 'Canali aggiuntivi', 'X' => 'Estrazione per tutti i siti TPS',
    ];

    /** Cose da fare fuori dal codice, che hanno tempi di attesa (progetto §10). */
    public const PREREQUISITES = [
        'Meta Business Manager di Trasys S.r.l. con verifica dell\'azienda',
        'Pagina Facebook e account Instagram professionale del sito, collegati al Business Manager',
        'App Meta di Trasys: revisione per pubblicazione su Pagine e Instagram, lettura dei lead, gestione annunci, messaggi',
        'Utente di sistema nel Business Manager con accesso a Pagina, Instagram, WhatsApp e account pubblicitario',
        'Account pubblicitario con metodo di pagamento e limite di spesa dell\'account',
        'Numero WhatsApp dedicato, nome visualizzato approvato, template di messaggio',
        'App TikTok for Developers (Login Kit + Content Posting API) e richiesta di audit; TikTok Ads Manager con accesso API',
        'Indirizzi webhook https del sito per Meta e TikTok (fase S2)',
    ];

    /** @return array<string,string> valori dei campi validati; eccezione se mancano o non sono validi */
    public static function validateFields(string $channel, array $in): array
    {
        $def = self::ALL[$channel] ?? throw new InvalidArgumentException('canale sconosciuto');
        $out = [];
        foreach ($def['fields'] as $id => $f) {
            $v = trim((string)($in[$id] ?? ''));
            if (!preg_match($f['pattern'], $v)) throw new InvalidArgumentException($f['label'] . ': valore non valido');
            $out[$id] = $v;
        }
        return $out;
    }

    public static function validateToken(string $token): string
    {
        $t = trim($token);
        if (strlen($t) < 20 || strlen($t) > 4096 || preg_match('/\s/', $t)) throw new InvalidArgumentException('token non valido (incollalo intero, senza spazi)');
        return $t;
    }
}
