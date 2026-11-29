<?php
declare(strict_types=1);
require_once __DIR__ . '/../libs/EnergyManagerForecast.php';
require_once __DIR__ . '/../libs/ChargingPlan.php';
require_once __DIR__ . '/../libs/VehicleModel.php';
function expect(bool $ok, string $what): void { if (!$ok) throw new RuntimeException('FAIL: ' . $what); echo "OK: $what\n"; }
$hour = intdiv(time(), 3600) * 3600;
$now = $hour + 900;
$slots = [
    ['ts' => $hour, 'pvW' => 9000, 'houseW' => 1600, 'heatPumpW' => 600, 'batteryReserveW' => 700],
    ['ts' => $hour + 3600, 'pvW' => 7000, 'houseW' => 2000, 'heatPumpW' => 1000, 'evAvailableW' => 4200],
    ['ts' => $hour + 7200, 'pvW' => 2800, 'houseW' => 1200, 'heatPumpW' => 300, 'batteryReserveW' => 600],
    ['ts' => $hour + 10800, 'pvW' => 1000, 'houseW' => 1200, 'heatPumpW' => 100, 'batteryReserveW' => 0],
];
$doc = ['schema' => 'symcon.energy-hourly.v1', 'generatedAt' => $now-120,
    'houseIncludesHeatPump' => true, 'slots' => $slots];
$parsed = LunaEnergyManagerForecast::inspect(json_encode($doc), $now);
expect($parsed['valid'] && count($parsed['slots']) === 4, 'Symcon Stundenformat mit PV/Haus/WP/Batterie wird angenommen');
expect(abs($parsed['slots'][0]['evAvailableW']-6700)<0.01, 'Abzug Hausverbrauch und Batteriespeicherreserve genau einmal');
$forecast=LunaEnergyManagerForecast::estimateAvailableKwh($parsed['slots'], $now, $hour+10800, 3,6,16,6600);
// 0.75 h * 6.21 kW (9 A) + 1 h * 4.2 kW + 1 h unter 4.14 kW = 8.86 kWh
expect($forecast['kwh']!==null && abs($forecast['kwh']-8.86)<0.01, 'Stundenbasierter PV-Ladeplan mit 6-A-Startschwelle bei drei Phasen');
expect($forecast['coverage']===1.0,'Prognose deckt volle Abfahrtszeit ab');
$single=LunaEnergyManagerForecast::estimateAvailableKwh($parsed['slots'], $now, $hour+10800, 1,6,16,3600);
expect($single['kwh']!==null && $single['kwh']>$forecast['kwh']-5, 'Einphasige Mindestleistung wird getrennt berechnet');
$short=LunaEnergyManagerForecast::estimateAvailableKwh($parsed['slots'],$now,$hour+12*3600,3,6,16,6600);
expect($short['kwh']===null && $short['coverage']<0.9,'Weniger als 90 Prozent Abdeckung nicht hochrechnen');
$stale=$doc; $stale['generatedAt']=$now-7500;
expect(!LunaEnergyManagerForecast::inspect(json_encode($stale),$now)['valid'],'Veraltete Prognose wird nicht genutzt');
$badSchema=$doc; $badSchema['schema']='something-else';
expect(!LunaEnergyManagerForecast::inspect(json_encode($badSchema),$now)['valid'],'Unbekanntes Schema wird abgewiesen');
$badHouse=$doc; $badHouse['houseIncludesHeatPump']=false;
expect(!LunaEnergyManagerForecast::inspect(json_encode($badHouse),$now)['valid'],'Doppelte WP-Abrechnung nicht erlaubt');
$badBudget=$doc; $badBudget['slots'][0]['evAvailableW']=20000;
expect(!LunaEnergyManagerForecast::inspect(json_encode($badBudget),$now)['valid'],'Unplausible E-Auto PV-Zuweisung abgewiesen');
$dupe=$doc; $dupe['slots'][1]['ts']=$dupe['slots'][0]['ts'];
expect(!LunaEnergyManagerForecast::inspect(json_encode($dupe),$now)['valid'],'Doppelte Stunden abgewiesen');
$incomplete=$doc; unset($incomplete['slots'][0]['batteryReserveW']);
expect(!LunaEnergyManagerForecast::inspect(json_encode($incomplete),$now)['valid'],'Speicherreserve oder explizites Budget sind Pflicht');
$plan=LunaChargingPlan::summarize(9.0,8.86,$now,$hour+10800,3,16,6600,'Energiemanager','OK');
expect($plan['physicallyFeasible']===true && $plan['minGridAcKwh']>2,'Advisory: mit 25 Prozent PV-Unsicherheit verbleibt Netzanteil');
$tooShort=LunaChargingPlan::summarize(19,0,$now,$hour+3600,3,16,6600,'Keine','kein forecast');
expect($tooShort['physicallyFeasible']===false,'Unmögliches Ladeziel wird als solches markiert');
$missing=LunaChargingPlan::summarize(null,8.86,$now,$hour+3600,3,16,6600,'Energiemanager','OK');
expect($missing['minGridAcKwh']===null,'Ohne Auto-SoC keine erfundene Abfahrtsgarantie');
$a = LunaVehicleModel::newSession($hour-5*86400, 10, 'A');
LunaVehicleModel::saveEntry($a, ['odoKm'=>16000,'socPct'=>41, 'moment'=>'plug'], $hour-5*86400);
$a['unplugTs']=$hour-5*86400+3600;
$a['energyAcKwh']=6.0; $a['actualEndSocPct']=61;
$b = LunaVehicleModel::newSession($hour-2*86400, 20, 'B');
LunaVehicleModel::saveEntry($b, ['odoKm'=>16114,'socPct'=>19,'moment'=>'plug'], $hour-2*86400);
$evidence=LunaVehicleModel::learningEvidence([$a],$b,27.5);
$model=LunaVehicleModel::learn([$a],$b,27.5);
expect($evidence['drivingSamples']===$model['drivingSamples'] && $evidence['lastDrive']['km']===114,'Fahrverbrauchs-Beleg stimmt mit Lernalgorithmus ueberein');
expect(abs($evidence['lastDrive']['resultKwh100']-$model['consumption'])<0.01,'80/20-Mischung wird nachvollziehbar dokumentiert');
expect($evidence['efficiencySamples']===$model['efficiencySamples'],'Effizienz-Lernbelege stimmen mit Algorithmus ueberein');
echo "ENERGIEMANAGER-TESTS BESTANDEN\n";
