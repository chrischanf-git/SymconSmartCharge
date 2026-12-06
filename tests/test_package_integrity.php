<?php
/**
 * SmartCharge v1.2.15 – readonly offline package integrity test.
 * Usage from the repo root: php tests/test_package_integrity.php
 */
declare(strict_types=1);
$root = dirname(__DIR__);
$required = [
    'library.json', 'SmartCharge/module.php', 'SmartCharge/module.html',
    'SmartCharge/module.json', 'SmartCharge/form.json',
    'Dashboard/module.php', 'Dashboard/module.html',
    'Dashboard/module.json', 'Dashboard/form.json',
    'imgs/renault-twingo-2026.webp',
    'libs/VehicleModel.php', 'libs/SessionTracker.php', 'libs/ChargePlanner.php', 'libs/ChargeRegulator.php',
    'libs/UiTheme.php', 'libs/EnergyManagerForecast.php', 'libs/ChargingPlan.php',
    'libs/SemForecastV1.php'
];
foreach ($required as $path) {
    if (!is_file($root . '/' . $path)) {
        throw new RuntimeException('Pflichtdatei fehlt: ' . $path);
    }
}
if (is_dir($root . '/previews')) throw new RuntimeException('Unerlaubter previews/-Ordner im Repository-Root.');
$lib = json_decode((string)file_get_contents($root . '/library.json'), true, 512, JSON_THROW_ON_ERROR);
$form = json_decode((string)file_get_contents($root . '/SmartCharge/form.json'), true, 512, JSON_THROW_ON_ERROR);
$mod = json_decode((string)file_get_contents($root . '/SmartCharge/module.json'), true, 512, JSON_THROW_ON_ERROR);
$dashboard = json_decode((string)file_get_contents($root . '/Dashboard/module.json'), true, 512, JSON_THROW_ON_ERROR);
if ($lib['version'] !== '1.2.15' || $lib['build'] !== 21) throw new RuntimeException('Falsche library.json-Version.');
if ($mod['id'] !== '{0F06F87B-A351-4B29-98A1-6DADE5C75CE0}') throw new RuntimeException('Falsche Controller-GUID.');
if ($dashboard['id'] !== '{D2D548B2-763E-4F72-B36F-C8499DB7C21A}') throw new RuntimeException('Falsche Dashboard-GUID.');
if (!str_contains($form['elements'][0]['caption'] ?? '', 'v1.2.15')) throw new RuntimeException('Instanzversion passt nicht.');
$semPickers=[];
foreach (($form['elements'] ?? []) as $block) {
    foreach (($block['items'] ?? []) as $item) {
        if (($item['name'] ?? null) === 'EnergyManagerInstanceID') $semPickers[]=$item;
    }
}
if (count($semPickers) !== 1 || ($semPickers[0]['type'] ?? '') !== 'SelectInstance') {
    throw new RuntimeException('SEM-v1-Instanzauswahl muss ein SelectInstance sein');
}
if (isset($semPickers[0]['validModules']) && $semPickers[0]['validModules'] !== []) {
    throw new RuntimeException('SEM-Modul-ID unbekannt; Auswahl darf nicht eingeschraenkt werden');
}

$html = (string)file_get_contents($root . '/SmartCharge/module.html');
if (!str_contains($html, 'UI v1.2.15') || !str_contains($html, 'id="hero-card"')) throw new RuntimeException('Smartphone-UI oder Versionslabel fehlt.');
if (!str_contains($html, 'design-scope-local') || !str_contains($html, 'LunaSmartCharge:deviceDesign:v1:instance:')) throw new RuntimeException('Lokale Design-Einstellungen fehlen.');
if (!str_contains($html, 'id="session-cloud-alert"')) throw new RuntimeException('Offline-Hinweis fehlt.');
if (!str_contains($html, 'id="charger-alert"') || !str_contains($html, 'Wallbox-Störung')) throw new RuntimeException('Faulted-Warnung in Smartphone-UI fehlt.');
if (!str_contains($html, 'noch angesteckt') || !str_contains($html, 'automatic_full')) throw new RuntimeException('100%-Volladung muss in der UI sichtbar sein.');
if (!str_contains($html, '__LUNA_GLOBAL_THEME__') || !str_contains($html, '__LUNA_INSTANCE_ID__')) throw new RuntimeException('Theme- oder Instanzplatzhalter fehlen.');
$php = (string)file_get_contents($root . '/SmartCharge/module.php');
if (!str_contains($php, '\'__LUNA_GLOBAL_THEME__\'') || !str_contains($php, '\'__LUNA_INSTANCE_ID__\'')) throw new RuntimeException('GetVisualizationTile ersetzt neue Platzhalter nicht.');
if (!str_contains($php, 'FullChargeStatus') || !str_contains($php, 'chargeCompleteTs')) throw new RuntimeException('Vollladungs-Status fehlt in der Controller-Schicht.');
require_once $root . '/libs/VehicleModel.php';
require_once $root . '/libs/SessionTracker.php';
require_once $root . '/libs/ChargePlanner.php';
require_once $root . '/libs/ChargeRegulator.php';
require_once $root . '/libs/UiTheme.php';
require_once $root . '/libs/EnergyManagerForecast.php';
require_once $root . '/libs/ChargingPlan.php';
require_once $root . '/libs/SemForecastV1.php';
$methods = [
    'LunaSessionTracker'=>['observe'],
    'LunaVehicleModel'=>['freshState','newSession','saveEntry','updateMeter','learn','learningEvidence'],
    'LunaChargePlanner'=>['parseForecast','expectedAcKwh'],
    'LunaChargeRegulator'=>['decide'],
    'LunaEnergyManagerForecast'=>['inspect','estimateAvailableKwh'],
    'LunaChargingPlan'=>['summarize'],
    'LunaSemForecastV1'=>['inspect','estimateAvailableKwh']
];
foreach ($methods as $class=>$names) {
    if (!class_exists($class)) throw new RuntimeException('Klasse fehlt: ' . $class);
    foreach ($names as $method) {
        if (!method_exists($class, $method)) throw new RuntimeException('Methode fehlt: ' . $class . '::' . $method);
    }
}
$shaFile=$root . '/docs/PACKAGE_SHA256_1_2_15.json';
if (is_file($shaFile)) {
    $manifest=json_decode((string)file_get_contents($shaFile),true,512,JSON_THROW_ON_ERROR);
    if (($manifest['version'] ?? '') !== '1.2.15' || ($manifest['build'] ?? 0) !== 21) throw new RuntimeException('SHA-Manifestversion falsch');
    foreach (($manifest['sha256'] ?? []) as $path=>$expected) {
        if (!is_file($root.'/'.$path) || !hash_equals($expected,hash_file('sha256',$root.'/'.$path))) {
            throw new RuntimeException('SHA256-Dateipruefung fehlgeschlagen: '.$path);
        }
    }
}
echo 'OK: SmartCharge v1.2.15, alle Dateien, Bibliotheken, Methoden, GUIDs, UI und Modulstruktur.' . PHP_EOL;
