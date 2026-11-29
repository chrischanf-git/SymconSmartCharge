<?php
declare(strict_types=1);

/**
 * Optionale, lesende Schnittstelle zum separaten Haus-Energiemanager.
 * Kein Symcon-Zugriff, keine Cloud-Abfrage und keine Wallbox-Aktionen.
 * Das Schema erwartet stundenweise, bereits fuer das E-Auto verfuegbare
 * PV-Leistung. Heizbedarf darf nicht ein zweites Mal abgezogen werden.
 */
final class LunaEnergyManagerForecast
{
    public const SCHEMA = 'symcon.energy-hourly.v1';

    public static function inspect(string $json, int $now, int $maxAgeS = 7200): array
    {
        $out = [
            'valid' => false, 'status' => 'Keine Energiemanager-Prognose',
            'generatedAt' => null, 'ageS' => null, 'slots' => [],
        ];
        if (trim($json) === '') return $out;
        if (strlen($json) > 250000) {
            $out['status'] = 'JSON zu gross';
            return $out;
        }
        $data = json_decode($json, true, 64);
        if (!is_array($data) || ($data['schema'] ?? '') !== self::SCHEMA) {
            $out['status'] = 'Schema fehlt oder ist nicht symcon.energy-hourly.v1';
            return $out;
        }
        $generated = self::timestamp($data['generatedAt'] ?? null);
        if ($generated === null || $generated > $now + 120 || $now - $generated > max(300, $maxAgeS)) {
            $out['status'] = 'Erstellungszeit fehlt oder Prognose ist veraltet';
            return $out;
        }
        $out['generatedAt'] = $generated;
        $out['ageS'] = max(0, $now - $generated);

        // Diese Zusicherung ist fuer die Nachvollziehbarkeit wichtig:
        // Hausverbrauch beinhaltet WP und weitere Hausverbraucher bereits.
        if (($data['houseIncludesHeatPump'] ?? null) !== true) {
            $out['status'] = 'houseIncludesHeatPump muss true sein';
            return $out;
        }
        $rawSlots = $data['slots'] ?? null;
        if (!is_array($rawSlots) || count($rawSlots) < 1 || count($rawSlots) > 72) {
            $out['status'] = '1 bis 72 stundenweise Slots erforderlich';
            return $out;
        }
        $slots = [];
        foreach ($rawSlots as $row) {
            if (!is_array($row)) {
                $out['status'] = 'Ungueltiger Stunden-Slot';
                return $out;
            }
            $ts = self::timestamp($row['ts'] ?? null);
            if ($ts === null || $ts % 3600 !== 0 || $ts < $now - 3600 || $ts > $now + 72 * 3600) {
                $out['status'] = 'Stundenstart fehlt, liegt ausserhalb der Zeitachse oder ist nicht vollstuendig';
                return $out;
            }
            $pv = self::power($row['pvW'] ?? null);
            $house = self::power($row['houseW'] ?? null);
            $heat = array_key_exists('heatPumpW', $row) ? self::power($row['heatPumpW']) : null;
            $reserved = array_key_exists('batteryReserveW', $row) ? self::power($row['batteryReserveW']) : null;
            $assigned = array_key_exists('evAvailableW', $row) ? self::power($row['evAvailableW']) : null;
            if ($pv === null || $house === null || ($heat !== null && $heat > $house + 100)) {
                $out['status'] = 'PV-/Hausleistung fehlt oder Waermepumpe ist groesser als Hausverbrauch';
                return $out;
            }
            if (array_key_exists('heatPumpW', $row) && $heat === null) {
                $out['status'] = 'Waermepumpenwert ungueltig';
                return $out;
            }
            if (array_key_exists('batteryReserveW', $row) && $reserved === null) {
                $out['status'] = 'Batteriereserve ungueltig';
                return $out;
            }
            if (array_key_exists('evAvailableW', $row) && $assigned === null) {
                $out['status'] = 'Verfuegbare Ladeleistung ungueltig';
                return $out;
            }
            if ($assigned === null && $reserved === null) {
                $out['status'] = 'Entweder evAvailableW oder batteryReserveW angeben';
                return $out;
            }
            // evAvailableW ist PV-Anteil, kein Netz- oder Speicherstrombudget.
            if ($assigned !== null && $assigned > $pv + 1) {
                $out['status'] = 'evAvailableW darf PV-Erzeugung nicht uebersteigen';
                return $out;
            }
            $available = $assigned ?? max(0.0, $pv - $house - (float)$reserved);
            if (isset($slots[$ts])) {
                $out['status'] = 'Doppelter Stundenstart';
                return $out;
            }
            $slots[$ts] = [
                'ts' => $ts, 'pvW' => $pv, 'houseW' => $house,
                'heatPumpW' => $heat, 'batteryReserveW' => $reserved,
                'evAvailableW' => $available,
            ];
        }
        ksort($slots, SORT_NUMERIC);
        $out['slots'] = array_values($slots);
        $out['valid'] = true;
        $out['status'] = 'Gueltig (' . count($slots) . ' Stunden)';
        return $out;
    }

