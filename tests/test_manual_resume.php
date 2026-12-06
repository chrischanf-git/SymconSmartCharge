<?php
declare(strict_types=1);
/**
 * SmartCharge 1.2.13: regression for manual Pause -> Fortsetzen.
 * Pure in-memory Symcon stub; NO requests to real charge controller.
 */
$GLOBALS['RM_VALUES'] = [];
$GLOBALS['RM_META'] = [];
$GLOBALS['RM_IDS'] = [];
$GLOBALS['RM_CMDS'] = [];
$GLOBALS['RM_NEXT'] = 81000;
function IPS_SemaphoreEnter($s,$w){return true;}
function IPS_SemaphoreLeave($s){return true;}
function IPS_ObjectExists($i){return $i === 25848;}
function IPS_GetObjectIDByIdent($ident,$parent){return $GLOBALS['RM_IDS'][$ident] ?? false;}
function IPS_VariableExists($id){return array_key_exists($id, $GLOBALS['RM_VALUES']);}
function GetValue($id){return $GLOBALS['RM_VALUES'][$id] ?? null;}
function IPS_GetVariable($id){return $GLOBALS['RM_META'][$id] ?? ['VariableUpdated'=>time()];}
function IPS_LogMessage($a,$b){}
function RequestAction($id,$value){
    $GLOBALS['RM_CMDS'][]=['id'=>$id,'value'=>$value];
    $GLOBALS['RM_VALUES'][$id]=$value; // optimistic script echo, acknowledgement still needs a NEW RAW poll
    return true;
}
class IPSModule{
    public int $InstanceID=14264;
    public array $props=[],$attrs=[],$ids=[],$payload=[];
    public function __construct(){$this->Create();}
    public function Create(){}
    public function ApplyChanges(){}
    public function RegisterPropertyInteger($n,$v){$this->props[$n]=$v;}
    public function RegisterPropertyBoolean($n,$v){$this->props[$n]=$v;}
    public function RegisterPropertyString($n,$v){$this->props[$n]=$v;}
    public function RegisterAttributeString($n,$v){$this->attrs[$n]=$v;}
    public function RegisterTimer($n,$v,$t){}
    public function SetTimerInterval($n,$v){}
    private function reg($n,$v){if(isset($this->ids[$n]))return;$i=++$GLOBALS['RM_NEXT'];$this->ids[$n]=$i;$GLOBALS['RM_VALUES'][$i]=$v;}
    public function RegisterVariableString($n,$c,$p,$i){$this->reg($n,'');}
    public function RegisterVariableBoolean($n,$c,$p,$i){$this->reg($n,false);}
    public function RegisterVariableInteger($n,$c,$p,$i){$this->reg($n,0);}
    public function RegisterVariableFloat($n,$c,$p,$i){$this->reg($n,0.0);}
    public function ReadPropertyInteger($n){return (int)$this->props[$n];}
    public function ReadPropertyBoolean($n){return (bool)$this->props[$n];}
    public function ReadPropertyString($n){return (string)$this->props[$n];}
    public function ReadAttributeString($n){return (string)$this->attrs[$n];}
    public function WriteAttributeString($n,$v){$this->attrs[$n]=$v;}
    public function GetIDForIdent($n){return $this->ids[$n];}
    public function SetValue($n,$v){$GLOBALS['RM_VALUES'][$this->ids[$n]]=$v;}
    public function EnableAction($n){}
    public function SetVisualizationType($n){}
    public function UpdateVisualizationValue($json){$this->payload=json_decode($json,true,512,JSON_THROW_ON_ERROR);}
    public function SendDebug($a,$b,$c){throw new RuntimeException("Tick error: $b");}
}
require dirname(__DIR__).'/SmartCharge/module.php';
function must($yes,string $why): void {if(!$yes)throw new RuntimeException($why);}
function newVar(string $ident,$value,int $updated,int $action=0): int {
    $id=++$GLOBALS['RM_NEXT'];$GLOBALS['RM_IDS'][$ident]=$id;
    $GLOBALS['RM_VALUES'][$id]=$value;
    $GLOBALS['RM_META'][$id]=[
        'VariableUpdated'=>$updated,'VariableCustomAction'=>$action,'VariableAction'=>0
    ];
    return $id;
}
function stateSetR(LunaSmartCharge $m,array $fields): void {
    $s=json_decode($m->attrs['State'],true,512,JSON_THROW_ON_ERROR);
    foreach($fields as $k=>$v)$s[$k]=$v;
    $m->attrs['State']=json_encode($s,JSON_THROW_ON_ERROR);
}
function stateGetR(LunaSmartCharge $m): array {return json_decode($m->attrs['State'],true,512,JSON_THROW_ON_ERROR);}
/** @return array{0:LunaSmartCharge,1:array<string,int>} */
function setupR(string $mode='now',int $pvW=7500,int $gridW=1400): array {
    $GLOBALS['RM_VALUES']=[];$GLOBALS['RM_META']=[];$GLOBALS['RM_IDS']=[];$GLOBALS['RM_CMDS']=[];
    $now=time();
    $ids=[];
    $ids['raw']=newVar('CA_LUNA_RAW','{"charger":"ok"}',$now-15);
    $ids['conn']=newVar('CA_LUNA_CONNECTOR_STATUS','Charging',$now-10);
    $ids['cp']=newVar('CA_LUNA_CP_STATUS','Available',$now-10);
    $ids['power']=newVar('CA_LUNA_POWER_KW',2.4,$now-10);
    $ids['meter']=newVar('CA_LUNA_TOTAL_KWH',0.2,$now-10);
    $ids['session']=newVar('CA_LUNA_SESSION_ID','SESSION-R',$now-10);
    $ids['on']=newVar('CA_LUNA_ENABLE',true,$now-10,12864);
    $ids['cur']=newVar('CA_LUNA_MAX_CURRENT',9,$now-10,12864);
    $ids['pv']=newVar('PV',$pvW,$now-10);
    $ids['grid']=newVar('GRID',$gridW,$now-10);
    $ids['soc']=newVar('SOC',82,$now-10);
    $ids['bat']=newVar('BAT',0,$now-10);
    $m=new LunaSmartCharge();
    foreach(['PvPowerID'=>'pv','GridPowerID'=>'grid','BatterySocID'=>'soc','BatteryPowerID'=>'bat'] as $prop=>$k)$m->props[$prop]=$ids[$k];
    $m->props['MaxGridImportW']=11000;
    foreach(['LiveControl','CurrentControlVerified','HardwareProtectionConfirmed','PhasesVerified'] as $k)$m->props[$k]=true;
    stateSetR($m,['mode'=>$mode,'departureAuto'=>false,'departure'=>$now+4*3600,
        'healthyControlPolls'=>2,'lastHealthyRawTs'=>$now-15,'lastCommandTs'=>$now-600]);
    return [$m,$ids];
}
function actionR(LunaSmartCharge $m,bool $paused): void {
    $m->RequestAction('UI',json_encode(['action'=>'pause','data'=>['value'=>$paused]]));
}
function mustCommandR(int $nth,int $id,$value,string $label): void {
    $x=$GLOBALS['RM_CMDS'][$nth] ?? null;
    must($x!==null && $x['id']===$id && $x['value']===$value, $label.' got='.json_encode($x));
}

