<?php
/** Reine Berechnungen und Sitzungsbuchhaltung; keine Symcon-Abhaengigkeiten. */
declare(strict_types=1);

final class LunaVehicleModel
{
    public static function freshState(): array
    {
        return [
            'version' => 1, 'mode' => 'smart', 'paused' => false, 'entryRequired' => false,
            'tripKm' => 85, 'departure' => 0, 'departureAuto' => true, 'departureTime' => '07:30', 'desiredSoc' => 80.0, 'reserveSoc' => 20.0,
            'active' => null, 'history' => [], 'connected' => false,
            'sessionOfflineSince' => 0, 'sessionOfflineEnergyKwh' => 0.0, 'sessionSync' => 'ok',
            'sessionLastGapFrom' => 0, 'sessionLastGapTo' => 0, 'sessionEnergyBeforeGapKwh' => 0.0,
            'sessionLastRecoveredKwh' => 0.0, 'disconnectCandidateSince' => 0,
            'disconnectCandidateRawTs' => 0, 'disconnectCandidatePolls' => 0, 'lastConnectedRawTs' => 0,
            'learned' => ['consumption' => 14.5, 'efficiency' => 0.91, 'drivingSamples' => 0, 'efficiencySamples' => 0],
            'targetCurrent' => 0, 'reason' => 'Noch keine Daten', 'lastCommandTs' => 0,
            'lastSwitchTs' => 0, 'lastCommandTarget' => null, 'lastCommandError' => '',
            'lastStopOrigin' => null, 'resumeRequestedAt' => 0,
            'lastDecision' => '', 'surplusEmaW' => null, 'surplusPositiveTicks' => 0,
            'healthyControlPolls' => 0, 'lastHealthyRawTs' => 0,
            'livePending' => null, 'liveCommandFault' => '',
            'liveControlStatus' => 'Simulation / noch nicht freigegeben',
        ];
    }

    public static function newSession(int $ts, ?float $meterKwh, string $apiSessionId, bool $recovered = false): array
    {
        return [
            'id' => date('Ymd-His', $ts) . '-' . bin2hex(random_bytes(3)),
            'plugTs' => $ts, 'unplugTs' => null, 'recovered' => $recovered,
            'apiSessionId' => $apiSessionId, 'apiSessionIds' => $apiSessionId === '' ? [] : [$apiSessionId],
            'meterUncertain' => false, 'meterReviewPending' => false,
            'meterLastKwh' => $meterKwh, 'meterLastTs' => $ts,
            'energyAcKwh' => 0.0, 'energySource' => 'api', 'meterOriginalAcKwh' => null, 'meterValid' => $meterKwh !== null,
            'meterIssue' => $meterKwh === null ? 'Keine gueltige Energiemessung' : '',
            'odoKm' => null, 'socAnchorPct' => null, 'anchorEnergyKwh' => 0.0,
            'socAnchorMoment' => null, 'actualEndSocPct' => null,
            'endSocSource' => null, 'chargeCompleteTs' => null,
            'chargeCompleteEnergyAcKwh' => null,
            'externallyCharged' => false, 'entrySkipped' => false,
            'enteredAt' => null, 'notes' => ''
        ];
    }

