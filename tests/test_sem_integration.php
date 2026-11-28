<?php
declare(strict_types=1);
$GLOBALS['SEM_FAKE_RESPONSE'] = '';
$GLOBALS['SEM_CALLS'] = 0;
function SEM_GetForecast($id, $consumer): string
{
    ++$GLOBALS['SEM_CALLS'];
    if ((int)$id !== 10001 || $consumer !== 'smartcharge-main') {
        throw new RuntimeException('ungenaue Verbraucherzuordnung');
    }
    return $GLOBALS['SEM_FAKE_RESPONSE'];
}
require __DIR__ . '/mock_module.php';

// The mock's preexisting tests always remain valid with the new SEM function unused.
$now = time();
$start = $now - 60;
$rows = [];
for ($i=0; $i<4; $i++) {
    $a = $start + $i*3600;
    $rows[] = ['startTs'=>$a,'endTs'=>$a+3600,'pvW'=>10500,'houseW'=>1400,
        'storageChargeW'=>1200,'storageNeedWh'=>1000,'otherFlexibleW'=>100,
        'safetyMarginW'=>300,'availableFlexibleW'=>7500,'availableFlexibleWh'=>7500,
        'valid'=>true,'quality'=>'estimated','issues'=>[]];
}
$sem = ['schemaVersion'=>1,'producer'=>'SymconEnergyManager','forecastId'=>'test-forecast-001',
    'generatedAt'=>$now-30,'validUntil'=>$now+900,'timezone'=>'Europe/Berlin',
    'consumerId'=>'smartcharge-main','status'=>'ok','budgetKind'=>'advisory',
    'houseScope'=>'excluding_managed_flexible_and_storage',
    'storagePolicy'=>'pv_charge_priority_no_flex_discharge','isExample'=>false,
    'horizonStart'=>$start,'horizonEnd'=>$start+4*3600,'issues'=>[],'slots'=>$rows];
$GLOBALS['SEM_FAKE_RESPONSE'] = json_encode($sem);
$m->props['EnergyManagerInstanceID']=10001;
$m->props['EnergyManagerConsumerId']='smartcharge-main';
$m->props['EnergyManagerUseForPlanning']=true;
$m->props['EnergyManagerRequiredCoveragePct']=95;
$state=json_decode($m->attrs['State'],true);
$state['departureAuto']=false;
$state['departure']=$now+3*3600;
$m->attrs['State']=json_encode($state);
$before=$GLOBALS['SEM_CALLS'];
$m->GetDashboardData();
$m->GetVisualizationTile();
if ($GLOBALS['SEM_CALLS']!==$before) throw new RuntimeException('Getter wurde ausserhalb Tick ausgeloest');
$m->Tick();
if ($GLOBALS['SEM_CALLS']!==$before+1) throw new RuntimeException('Getter muss exakt einmal pro Tick erfolgen');
$payload=json_decode($m->GetDashboardData(),true);
if ($GLOBALS['SEM_CALLS']!==$before+1) throw new RuntimeException('GetDashboardData ruft den SEM Getter doppelt auf');
if ($payload['forecastSource']!=='SEM-v1' || !$payload['energyManager']['valid'] ||
    $payload['energyManager']['forecastId']!=='test-forecast-001' ||
    $payload['energyManager']['availableKwh'] <= 0) {
    throw new RuntimeException('SEM-v1-Snapshot nicht als Planungsquelle angekommen');
}
$cached=$m->attrs['SEMForecastCache'];
$m->Tick();
if ($GLOBALS['SEM_CALLS']!==$before+2 || $m->attrs['SEMForecastCache']!==$cached) {
    throw new RuntimeException('Unveraenderter SEM-Snapshot wurde erneut als Attribut gespeichert');
}
if ($payload['isLive'] || GetValue($m->variableIds['Simulation'])!==true) {
    throw new RuntimeException('SEM darf die Livefreigaben nicht umgehen');
}
if (GetValue($m->variableIds['ForecastSource'])!=='SEM-v1') {
    throw new RuntimeException('Prognosequelle nicht im Symcon-Objektbaum');
}
// Set a real-looking DWD fallback series in the expected gross-PV structure.
$dwID=59122;
$hour=intdiv($now,3600)*3600;
$dwdSlots=[];
for ($i=0;$i<8;$i++) $dwdSlots[]=['ts'=>$hour+$i*3600,'pvW'=>8000];
$GLOBALS['MOCK_VALUES'][$dwID]=json_encode(['slots'=>$dwdSlots]);
$m->props['ForecastJsonID']=$dwID;
// bad consumerId may never use SEM data; falls back to separate DWD path.
$bad=$sem;$bad['consumerId']='another-consumer';
$GLOBALS['SEM_FAKE_RESPONSE']=json_encode($bad);
$m->Tick();
$fail=json_decode($m->GetDashboardData(),true);
if ($fail['energyManager']['valid'] || $fail['forecastSource']!=='DWD (Ersatzprognose)' ||
    !str_contains($fail['energyManager']['status'],'consumerId')) {
    throw new RuntimeException('Falsche Consumer-ID hat nicht sicher zum Fallback gefuehrt');
}
// SEM example snapshots are blocked even if their numbers look useful.
$example=$sem;$example['isExample']=true;
$GLOBALS['SEM_FAKE_RESPONSE']=json_encode($example);
$m->Tick();
$blocked=json_decode($m->GetDashboardData(),true);
if ($blocked['forecastSource']!=='DWD (Ersatzprognose)' ||
    !str_contains($blocked['energyManager']['status'],'Beispieldaten')) {
    throw new RuntimeException('SEM Beispiel durfte nicht fuer Planung genutzt werden');
}
// The new SEM source requires an additional, independent live verification.
$GLOBALS['SEM_FAKE_RESPONSE']=json_encode($sem);
foreach (['LiveControl','CurrentControlVerified','HardwareProtectionConfirmed',
          'PhasesVerified','EnergyManagerControlVerified'] as $p) $m->props[$p]=true;
$m->props['MaxGridImportW']=11000;
$m->props['SEMControlVerified']=false;
$m->Tick();
if (json_decode($m->GetDashboardData(),true)['isLive']) {
    throw new RuntimeException('Neue SEM-Quelle nicht vor LiveControl zusaetzlich gesperrt');
}
$m->props['SEMControlVerified']=true;
if (!json_decode($m->GetDashboardData(),true)['isLive']) {
    throw new RuntimeException('SEP Freigabe nicht wirksam (nur Mock, niemals an Hardware)');
}
$m->props['LiveControl']=false;
// With no active plan, preexisting DWD is still used; old legacy source is not mixed with SEM.
$m->props['EnergyManagerUseForPlanning']=false;
$readOnly=json_decode($m->GetDashboardData(),true);
if ($readOnly['forecastSource']==='SEM-v1' || !$readOnly['energyManager']['valid']) {
    throw new RuntimeException('Read-only SEM Diagnostics vs Planungsauswahl nicht getrennt');
}
echo "SEM v1 MODULINTEGRATION: readonly tick, caching, fallback, consumer, live gate PASSED\n";
