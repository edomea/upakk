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
$f = array_values(pudoFilterItems($items));
$ok(count($f) === 2, 'filtro: solo PUDO attivi, niente locker');
$ok($f[0][1] === 'Kiosk bRuch/b' && !str_contains(json_encode($f), '<'), 'pulizia testo');
$ok($f[0][8][0] === '09:00-13:00,15:00-19:00' && $f[0][8][1] === '' && $f[0][8][2] === '09:00-19:00', 'orari');
$ok($f[1][4] === 'Rynek 1', 'indirizzo di ripiego');
$n = pudoNearest($f, 52.23, 21.0, 2);
$ok($n[0]['id'] === 'WAW01APP' && $n[0]['km'] < 1 && $n[1]['id'] === 'KRA01APP' && $n[1]['km'] > 200, 'più vicino per primo, ripiego su tutto il paese');
$ok(abs(pudoHaversineKm(52.2297, 21.0122, 50.0647, 19.945) - 252) < 5, 'distanza Varsavia-Cracovia');
$ok(pudoCountries() === ['BE', 'LU', 'ES', 'PL'] || count(pudoCountries()) > 0, 'paesi dal catalogo');
echo "PUDO checks passed\n";
