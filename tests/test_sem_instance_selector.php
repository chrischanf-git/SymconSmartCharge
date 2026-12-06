<?php
declare(strict_types=1);
/** Regression: SEM instance ID must have a clickable Symcon selection dialog. */
require __DIR__ . '/mock_module.php';
$form = json_decode($m->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
$matches = [];
foreach ($form['elements'] as $element) {
    foreach (($element['items'] ?? []) as $control) {
        if (($control['name'] ?? '') === 'EnergyManagerInstanceID') $matches[] = $control;
    }
}
if (count($matches) !== 1) throw new RuntimeException('SEM Instanzauswahl fehlt oder mehrfach vorhanden');
$selector=$matches[0];
if ($selector['type'] !== 'SelectInstance') throw new RuntimeException('SEM-ID-Feld hat keinen Instanzwahl-Button');
if (isset($selector['minimum']) || isset($selector['maximum'])) throw new RuntimeException('Alte NumberSpinner-Parameter vorhanden');
if (isset($selector['validModules']) && $selector['validModules'] !== []) throw new RuntimeException('Unbekannte Modul-ID eingeschraenkt');
if (!array_key_exists('EnergyManagerInstanceID', $m->props) || $m->props['EnergyManagerInstanceID'] !== 0) {
    throw new RuntimeException('Die bisherige Integer-Eigenschaft muss bestehen bleiben und standardmaessig 0 sein');
}
$m->props['EnergyManagerInstanceID'] = 56789;
$formSaved = json_decode($m->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
if ($m->ReadPropertyInteger('EnergyManagerInstanceID') !== 56789 ||
    ($formSaved['elements'][0]['caption'] ?? '') === '') {
    throw new RuntimeException('Bisherige gespeicherte Instanz-ID nicht erhalten');
}
if ($m->ReadPropertyBoolean('LiveControl')) throw new RuntimeException('LiveControl wurde unerwartet aktiviert');
echo "OK: SEM-v1 SelectInstance vorhanden, Konfiguration kompatibel, keine neue Livefreigabe.\n";