// 1. Reproduce the problem: 120s cloud throttle used to block a manual Resume.
[$m,$i]=setupR();
actionR($m,true);
mustCommandR(0,$i['on'],false,'Pause must call ENABLE=false');
must(stateGetR($m)['lastStopOrigin']==='manual','Manual STOP must be marked');
// Only a subsequent RAW poll can acknowledge the stop.
actionR($m,false);
must(count($GLOBALS['RM_CMDS'])===1,'Resume must not override unconfirmed STOP without newer RAW');
$GLOBALS['RM_META'][$i['raw']]['VariableUpdated']=time()-2;
$GLOBALS['RM_VALUES'][$i['conn']]='SuspendedEVSE';
actionR($m,false); // no duplicate button request; explicit request remains queued
mustCommandR(1,$i['on'],true,'Manual resume should issue ENABLE=true after STOP confirmation');
must((stateGetR($m)['resumeRequestedAt']??1)===0,'Successful start clears manual intent');
echo "OK: Pause -> RAW-ack -> Fortsetzen issues CA_LUNA_ENABLE=true without artificial 120s delay\n";

// 2. Manual resume from SMART must not be blocked by PV 3-minute anti-cycle.
[$m,$i]=setupR('smart', 7000,-5400);
actionR($m,true);
mustCommandR(0,$i['on'],false,'Smart manual pause must stop');
$GLOBALS['RM_META'][$i['raw']]['VariableUpdated']=time()-2;
$GLOBALS['RM_VALUES'][$i['conn']]='SuspendedEVSE';
$GLOBALS['RM_VALUES'][$i['power']]=0.0;
actionR($m,false);
must(count($GLOBALS['RM_CMDS'])===2,'SMART resume must issue current or ENABLE without 3-minute hold');
must((stateGetR($m)['reason']??'')!=='PV-Ladepause: 3 Minuten Mindestruhe', 'Manual pause must bypass automatic PV hold');
if ($GLOBALS['RM_CMDS'][1]['id']===$i['cur']) {
    // When the PV planner lowers current, current must be confirmed first.
    must(($GLOBALS['RM_CMDS'][1]['value']??0)>=6,'Current on resume must be >=6A');
    $previous=count($GLOBALS['RM_CMDS']);
    $m->Tick();must(count($GLOBALS['RM_CMDS'])===$previous,'Current update must not immediately enable');
    $GLOBALS['RM_META'][$i['raw']]['VariableUpdated']=time()-1;
    $m->Tick();
    mustCommandR(2,$i['on'],true,'SMART resume should start after new current confirmation');
} else {
    mustCommandR(1,$i['on'],true,'SMART resume with matching current should enable');
}
echo "OK: Manual resume in SMART with enough PV skips *manual* anti-cycle only, while respecting current verification\n";

