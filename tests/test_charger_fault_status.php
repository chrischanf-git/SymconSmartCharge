<?php
declare(strict_types=1);
/** Regressionstest: Charger-Status vs. Fahrzeugverbindung, ohne echte Symcon-Instanz. */
$GLOBALS['T_VALUES'] = [];
$GLOBALS['T_UPDATED'] = [];
$GLOBALS['T_IDENTS'] = [];
$GLOBALS['T_NEXT'] = 55000;
$GLOBALS['T_COMMANDS'] = [];
function IPS_SemaphoreEnter($key,$wait) {return true;}
function IPS_SemaphoreLeave($key) {return true;}
function IPS_ObjectExists($id) {return (int)$id === 25848;}
function IPS_GetObjectIDByIdent($ident,$parent) {return $GLOBALS['T_IDENTS'][$ident] ?? false;}
function IPS_VariableExists($id) {return array_key_exists((int)$id,$GLOBALS['T_VALUES']);}
function IPS_GetVariable($id) {return ['VariableUpdated'=>$GLOBALS['T_UPDATED'][(int)$id] ?? time()];}
function GetValue($id) {return $GLOBALS['T_VALUES'][(int)$id] ?? null;}
function IPS_LogMessage($who,$what) { }
function RequestAction($id,$value) {$GLOBALS['T_COMMANDS'][]=[$id,$value];}
class IPSModule {
    public int $InstanceID=14264;
    public array $props=[], $attrs=[], $ids=[];
    public array $payload=[];
    public function __construct() {$this->Create();}
    public function Create() {}
    public function ApplyChanges() {}
    public function RegisterPropertyInteger($n,$v) {$this->props[$n]=$v;}
    public function RegisterPropertyBoolean($n,$v) {$this->props[$n]=$v;}
    public function RegisterPropertyString($n,$v) {$this->props[$n]=$v;}
    public function RegisterAttributeString($n,$v) {$this->attrs[$n]=$v;}
    public function RegisterTimer($n,$i,$code) {}
    public function SetTimerInterval($n,$i) {}
    private function register($n,$default) {if(!isset($this->ids[$n])) {$id=++$GLOBALS['T_NEXT'];$this->ids[$n]=$id;$GLOBALS['T_VALUES'][$id]=$default;}}
    public function RegisterVariableInteger($n,$caption,$profile,$pos) {$this->register($n,0);}
    public function RegisterVariableFloat($n,$caption,$profile,$pos) {$this->register($n,0.0);}
    public function RegisterVariableBoolean($n,$caption,$profile,$pos) {$this->register($n,false);}
    public function RegisterVariableString($n,$caption,$profile,$pos) {$this->register($n,'');}
    public function ReadPropertyInteger($n) {return (int)$this->props[$n];}
    public function ReadPropertyBoolean($n) {return (bool)$this->props[$n];}
    public function ReadPropertyString($n) {return (string)$this->props[$n];}
    public function ReadAttributeString($n) {return $this->attrs[$n];}
    public function WriteAttributeString($n,$v) {$this->attrs[$n]=$v;}
    public function GetIDForIdent($n) {return $this->ids[$n];}
    public function SetValue($n,$v) {$GLOBALS['T_VALUES'][$this->ids[$n]]=$v;}
    public function EnableAction($n) {}
    public function SetVisualizationType($id) {}
    public function UpdateVisualizationValue($json) {$this->payload=json_decode($json,true,512,JSON_THROW_ON_ERROR);}
    public function SendDebug($id,$msg,$level) {throw new RuntimeException('TickFehler: '.$msg);}
}
require __DIR__.'/../SmartCharge/module.php';

function must($cond,$why): void {if (!$cond) throw new RuntimeException($why);}
$rawId=59001; $statusId=59002;
$GLOBALS['T_IDENTS']=['CA_LUNA_RAW'=>$rawId,'CA_LUNA_CONNECTOR_STATUS'=>$statusId];
$GLOBALS['T_VALUES'][$rawId]='{}';
$GLOBALS['T_VALUES'][$statusId]='Available';
$GLOBALS['T_UPDATED'][$rawId]=time();
$GLOBALS['T_UPDATED'][$statusId]=time();
$m=new LunaSmartCharge();
$m->ApplyChanges();
$p=$m->payload;
must($p['connected']===false && $p['chargerFresh']===true && $p['chargerFault']===false,'Available-Status falsch');
must(str_contains($p['reason'],'Kein Fahrzeug'), 'Kein Fahrzeug sollte Grund sein');

