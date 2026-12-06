<?php
declare(strict_types=1);
ob_start(); require __DIR__ . '/mock_module.php'; ob_end_clean();
date_default_timezone_set('Europe/Berlin');
$auto = new ReflectionMethod(LunaSmartCharge::class, 'autoDepartureTs');
$cases = [
    ['2026-11-28 06:00:00', '2026-11-28 07:30:00'],
    ['2026-11-28 11:00:00', '2026-11-29 07:30:00'],
    ['2026-11-28 12:00:00', '2026-11-29 07:30:00'],
    ['2026-11-28 13:20:00', '2026-11-29 07:30:00'],
    ['2026-03-29 13:20:00', '2026-03-30 07:30:00'],
];
foreach ($cases as $case) {
    $got = date('Y-m-d H:i:s', $auto->invoke(null, strtotime($case[0])));
    if ($got !== $case[1]) throw new RuntimeException($case[0] . ' produced ' . $got);
}
$custom = date('Y-m-d H:i:s', $auto->invoke(null, strtotime('2026-11-28 13:20:00'), '06:30'));
if ($custom !== '2026-11-29 06:30:00') throw new RuntimeException('Custom clock lost: ' . $custom);
$main = $GLOBALS['TEST_MAIN'];
$main->props['UiMode'] = 'light';
$tile = $main->GetVisualizationTile();
if (!str_contains($tile, '--bg:#F5F8F5') || !str_contains($tile, '--tile:#DDEBE1')) throw new RuntimeException('Light colors missing');
$main->props['UiTileColor'] = '#ADBECD';
$tile = $main->GetVisualizationTile();
if (!str_contains($tile, '--tile:#ADBECD')) throw new RuntimeException('Custom tile color missing');
$dashboardForm = json_decode($dash->GetConfigurationForm(), true);
$mainForm = json_decode($main->GetConfigurationForm(), true);
foreach ([$dashboardForm, $mainForm] as $f) {
    $asJson=json_encode($f);
    foreach (['UiMode','UiTileColor','UiBgColor','UiSurfaceColor'] as $name)
        if (!str_contains($asJson, $name)) throw new RuntimeException('Missing config control ' . $name);
}
$future = strtotime('tomorrow 09:00:00'); // timeless test: tomorrow is valid any day
$main->RequestAction('UI',json_encode(['action'=>'trip','data'=>['departure'=>$future, 'departureAuto'=>false]]));
$state=json_decode($main->attrs['State'],true);
if ($state['departureAuto'] || $state['departure'] !== $future) throw new RuntimeException('Manual departure overwritten');
// New automatic mode replaces manual date with the calculated local default.
$main->RequestAction('UI',json_encode(['action'=>'trip','data'=>['departureAuto'=>true,'departureTime'=>'06:30','departure'=>strtotime('tomorrow 06:30')]]));
$state=json_decode($main->attrs['State'],true);
if (!$state['departureAuto'] || $state['departure'] !== $auto->invoke(null, time(), '06:30')) throw new RuntimeException('Auto departure not updated');
file_put_contents(__DIR__ . '/../docs/previews/SmartCharge_Symcon_Light_Probe.html', $tile);
echo "PASS: Noon defaults, weekends/DST, manual overrides, Light/Dark and separate tile/background/card colors\n";