    /**
     * Only verified deltas are counted. The last trusted reference is retained
     * across network gaps or implausible cloud readings; no time-based invention.
     * A changed API transaction may reset a per-session counter. If the API
     * exposes a lifetime counter, the non-decreasing delta is used instead.
     */
    public static function updateMeter(array &$session, ?float $reading, string $apiId, int $now, float $maxAcKw): void
    {
        if ($reading === null || !is_finite($reading) || $reading < 0) return;
        $oldId = (string)($session['apiSessionId'] ?? '');
        $apiId = trim($apiId);
        $changedId = $oldId !== '' && $apiId !== '' && $oldId !== $apiId;
        if ($apiId !== '') {
            $session['apiSessionId'] = $apiId;
            if (!isset($session['apiSessionIds']) || !is_array($session['apiSessionIds'])) {
                $session['apiSessionIds'] = $oldId === '' ? [] : [$oldId];
            }
            if (!in_array($apiId, $session['apiSessionIds'], true)) {
                $session['apiSessionIds'][] = $apiId;
                $session['apiSessionIds'] = array_slice($session['apiSessionIds'], -20);
            }
        }
        $prev = $session['meterLastKwh'] ?? null;
        $prevTs = (int)($session['meterLastTs'] ?? $now);
        if ($prev === null) {
            $session['meterLastKwh'] = $reading;
            $session['meterLastTs'] = $now;
            $session['meterValid'] = false;
            $session['meterUncertain'] = true;
            $session['meterIssue'] = 'Erste Zaehlerreferenz erst waehrend der Ladung vorhanden';
            return;
        }
        $delta = $reading - (float)$prev;
        $elapsed = max(1, $now - $prevTs);
        // 40% tolerance for delayed cloud uploads, but never unlimited jumps.
        $limit = max(0.5, $maxAcKw * $elapsed / 3600.0 * 1.4 + 0.2);
        if ($delta < -0.001) {
            if ($changedId) {
                // New API transaction with its own kWh counter starting at zero.
                $delta = $reading;
            } else {
                // Unknown reset within same transaction: preserve the collected
                // amount, rebase for future increments, and mark history incomplete.
                $session['meterLastKwh'] = $reading;
                $session['meterLastTs'] = $now;
                $session['meterValid'] = false;
                $session['meterUncertain'] = true;
                $session['meterIssue'] = 'Zaehlerreset ohne neue Session-ID; Energie unvollstaendig';
                return;
            }
        }
        if ($delta > $limit || $delta > 150.0) {
            // Do NOT advance the trusted baseline. A later valid API snapshot
            // may include the entire gap and can then be reconciled exactly.
            $session['meterValid'] = false;
            $session['meterReviewPending'] = true;
            $session['meterIssue'] = 'Unplausibler Zaehler-Sprung; pruefe naechsten Cloudwert';
            return;
        }
        if ($delta > 0.00001) {
            $session['energyAcKwh'] = round((float)$session['energyAcKwh'] + $delta, 4);
        }
        $session['meterLastKwh'] = $reading;
        if (abs($reading - (float)$prev) > 0.00001) $session['meterLastTs'] = $now;
        $session['meterReviewPending'] = false;
        if (empty($session['meterUncertain'])) {
            $session['meterValid'] = true;
            $session['meterIssue'] = $changedId ? 'Neue API-Session: Zaehlerwechsel plausibilisiert; Zaehlerart pruefen' : '';
        }
    }

    public static function saveEntry(array &$session, array $input, int $now): void
    {
        if (!isset($input['odoKm'], $input['socPct'])) {
            throw new InvalidArgumentException('Kilometerstand und Auto-SoC sind erforderlich.');
        }
        $odo = filter_var($input['odoKm'], FILTER_VALIDATE_INT);
        $soc = filter_var($input['socPct'], FILTER_VALIDATE_FLOAT);
        if ($odo === false || $odo < 0 || $odo > 9999999 || $soc === false || $soc < 0 || $soc > 100) {
            throw new InvalidArgumentException('Kilometerstand oder Auto-SoC ungueltig.');
        }
        $moment = (string)($input['moment'] ?? 'plug');
        if (!in_array($moment, ['plug', 'now', 'end'], true)) {
            throw new InvalidArgumentException('Ungueltiger Referenzzeitpunkt.');
        }
        if ($moment === 'end' && $session['unplugTs'] === null) {
            throw new InvalidArgumentException('End-Referenz nur fuer beendete Sitzungen.');
        }
        $session['odoKm'] = $odo;
        $session['socAnchorPct'] = (float)$soc;
        $session['socAnchorMoment'] = $moment;
        $session['anchorEnergyKwh'] = $moment === 'plug' ? 0.0 : (float)$session['energyAcKwh'];
        $session['externallyCharged'] = (bool)($input['externallyCharged'] ?? false);
        $session['entrySkipped'] = false;
        $session['enteredAt'] = $now;
        if (array_key_exists('endSocPct', $input) && $input['endSocPct'] !== '' && $input['endSocPct'] !== null) {
            $end = filter_var($input['endSocPct'], FILTER_VALIDATE_FLOAT);
            if ($end === false || $end < 0 || $end > 100) {
                throw new InvalidArgumentException('Gemessener End-SoC ungueltig.');
            }
            $session['actualEndSocPct'] = (float)$end;
            $session['endSocSource'] = 'manual';
        }
    }

