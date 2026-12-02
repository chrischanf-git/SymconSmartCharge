<?php
declare(strict_types=1);
/**
 * SmartCharge 1.2.12 LIVE control regression tests.
 * Commands are recorded in-memory; never calls a Charge Amps API.
 */
$GLOBALS['TC_VALUES'] = [];
$GLOBALS['TC_META'] = [];
$GLOBALS['TC_IDS'] = [];
$GLOBALS['TC_COMMANDS'] = [];
$GLOBALS['TC_NEXT'] = 80000;
$GLOBALS['TC_RETURN_FALSE'] = false;
function IPS_SemaphoreEnter($s,$w){return true;}
function IPS_SemaphoreLeave($s){return true;}
function IPS_ObjectExists($i){return $i === 25848;}
function IPS_GetObjectIDByIdent($ident,$parent){return $GLOBALS['TC_IDS'][$ident] ?? false;}
function IPS_VariableExists($id){return array_key_exists($id,$GLOBALS['TC_VALUES']);}
function GetValue($id){return $GLOBALS['TC_VALUES'][$id] ?? null;}
function IPS_GetVariable($id){return $GLOBALS['TC_META'][$id] ?? ['VariableUpdated'=>time()];}
function IPS_LogMessage($a,$b){}
function RequestAction($id,$value){
    $GLOBALS['TC_COMMANDS'][]=['id'=>$id,'value'=>$value];
    if ($GLOBALS['TC_RETURN_FALSE']) return false;
    $GLOBALS['TC_VALUES'][$id]=$value;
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
    private function reg($n,$v){if(isset($this->ids[$n]))return;$i=++$GLOBALS['TC_NEXT'];$this->ids[$n]=$i;$GLOBALS['TC_VALUES'][$i]=$v;}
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
    public function SetValue($n,$v){$GLOBALS['TC_VALUES'][$this->ids[$n]]=$v;}
    public function EnableAction($n){}
    public function SetVisualizationType($n){}
    public function UpdateVisualizationValue($json){$this->payload=json_decode($json,true,512,JSON_THROW_ON_ERROR);}
    public function SendDebug($a,$b,$c){throw new RuntimeException("Tick error: $b");}
}
require dirname(__DIR__).'/SmartCharge/module.php';
function must($condition,$text){if (!$condition) throw new RuntimeException($text);}
function varMock(string $ident, $value, int $updated, int $customAction=0): int {
    $id=++$GLOBALS['TC_NEXT'];$GLOBALS['TC_IDS'][$ident]=$id;
    $GLOBALS['TC_VALUES'][$id]=$value;
    $GLOBALS['TC_META'][$id]=[
        'VariableUpdated'=>$updated, 'VariableAction'=>0,
        'VariableCustomAction'=>$customAction,
    ];
    return $id;
}
function stateSet(LunaSmartCharge $m, array $parts): void {
    $s=json_decode($m->attrs['State'],true,512,JSON_THROW_ON_ERROR);
    foreach($parts as $k=>$v)$s[$k]=$v;
    $m->attrs['State']=json_encode($s);
}
function stateGet(LunaSmartCharge $m): array {return json_decode($m->attrs['State'],true,512,JSON_THROW_ON_ERROR);}

$now=time();
$raw=varMock('CA_LUNA_RAW','{"charger":"ok"}',$now-65);
$conn=varMock('CA_LUNA_CONNECTOR_STATUS','Preparing',$now-10);
$cp=varMock('CA_LUNA_CP_STATUS','Available',$now-10);
$power=varMock('CA_LUNA_POWER_KW',0.0,$now-10);
$meter=varMock('CA_LUNA_TOTAL_KWH',0.2,$now-10);
$sess=varMock('CA_LUNA_SESSION_ID','SESSION-TEST-1',$now-10);
$on=varMock('CA_LUNA_ENABLE',false,$now-10,12864);
$cur=varMock('CA_LUNA_MAX_CURRENT',6,$now-10,12864);
$pv=varMock('PV',7000,$now-10);
$grid=varMock('GRID',1800,$now-10);
$soc=varMock('BATSOC',82,$now-10);
$bat=varMock('BATPOWER',0,$now-10);
$m=new LunaSmartCharge();
$m->props['PvPowerID']=$pv;
$m->props['GridPowerID']=$grid;
$m->props['BatterySocID']=$soc;
$m->props['BatteryPowerID']=$bat;
$m->props['MaxGridImportW']=11000;
stateSet($m,['mode'=>'now','departureAuto'=>false,'departure'=>$now+3600]);
// 1. No opt-in: start/stop and current commands must be blocked.
$m->Tick();
must(count($GLOBALS['TC_COMMANDS'])===0,'Dry-run unexpectedly sent a real action');
must(!$m->payload['isLive'] && str_contains($m->payload['liveStatus'],'LiveControl'),'No clear live gate diagnostics');
echo "OK: Simulation sends no physical commands\n";

