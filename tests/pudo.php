<?php
require __DIR__.'/../backend/pudo/pudo-core.php';
$ok = fn(bool $c, string $m) => $c ?: throw new RuntimeException($m);
$h = ['customer' => ['monday' => [['start' => 540, 'end' => 780], ['start' => 900, 'end' => 1140]], 'wednesday' => [['start' => 540, 'end' => 1140]]]];
$items = [
 ['name' => 'WAW01APP', 'type' => ['pop'], 'status' => 'Operating', 'location' => ['latitude' => 52.2297, 'longitude' => 21.0122], 'display_name' => 'Kiosk <b>Ruch</b>',
  'address_details' => ['street' => 'Marszałkowska', 'building_number' => '1', 'post_code' => '00-001', 'city' => 'Warszawa'], 'operating_hours_extended' => $h],
 ['name' => 'WAW02M', 'type' => ['parcel_locker'], 'status' => 'Operating', 'location' => ['latitude' => 52.23, 'longitude' => 21.01]],
 ['name' => 'WAW03APP', 'type' => ['pop'], 'status' => 'NonOperating', 'location' => ['latitude' => 52.23, 'longitude' => 21.01]],
 ['name' => 'KRA01APP', 'type' => ['parcel_locker', 'pop'], 'status' => 'Operating', 'location' => ['latitude' => 50.0647, 'longitude' => 19.945], 'address' => ['line1' => 'Rynek 1']],
 ['name' => 'X1', 'type' => ['unknown'], 'status' => 'Operating', 'location' => ['latitude' => 50, 'longitude' => 19]],
 ['name' => 'bad id!', 'type' => ['pop'], 'location' => ['latitude' => 50, 'longitude' => 19]],
];
$f = array_values(pudoFilterItems($items, 'ES'));
$ok(count($f) === 2, 'paese senza locker: solo negozi attivi');
$it = pudoFilterItems($items, 'IT');
$ok(count($it) === 3 && $it['WAW02M'][9] === 'L' && $it['KRA01APP'][9] === 'P', 'Italia: negozi e locker (30/11/2026)');
$ok($f[0][1] === 'Kiosk bRuch/b' && !str_contains(json_encode($f), '<'), 'pulizia testo');
$ok($f[0][8][0] === '09:00-13:00,15:00-19:00' && $f[0][8][1] === '' && $f[0][8][2] === '09:00-19:00', 'orari');
$ok($f[1][4] === 'Rynek 1', 'indirizzo di ripiego');
$n = pudoNearest($f, 52.23, 21.0, 2);
$ok($n[0]['id'] === 'WAW01APP' && $n[0]['km'] < 1 && $n[1]['id'] === 'KRA01APP' && $n[1]['km'] > 200, 'più vicino per primo, ripiego su tutto il paese');
$ok(abs(pudoHaversineKm(52.2297, 21.0122, 50.0647, 19.945) - 252) < 5, 'distanza Varsavia-Cracovia');
$ok(pudoCountries() === ['IT', 'PL'], 'paesi dal catalogo: Italia e Polonia');
$ok(array_diff(pudoCountries(), array_keys(pudoSources())) === [], 'ogni paese del catalogo ha una fonte dati');

// Global API (ES, BE, NL, LU): solo PUDO, paese giusto, orari in formati diversi
$g = [
 ['id' => 'ES_12345', 'type' => 'PUDO', 'country' => 'ES', 'coordinates' => ['latitude' => 40.4168, 'longitude' => -3.7038], 'displayName' => 'Estanco Sol',
  'address' => ['street' => 'Calle Mayor', 'buildingNumber' => '1', 'postalCode' => '28013', 'city' => 'Madrid'],
  'openingHours' => [['dayOfWeek' => 'MONDAY', 'from' => '09:00', 'to' => '14:00'], ['dayOfWeek' => 'MONDAY', 'from' => '17:00', 'to' => '20:30'], ['dayOfWeek' => 'SATURDAY', 'from' => '10:00:00', 'to' => '13:00:00']]],
 ['id' => 'ES_99999', 'type' => 'APM', 'country' => 'ES', 'coordinates' => ['latitude' => 40.4, 'longitude' => -3.7]],
 ['id' => 'PT_11111', 'type' => 'PUDO', 'country' => 'PT', 'coordinates' => ['latitude' => 38.7, 'longitude' => -9.1]],
 ['id' => 'ES_00000', 'type' => 'PUDO', 'country' => 'ES', 'coordinates' => ['latitude' => 0, 'longitude' => 0]],
 ['id' => 'ES_22222', 'type' => ['PUDO'], 'country' => 'ES', 'coordinates' => ['latitude' => 41.38, 'longitude' => 2.17], 'openingHours' => ['monday' => [['start' => 540, 'end' => 1200]]]],
];
$gp = array_values(array_filter(array_map(fn($i) => pudoGlobalCompact($i, 'ES'), $g)));
$ok(count($gp) === 2 && $gp[0][0] === 'ES_12345' && $gp[1][0] === 'ES_22222', 'Global API: solo PUDO del paese, coordinate valide');
$ok($gp[0][4] === 'Calle Mayor 1' && $gp[0][5] === '28013' && $gp[0][6] === 'Madrid', 'Global API: indirizzo');
$ok($gp[0][8][0] === '09:00-14:00,17:00-20:30' && $gp[0][8][5] === '10:00-13:00' && $gp[0][8][1] === '', 'Global API: orari a fasce');
$ok($gp[1][8][0] === '09:00-20:00', 'Global API: orari in minuti');
// Polonia: anche i locker (Paczkomat), con tipo e 24/7
$items[1]['location_247'] = true;
$pl = pudoFilterItems($items, 'PL');
$ok(isset($pl['WAW02M']) && $pl['WAW02M'][9] === 'L' && $pl['WAW02M'][10] === 1 && $pl['WAW01APP'][9] === 'P' && $pl['KRA01APP'][9] === 'P', 'Polonia: locker ammessi e marcati');
$ok(!isset($pl['WAW03APP']) && !isset($pl['X1']), 'Polonia: niente punti non attivi o di tipo sconosciuto');
$onlyL = pudoNearest(array_values($pl), 52.23, 21.0, 5, 'L');
$ok(count($onlyL) === 1 && $onlyL[0]['id'] === 'WAW02M' && $onlyL[0]['h24'] === 1, 'ricerca solo locker');
$onlyP = pudoNearest(array_values($pl), 52.23, 21.0, 5, 'P');
$ok(count($onlyP) === 2 && $onlyP[0]['kind'] === 'P', 'ricerca solo negozi');
$gl = pudoGlobalCompact(['id' => 'PL_1', 'type' => 'APM', 'country' => 'PL', 'coordinates' => ['latitude' => 52.1, 'longitude' => 21.1], 'location247' => true], 'PL');
$ok($gl !== null && $gl[9] === 'L' && $gl[10] === 1 && pudoGlobalCompact(['id' => 'ES_1', 'type' => 'APM', 'country' => 'ES', 'coordinates' => ['latitude' => 40.1, 'longitude' => -3.1]], 'ES') === null, 'Global API: locker solo in Polonia');
echo "PUDO checks passed\n";
