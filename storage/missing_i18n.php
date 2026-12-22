<?php
require __DIR__ . '/../vendor/autoload.php';
chdir(__DIR__ . '/..');
$files = array_merge(
    glob('app/Http/Controllers/Facility/FacilityDeliveryController.php'),
    glob('app/Http/Controllers/Facility/FacilityInstallationController.php'),
    glob('app/Services/DeliveryNoteService.php'),
    glob('app/Services/InstallationOrderService.php'),
    glob('app/Models/DeliveryNote.php'),
    glob('app/Models/InstallationOrder.php'),
    glob('resources/views/facility/deliveries/*.blade.php'),
    glob('resources/views/facility/installations/*.blade.php'),
);
$keys = [];
foreach ($files as $f) {
    $src = file_get_contents($f);
    preg_match_all("/__\(\s*'((?:[^'\\\\]|\\\\.)*)'/u", $src, $m1);
    preg_match_all('/__\(\s*"((?:[^"\\\\]|\\\\.)*)"/u', $src, $m2);
    foreach ($m1[1] as $k) { $keys[stripslashes($k)] = true; }
    foreach ($m2[1] as $k) { $keys[stripcslashes($k)] = true; }
}
foreach ([\App\Models\DeliveryNote::STATUSES, \App\Models\InstallationOrder::STATUSES] as $arr) { foreach ($arr as $v) { $keys[$v] = true; } }
foreach ([\App\Services\DeliveryNoteService::ACTIONS, \App\Services\InstallationOrderService::ACTIONS] as $arr) { foreach ($arr as $a) { $keys[$a[3]] = true; } }
$out = [];
foreach (['en', 'ur', 'zh'] as $l) {
    $d = json_decode(file_get_contents("resources/lang/$l.json"), true);
    $out[$l] = array_values(array_filter(array_keys($keys), fn ($k) => !isset($d[$k]) && preg_match('/\p{Arabic}/u', $k)));
}
echo 'used: ' . count($keys) . "\n";
foreach ($out as $l => $miss) { echo "$l missing: " . count($miss) . "\n"; }
echo "\n" . implode("\n", $out['en']) . "\n";