// 2. Individual verification flags are ALL required.
$m->props['LiveControl']=true;
$m->props['CurrentControlVerified']=true;
$m->props['PhasesVerified']=true;
$m->Tick();
must(!$m->payload['isLive'] && count($GLOBALS['TC_COMMANDS'])===0,'Missing hardware confirmation ignored');
$m->props['HardwareProtectionConfirmed']=true;
must($m->GetDashboardData() !== '' ,'Dashboard read-only payload failed');

// 3. No action registered on either actuator => blocked, not a local SetValue.
$GLOBALS['TC_META'][$cur]['VariableCustomAction']=0;
$GLOBALS['TC_META'][$on]['VariableCustomAction']=0;
$GLOBALS['TC_META'][$raw]['VariableUpdated']=$now-45;
$m->Tick();
must(str_contains($m->payload['liveStatus'],'Aktion') && count($GLOBALS['TC_COMMANDS'])===0,'Missing action allowed');
$GLOBALS['TC_META'][$cur]['VariableCustomAction']=12864;
$GLOBALS['TC_META'][$on]['VariableCustomAction']=12864;
echo "OK: Missing action blocks actuator commands\n";

// 4. Two independent valid RAW polls after re-arm. Repeated UI render is NOT a poll.
$m->Tick();
must(count($GLOBALS['TC_COMMANDS'])===0,'One fresh RAW poll triggered a start');
$GLOBALS['TC_META'][$raw]['VariableUpdated']=$now-30;
$m->Tick();
must(count($GLOBALS['TC_COMMANDS'])===1,'Second distinct RAW poll did not set current');
must($GLOBALS['TC_COMMANDS'][0]['id']===$cur && $GLOBALS['TC_COMMANDS'][0]['value']===9,
    'Current action should be limited to 9 A for 6.6 kW / 3 phases');
$st=stateGet($m);
must(($st['livePending']['kind']??'')==='current','Current action not marked as pending');
$m->Tick();
must(count($GLOBALS['TC_COMMANDS'])===1,'Optimistic current value caused premature enable');

// 5. Confirm new RAW reading; only then can 'Enable' be issued.
$GLOBALS['TC_META'][$raw]['VariableUpdated']=$now-20;
$m->Tick();
must(count($GLOBALS['TC_COMMANDS'])===1 && empty(stateGet($m)['livePending']),'New poll did not acknowledge set-current');
stateSet($m,['lastCommandTs'=>$now-180]);
$m->Tick();
must(count($GLOBALS['TC_COMMANDS'])===2,'Confirmed current did not start charger');
must($GLOBALS['TC_COMMANDS'][1]['id']===$on && $GLOBALS['TC_COMMANDS'][1]['value']===true,
    'Wrong enable action');
$GLOBALS['TC_META'][$raw]['VariableUpdated']=$now-10;
$m->Tick();
must(empty(stateGet($m)['livePending']),'Enable confirmation did not complete');
must(str_contains($m->payload['liveStatus'],'Regler aktiv'),'Live status should identify real regulator state');
echo "OK: Current first, wait for a new RAW poll, then real Enable\n";

// 6. Manual UI pause is prioritized over 120 sec normal cloud command interval.
$m->RequestAction('UI',json_encode(['action'=>'pause','data'=>['value'=>true]]));
must(count($GLOBALS['TC_COMMANDS'])===3,'Manual pause did not send immediate stop');
must($GLOBALS['TC_COMMANDS'][2]['id']===$on && $GLOBALS['TC_COMMANDS'][2]['value']===false,'Pause did not send false');
$m->Tick();
must(count($GLOBALS['TC_COMMANDS'])===3,'Duplicate stop during pending ack');
echo "OK: UI pause immediately issues the Stop action and avoids duplicates\n";

