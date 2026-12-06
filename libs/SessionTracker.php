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
            // Keine Vollladebestimmung mit veralteten Cloudwerten.
            self::clearFullCandidate($state);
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
            self::clearFullCandidate($state);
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
            self::observeFullCharge($state, $d, $now);
            self::clearDisconnectCandidate($state);
            $state['connected'] = true;
            $state['lastConnectedRawTs'] = max((int)($state['lastConnectedRawTs'] ?? 0), $rawUpdated);
            return;
        }

        // Kein Volllade-Timer ohne bestaetigten, noch verbundenen Stecker.
        self::clearFullCandidate($state);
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

    /**
     * Markiert den LADEVORGANG bei weiterhin verbundenem Stecker als beendet.
     * Es gibt bei der Luna KEINE direkte Fahrzeug-SoC-Telemetrie: 100 % darf
     * deshalb nur als automatisch abgeleiteter (nicht gemessener) Wert gelten.
     * Eine Wolkenunterbrechung, SmartCharge-Pause oder Netzpause ist niemals
     * allein ein Vollladebeweis. Die eigentliche Steck-Sitzung wird erst beim
     * Bestaetigen des Absteckens ins permanente history-Array uebertragen.
     */
    private static function observeFullCharge(array &$state, array $d, int $now): void
    {
        if (!isset($state['active']) || !is_array($state['active'])) return;
        $active =& $state['active'];
        $status = strtolower(trim((string)($d['connectorStatus'] ?? '')));
        $energy = (float)($active['energyAcKwh'] ?? 0.0);
        $watts = (float)($d['wallboxW'] ?? 0.0);
        $validCloud = !empty($d['chargerFresh']) && empty($d['chargerOffline'])
            && empty($d['chargerFault']) && !empty($d['connected']);
        // Falls der Wagen erneut Strom aufnimmt (z.B. Nachladen), alte
        // Fertigmeldung zuruecknehmen, keine zweite Ladesitzung erfinden.
        if ((int)($active['chargeCompleteTs'] ?? 0) > 0) {
            $recorded = (float)($active['chargeCompleteEnergyAcKwh'] ?? $energy);
            if ($validCloud && (($status === 'charging' && $watts > 150.0)
                || $energy > $recorded + 0.03)) {
                $active['chargeCompleteTs'] = null;
                $active['chargeCompleteEnergyAcKwh'] = null;
                if (($active['endSocSource'] ?? '') === 'automatic_full') {
                    $active['actualEndSocPct'] = null;
                    $active['endSocSource'] = null;
                }
                self::clearFullCandidate($state);
            } else {
                return; // Voll erkannt, noch angesteckt: Marker beibehalten.
            }
        }
        $rawTs = (int)($d['rawUpdated'] ?? 0);
        $source = (string)($state['sessionSync'] ?? 'ok');
        $meterOK = !empty($active['meterValid']) && empty($active['meterUncertain'])
            && !in_array($source, ['offline', 'waiting', 'uncertain'], true);
        $est = $meterOK ? LunaVehicleModel::estimate(
            $active, (float)($d['capacityKwh'] ?? 27.5), $state['learned'] ?? []
        ) : ['valid' => false];
        // OCPP Finishing = Ladeende, SuspendedEV = Fahrzeug verlangt aktuell
        // keinen Strom (nur akzeptieren, wenn die Luna weiter freigegeben ist).
        $target = LunaVehicleModel::targetSoc($state, (float)($d['capacityKwh'] ?? 27.5));
        // Wenn SmartCharge selber das 100%-Ziel erreicht und deshalb ENABLE
        // deaktiviert hat, meldet OCPP oft SuspendedEVSE statt Finishing.
        // Das ist AUSSCHLIESSLICH in diesem genau zuordenbaren Fall erlaubt;
        // normale PV-/Netz- oder manuelle Pausen zaehlen NICHT als voll.
        $stoppedAtFullTarget = $status === 'suspendedevse'
            && empty($d['chargerEnable'])
            && (float)$target['targetSoc'] >= 99.5
            && ($state['lastCommandTarget'] ?? '') === 'stop'
            && ($state['lastStopOrigin'] ?? '') === 'automatic'
            && str_starts_with((string)($state['reason'] ?? ''), 'Ladeziel erreicht');
        $chargerEnded = in_array($status, ['finishing', 'finished', 'complete', 'completed'], true)
            || ($status === 'suspendedev' && !empty($d['chargerEnable']))
            || $stoppedAtFullTarget;
        $manuallyDifferent = ($active['actualEndSocPct'] ?? null) !== null
            && (float)$active['actualEndSocPct'] < 99.5;
        $eligible = $validCloud && $meterOK && $chargerEnded && $rawTs > 0
            && $rawTs <= $now + 5 && $watts >= 0.0 && $watts <= 150.0
            && !empty($est['valid']) && (float)($est['soc'] ?? 0.0) >= 99.5
            && $energy > 0.1 && empty($state['paused'])
            && empty($state['livePending']) && !$manuallyDifferent;
        if (!$eligible) {
            self::clearFullCandidate($state);
            return;
        }

        $first = (int)($active['fullCandidateSince'] ?? 0);
        $candidateEnergy = (float)($active['fullCandidateEnergyKwh'] ?? $energy);
        if ($first <= 0 || $energy > $candidateEnergy + 0.02) {
            $active['fullCandidateSince'] = $now;
            $active['fullCandidateEnergyKwh'] = $energy;
            $active['fullCandidateRawTs'] = $rawTs;
            $active['fullCandidatePolls'] = 1;
            return;
        }
        if ($rawTs > (int)($active['fullCandidateRawTs'] ?? 0)) {
            $active['fullCandidateRawTs'] = $rawTs;
            $active['fullCandidatePolls'] = min(100, (int)($active['fullCandidatePolls'] ?? 0) + 1);
        }
        // Erst nach 15 Minuten und >= 2 unabhaengigen frischen Cloudpolls.
        if ($now - $first < 15 * 60 || (int)($active['fullCandidatePolls'] ?? 0) < 2) return;
        $active['chargeCompleteTs'] = $now;
        $active['chargeCompleteEnergyAcKwh'] = $energy;
        if (($active['actualEndSocPct'] ?? null) === null) {
            $active['actualEndSocPct'] = 100.0;
            $active['endSocSource'] = 'automatic_full';
        }
        self::clearFullCandidate($state);
    }

    /** Nur den Bestaetigungszaehler loeschen, nicht das bereits erkannte Ladeende. */
    private static function clearFullCandidate(array &$state): void
    {
        if (!isset($state['active']) || !is_array($state['active'])) return;
        $active =& $state['active'];
        foreach (['fullCandidateSince', 'fullCandidateRawTs', 'fullCandidatePolls'] as $key) {
            if (!empty($active[$key])) $active[$key] = 0;
        }
        if (isset($active['fullCandidateEnergyKwh'])) unset($active['fullCandidateEnergyKwh']);
    }

    private static function clearDisconnectCandidate(array &$state): void
    {
        $state['disconnectCandidateSince'] = 0;
        $state['disconnectCandidateRawTs'] = 0;
        $state['disconnectCandidatePolls'] = 0;
    }
}
