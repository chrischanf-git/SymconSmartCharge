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

function must(bool $ok,string $msg): void {if (!$ok) throw new RuntimeException($msg);}
$raw=59001;$connector=59002;$cp=59003;$meter=59004;$sid=59005;$power=59006;
$GLOBALS['T_IDENTS']=['CA_LUNA_RAW'=>$raw,'CA_LUNA_CONNECTOR_STATUS'=>$connector,
    'CA_LUNA_CP_STATUS'=>$cp,'CA_LUNA_TOTAL_KWH'=>$meter,'CA_LUNA_SESSION_ID'=>$sid,
    'CA_LUNA_POWER_KW'=>$power];
$now=time();
foreach ([$raw=>$now,$connector=>$now,$cp=>$now,$meter=>$now,$sid=>$now,$power=>$now] as $id=>$ts) $GLOBALS['T_UPDATED'][$id]=$ts;
$GLOBALS['T_VALUES'][$raw]='{"connectorStatuses":[{}]}';
$GLOBALS['T_VALUES'][$connector]='Charging';
$GLOBALS['T_VALUES'][$cp]='online';
$GLOBALS['T_VALUES'][$meter]=9.0;
$GLOBALS['T_VALUES'][$sid]='tx-home-123';
$GLOBALS['T_VALUES'][$power]=4.3;
$m=new LunaSmartCharge();$m->ApplyChanges();
$state=json_decode($m->attrs['State'],true,512,JSON_THROW_ON_ERROR);
must($state['active']!==null && $state['active']['apiSessionId']==='tx-home-123','Start-ID wird persistiert');
$id=$state['active']['id'];
// The cloud meter moves by 1.3 kWh, with a plausible timestamp span.
$state['active']['meterLastTs']=$now-1000;
$m->attrs['State']=json_encode($state);
$GLOBALS['T_VALUES'][$meter]=10.3;$m->Tick();
$state=json_decode($m->attrs['State'],true,512,JSON_THROW_ON_ERROR);
must(abs($state['active']['energyAcKwh']-1.3)<.001,'1.3 kWh initial');
// CP offline even though last connector status still says Charging.
$GLOBALS['T_VALUES'][$cp]='offline';$GLOBALS['T_UPDATED'][$cp]=time();
$m->Tick();
$state=json_decode($m->attrs['State'],true,512,JSON_THROW_ON_ERROR);
must($m->payload['chargerOffline'] && !$m->payload['chargerFresh'],'CP offline is detected with recent RAW');
must($state['active']['id']===$id && $state['sessionSync']==='offline','Plug session survives cloud dropout');
must(abs($state['active']['energyAcKwh']-1.3)<.001,'Offline does not extrapolate kWh');
// After reconnect the cloud meter finally includes the previously invisible 2 kWh.
$state['active']['meterLastTs']=$now-1300;
$state['sessionOfflineSince']=$now-600;
$m->attrs['State']=json_encode($state);
$GLOBALS['T_VALUES'][$cp]='online';$GLOBALS['T_UPDATED'][$cp]=time();
$GLOBALS['T_VALUES'][$meter]=12.3;$GLOBALS['T_UPDATED'][$meter]=time();
$m->Tick();
$state=json_decode($m->attrs['State'],true,512,JSON_THROW_ON_ERROR);
must($state['active']['id']===$id && !$state['history'],'No duplicated or reset charging session');
must(abs($state['active']['energyAcKwh']-3.3)<.001,'2.0 kWh post-outage added to existing 1.3');
must($m->payload['sessionSync']==='recovered' && abs($m->payload['sessionLastRecoveredKwh']-2.0)<.001,'UI receives resumed kWh and quality status');
must(($GLOBALS['T_VALUES'][$m->ids['SessionSyncStatus']]??'')==='recovered','Diagnostic string variable updated');
// A SAME-ID counter reset is ambiguous: UI retains the last confirmed SoC
// and kWh but the charging planner must not treat that stale SoC as verified.
$state['active']['socAnchorPct']=40.0;
$state['active']['socAnchorMoment']='plug';
$state['active']['anchorEnergyKwh']=0.0;
$state['active']['meterLastTs']=$now-1200;
$m->attrs['State']=json_encode($state);
$GLOBALS['T_VALUES'][$meter]=0.25;$GLOBALS['T_UPDATED'][$meter]=time();
$m->Tick();
$unsafe=$m->payload;
$state=json_decode($m->attrs['State'],true,512,JSON_THROW_ON_ERROR);
must(!$state['active']['meterValid'] && abs($state['active']['energyAcKwh']-3.3)<.001,
    'Unknown same-ID counter reset keeps last confirmed 3.3 kWh');
must(!empty($unsafe['estimate']['stale']) && !empty($unsafe['estimate']['valid']),
    'UI SoC remains as explicitly stale last-known estimate');
must($unsafe['neededAcKwh']===null,
    'Planning may not trust the display-only stale SoC');
must(count($GLOBALS['T_COMMANDS'])===0,'No real charge commands emitted during test');
echo "SESSION MODULE: Offline CP, stable session, cloud meter catch-up, Symcon variables, 0 cloud/charge writes OK\n";
