<?php
declare(strict_types=1);
require_once __DIR__ . '/../libs/VehicleModel.php';
require_once __DIR__ . '/../libs/SessionTracker.php';
require_once __DIR__ . '/../libs/ChargeRegulator.php';
function must(bool $ok, string $test): void { if (!$ok) throw new RuntimeException('FEHLER: '.$test); echo 'OK: '.$test.PHP_EOL; }
function poll(array &$s, int $ts, string $status, ?float $kwh, bool $online=true, array $extras=[]): void {
    $d=array_replace([
        'connectorStatus'=>$status, 'chargerFresh'=>$online, 'chargerOffline'=>!$online,
        'chargerFault'=>false, 'connected'=>in_array($status,['charging','preparing','finishing','finished','suspendedev','suspendedevse'],true),
        'apiSessionId'=>'tx-full-01', 'meterKwh'=>$kwh, 'meterUpdated'=>$ts, 'rawUpdated'=>$ts,
        'wallboxW'=>$status==='charging'?4000.0:0.0, 'chargerEnable'=>true, 'capacityKwh'=>27.5,
    ],$extras);
    LunaSessionTracker::observe($s,$d,$ts,6.6,180,36);
}
$t=1796000000;
$state=LunaVehicleModel::freshState();
poll($state,$t,'charging',10.0);
$id=$state['active']['id'];
LunaVehicleModel::saveEntry($state['active'],['odoKm'=>15777,'socPct'=>89,'moment'=>'plug'],$t);
poll($state,$t+2100,'charging',13.35);
$estimate=LunaVehicleModel::estimate($state['active'],27.5,$state['learned']);
must($estimate['valid'] && $estimate['soc']===100.0,'SoC-Schaetzung erreicht 100 % mit bestaetigter AC-Energie');
// Charging despite 100% is not sufficient. No fixed timeout based on SoC alone.
poll($state,$t+2130,'charging',13.35);
must(empty($state['active']['chargeCompleteTs']),'100% waehrend eines aktiven Ladestatus ist noch NICHT fertig');
poll($state,$t+2250,'finishing',13.35);
$first=$state['active']['fullCandidateSince'];
must($first===$t+2250,'Frisches Finishing startet die 15-Minuten-Ueberpruefung');
poll($state,$first+899,'finishing',13.35);
must(empty($state['active']['chargeCompleteTs']),'Vor Ablauf von 15 Minuten keine Fertigmeldung');
// Symcon restart: State must be round-trip safe without losing candidate.
$state=json_decode(json_encode($state,JSON_THROW_ON_ERROR),true,512,JSON_THROW_ON_ERROR);
poll($state,$first+900,'finishing',13.35);
must(!empty($state['active']['chargeCompleteTs']) && $state['active']['actualEndSocPct']===100.0,
    'Nach 15 Minuten stabil: 100 % automatisch eingetragen');
must($state['active']['endSocSource']==='automatic_full', '100% als automatisch ABGELEITET statt gemessen gekennzeichnet');
must($state['active']['id']===$id && !$state['history'], 'Stecksitzung bleibt aktiv und wird nicht doppelt archiviert');
$cfg=['phases'=>1,'minA'=>6,'maxA'=>16,'vehicleAcW'=>6600,'capacityKwh'=>27.5,'batteryReservePct'=>35,'exportMarginW'=>250,'maxGridImportW'=>11000];
$d=['connected'=>true,'sensorsFresh'=>true,'chargerEnable'=>true,'pvW'=>6000,'gridW'=>-1000,'batW'=>0,'batSoc'=>60,'wallboxW'=>0,'smoothedSurplusW'=>3000];
$decision=LunaChargeRegulator::decide($state,$d,$cfg,null,$first+900);
must($decision['amps']===0 && str_contains($decision['reason'],'abgeschlossen'),'Automatisch abgeschlossene Ladung wird nicht wieder gestartet');
// Multiple subsequent completed polls must never create a second history entry.
poll($state,$first+960,'finishing',13.35);
must($state['active']['chargeCompleteTs']===$first+900 && count($state['history'])===0,'Fertigmeldung ist idempotent');
// Eventually unplug: once and only once persist with automatic 100%.
poll($state,$first+1000,'available',13.35);
poll($state,$first+1250,'available',13.35);
must($state['active']===null && count($state['history'])===1 && $state['history'][0]['actualEndSocPct']===100.0,
    'Abstecken archiviert eine Ladung mit 100% End-SoC');
poll($state,$first+1310,'available',13.35);
must(count($state['history'])===1,'Keine doppelte Archivierung');
// An inferred SoC cannot be used to train the car efficiency/driving model.
$withAutomated=LunaVehicleModel::learn($state['history'],null,27.5);
must($withAutomated['efficiencySamples']===0 && $withAutomated['drivingSamples']===0,
    'Abgeleitete 100% nicht als echten SoC-Messwert fuer Lernmodell verwenden');
