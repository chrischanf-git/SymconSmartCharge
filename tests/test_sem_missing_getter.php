<?php
declare(strict_types=1);
ob_start();
require __DIR__ . '/mock_module.php';
ob_end_clean();
if (function_exists('SEM_GetForecast')) throw new RuntimeException('Dieser Test benoetigt einen nicht installierten SEM-Getter');
$m=$GLOBALS['TEST_MAIN'];
$m->props['EnergyManagerInstanceID']=10001;
$m->props['EnergyManagerConsumerId']='smartcharge-main';
$m->props['EnergyManagerUseForPlanning']=true;
$m->Tick();
$p=json_decode($m->GetDashboardData(),true);
if (empty($p['energyManager']['configured']) || $p['energyManager']['valid'] ||
    strpos($p['energyManager']['status'],'SEM_GetForecast')===false || $p['forecastSource']==='SEM-v1') {
    throw new RuntimeException('Fehlender Getter wurde nicht sicher behandelt');
}
if (!GetValue($m->variableIds['Simulation'])) throw new RuntimeException('Live faelschlich aktiviert');
echo "SEM MISSING PROVIDER: fallback, status, simulation OK\n";
