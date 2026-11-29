<?php
/**
 * Session lifecycle between Charge Amps cloud polls. Pure PHP, no commands/HTTP.
 * A cloud outage, a Faulted state or a single Available observation MUST NOT
 * archive a physical plug session. Only independently refreshed, stable
 * Available responses may close a session.
 */
declare(strict_types=1);

final class LunaSessionTracker
{
    public static function observe(
        array &$state,
        array $d,
        int $now,
        float $maxAcKw,
        int $confirmDisconnectS = 180,
        int $maxGapHours = 36
    ): void {
        $active = $state['active'] ?? null;
        $online = !empty($d['chargerFresh']) && empty($d['chargerOffline']);
        $fault = !empty($d['chargerFault']);
        $status = strtolower(trim((string)($d['connectorStatus'] ?? '')));
        $connected = !empty($d['connected']);
        $rawUpdated = (int)($d['rawUpdated'] ?? $now);
        $meterUpdated = (int)($d['meterUpdated'] ?? 0);
        $apiId = trim((string)($d['apiSessionId'] ?? ''));
        $reading = $d['meterKwh'] ?? null;
        $lastConfirmed = (float)($state['active']['energyAcKwh'] ?? 0.0);
        // Energy and connector status may be written to different Symcon
        // variables at different times. A meter value observed during an outage
        // must not be mistaken for the post-reconnection catch-up reading.
        $meterFreshnessS = max(60, min(900, (int)($d['maxDataAgeS'] ?? 210)));

        if (!$online) {
            if ($active !== null) {
                if ((int)($state['sessionOfflineSince'] ?? 0) === 0) {
                    $state['sessionOfflineSince'] = $now;
                    $state['sessionOfflineEnergyKwh'] = $lastConfirmed;
                }
                $state['sessionSync'] = 'offline';
            }
            return;
        }
        // The charger can stay plugged in through Faulted, Unknown, Reserved.
        if ($fault || (!$connected && $status !== 'available')) {
            return;
        }

        if ($active !== null && (int)($state['sessionOfflineSince'] ?? 0) > 0) {
            $state['sessionLastGapFrom'] = (int)$state['sessionOfflineSince'];
            $state['sessionLastGapTo'] = $now;
            $state['sessionEnergyBeforeGapKwh'] = (float)$active['energyAcKwh'];
            $state['sessionLastRecoveredKwh'] = 0.0;
            $state['sessionOfflineSince'] = 0;
            $state['sessionSync'] = 'waiting';
        }

        if ((string)($state['sessionSync'] ?? '') === 'waiting'
            && ($meterUpdated <= (int)($state['sessionLastGapFrom'] ?? 0)
                || $meterUpdated < $rawUpdated - $meterFreshnessS
                || $meterUpdated > $now + 5)) {
            $reading = null; // no independently refreshed, timely meter sample
        }

        if ($connected) {
            if ($active === null) {
                $state['active'] = LunaVehicleModel::newSession($now, is_numeric($reading) ? (float)$reading : null, $apiId, true);
                $state['entryRequired'] = true;
                $state['sessionSync'] = 'ok';
                $state['sessionLastGapFrom'] = 0;
                $state['sessionLastGapTo'] = 0;
            } else {
                self::applyReading($state, $reading, $apiId, $now, $meterUpdated, $maxAcKw, $maxGapHours);
            }
            self::clearDisconnectCandidate($state);
            $state['connected'] = true;
            $state['lastConnectedRawTs'] = max((int)($state['lastConnectedRawTs'] ?? 0), $rawUpdated);
            return;
        }

        // Available is the only certain unplug indication from this integration.
        // Capture a final meter update before deciding whether to close.
        if ($active === null) {
            $state['connected'] = false;
            self::clearDisconnectCandidate($state);
            return;
        }
        $before = (float)($state['active']['energyAcKwh'] ?? 0);
        self::applyReading($state, $reading, $apiId, $now, $meterUpdated, $maxAcKw, $maxGapHours);
        $after = (float)($state['active']['energyAcKwh'] ?? 0);
        // If the meter is STILL rising despite Available, do not finalize.
        if ($after > $before + 0.00001 || (float)($d['wallboxW'] ?? 0.0) > 150.0) {
            self::clearDisconnectCandidate($state);
            return;
        }
        $first = (int)($state['disconnectCandidateSince'] ?? 0);
        if ($first <= 0) {
            $state['disconnectCandidateSince'] = $now;
            $state['disconnectCandidateRawTs'] = $rawUpdated;
            $state['disconnectCandidatePolls'] = 1;
            return;
        }
        if ($rawUpdated > (int)($state['disconnectCandidateRawTs'] ?? 0)) {
            $state['disconnectCandidateRawTs'] = $rawUpdated;
            $state['disconnectCandidatePolls'] = min(100, (int)($state['disconnectCandidatePolls'] ?? 0) + 1);
        }
        if ($now - $first < max(60, $confirmDisconnectS) || (int)($state['disconnectCandidatePolls'] ?? 0) < 2) {
            return;
        }

        if ((string)($state['sessionSync'] ?? '') === 'waiting') {
            // The physical plug was removed before the upstream cloud meter
            // could report a fresh catch-up value. Do not mark it as complete.
            $state['active']['meterValid'] = false;
            $state['active']['meterUncertain'] = true;
            $state['active']['meterIssue'] = 'Abgesteckt ohne frischen Zaehlerstand nach Offline-Phase';
        }
        $endSync = in_array((string)($state['sessionSync'] ?? ''), ['waiting', 'uncertain'], true)
            ? 'uncertain' : 'ok';
        $state['active']['unplugTs'] = $now;
        // The exact unplug moment during an outage cannot be reconstructed.
        $state['active']['unplugTimeEstimated'] = true;
        array_unshift($state['history'], $state['active']);
        $state['history'] = array_slice($state['history'], 0, 50);
        $state['active'] = null;
        $state['connected'] = false;
        $state['entryRequired'] = false;
        $state['sessionSync'] = $endSync;
        self::clearDisconnectCandidate($state);
        $state['learned'] = LunaVehicleModel::learn($state['history'], null, (float)($d['capacityKwh'] ?? 27.5));
    }

