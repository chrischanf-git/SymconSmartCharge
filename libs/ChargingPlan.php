<?php
declare(strict_types=1);

/** Reiner, konservativer Vorschauplan. Steuert NICHT die Wallbox. */
final class LunaChargingPlan
{
    public static function summarize(
        ?float $neededAcKwh,
        ?float $expectedPvAcKwh,
        int $now,
        int $departure,
        int $phases,
        int $maxA,
        int $vehicleAcW,
        string $forecastSource,
        string $forecastStatus
    ): array {
        $effectiveMaxA = $phases > 0 ? min($maxA, (int)floor($vehicleAcW / (230 * $phases))) : 0;
        $maxKw = max(0, $phases * 230 * $effectiveMaxA) / 1000.0;
        $hours = max(0.0, ($departure - $now) / 3600.0);
        $result = [
            'forecastSource' => $forecastSource, 'forecastStatus' => $forecastStatus,
            'hoursUntilDeparture' => round($hours, 2),
            'neededAcKwh' => $neededAcKwh === null ? null : round(max(0.0, $neededAcKwh), 2),
            'expectedPvAcKwh' => $expectedPvAcKwh,
            'minGridAcKwh' => null, 'minimumFullPowerHours' => null,
            'latestFullPowerStart' => null, 'physicallyFeasible' => null,
            'note' => 'Kein gemessener Fahrzeug-SoC fuer eine verlaessliche Planung.',
        ];
        if ($neededAcKwh === null || $maxKw <= 0 || $departure <= $now) {
            if ($departure <= $now) $result['note'] = 'Abfahrt liegt nicht in der Zukunft.';
            return $result;
        }
        $needed = max(0.0, $neededAcKwh);
        $fullHours = $needed / $maxKw;
        $result['minimumFullPowerHours'] = round($fullHours, 2);
        $result['physicallyFeasible'] = $needed <= $hours * $maxKw + 0.001;
        // PV-Wettermodelle sind unsicher: nur 75 % als Planungsanteil buchen.
        $creditedPv = $expectedPvAcKwh === null ? 0.0 : max(0.0, $expectedPvAcKwh) * 0.75;
        $grid = max(0.0, $needed - $creditedPv);
        $result['minGridAcKwh'] = round($grid, 2);
        // Absolute spaeteste Startzeit OHNE Sonne, plus 30 Minuten Reserve.
        $result['latestFullPowerStart'] = $departure - (int)ceil(($fullHours + 0.5) * 3600);
        if ($needed < 0.05) {
            $result['note'] = 'Ladeziel rechnerisch erreicht (Fahrzeug-SoC geschaetzt).';
        } elseif (!$result['physicallyFeasible']) {
            $result['note'] = 'WARNUNG: Ladeziel auch bei voller AC-Leistung nicht rechtzeitig erreichbar.';
        } elseif ($expectedPvAcKwh === null) {
            $result['note'] = 'Keine ausreichend gedeckte PV-Prognose; Netzergänzung konservativ einplanen.';
        } else {
            $result['note'] = 'Orientierung, keine Ladegarantie: PV-Anteil pauschal um 25 % reduziert.';
        }
        return $result;
    }
}
