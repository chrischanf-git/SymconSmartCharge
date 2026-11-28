<?php
declare(strict_types=1);
require_once __DIR__ . '/../libs/SemForecastV1.php';

function semOk(bool $yes, string $title): void
{
    if (!$yes) throw new RuntimeException('FEHLER: ' . $title);
    echo 'OK: ' . $title . "\n";
}
$base = __DIR__ . '/fixtures/sem-v1/examples';
$full = json_decode((string)file_get_contents($base . '/forecast-smartcharge.json'), true);
$partial = json_decode((string)file_get_contents($base . '/forecast-partial.json'), true);
$unavailable = json_decode((string)file_get_contents($base . '/forecast-unavailable.json'), true);
$dst = json_decode((string)file_get_contents($base . '/forecast-time-change.json'), true);
function check(array $d, int $now, bool $allowTest = true): array
{
    return LunaSemForecastV1::inspect((string)json_encode($d), $now, 'smartcharge-main', 7200, $allowTest);
}
$now = $full['generatedAt'] + 30;
semOk(!check($full, $now, false)['valid'], 'Mitgelieferte Beispiele im produktiven Betrieb gesperrt');
$parsed = check($full, $now);
semOk($parsed['valid'] && count($parsed['slots']) === 25, 'Original-SEM-Vollbeispiel mit 25 echten Intervallen');
semOk($parsed['forecastId'] === $full['forecastId'] && $parsed['validUntil'] === $full['validUntil'], 'Snapshot-ID und Ablaufgrenze werden beibehalten');
$plan = LunaSemForecastV1::estimateAvailableKwh($parsed['slots'], $now, $full['horizonEnd'], 3, 6, 16, 6600, 0.95);
semOk($plan['coverage'] === 1.0 && $plan['kwh'] >= 0, 'Gesamter Planungshorizont mit TEILSTUNDEN abgedeckt');
semOk($plan['kwh'] < 20, 'Unterhalb 6 A PV-Budget wird nicht zur Ladeenergie hochgerechnet');
semOk(check($partial, $partial['generatedAt'] + 30)['valid'], 'Partial mit explizit unbekannten Intervallen parsebar');
$p = check($partial, $partial['generatedAt']+30);
$pv = LunaSemForecastV1::estimateAvailableKwh($p['slots'], $partial['generatedAt']+30, $partial['horizonEnd'], 3, 6, 16, 6600, 0.95);
semOk($pv['kwh'] === null && $pv['coverage'] < 0.95, 'Partial ohne Zeitabdeckung faellt zurueck (null != 0 W)');
semOk(!check($unavailable, $unavailable['generatedAt']+30)['valid'] &&
    str_contains(check($unavailable,$unavailable['generatedAt']+30)['status'], 'nicht verfuegbar'),
    'unavailable ist nicht unbemerkt nutzbar');
$win = check($dst, $dst['generatedAt']+30);
semOk($win['valid'] && count($win['slots'])===2 &&
    $win['slots'][0]['endTs']===$win['slots'][1]['startTs'],
    'Winterzeit-Doppelstunde per Unixzeit eindeutig und zusammenhaengend');

// Live-like test data: same structure, example switch explicitly FALSE (not a true production feed).
$real = $full; $real['isExample'] = false;
semOk(check($real, $now, false)['valid'], 'Korrekte reale schemaVersion=1 Datei wird angenommen');
$bad = $real; $bad['consumerId'] = 'andere-wallbox';
semOk(!check($bad,$now,false)['valid'], 'Falsche Verbraucherkennung abgelehnt');
$bad=$real; $bad['budgetKind']='guaranteed';
semOk(!check($bad,$now,false)['valid'], 'Keine fiktive Leistungsreservierung zulassen');
$bad=$real; $bad['houseScope']='house_including_charger';
semOk(!check($bad,$now,false)['valid'], 'Falsche Haus-Verbrauchsbilanz nicht doppelt verrechnen');
$bad=$real; $bad['slots'][1]['availableFlexibleW']+=1000;
semOk(!check($bad,$now,false)['valid'], 'Widerspruechlicher Watt-Budgetwert abgelehnt');
$bad=$real; $bad['slots'][1]['availableFlexibleWh']+=1000;
semOk(!check($bad,$now,false)['valid'], 'Widerspruechlicher Wh-Budgetwert abgelehnt');
$bad=$real; $bad['slots'][1]['startTs']+=1;
semOk(!check($bad,$now,false)['valid'], 'Zeitluecke zwischen zwei Intervallen abgelehnt');
$bad=$real; $bad['slots'][2]['endTs']=$bad['slots'][2]['startTs']+4000;
semOk(!check($bad,$now,false)['valid'], 'Intervall laenger als 3600 Sekunden abgelehnt');
$bad=$real; $bad['slots'][1]['availableFlexibleW']=null;
semOk(!check($bad,$now,false)['valid'], 'Unbekanntes Budget kann nicht als gueltig gelten');
$bad=$real; $bad['status']='partial';
semOk(!check($bad,$now,false)['valid'], 'Partial ohne Qualitaetsabweichung abgelehnt');
$bad=$real; $bad['status']='unavailable';
semOk(!check($bad,$now,false)['valid'], 'Unavailable mit Slots wird nicht akzeptiert');
$bad=$real; $bad['generatedAt']=$now+200;
semOk(!check($bad,$now,false)['valid'], 'Erstellung 200 Sekunden in Zukunft abgelehnt');
semOk(!check($real,$real['validUntil'],false)['valid'], 'Snapshot genau bei validUntil abgelaufen');
semOk(!check($real,$real['generatedAt']+7201,false)['valid'], 'Alter ueber MaxAge wird abgelehnt');
$near = $parsed['slots'];
$near[0]['valid']=false;
$near[0]['quality']='unavailable';
$near[0]['availableFlexibleW']=null;
$denied = LunaSemForecastV1::estimateAvailableKwh($near, $full['horizonStart'], $full['horizonEnd'], 3, 6, 16, 6600, 1.0);
semOk($denied['kwh']===null, 'Nicht 100% Abdeckung erfuellt: keine Vollprognose');
$zero = LunaSemForecastV1::estimateAvailableKwh([['startTs'=>100, 'endTs'=>3700,'valid'=>true,'quality'=>'estimated', 'availableFlexibleW'=>0.0]], 100, 3700, 3,6,16,6600);
semOk($zero['kwh']===0.0 && $zero['coverage']===1.0, 'Echte gueltige 0 W korrekt von unbekannt unterschieden');
echo "SEM v1 PARSER-TESTS BESTANDEN\n";
