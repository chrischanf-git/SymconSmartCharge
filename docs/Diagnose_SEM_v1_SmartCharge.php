<?php
/**
 * SmartCharge x SEM-v1 Diagnose - NUR LESEN.
 * Verwendet die bereits in Symcon gespeicherten Ergebnisse; ruft NICHT SEM_GetForecast()
 * und keinerlei Charge-Amps-Steuerung auf.
 */
declare(strict_types=1);

$controllerId = 14264; // Bestehende SmartCharge-Instanz; bei Bedarf anpassen
if (!IPS_InstanceExists($controllerId)) {
    echo 'Instanz #' . $controllerId . " nicht gefunden\n";
    return;
}
$c = json_decode((string)IPS_GetConfiguration($controllerId), true);
if (!is_array($c)) $c = [];

function semDiagValue(int $parent, string $ident): string
{
    $id = @IPS_GetObjectIDByIdent($ident, $parent);
    if ($id === false || !IPS_VariableExists($id)) return '(noch keine Variable)';
    $v = GetValue((int)$id);
    if (is_bool($v)) return $v ? 'Ja' : 'Nein';
    return is_scalar($v) ? (string)$v : '(kein Skalar)';
}

echo "=== LUNA SMARTCHARGE - SEM-v1 DIAGNOSE (LESEND) ===\n";
echo 'Controller: ' . $controllerId . "\n";
echo 'SEM Instanz-ID: ' . ($c['EnergyManagerInstanceID'] ?? 0) . "\n";
echo 'Consumer-ID: ' . ($c['EnergyManagerConsumerId'] ?? 'unbekannt') . "\n";
echo 'SEM_GetForecast vorhanden: ' . (function_exists('SEM_GetForecast') ? 'JA' : 'NEIN') . "\n";
echo 'SEM Instanz vorhanden: ' . (IPS_InstanceExists((int)($c['EnergyManagerInstanceID'] ?? 0)) ? 'JA' : 'NEIN') . "\n";
echo 'Verwendung zur Planung aktiv: ' . (!empty($c['EnergyManagerUseForPlanning']) ? 'JA' : 'NEIN') . "\n";
echo 'Mindestabdeckung: ' . ($c['EnergyManagerRequiredCoveragePct'] ?? 95) . "%\n";
echo 'DWD-Fallback ForecastJsonID: ' . ($c['ForecastJsonID'] ?? 0) . "\n\n";
foreach (['EnergyManagerStatus', 'EnergyManagerEvKwh', 'EnergyManagerCoverage',
          'EnergyManagerSnapshot', 'ForecastSource', 'PlanPreview', 'Simulation'] as $ident) {
    echo $ident . ': ' . semDiagValue($controllerId, $ident) . "\n";
}
echo "\nDie Diagnose ruft keine SEM-Funktion auf und sendet keinerlei Wallbox-Befehle.\n";