// 3. SMART without PV must NOT grant current merely because user clicked Resume.
[$m,$i]=setupR('smart',0,2000);
actionR($m,true);
$GLOBALS['RM_META'][$i['raw']]['VariableUpdated']=time()-2;
$GLOBALS['RM_VALUES'][$i['conn']]='SuspendedEVSE';
actionR($m,false);
must(count($GLOBALS['RM_CMDS'])===1,'No PV in SMART: no ENABLE=true');
must(str_contains($m->payload['liveStatus'],'Fortsetzen angefordert'), 'UI should explain why a resume waits for PV');
echo "OK: No unsafe forced start when SMART does not allow PV charging\n";

// 4. Faulted or physically Available are NOT evidence of a safe plugged state.
foreach(['Faulted','Available'] as $status) {
    [$m,$i]=setupR();
    actionR($m,true);
    $GLOBALS['RM_META'][$i['raw']]['VariableUpdated']=time()-2;
    $GLOBALS['RM_VALUES'][$i['conn']]=$status;
    actionR($m,false);
    must(count($GLOBALS['RM_CMDS'])===1,'Must NOT re-enable a wallbox when '.$status);
}
echo "OK: Faulted and Available block a manual resume pending a safe connected status\n";

// 5. Missing live permission can never be bypassed by the manual Resume request.
[$m,$i]=setupR();
actionR($m,true);
$m->props['LiveControl']=false;
$GLOBALS['RM_META'][$i['raw']]['VariableUpdated']=time()-2;
actionR($m,false);
must(count($GLOBALS['RM_CMDS'])===1,'LiveControl=false must block resume commands');
echo "OK: Live gate stays mandatory\n";

// 6. The native Symcon variable action must behave exactly like the UI.
[$m,$i]=setupR();
$m->RequestAction('Paused',true);
mustCommandR(0,$i['on'],false,'Native Paused=true must stop');
$GLOBALS['RM_META'][$i['raw']]['VariableUpdated']=time()-2;
$GLOBALS['RM_VALUES'][$i['conn']]='SuspendedEVSE';
$m->RequestAction('Paused',false);
mustCommandR(1,$i['on'],true,'Native Paused=false must resume');
echo "OK: Native IP-Symcon Paused variable action resumes through ENABLE=true\n";

// 7. A real AUTOMATIC PV stop must retain the 180-second anti-cycling hold.
[$m,$i]=setupR('smart',0,2000);
$m->Tick(); // 0A decision and currently enabled -> automatic STOP.
mustCommandR(0,$i['on'],false,'Missing PV should automatically stop');
must(stateGetR($m)['lastStopOrigin']==='automatic','Automatic STOP was not marked');
$GLOBALS['RM_META'][$i['raw']]['VariableUpdated']=time()-2;
$GLOBALS['RM_VALUES'][$i['conn']]='SuspendedEVSE';
$GLOBALS['RM_VALUES'][$i['power']]=0.0;
$GLOBALS['RM_VALUES'][$i['pv']]=7500;
$GLOBALS['RM_VALUES'][$i['grid']]=-5400;
stateSetR($m,['surplusEmaW'=>5000, 'surplusPositiveTicks'=>2]);
$m->Tick();
must(count($GLOBALS['RM_CMDS'])===1,'Automatic PV restart bypassed 180-second hold');
must((stateGetR($m)['reason']??'')==='PV-Ladepause: 3 Minuten Mindestruhe', 'PV pause reason should be preserved');
echo "OK: Automatic PV pauses keep the 3-minute anti-cycle safety hold\n";

echo "MANUAL RESUME: ALL MOCK TESTS PASSED (NO WALLBOX CONNECTED)\n";