    private static function applyReading(
        array &$state,
        $reading,
        string $apiId,
        int $now,
        int $meterUpdated,
        float $maxAcKw,
        int $maxGapHours
    ): void {
        if ($state['active'] === null) return;
        if (!is_numeric($reading) || !is_finite((float)$reading) || (float)$reading < 0) return;
        // A fresh RAW response alone is not enough: the meter may still carry
        // the value from before the outage (and must not be counted or rebased).
        if ((string)($state['sessionSync'] ?? '') === 'waiting'
            && $meterUpdated <= (int)($state['sessionLastGapFrom'] ?? 0)) {
            return;
        }

        $gapFrom = (int)($state['sessionLastGapFrom'] ?? 0);
        $gapTo = (int)($state['sessionLastGapTo'] ?? 0);
        // Limit only the verified CLOUD-OFFLINE interval; a car parked and
        // connected online for two days without charging is not a cloud gap.
        if ($maxGapHours > 0 && (string)($state['sessionSync'] ?? '') === 'waiting'
            && $gapFrom > 0 && $gapTo >= $gapFrom
            && $gapTo - $gapFrom > $maxGapHours * 3600) {
            // A new vehicle may have plugged in during a multi-day blackout.
            // Preserve previously measured kWh but never invent the missing part.
            $state['active']['meterLastKwh'] = (float)$reading;
            $state['active']['meterLastTs'] = $now;
            $state['active']['meterValid'] = false;
            $state['active']['meterUncertain'] = true;
            $state['active']['meterIssue'] = 'Offline-Luecke zu lang: manueller Sitzungsabgleich notwendig';
            $state['sessionSync'] = 'uncertain';
            return;
        }

        $before = (float)$state['active']['energyAcKwh'];
        LunaVehicleModel::updateMeter($state['active'], (float)$reading, $apiId, $now, $maxAcKw);
        if (!empty($state['active']['meterUncertain']) || empty($state['active']['meterValid'])) {
            $state['sessionSync'] = 'uncertain';
            return;
        }
        if ((string)($state['sessionSync'] ?? '') === 'waiting') {
            // Wait until the upstream meter variable actually receives a reading
            // from AFTER the offline interval. A stale cloud snapshot is not a recovery.
            if ($meterUpdated > (int)($state['sessionLastGapFrom'] ?? 0) && $meterUpdated <= $now + 5) {
                $added = round(max(0, (float)$state['active']['energyAcKwh'] -
                    (float)($state['sessionEnergyBeforeGapKwh'] ?? $before)), 4);
                // A newly written but unchanged cloud counter cannot prove
                // that energy delivered during the outage was backfilled.
                if ($added > 0.0001) {
                    $state['sessionLastRecoveredKwh'] = $added;
                    $state['sessionSync'] = 'recovered';
                }
            }
        }
    }

    private static function clearDisconnectCandidate(array &$state): void
    {
        $state['disconnectCandidateSince'] = 0;
        $state['disconnectCandidateRawTs'] = 0;
        $state['disconnectCandidatePolls'] = 0;
    }
}