    /** Manuelle AC-kWh nur fuer bereits ABGESCHLOSSENE Sitzungen; mit Herkunftsmarkierung. */
    public static function overrideHistoricalEnergy(array &$session, $value): void
    {
        if ($session['unplugTs'] === null) {
            throw new InvalidArgumentException('Laufende Sitzung darf nicht manuell ueberschrieben werden.');
        }
        $kwh = filter_var($value, FILTER_VALIDATE_FLOAT);
        if ($kwh === false || !is_finite((float)$kwh) || $kwh < 0 || $kwh > 150) {
            throw new InvalidArgumentException('AC-Energie muss zwischen 0 und 150 kWh liegen.');
        }
        if (($session['meterOriginalAcKwh'] ?? null) === null) {
            $session['meterOriginalAcKwh'] = (float)$session['energyAcKwh'];
        }
        $session['energyAcKwh'] = round((float)$kwh, 3);
        if (($session['socAnchorMoment'] ?? '') === 'end') {
            $session['anchorEnergyKwh'] = $session['energyAcKwh'];
        }
        $session['energySource'] = 'manual';
        $session['meterValid'] = true;
        $session['meterIssue'] = 'AC-kWh manuell nachgetragen';
    }

    /** Eine bisher nicht erfasste, beendete Ladesitzung manuell anlegen. */
    public static function createManualSession(array $input, int $now): array
    {
        $plug = filter_var($input['plugTs'] ?? null, FILTER_VALIDATE_INT);
        $unplug = filter_var($input['unplugTs'] ?? null, FILTER_VALIDATE_INT);
        if ($plug === false || $unplug === false || $plug === null || $unplug === null ||
            $plug < $now - 3 * 365 * 86400 || $plug > $now || $unplug <= $plug ||
            $unplug > $now + 60 || ($unplug - $plug) > 72 * 3600) {
            throw new InvalidArgumentException('Start/Ende der manuellen Sitzung ungueltig (max. 72 h).');
        }
        $s = self::newSession((int)$plug, 0.0, 'manuell', false);
        $s['unplugTs'] = (int)$unplug;
        self::saveEntry($s, $input, $now);
        self::overrideHistoricalEnergy($s, $input['manualEnergyAcKwh'] ?? null);
        $s['meterOriginalAcKwh'] = null; // Keine API-Rohablesung bei rein manuell erfasster Sitzung.
        return $s;
    }

    public static function estimate(?array $session, float $capacityKwh, array $learned): array
    {
        $invalid = ['valid' => false, 'soc' => null, 'rangeKm' => null,
            'gainKm' => null, 'addedAcKwh' => null, 'quality' => 'Keine Fahrzeugangaben'];
        if ($session === null || $session['socAnchorPct'] === null) {
            return $invalid;
        }
        if (!($session['meterValid'] ?? false)) {
            $invalid['quality'] = 'Energiemessung ungueltig';
            return $invalid;
        }
        $eta = min(0.98, max(0.65, (float)$learned['efficiency']));
        $cons = min(30, max(8, (float)$learned['consumption']));
        $ac = max(0, (float)$session['energyAcKwh'] - (float)$session['anchorEnergyKwh']);
        $calculated = min(100, (float)$session['socAnchorPct'] + $ac * $eta / $capacityKwh * 100);
        $automaticallyFull = (int)($session['chargeCompleteTs'] ?? 0) > 0
            && ($session['endSocSource'] ?? '') === 'automatic_full';
        $hasReadEnd = ($session['unplugTs'] ?? null) !== null
            && (($session['actualEndSocPct'] ?? null) !== null || ($session['socAnchorMoment'] ?? '') === 'end')
            && !$automaticallyFull;
        $soc = ($session['actualEndSocPct'] ?? null) !== null
            && (($session['unplugTs'] ?? null) !== null || $automaticallyFull)
            ? (float)$session['actualEndSocPct'] : $calculated;
        return [
            'valid' => true, 'soc' => round($soc, 1),
            'rangeKm' => round($capacityKwh * $soc / 100 / $cons * 100),
            'gainKm' => round(max(0.0, (float)$session['energyAcKwh']) * $eta / $cons * 100),
            'addedAcKwh' => round($ac, 2),
            'quality' => $automaticallyFull ? 'Automatisch 100 % abgeleitet (keine Fahrzeug-SoC-Messung)' :
                ($hasReadEnd ? 'Dokumentierter Endwert' : (($session['energySource'] ?? 'api') === 'manual' ? 'Manuelle Energie + Schaetzung' : 'Nur Schaetzung')),
        ];
    }