// 7. Offline: no phantom stop or start. Wallbox can physically continue charging.
$GLOBALS['TC_VALUES'][$on]=true;
$GLOBALS['TC_VALUES'][$cp]='Offline';
$GLOBALS['TC_META'][$cp]['VariableUpdated']=$now;
$GLOBALS['TC_META'][$raw]['VariableUpdated']=$now;
$m->Tick();
must(count($GLOBALS['TC_COMMANDS'])===3 && str_contains($m->payload['liveStatus'],'offline'),
    'Offline must not send cloud commands');
echo "OK: Offline status does not imply remote stopping\n";

// 8. New live snapshot but stale grid meter => stop while cloud reachable.
$GLOBALS['TC_VALUES'][$cp]='Available';
$GLOBALS['TC_META'][$grid]['VariableUpdated']=$now-130;
$GLOBALS['TC_META'][$raw]['VariableUpdated']=$now;
$GLOBALS['TC_VALUES'][$conn]='Charging';
stateSet($m,['lastCommandTs'=>$now-180, 'livePending'=>null,'liveCommandFault'=>'']);
$m->Tick();
must(count($GLOBALS['TC_COMMANDS'])===4 && $GLOBALS['TC_COMMANDS'][3]['id']===$on && $GLOBALS['TC_COMMANDS'][3]['value']===false,
    'Stale GRID must cause stop while Luna reachable');
must($m->payload['targetCurrent']===0 && !$m->payload['controlFresh'],'Unsafe live command after stale GRID');
echo "OK: Stale grid data triggers stop, not an unsafe start\n";

// 9. Turning live off must not send a surprising wallbox command.
$m->props['LiveControl']=false;
$GLOBALS['TC_VALUES'][$on]=true;
$m->Tick();
must(count($GLOBALS['TC_COMMANDS'])===4 && $m->payload['isLive']===false,
    'Disabling live must not secretly send an actuator command');
echo "OK: Switching control off sends no hidden command\n";

// 10. Stop requires ENABLE action only. Missing current action must not block it.
$m->props['LiveControl']=true;
$GLOBALS['TC_VALUES'][$cp]='Available';
$GLOBALS['TC_VALUES'][$on]=true;
$GLOBALS['TC_META'][$grid]['VariableUpdated']=$now;
$GLOBALS['TC_META'][$cur]['VariableCustomAction']=0;
stateSet($m,['paused'=>true,'lastCommandTs'=>$now-180,'livePending'=>null]);
$m->Tick();
must(count($GLOBALS['TC_COMMANDS'])===5 && $GLOBALS['TC_COMMANDS'][4]['id']===$on
    && $GLOBALS['TC_COMMANDS'][4]['value']===false,'Missing current action must not block STOP');
echo "OK: Emergency pause needs only the enable action\n";

// 11. RequestAction returning false must be reported and latched; no blind retries.
$m->props['LiveControl']=false;
$m->Tick(); // Deliberate disarm clears previous pending state.
$m->props['LiveControl']=true;
$GLOBALS['TC_META'][$cur]['VariableCustomAction']=12864;
$GLOBALS['TC_VALUES'][$on]=false;
$GLOBALS['TC_VALUES'][$cur]=6;
$GLOBALS['TC_VALUES'][$conn]='Preparing';
$GLOBALS['TC_META'][$grid]['VariableUpdated']=$now;
$GLOBALS['TC_META'][$raw]['VariableUpdated']=$now-30;
stateSet($m,['paused'=>false,'lastCommandTs'=>$now-180]);
$m->Tick(); // Poll 1: no action.
$GLOBALS['TC_META'][$raw]['VariableUpdated']=$now-10;
$GLOBALS['TC_RETURN_FALSE']=true;
$m->Tick(); // Poll 2: current request returns false.
$atFailure=count($GLOBALS['TC_COMMANDS']);
$st=stateGet($m);
must(!empty($st['liveCommandFault']) && !empty($st['lastCommandError']), 'Failed RequestAction not latched');
$GLOBALS['TC_RETURN_FALSE']=false;
$m->Tick();
must(count($GLOBALS['TC_COMMANDS'])===$atFailure, 'Controller retried failed current command without operator rearm');
echo "OK: Failed action is latched and blocks automatic blind retries\n";

echo "LIVE WALLBOX CONTROLLER: ALL IN-MEMORY TESTS PASSED (NO REAL LUNA CONNECTED)\n";