    /**
     * Beruecksichtigt den physikalischen 6-A-Mindeststrom im festen Phasenmodus.
     * Fehlende Zeitfenster werden NICHT hochgerechnet.
     */
    public static function estimateAvailableKwh(
        array $slots,
        int $now,
        int $departure,
        int $phases,
        int $minA,
        int $maxA,
        int $vehicleAcMaxW,
        float $requiredCoverage = 0.90
    ): array {
        $out = ['kwh' => null, 'coverage' => 0.0, 'status' => 'Keine verwertbare Zeitabdeckung'];
        if ($departure <= $now || !in_array($phases, [1, 3], true) || $maxA < $minA || $minA < 6) {
            $out['status'] = 'Abfahrtszeit oder Ladegrenzen ungueltig';
            return $out;
        }
        $startLimit = $minA * 230 * $phases;
        // Gleiche ganzzahlige Ampere-Grenze wie der echte Luna-Regler.
        $effectiveMaxA = min($maxA, (int)floor($vehicleAcMaxW / (230 * $phases)));
        $maxW = $effectiveMaxA * 230 * $phases;
        if ($maxW < $startLimit) {
            $out['status'] = 'Fahrzeuglader erreicht Mindestleistung nicht';
            return $out;
        }
        $covered = 0;
        $energyWh = 0.0;
        foreach ($slots as $slot) {
            $start = (int)($slot['ts'] ?? 0);
            $seconds = max(0, min($departure, $start + 3600) - max($now, $start));
            if ($seconds === 0) continue;
            $covered += $seconds;
            $watts = min($maxW, max(0.0, (float)($slot['evAvailableW'] ?? 0)));
            if ($watts < $startLimit) $watts = 0.0;
            $energyWh += $watts * $seconds / 3600.0;
        }
        $coverage = min(1.0, $covered / max(1, $departure - $now));
        $out['coverage'] = round($coverage, 3);
        if ($coverage < $requiredCoverage) {
            $out['status'] = 'Nur ' . round($coverage * 100) . '% bis zur Abfahrt abgedeckt (mindestens ' . round($requiredCoverage * 100) . '% erforderlich)';
            return $out;
        }
        $out['kwh'] = round($energyWh / 1000.0, 2);
        $out['status'] = 'Brauchbare Ladeenergie aus PV-Budget';
        return $out;
    }

    /** Unixsekunden oder ISO-8601 MIT Zeitzone; keine lokalen, unklaren Zeitstrings. */
    private static function timestamp($value): ?int
    {
        if (is_int($value) || (is_string($value) && preg_match('/^\d{10}$/D', $value))) {
            $ts = (int)$value;
            return $ts > 1000000000 && $ts < 4102444800 ? $ts : null;
        }
        if (is_string($value) && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d+)?(?:Z|[+-]\d\d:\d\d)$/D', $value)) {
            try { return (new DateTimeImmutable($value))->getTimestamp(); }
            catch (Throwable $e) { return null; }
        }
        return null;
    }

    private static function power($value): ?float
    {
        if (!is_int($value) && !is_float($value)) return null;
        $v = (float)$value;
        return is_finite($v) && $v >= 0 && $v <= 60000 ? $v : null;
    }
}