    public static function targetSoc(array $state, float $capacityKwh): array
    {
        $c = (float)$state['learned']['consumption'];
        $km = (float)$state['tripKm'];
        $routeSoc = 100 * ($km * $c / 100) / $capacityKwh + (float)$state['reserveSoc'];
        $target = max($routeSoc, (float)$state['desiredSoc']);
        return ['targetSoc' => round(min(100.0, $target), 1), 'routeNeedsMoreThanFull' => $routeSoc > 100];
    }

    /** Lernt NUR aus nachvollziehbaren Referenzen, Ausreisser ausgeschlossen. */
    public static function learn(array $history, ?array $active, float $capacityKwh): array
    {
        $rows = $history;
        if ($active !== null) $rows[] = $active;
        usort($rows, static fn(array $a, array $b): int => ($a['plugTs'] ?? 0) <=> ($b['plugTs'] ?? 0));
        $cons = 14.5;
        $eff = 0.91;
        $nDrive = 0;
        $nEff = 0;
        $prev = null;
        foreach ($rows as $s) {
            if ($prev !== null
                && $prev['unplugTs'] !== null && $prev['actualEndSocPct'] !== null
                && ($prev['endSocSource'] ?? '') !== 'automatic_full'
                && $s['odoKm'] !== null && $prev['odoKm'] !== null
                && ($s['socAnchorMoment'] ?? '') === 'plug'
                && $s['socAnchorPct'] !== null && !$s['externallyCharged']) {
                $km = (int)$s['odoKm'] - (int)$prev['odoKm'];
                $socDiff = (float)$prev['actualEndSocPct'] - (float)$s['socAnchorPct'];
                if ($km >= 20 && $km <= 1000 && $socDiff > 3) {
                    $sample = ($socDiff / 100 * $capacityKwh) / $km * 100;
                    if ($sample >= 8 && $sample <= 28) {
                        $cons = 0.8 * $cons + 0.2 * $sample;
                        ++$nDrive;
                    }
                }
            }
            if ($s['unplugTs'] !== null && $s['actualEndSocPct'] !== null
                && ($s['endSocSource'] ?? '') !== 'automatic_full'
                && $s['socAnchorPct'] !== null && $s['meterValid'] && ($s['energySource'] ?? 'api') !== 'manual') {
                $ac = (float)$s['energyAcKwh'] - (float)$s['anchorEnergyKwh'];
                $deltaSoc = (float)$s['actualEndSocPct'] - (float)$s['socAnchorPct'];
                if ($ac >= 1.0 && $deltaSoc >= 4) {
                    $sample = ($deltaSoc / 100 * $capacityKwh) / $ac;
                    if ($sample >= 0.65 && $sample <= 0.98) {
                        $eff = 0.8 * $eff + 0.2 * $sample;
                        ++$nEff;
                    }
                }
            }
            $prev = $s;
        }
        return ['consumption' => round($cons, 3), 'efficiency' => round($eff, 4),
            'drivingSamples' => $nDrive, 'efficiencySamples' => $nEff];
    }