// Simuliere eine eingesteckte Ladung, dann wacklige Verbindung / Faulted.
$GLOBALS['T_VALUES'][$statusId]='Charging';
$m->Tick();
$before=json_decode($m->attrs['State'],true);
must($m->payload['connected']===true && $before['active']!==null,'Charging muss Sitzung starten');
$activeId=$before['active']['id'];
foreach (['Faulted','Faultet','Faulted: Connector','Error'] as $errorStatus) {
    $GLOBALS['T_VALUES'][$statusId]=$errorStatus;
    $GLOBALS['T_UPDATED'][$rawId]=time();
    $m->Tick();
    $p=$m->payload;
    must($p['connected']===false && $p['chargerFault']===true && $p['chargerFresh']===true,
        "$errorStatus wurde nicht als aktuelle Stoerung erkannt");
    must($p['targetCurrent']===0 && str_contains($p['reason'],'Stoerung'),
        "$errorStatus: fehlende sichere Sperr-Entscheidung");
    $state=json_decode($m->attrs['State'],true);
    must($state['active']!==null && $state['active']['id']===$activeId && !$state['history'],
        "$errorStatus: laufende Sitzung zu frueh als Abstecken gespeichert");
}
// Ein einziges Available ist nach Faulted NICHT sicher. Mehrere unabhaengige
// RAW-Polls und mindestens 180 s stabile Trennung sind erforderlich.
$GLOBALS['T_VALUES'][$statusId]='Available';
$m->Tick();
$after=json_decode($m->attrs['State'],true);
must($after['active']!==null && count($after['history'])===0, 'Available einmalig darf nicht sofort beenden');
$after['disconnectCandidateSince']=time()-200;
$after['disconnectCandidateRawTs']=time()-40;
$m->attrs['State']=json_encode($after);
$GLOBALS['T_UPDATED'][$rawId]=time();
$m->Tick();
$after=json_decode($m->attrs['State'],true);
must($after['active']===null && count($after['history'])===1, 'Erst bestaetigtes Available archiviert die alte Sitzung');

// 'Unavailable' ist KEIN klares 'nicht angesteckt'. Anzeige unterscheidet das.
$GLOBALS['T_VALUES'][$statusId]='Unavailable';
$m->Tick();
must($m->payload['connected']===false && $m->payload['chargerFault']===false &&
    $m->payload['connectorStatus']==='unavailable','Unavailable falsch transportiert');

// Alte RAW-Daten duerfen niemals als aktuelle Fehler-/Verbindungsinfo gelten.
$GLOBALS['T_VALUES'][$statusId]='Faulted';
$GLOBALS['T_UPDATED'][$rawId]=time()-1000;
$m->Tick();
must($m->payload['chargerFresh']===false && $m->payload['chargerFault']===true &&
    $m->payload['chargerFaultFresh']===true,
    'Frisch gemeldeter Faulted muss auch bei altem RAW sichtbar sein');
must($m->payload['targetCurrent']===0,'Veraltete RAW-Daten duerfen keine Ladung starten');
// Erst wenn auch der Connector-Status alt ist, ist die Stoerung nur historisch.
$GLOBALS['T_UPDATED'][$statusId]=time()-1000;
$m->Tick();
must($m->payload['chargerFaultFresh']===false && $m->payload['chargerFresh']===false,
    'Veralteter RAW+Connector-Status darf keine aktuelle Stoerung vortaeuschen');
must(count($GLOBALS['T_COMMANDS'])===0,'Ein Status-Szenario hat einen realen RequestAction-Befehl ausgeloest');

echo "CHARGER STATUS: Faulted/Faultet, Fehlergrund, keine Freigabe, Sitzungs-Erhalt, Available-Entprellung, Unavailable, separate Statusaktualitaet, stale, 0 API-Befehle OK\n";
