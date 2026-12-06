<?php
declare(strict_types=1);
/**
 * SmartCharge 1.2.13 – nur lesende Diagnose von Pause/Fortsetzen.
 * Als separates PHP-Skript in IP-Symcon ausfuehren. KEINE Steuerbefehle!
 */
$controller = 14264;
$lunaParent = 25848;

function scPrint(string $label, string $value): void
{
    echo str_pad($label, 32) . $value . PHP_EOL;
}
function scReadIdent(int $parent, string $ident): void
{
    if (!IPS_ObjectExists($parent)) {
        scPrint($ident, 'Kategorie fehlt');
        return;
    }
    $id = @IPS_GetObjectIDByIdent($ident, $parent);
    if ($id === false || !IPS_VariableExists((int)$id)) {
        scPrint($ident, 'nicht vorhanden');
        return;
    }
    $id=(int)$id;
    $info=IPS_GetVariable($id);
    $age=time()-(int)($info['VariableUpdated'] ?? 0);
    $value=GetValue($id);
    if (is_bool($value)) $value=$value ? 'TRUE' : 'FALSE';
    elseif (is_scalar($value)) $value=(string)$value;
    else $value='[nicht skalar]';
    if (strlen($value) > 160) $value=substr($value, 0, 157).'...';
    $action=(int)($info['VariableCustomAction'] ?? 0);
    $standard=(int)($info['VariableAction'] ?? 0);
    $label="#{$id}: {$value} | Alter {$age}s";
    if ($ident==='CA_LUNA_ENABLE' || $ident==='CA_LUNA_MAX_CURRENT') {
        $label.=" | CustomAction={$action}, Action={$standard}";
    }
    scPrint($ident, $label);
}

echo '=== LUNA SMARTCHARGE: PAUSE / FORTSETZEN (NUR LESEN) ==='.PHP_EOL;
echo 'Zeit: '.date('Y-m-d H:i:s').PHP_EOL;
if (!IPS_InstanceExists($controller)) {
    scPrint('SmartCharge', 'Instanz '.$controller.' existiert nicht');
    return;
}
$inst=IPS_GetInstance($controller);
scPrint('SmartCharge', '#'.$controller.' | Status '.(string)($inst['InstanceStatus'] ?? '?'));
foreach (['Paused','Mode','TargetCurrent','Reason','LiveControlStatus','LastWallboxCommand','DataQuality','Simulation'] as $ident) {
    scReadIdent($controller, $ident);
}
try {
    $settings = json_decode((string)IPS_GetConfiguration($controller), true, 512, JSON_THROW_ON_ERROR);
    foreach (['LiveControl','CurrentControlVerified','HardwareProtectionConfirmed','PhasesVerified'] as $name) {
        scPrint($name, !empty($settings[$name]) ? 'JA' : 'NEIN');
    }
    foreach (['Phases','MaxCurrentA','VehicleAcMaxW','MaxGridImportW','CommandIntervalS'] as $name) {
        scPrint($name, (string)($settings[$name] ?? '-'));
    }
    $lunaParent = (int)($settings['LunaParentID'] ?? $lunaParent);
} catch (Throwable $e) {
    scPrint('Instanzkonfiguration', 'nicht auswertbar: '.$e->getMessage());
}
scPrint('Luna Kategorie', (string)$lunaParent);
foreach (['CA_LUNA_CONNECTOR_STATUS','CA_LUNA_CP_STATUS','CA_LUNA_ENABLE','CA_LUNA_MAX_CURRENT','CA_LUNA_RAW'] as $ident) {
    scReadIdent($lunaParent, $ident);
}
echo PHP_EOL.'BEURTEILUNG: Nur ein aktueller, sicher verbundener Luna-Status und gueltige Messwerte '.PHP_EOL;
echo 'erlauben die Live-Freigabe. Bei Pause=FALSE, ENABLE=FALSE den Text von '.PHP_EOL;
echo 'LiveControlStatus und Reason beachten. Das Skript sendet KEINE Befehle.'.PHP_EOL;