    /**
     * Nachvollziehbare Datenbasis fuer das bestehende Lernmodell (ohne Schreibzugriff).
     * Die Regeln und 80/20-Gewichtung entsprechen learn(). Es wird nichts erlernt,
     * wenn Anfangs-/End-SoC oder der Kilometerstand nicht sicher dokumentiert sind.
     */
    public static function learningEvidence(array $history, ?array $active, float $capacityKwh): array
    {
        $rows = $history;
        if ($active !== null) $rows[] = $active;
        usort($rows, static fn(array $a, array $b): int => ($a['plugTs'] ?? 0) <=> ($b['plugTs'] ?? 0));
        $cons = 14.5;
        $eff = 0.91;
        $latestDrive = null;
        $latestEfficiency = null;
        $driveCount = 0;
        $effCount = 0;
        $previous = null;
        foreach ($rows as $row) {
            if ($previous !== null && ($previous['unplugTs'] ?? null) !== null
                && ($previous['actualEndSocPct'] ?? null) !== null
                && ($previous['endSocSource'] ?? '') !== 'automatic_full'
                && ($previous['odoKm'] ?? null) !== null && ($row['odoKm'] ?? null) !== null
                && ($row['socAnchorMoment'] ?? '') === 'plug'
                && ($row['socAnchorPct'] ?? null) !== null && empty($row['externallyCharged'])) {
                $km = (int)$row['odoKm'] - (int)$previous['odoKm'];
                $percent = (float)$previous['actualEndSocPct'] - (float)$row['socAnchorPct'];
                if ($km >= 20 && $km <= 1000 && $percent > 3) {
                    $sample = ($percent / 100 * $capacityKwh) / $km * 100;
                    if ($sample >= 8 && $sample <= 28) {
                        $before = $cons;
                        $cons = 0.8 * $cons + 0.2 * $sample;
                        ++$driveCount;
                        $latestDrive = [
                            'fromTs' => (int)$previous['unplugTs'], 'toTs' => (int)$row['plugTs'],
                            'km' => $km, 'socBefore' => (float)$previous['actualEndSocPct'],
                            'socAfter' => (float)$row['socAnchorPct'], 'deltaSocPct' => $percent,
                            'sampleKwh100' => round($sample, 3),
                            'priorKwh100' => round($before, 3), 'resultKwh100' => round($cons, 3),
                        ];
                    }
                }
            }
            if (($row['unplugTs'] ?? null) !== null && ($row['actualEndSocPct'] ?? null) !== null
                && ($row['endSocSource'] ?? '') !== 'automatic_full'
                && ($row['socAnchorPct'] ?? null) !== null && !empty($row['meterValid'])
                && ($row['energySource'] ?? 'api') !== 'manual') {
                $ac = (float)($row['energyAcKwh'] ?? 0) - (float)($row['anchorEnergyKwh'] ?? 0);
                $percent = (float)$row['actualEndSocPct'] - (float)$row['socAnchorPct'];
                if ($ac >= 1.0 && $percent >= 4) {
                    $sample = ($percent / 100 * $capacityKwh) / $ac;
                    if ($sample >= 0.65 && $sample <= 0.98) {
                        $before = $eff;
                        $eff = 0.8 * $eff + 0.2 * $sample;
                        ++$effCount;
                        $latestEfficiency = [
                            'ts' => (int)$row['unplugTs'], 'acKwh' => round($ac, 3),
                            'deltaSocPct' => $percent, 'sampleFraction' => round($sample, 4),
                            'priorFraction' => round($before, 4), 'resultFraction' => round($eff, 4),
                        ];
                    }
                }
            }
            $previous = $row;
        }
        return [
            'consumptionStart' => 14.5, 'efficiencyStart' => 0.91,
            'drivingSamples' => $driveCount, 'efficiencySamples' => $effCount,
            'lastDrive' => $latestDrive, 'lastEfficiency' => $latestEfficiency,
        ];
    }

}