// Resume charging while still plugged: reopen the current session, withdraw auto 100%.
$again=LunaVehicleModel::freshState();
poll($again,$t,'charging',10.0);
LunaVehicleModel::saveEntry($again['active'],['odoKm'=>15777,'socPct'=>89,'moment'=>'plug'],$t);
poll($again,$t+2100,'charging',13.35);
poll($again,$t+2200,'finishing',13.35);
poll($again,$t+3200,'finishing',13.35);
must(!empty($again['active']['chargeCompleteTs']),'Wiederholte Test-Volladung wurde erkannt');
poll($again,$t+3300,'charging',13.40);
must(empty($again['active']['chargeCompleteTs']) && $again['active']['actualEndSocPct']===null,
    'Erneuter Strombezug hebt automatische Fertigmeldung auf, keine falschen 100%');
must(count($again['history'])===0,'Keine neue Session beim Ladenachlauf');
// Negative: Only SmartCharge pause, or EVSE pause with estimated 100%, is NOT proof.
foreach ([['suspendedevse',false],['suspendedev',false]] as [$status,$enabled]) {
    $s=LunaVehicleModel::freshState();
    poll($s,$t,'charging',10.0);
    LunaVehicleModel::saveEntry($s['active'],['odoKm'=>15777,'socPct'=>89,'moment'=>'plug'],$t);
    poll($s,$t+2100,'charging',13.35);
    poll($s,$t+2200,$status,13.35,true,['chargerEnable'=>$enabled]);
    poll($s,$t+3300,$status,13.35,true,['chargerEnable'=>$enabled]);
    must(empty($s['active']['chargeCompleteTs']),"Status $status / enable false ist keine echte Vollmeldung");
}
// SuspendedEVSE is allowed only if SmartCharge itself issued an automatic STOP
// because the estimated target was 100%, never for ordinary PV or manual pauses.
$ownStop=LunaVehicleModel::freshState();
$ownStop['desiredSoc']=100.0;
poll($ownStop,$t,'charging',10.0);
LunaVehicleModel::saveEntry($ownStop['active'],['odoKm'=>15777,'socPct'=>89,'moment'=>'plug'],$t);
poll($ownStop,$t+2100,'charging',13.35);
$ownStop['reason']='Ladeziel erreicht (Auto-SoC geschaetzt)';
$ownStop['lastStopOrigin']='automatic';
$ownStop['lastCommandTarget']='stop';
poll($ownStop,$t+2200,'suspendedevse',13.35,true,['chargerEnable'=>false]);
poll($ownStop,$t+3200,'suspendedevse',13.35,true,['chargerEnable'=>false]);
must(($ownStop['active']['actualEndSocPct'] ?? null)===100.0 && !empty($ownStop['active']['chargeCompleteTs']),
  'Eigener automatischer 100%-Zielstopp kann nach 15 Minuten fertig werden');
$paused=LunaVehicleModel::freshState();
poll($paused,$t,'charging',10.0);
LunaVehicleModel::saveEntry($paused['active'],['odoKm'=>15777,'socPct'=>89,'moment'=>'plug'],$t);
poll($paused,$t+2100,'charging',13.35);
$paused['paused']=true;
poll($paused,$t+2200,'finishing',13.35);
poll($paused,$t+3300,'finishing',13.35);
must(empty($paused['active']['chargeCompleteTs']),'Manuelle Pause darf keine Vollmeldung erzeugen');
// No full mark if no vehicle reference, even if finishing many times.
$unknown=LunaVehicleModel::freshState();
poll($unknown,$t,'charging',10.0);
poll($unknown,$t+2100,'charging',13.35);
poll($unknown,$t+2200,'finishing',13.35);
poll($unknown,$t+3300,'finishing',13.35);
must(empty($unknown['active']['chargeCompleteTs']), 'Ohne bestaetigten Referenz-SoC keine 100%-Erfindung');
// Offline resets candidate: 12 min + outage + 4 min do not add to 16 min.
$gap=LunaVehicleModel::freshState();
poll($gap,$t,'charging',10.0);
LunaVehicleModel::saveEntry($gap['active'],['odoKm'=>15777,'socPct'=>89,'moment'=>'plug'],$t);
poll($gap,$t+2100,'charging',13.35);
poll($gap,$t+2200,'finishing',13.35);
poll($gap,$t+2920,'finishing',13.35);
poll($gap,$t+2950,'finishing',13.35,false);
poll($gap,$t+3200,'finishing',13.45); // new meter value after offline: recovery verified
must(empty($gap['active']['chargeCompleteTs']) && $gap['active']['fullCandidateSince']===$t+3200,
    'Offlinephase setzt 15-Minuten-Vollpruefung zurueck');
// Invalid meter must prevent automatic full.
$uncertain=LunaVehicleModel::freshState();
poll($uncertain,$t,'charging',10.0);
LunaVehicleModel::saveEntry($uncertain['active'],['odoKm'=>15777,'socPct'=>89,'moment'=>'plug'],$t);
poll($uncertain,$t+2100,'charging',13.35);
$uncertain['active']['meterUncertain']=true;
poll($uncertain,$t+2200,'finishing',13.35);
poll($uncertain,$t+3500,'finishing',13.35);
must(empty($uncertain['active']['chargeCompleteTs']), 'Ungueltige Messwerte duerfen kein automatisch dokumentiertes Voll erzeugen');
echo 'AUTO-VOLL-LADUNG: Alle Ablaeufe BESTANDEN'.PHP_EOL;
