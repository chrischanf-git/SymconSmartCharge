<?php
declare(strict_types=1);
/**
 * SmartCharge v1.2.12: Testet Konfiguration + Aktionen NUR LESEND.
 * Als separates PHP-Skript in IP-Symcon ausfuehren.
 * KEINE RequestAction(), KEINE Aenderung von Variablen oder Modulattributen.
 */
$controllerId = 14264;
$requiredLive = ['LiveControl','CurrentControlVerified','HardwareProtectionConfirmed','PhasesVerified'];
function scLiveLine(string $label, string $value): void {
    echo str_pad($label, 32) . $value . "\n";
}
function scLiveProbeVariable(int $id, string $name, bool $isAction, int $maxAge): void {
    if ($id <= 0 || !IPS_VariableExists($id)) {
        scLiveLine($name, 'FEHLT');
        return;
    }
    $v=IPS_GetVariable($id);
    $age=max(0,time()-(int)($v['VariableUpdated']??0));
    $custom=(int)($v['VariableCustomAction']??0);
    $std=(int)($v['VariableAction']??0);
    $action=$custom>1 || ($custom===0 && $std>0);
    $value=GetValue($id);
    if (is_string($value) && strlen($value)>90) $value=substr($value,0,90).'...';
    $suffix=$isAction ? ' | Aktion='.($action?'JA':'NEIN').' | Skript='.$custom : '';
    scLiveLine($name, '#'.$id.' | Alter='.$age.' s'.($maxAge>0&&$age>$maxAge?' [ZU ALT]':'').
        $suffix.' | Wert='.str_replace(["\n","\r"],' ',(string)$value));
}

scLiveLine('==== LUNA SMARTCHARGE LIVE ====', '(nur lesen)');
if (!IPS_InstanceExists($controllerId)) {
    scLiveLine('SmartCharge Instanz', '#'.$controllerId.' NICHT GEFUNDEN');
    return;
}
scLiveLine('SmartCharge Instanz', '#'.$controllerId);
$cfg=json_decode(IPS_GetConfiguration($controllerId),true);
if (!is_array($cfg)) {
    scLiveLine('Konfiguration', 'nicht lesbar');
    return;
}
foreach ($requiredLive as $key) {
    scLiveLine($key, !empty($cfg[$key])?'EIN':'AUS');
}
foreach (['LunaParentID','Phases','MaxCurrentA','VehicleAcMaxW','MaxGridImportW','MaxDataAgeS','CommandIntervalS'] as $key) {
    scLiveLine($key,(string)($cfg[$key]??'nicht zugeordnet'));
}
$parent=(int)($cfg['LunaParentID']??0);
if ($parent>0 && IPS_ObjectExists($parent)) {
    foreach ([
        'CA_LUNA_RAW'=>[false,210],
        'CA_LUNA_CP_STATUS'=>[false,210],
        'CA_LUNA_CONNECTOR_STATUS'=>[false,210],
        'CA_LUNA_ENABLE'=>[true,0],
        'CA_LUNA_MAX_CURRENT'=>[true,0],
        'CA_LUNA_POWER_KW'=>[false,0],
    ] as $ident=>$check) {
        $id=@IPS_GetObjectIDByIdent($ident,$parent);
        scLiveProbeVariable($id === false ? 0 : (int)$id,$ident,$check[0],$check[1]);
    }
} else {
    scLiveLine('LunaParentID', 'Kategorie nicht gefunden');
}
foreach (['GridPowerID'=>90,'PvPowerID'=>180,'BatterySocID'=>210,'BatteryPowerID'=>210] as $prop=>$maxAge) {
    scLiveProbeVariable((int)($cfg[$prop]??0),$prop,false,$maxAge);
}
foreach (['LiveControlStatus','LastWallboxCommand','Simulation','Reason','SessionSyncStatus'] as $ident) {
    $id=@IPS_GetObjectIDByIdent($ident,$controllerId);
    if ($id !== false && IPS_VariableExists($id)) {
        scLiveLine($ident,(string)GetValue($id));
    }
}
scLiveLine('Sicherheitshinweis', 'Bei Cloud-Ausfall kann eine bereits gestartete Ladung weiterlaufen.');
scLiveLine('Sicherheitshinweis', 'Dieses Skript sendet KEINE Ladebefehle und prueft KEINE elektrische Anlage.');
