<?php
declare(strict_types=1);
require_once __DIR__ . '/../libs/VehicleModel.php';
require_once __DIR__ . '/../libs/SessionTracker.php';
function ok(bool $v, string $what): void {if (!$v) throw new RuntimeException($what);echo 'OK: '.$what.PHP_EOL;}
function reading(array &$s,int $ts,string $status,?float $kwh,string $id,bool $fresh=true,array $extra=[]): void {
    $d = array_replace([
        'connectorStatus' => $status, 'chargerFresh'=>$fresh, 'chargerOffline'=>!$fresh,
        'chargerFault'=>false,'connected'=>in_array($status,['charging','preparing','suspendedev','suspendedevse'],true),
        'apiSessionId'=>$id,'meterKwh'=>$kwh,'meterUpdated'=>$ts,'rawUpdated'=>$ts,
        'wallboxW'=>($status==='charging'?4600.0:0.0), 'capacityKwh'=>27.5,
    ],$extra);
    LunaSessionTracker::observe($s,$d,$ts,6.6,180,36);
}
function kwh(array $s): float {return (float)($s['active']['energyAcKwh']??-1.0);}
$t=1795900000;
$s=LunaVehicleModel::freshState();
reading($s,$t,'charging',11.0,'tx-100');
$id=$s['active']['id'];
LunaVehicleModel::saveEntry($s['active'], ['odoKm'=>3554,'socPct'=>35.0,'moment'=>'plug'],$t);
reading($s,$t+1200,'charging',12.5,'tx-100');
ok(abs(kwh($s)-1.5)<0.001 && $s['active']['meterValid'],'Initiale AC-kWh werden addiert');
// Going offline while the wallbox keeps physically charging does not end anything.
reading($s,$t+1300,'charging',12.5,'tx-100',false);
ok($s['active']['id']===$id && count($s['history'])===0 && $s['sessionSync']==='offline','Offline trennt die Ladesitzung NICHT');
// Emulate a module restart: persist and reload exactly as IP-Symcon does.
$s=json_decode(json_encode($s),true,512,JSON_THROW_ON_ERROR);
reading($s,$t+3700,'charging',16.0,'tx-100',true);
ok($s['active']['id']===$id && abs(kwh($s)-5.0)<.001,'Gleiche Session-ID: 3,5 kWh aus der Offlinezeit nachtragen');
ok($s['sessionSync']==='recovered' && abs($s['sessionLastRecoveredKwh']-3.5)<.001,'Reconciliation markiert nachgetragenen Delta-Wert');
ok(LunaVehicleModel::estimate($s['active'],27.5,$s['learned'])['valid'],'Fahrzeug-SoC nach Wiederverbindung weiterhin vorhanden');
// A single Available before the next consistent Charging poll must not finalize.
reading($s,$t+3720,'available',16.0,'tx-100');
ok($s['active']['id']===$id && !$s['history'] && $s['disconnectCandidatePolls']===1,'Einmaliges Available archiviert nicht');
reading($s,$t+3750,'charging',16.05,'tx-100');
ok($s['active']['id']===$id && !$s['disconnectCandidateSince'] && abs(kwh($s)-5.05)<.001,'Charging nach Available setzt dieselbe Sitzung fort');
// Another changed transaction (e.g., OCPP/cloud restart) with per-session meter reset.
reading($s,$t+4050,'charging',0.35,'tx-101');
ok(count($s['active']['apiSessionIds'])===2 && $s['active']['apiSessionIds'][1]==='tx-101','Mehrere API-Session-IDs werden einer Steckperiode zugeordnet');
ok(abs(kwh($s)-5.40)<.001 && $s['active']['meterValid'],'Zaehlerreset bei neuer API-ID wird als plausible neue Teil-Session gebucht');
reading($s,$t+4350,'charging',0.85,'tx-101');
ok(abs(kwh($s)-5.90)<.001,'Nach Sessionwechsel zaehlt die Energie weiter');
// A clearly implausible spike must not be added and must not replace the reference.
reading($s,$t+4380,'charging',70.85,'tx-101');
ok(abs(kwh($s)-5.90)<.001 && !$s['active']['meterValid'] && abs($s['active']['meterLastKwh']-.85)<.001,'Cloud-Spike wird verworfen und letzte Referenz behalten');
reading($s,$t+4650,'charging',1.15,'tx-101');
ok(abs(kwh($s)-6.20)<.001 && $s['active']['meterValid'],'Nach Ausreisser wird bei plausibler Messung wieder sauber synchronisiert');
// A genuine Available lasting >=180s with independent raw updates archives only once.
reading($s,$t+4710,'available',1.15,'tx-101');
reading($s,$t+4740,'available',1.15,'tx-101');
ok($s['active']!==null && count($s['history'])===0,'Mehrere kurze Available-Meldungen beenden die Sitzung noch nicht');
reading($s,$t+4891,'available',1.15,'tx-101');
ok($s['active']===null && count($s['history'])===1 && abs($s['history'][0]['energyAcKwh']-6.2)<.001,'Dauerhaftes Available schliesst mit 6,20 kWh und ohne Duplikat');
ok($s['history'][0]['apiSessionIds']===['tx-100','tx-101'],'Beide Cloud IDs in der Historie');
reading($s,$t+5000,'available',1.15,'tx-101');
ok(count($s['history'])===1,'Kein doppeltes Archivieren bei weiteren Available-Meldungen');
// An interrupted session without an updated meter value remains pending.
$p=LunaVehicleModel::freshState();
reading($p,$t,'charging',20.0,'tx-P');
reading($p,$t+200,'charging',20.5,'tx-P',false);
reading($p,$t+800,'charging',20.5,'tx-P',true,['meterUpdated'=>$t]);
ok($p['sessionSync']==='waiting' && abs(kwh($p))<0.001,'Kein gefaelschtes Cloud-Nachtragen ohne frischen Meterwert');
reading($p,$t+850,'charging',20.0,'tx-P',true);
ok($p['sessionSync']==='waiting' && abs(kwh($p))<0.001,'Auch ein neu geschriebenes aber unveraendertes Cloud-Meter beweist kein Nachtragen');
// A meter variable updated after the offline START but long before the new
// RAW response is still stale; never treat it as the recovered counter.
reading($p,$t+900,'charging',21.2,'tx-P',true,['meterUpdated'=>$t+250]);
ok($p['sessionSync']==='waiting' && abs(kwh($p))<0.001,'Alter Zwischenwert aus Offline-Phase zaehlt nicht als neuer Cloud-Nachtrag');
reading($p,$t+990,'charging',21.5,'tx-P',true);
ok($p['sessionSync']==='recovered' && abs(kwh($p)-1.5)<0.001,'Erst neuer Cloud-Zaehlerstand nach Wiederverbindung wird nachgetragen');
// A parking pause >36h with a continuously online charger is not a cloud gap.
$park=LunaVehicleModel::freshState();
reading($park,$t,'charging',30.0,'tx-PARK');
reading($park,$t+37*3600,'suspendedev',30.0,'tx-PARK');
reading($park,$t+37*3600+600,'charging',30.3,'tx-PARK');
ok($park['active']['meterValid'] && abs(kwh($park)-0.3)<0.001,'Lange Online-Ladepause ist keine Cloud-Unterbrechung');
// A confirmed unplug without a refreshed meter must keep its quality warning.
$lost=LunaVehicleModel::freshState();
reading($lost,$t,'charging',70.0,'tx-L');
reading($lost,$t+100,'charging',70.0,'tx-L',false);
reading($lost,$t+600,'available',70.0,'tx-L',true,['meterUpdated'=>$t]);
reading($lost,$t+800,'available',70.0,'tx-L',true,['meterUpdated'=>$t]);
ok($lost['active']===null && count($lost['history'])===1
    && !$lost['history'][0]['meterValid'] && $lost['sessionSync']==='uncertain',
    'Abgesteckte Sitzung ohne aktualisierten Cloud-Zaehler wird als unvollstaendig archiviert');
// Same-ID reset cannot be safely accounted for. Keep previous measured energy.
$q=LunaVehicleModel::freshState();
reading($q,$t,'charging',4.0,'tx-Q');
reading($q,$t+1500,'charging',5.0,'tx-Q');
reading($q,$t+1800,'charging',5.0,'tx-Q',false);
reading($q,$t+2100,'charging',0.2,'tx-Q',true);
ok(!$q['active']['meterValid'] && abs(kwh($q)-1.0)<.001 && $q['sessionSync']==='uncertain','Unklarer Reset: alte kWh bleiben, Qualitaet als unsicher markiert');
// After a very long blackout, do not silently merge possible vehicle changes.
$g=LunaVehicleModel::freshState();
reading($g,$t,'charging',2.0,'tx-G');
reading($g,$t+100,'charging',2.0,'tx-G',false);
reading($g,$t+37*3600,'charging',2.0,'tx-G',false);
reading($g,$t+38*3600,'charging',9.0,'tx-G',true);
ok(!$g['active']['meterValid'] && abs(kwh($g))<.001 && $g['sessionSync']==='uncertain','Lange Offline-Luecke wird NICHT als sichere Energie erfunden');
echo "SESSION RECOVERY TESTS BESTANDEN\n";
