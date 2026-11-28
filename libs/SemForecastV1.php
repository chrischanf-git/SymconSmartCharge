<?php
declare(strict_types=1);

/**
 * Parser for SymconEnergyManager forecast-v1.schema.json (schemaVersion=1).
 * Pure PHP: no Symcon calls, network access, state mutation or charging commands.
 * Unlike the legacy energy-hourly.v1 adapter, SEM's budget is ALREADY net of
 * house, planned storage charging, other flexible loads and forecast margin.
 */
final class LunaSemForecastV1
{
    private const MAX_BYTES = 350000;
    private const MAX_SLOTS = 200;
    private const MAX_W = 1000000.0;

    public static function inspect(
        string $json,
        int $now,
        string $expectedConsumer,
        int $maxAgeS = 7200,
        bool $allowExampleForTests = false
    ): array {
        $out = [
            'valid' => false, 'status' => 'SEM-v1: noch keine Daten',
            'semStatus' => 'unavailable', 'forecastId' => null, 'generatedAt' => null,
            'validUntil' => null, 'horizonStart' => null, 'horizonEnd' => null,
            'consumerId' => $expectedConsumer, 'ageS' => null, 'issues' => [], 'slots' => [],
        ];
        $fail = static function (string $reason) use (&$out): array {
            $out['status'] = 'SEM-v1: ' . $reason;
            return $out;
        };
        if ($expectedConsumer === '' || strlen($expectedConsumer) > 128) {
            return $fail('Verbraucherkennung fehlt oder ist zu lang');
        }
        if ($json === '' || strlen($json) > self::MAX_BYTES) {
            return $fail($json === '' ? 'leere Antwort' : 'JSON zu gross');
        }
        try {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            return $fail('ungueltiges JSON');
        }
        if (!is_array($data) || array_is_list($data)) return $fail('kein JSON-Objekt');
        foreach (['schemaVersion', 'producer', 'consumerId', 'budgetKind', 'houseScope', 'storagePolicy',
                  'status', 'isExample', 'forecastId', 'generatedAt', 'validUntil', 'timezone',
                  'horizonStart', 'horizonEnd', 'issues', 'slots'] as $key) {
            if (!array_key_exists($key, $data)) return $fail('Pflichtfeld fehlt: ' . $key);
        }
        if (($data['schemaVersion'] ?? null) !== 1 || ($data['producer'] ?? null) !== 'SymconEnergyManager') {
            return $fail('unbekannte Schema-Version oder Produzent');
        }
        if ($data['consumerId'] !== $expectedConsumer) return $fail('falsche consumerId (nicht fuer diese Wallbox)');
        if ($data['budgetKind'] !== 'advisory'
            || $data['houseScope'] !== 'excluding_managed_flexible_and_storage'
            || $data['storagePolicy'] !== 'pv_charge_priority_no_flex_discharge') {
            return $fail('unbekannte Bilanzgrenze oder Speicherpolitik');
        }
        if (!is_bool($data['isExample']) || ($data['isExample'] && !$allowExampleForTests)) {
            return $fail('Beispieldaten sind nicht fuer die reale Ladeplanung zulaessig');
        }
        if (!in_array($data['status'], ['ok', 'partial', 'unavailable'], true)) {
            return $fail('unbekannter Prognosestatus');
        }
        $out['semStatus'] = $data['status'];
        if (!is_string($data['timezone']) || trim($data['timezone']) === '') return $fail('Zeitzone fehlt');
        try { new DateTimeZone($data['timezone']); } catch (Throwable $e) { return $fail('Zeitzone ungueltig'); }
        if (!self::issues($data['issues'], false)) return $fail('Issues-Feld ungueltig');
        $out['issues'] = $data['issues'];
        if (!is_array($data['slots']) || count($data['slots']) > self::MAX_SLOTS) return $fail('Slotliste ungueltig');

        if ($data['status'] === 'unavailable') {
            if (count($data['slots']) !== 0 || count($data['issues']) === 0) {
                return $fail('unavailable: leere Slots und einen Grund erwartet');
            }
            $out['status'] = 'SEM-v1: nicht verfuegbar (' . implode(', ', array_slice($data['issues'], 0, 3)) . ')';
            return $out;
        }
        foreach (['forecastId'] as $key) {
            if (!is_string($data[$key]) || trim($data[$key]) === '' || strlen($data[$key]) > 256) {
                return $fail($key . ' fehlt');
            }
        }
        foreach (['generatedAt', 'validUntil', 'horizonStart', 'horizonEnd'] as $key) {
            if (!is_int($data[$key]) || $data[$key] < 1000000000 || $data[$key] > 4102444800) {
                return $fail($key . ' muss Unixzeit in Sekunden sein');
            }
        }
        $out['forecastId'] = $data['forecastId'];
        $out['generatedAt'] = $data['generatedAt'];
        $out['validUntil'] = $data['validUntil'];
        $out['horizonStart'] = $data['horizonStart'];
        $out['horizonEnd'] = $data['horizonEnd'];
        $out['ageS'] = max(0, $now - $data['generatedAt']);
        if ($data['generatedAt'] > $now + 120) return $fail('Erstellung liegt in der Zukunft');
        if ($now - $data['generatedAt'] > max(300, $maxAgeS)) return $fail('Snapshot ist zu alt');
        if ($data['validUntil'] <= $now || $data['validUntil'] <= $data['generatedAt']) return $fail('Snapshot ist abgelaufen');
        if ($data['horizonEnd'] <= $data['horizonStart']
            || $data['horizonEnd'] - $data['horizonStart'] > self::MAX_SLOTS * 3600) {
            return $fail('Prognosehorizont ungueltig');
        }
        if (count($data['slots']) < 1) return $fail('keine Prognoseintervalle');

        $slots = [];
        $lastEnd = $data['horizonStart'];
        $degraded = 0;
        $unavailable = 0;
        $good = 0;
        foreach ($data['slots'] as $i => $row) {
            $n = $i + 1;
            if (!is_array($row) || array_is_list($row)) return $fail('Intervall ' . $n . ': kein Objekt');
            foreach (['startTs','endTs','pvW','houseW','storageChargeW','storageNeedWh',
                      'otherFlexibleW','safetyMarginW','availableFlexibleW','availableFlexibleWh',
                      'valid','quality','issues'] as $key) {
                if (!array_key_exists($key, $row)) return $fail('Intervall ' . $n . ': ' . $key . ' fehlt');
            }
            $a = $row['startTs'];
            $b = $row['endTs'];
            if (!is_int($a) || !is_int($b) || $a !== $lastEnd || $b <= $a || $b - $a > 3600
                || $b > $data['horizonEnd']) {
                return $fail('Intervall ' . $n . ': Zeitluecke, Ueberlappung oder Dauerfehler');
            }
            $lastEnd = $b;
            if (!is_bool($row['valid']) || !self::issues($row['issues'], false)) {
                return $fail('Intervall ' . $n . ': valid/issues ungueltig');
            }
            foreach (['pvW','houseW','storageChargeW','storageNeedWh','otherFlexibleW',
                      'safetyMarginW','availableFlexibleW','availableFlexibleWh'] as $field) {
                if (!self::positiveOrNull($row[$field])) {
                    return $fail('Intervall ' . $n . ': ungueltige Watt-/Wh-Zahl bei ' . $field);
                }
            }
            if ($row['valid']) {
                if (!in_array($row['quality'], ['estimated', 'degraded'], true)) {
                    return $fail('Intervall ' . $n . ': ungueltige Qualitaet');
                }
                foreach (['pvW','houseW','storageChargeW','otherFlexibleW',
                          'safetyMarginW','availableFlexibleW','availableFlexibleWh'] as $key) {
                    if ($row[$key] === null) return $fail('Intervall ' . $n . ': unvollstaendiges Budget ' . $key);
                }
                $calculatedW = max(0.0, (float)$row['pvW'] - (float)$row['houseW']
                    - (float)$row['storageChargeW'] - (float)$row['otherFlexibleW']
                    - (float)$row['safetyMarginW']);
                $calculatedWh = $calculatedW * ($b - $a) / 3600.0;
                if (abs((float)$row['availableFlexibleW'] - $calculatedW) > max(2.0, 0.001 * $calculatedW)
                    || abs((float)$row['availableFlexibleWh'] - $calculatedWh) > max(0.05, 0.001 * $calculatedWh)) {
                    return $fail('Intervall ' . $n . ': Budgetbilanz widerspruechlich');
                }
                ++$good;
                if ($row['quality'] === 'degraded') ++$degraded;
            } else {
                if ($row['quality'] !== 'unavailable' || $row['availableFlexibleW'] !== null
                    || $row['availableFlexibleWh'] !== null || $row['issues'] === []) {
                    return $fail('Intervall ' . $n . ': unbekanntes Budget muss null sein');
                }
                ++$unavailable;
            }
            $slots[] = [
                'startTs' => $a, 'endTs' => $b, 'valid' => $row['valid'],
                'quality' => $row['quality'],
                'availableFlexibleW' => $row['valid'] ? (float)$row['availableFlexibleW'] : null,
            ];
        }
        if ($lastEnd !== $data['horizonEnd']) return $fail('letztes Intervall endet nicht am Horizontende');
        if ($good === 0) return $fail('keine nutzbaren Intervalle');
        if ($data['status'] === 'ok' && ($degraded > 0 || $unavailable > 0)) {
            return $fail('Status ok widerspricht fehlenden/degradierten Intervallen');
        }
        if ($data['status'] === 'partial' && $degraded === 0 && $unavailable === 0) {
            return $fail('Status partial ohne Qualitaetseinschraenkung');
        }
        $out['slots'] = $slots;
        $out['valid'] = true;
        $out['status'] = 'SEM-v1: ' . $data['status'] . ' / ' . count($slots) . ' Intervalle';
        return $out;
    }

