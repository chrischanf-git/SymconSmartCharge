<?php
declare(strict_types=1);
/** Nur lesend: zeigt Dateiexistenz/Modulstatus; keine Ladebefehle. */
$roots = [
    '/mnt/data/symcon/modules/SymconSmartCharge',
    rtrim(IPS_GetKernelDir(), '/\\') . '/modules/SymconSmartCharge'
];
$roots = array_values(array_unique($roots));
$want = [
    'library.json',
    'SmartCharge/module.php',
    'SmartCharge/module.json',
    'SmartCharge/form.json',
    'libs/SemForecastV1.php',
    'libs/VehicleModel.php',
    'libs/ChargePlanner.php',
    'libs/ChargeRegulator.php',
    'libs/UiTheme.php',
    'libs/EnergyManagerForecast.php',
    'libs/ChargingPlan.php'
];
echo "=== SMARTCHARGE START-DIAGNOSE (NUR LESEN) ===\n";
foreach ($roots as $root) {
    echo "\nRepository: {$root}\n";
    foreach ($want as $file) {
        $path = $root . '/' . $file;
        echo sprintf('%-38s %s\n', $file, is_file($path) ? 'VORHANDEN' : 'FEHLT');
    }
    $jsonFile = $root . '/library.json';
    if (is_file($jsonFile)) {
        $j = json_decode((string)file_get_contents($jsonFile), true);
        echo 'library.json Version: ' . ($j['version'] ?? 'unbekannt') . ' Build ' . ($j['build'] ?? '?') . "\n";
    }
}
try {
    $inst = IPS_GetInstance(14264);
    echo "\nInstanz 14264: Status " . ($inst['InstanceStatus'] ?? '?') . "\n";
} catch (Throwable $e) {
    echo "\nInstanzstatus nicht abfragbar: " . $e->getMessage() . "\n";
}
echo "\nWenn alle Dateien vorhanden sind, fuer die eigentliche Ursache die erste Fatal-/Warning-Meldung im Symcon-Meldungsprotokoll ablesen.\n";
