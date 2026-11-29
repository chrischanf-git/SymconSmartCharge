<?php
/**
 * SmartCharge 1.2.5 - Energiemanager-Konfigurationsdiagnose (nur lesend).
 * In IP-Symcon als Skript ausfuehren. Keine Modifikationen, keine Wallboxbefehle.
 */
declare(strict_types=1);
$instanceID = 14264;
if (!IPS_InstanceExists($instanceID)) {
    echo "SmartCharge Instanz $instanceID nicht vorhanden.\n";
    return;
}
$config = json_decode(IPS_GetConfiguration($instanceID), true);
if (!is_array($config)) {
    echo "Konfiguration konnte nicht gelesen werden.\n";
    return;
}
echo "=== LUNA SMARTCHARGE v1.2.5 | ENERGIEMANAGER ===\n";
echo 'Instanz: ' . $instanceID . "\n";
echo 'DWD-Prognosevariable: ' . ($config['ForecastJsonID'] ?? '-') . "\n";
echo 'Energiemanager-JSON Variable: ' . ($config['EnergyManagerForecastJsonID'] ?? '-') . "\n";
echo 'Energiemanager in Regelplanung: ' . (!empty($config['EnergyManagerUseForPlanning']) ? 'AN' : 'AUS (nur Beobachtung)') . "\n";
echo 'Zusaetzliche Live-Freigabe: ' . (!empty($config['EnergyManagerControlVerified']) ? 'AN' : 'AUS') . "\n";
echo 'LiveControl: ' . (!empty($config['LiveControl']) ? 'AN' : 'AUS') . "\n";
foreach (['EnergyManagerStatus', 'EnergyManagerEvKwh', 'PlanPreview', 'DataQuality', 'Reason'] as $ident) {
    $id = @IPS_GetObjectIDByIdent($ident, $instanceID);
    $v = $id !== false && IPS_VariableExists($id) ? GetValue($id) : 'Variable fehlt (Modulupdate pruefen)';
    echo $ident . ': ' . (is_scalar($v) ? (string)$v : '[kein Einzelwert]') . "\n";
}
echo "Nur lesend. Keine Befehle gesendet.\n";