    /**
     * Integrates ONLY valid SEM-v1 intervals overlapping [now, departure).
     * A missing/invalid interval is not silently interpreted as a 0-W forecast.
     * Below-minimum AC power cannot be scheduled as vehicle charging.
     */
    public static function estimateAvailableKwh(
        array $slots,
        int $now,
        int $departure,
        int $phases,
        int $minA,
        int $maxA,
        int $vehicleAcMaxW,
        float $minimumCoverage = 0.95
    ): array {
        $out = ['kwh' => null, 'coverage' => 0.0, 'status' => 'Keine Zeitabdeckung',
                'validSeconds' => 0, 'degradedSeconds' => 0, 'hours' => 0.0];
        if ($departure <= $now || !in_array($phases, [1,3], true) || $minA < 6 || $maxA < $minA) {
            $out['status'] = 'Abfahrt oder Ladegrenzen ungueltig';
            return $out;
        }
        $effectiveMaxA = min($maxA, (int)floor($vehicleAcMaxW / (230 * $phases)));
        if ($effectiveMaxA < $minA) {
            $out['status'] = 'Fahrzeug-AC-Lader unter Mindeststrom';
            return $out;
        }
        $required = max(0.6, min(1.0, $minimumCoverage));
        $duration = max(1, $departure - $now);
        $validSeconds = 0;
        $degradedSeconds = 0;
        $wattHours = 0.0;
        foreach ($slots as $slot) {
            $a = max($now, (int)$slot['startTs']);
            $b = min($departure, (int)$slot['endTs']);
            $seconds = max(0, $b - $a);
            if ($seconds === 0 || empty($slot['valid'])) continue;
            $validSeconds += $seconds;
            if (($slot['quality'] ?? '') === 'degraded') $degradedSeconds += $seconds;
            $availableW = max(0.0, (float)$slot['availableFlexibleW']);
            // Current is a whole number of amps; do not credit fractional amps.
            $currentA = min($effectiveMaxA, (int)floor($availableW / (230 * $phases)));
            if ($currentA >= $minA) {
                $wattHours += $currentA * 230 * $phases * $seconds / 3600.0;
            }
        }
        $out['coverage'] = round(min(1.0, $validSeconds / $duration), 3);
        $out['validSeconds'] = $validSeconds;
        $out['degradedSeconds'] = $degradedSeconds;
        $out['hours'] = round($validSeconds / 3600.0, 2);
        if ($validSeconds / $duration + 1e-9 < $required) {
            $out['status'] = 'Nur ' . round(100 * $validSeconds / $duration) . '% gueltig bis Abfahrt (min. '
                . round(100 * $required) . '%)';
            return $out;
        }
        $out['kwh'] = round($wattHours / 1000.0, 2);
        $out['status'] = $degradedSeconds > 0
            ? 'SEM-Prognose teilweise eingeschraenkt'
            : 'SEM-PV-Budget bis Abfahrt auswertbar';
        return $out;
    }

    private static function positiveOrNull($value): bool
    {
        return $value === null || ((is_int($value) || is_float($value))
            && is_finite((float)$value) && $value >= 0 && $value <= self::MAX_W);
    }

    private static function issues($value, bool $requireNonEmpty): bool
    {
        if (!is_array($value) || !array_is_list($value) || ($requireNonEmpty && !$value)) return false;
        if (count($value) > 100) return false;
        foreach ($value as $v) {
            if (!is_string($v) || trim($v) === '' || strlen($v) > 160) return false;
        }
        return count($value) === count(array_unique($value));
    }
}
