<?php
/**
 * Luna SmartCharge - Symcon 7.1+; erhaelt bestehende Skripte und Charge-Amps-API unveraendert.
 * Nur das vorhandene RequestAction(CA_LUNA_ENABLE/MAX_CURRENT) kann im freigeschalteten Modus schalten.
 */
declare(strict_types=1);
require_once __DIR__ . '/../libs/VehicleModel.php';
require_once __DIR__ . '/../libs/SessionTracker.php';
require_once __DIR__ . '/../libs/ChargePlanner.php';
require_once __DIR__ . '/../libs/EnergyManagerForecast.php';
// Ein unvollstaendiges GitHub-Update darf das gesamte Modul nicht blockieren.
// Ohne SEM-Parser bleibt die DWD-/Legacy-Prognose nutzbar (keine SEM-Freigabe).
$semForecastParser = __DIR__ . '/../libs/SemForecastV1.php';
if (is_file($semForecastParser)) {
    require_once $semForecastParser;
}
require_once __DIR__ . '/../libs/ChargingPlan.php';
require_once __DIR__ . '/../libs/ChargeRegulator.php';
require_once __DIR__ . '/../libs/UiTheme.php';

class LunaSmartCharge extends IPSModule
{
    public function Create()
    {
        parent::Create();
        $this->RegisterPropertyInteger('LunaParentID', 25848);
        foreach (['PvPowerID', 'GridPowerID', 'BatterySocID', 'BatteryPowerID',
                  'HousePowerID', 'HeatPumpPowerID', 'ForecastJsonID', 'EnergyManagerForecastJsonID'] as $key) {
            $this->RegisterPropertyInteger($key, 0);
        }
        $this->RegisterPropertyInteger('PvSign', 1);
        $this->RegisterPropertyInteger('GridSign', 1); // 1=Bezug +, -1=Einspeisung +
        $this->RegisterPropertyInteger('BatterySign', 1); // 1=Entladung +, -1=Laden +
        $this->RegisterPropertyInteger('Phases', 3); // fest nach Installation bestaetigt, keine Umschaltung
        $this->RegisterPropertyInteger('MaxCurrentA', 16);
        $this->RegisterPropertyInteger('VehicleAcMaxW', 6600);
        $this->RegisterPropertyInteger('BatteryCapacityWh', 27500);
        $this->RegisterPropertyInteger('BatteryReservePct', 35);
        $this->RegisterPropertyInteger('BaseLoadForecastW', 1900);
        // Vorbereitete optionale Schnittstelle; Standard bleibt die bewährte DWD-Regelung.
        // Direct read-only SEM-v1 interface; does not replace the legacy JSON input.
        $this->RegisterPropertyInteger('EnergyManagerInstanceID', 0);
        $this->RegisterPropertyString('EnergyManagerConsumerId', 'smartcharge-main');
        $this->RegisterPropertyInteger('EnergyManagerRequiredCoveragePct', 95);
        $this->RegisterPropertyBoolean('SEMControlVerified', false);
        $this->RegisterPropertyInteger('EnergyManagerMaxAgeS', 7200);
        $this->RegisterPropertyBoolean('EnergyManagerUseForPlanning', false);
        $this->RegisterPropertyBoolean('EnergyManagerControlVerified', false);
        $this->RegisterPropertyInteger('ExportMarginW', 250);
        $this->RegisterPropertyInteger('MaxGridImportW', 0);
        $this->RegisterPropertyInteger('MaxDataAgeS', 210);
        $this->RegisterPropertyInteger('CommandIntervalS', 120);
        $this->RegisterPropertyInteger('SessionDisconnectConfirmS', 180);
        $this->RegisterPropertyInteger('SessionMaxGapHours', 36);
        $this->RegisterPropertyBoolean('LiveControl', false); // sicherer Standard: Dry-Run
        $this->RegisterPropertyBoolean('CurrentControlVerified', false);
        $this->RegisterPropertyBoolean('HardwareProtectionConfirmed', false);
        $this->RegisterPropertyBoolean('PhasesVerified', false);
        foreach (LunaUiTheme::defaults() as $key => $default) {
            if (is_int($default)) $this->RegisterPropertyInteger($key, $default);
            elseif (is_bool($default)) $this->RegisterPropertyBoolean($key, $default);
            else $this->RegisterPropertyString($key, $default);
        }
        $this->RegisterAttributeString('State', json_encode(LunaVehicleModel::freshState()));
        // Only changes when the SEM publishes a different snapshot/status; no per-tick flash writes.
        $this->RegisterAttributeString('SEMForecastCache', '{}');
        $this->RegisterTimer('Tick', 0, 'LUNAS_Tick($_IPS["TARGET"]);');
        $this->RegisterVariableInteger('Mode', 'Lademodus: 0=Smart, 1=Jetzt', '', 10);
        $this->RegisterVariableBoolean('Paused', 'Laden pausiert', '~Switch', 20);
        $this->RegisterVariableBoolean('EntryRequired', 'Fahrzeugdaten eingeben', '~Switch', 30);
        $this->RegisterVariableFloat('VehicleSoC', 'Fahrzeug-SoC geschaetzt (%)', '', 40);
        $this->RegisterVariableFloat('VehicleRange', 'Reichweite geschaetzt (km)', '', 50);
        $this->RegisterVariableFloat('ChargeEnergy', 'AC-Energie seit Anstecken (kWh)', '', 60);
        $this->RegisterVariableInteger('TargetCurrent', 'SmartCharge Sollstrom (A)', '', 70);
        $this->RegisterVariableString('Reason', 'Regelentscheidung', '', 80);
        $this->RegisterVariableBoolean('Simulation', 'Live aus / Simulation aktiv', '~Switch', 90);
        $this->RegisterVariableString('DataQuality', 'Datenqualitaet', '', 100);
        $this->RegisterVariableString('EnergyManagerStatus', 'Energiemanager Prognose Status', '', 110);
        $this->RegisterVariableFloat('EnergyManagerEvKwh', 'Energiemanager PV-Ladeenergie bis Abfahrt (kWh)', '', 120);
        $this->RegisterVariableString('PlanPreview', 'Ladeplanung (Vorschau)', '', 130);
        $this->RegisterVariableString('ForecastSource', 'Aktive Prognosequelle', '', 140);
        $this->RegisterVariableFloat('EnergyManagerCoverage', 'SEM-Prognose Abdeckung (%)', '', 150);
        $this->RegisterVariableString('EnergyManagerSnapshot', 'SEM Forecast ID', '', 160);
        $this->RegisterVariableString('ActiveApiSession', 'Charge Amps Session-ID', '', 170);
        $this->RegisterVariableString('SessionSyncStatus', 'Ladesitzung: Verbindungsabgleich', '', 180);
        $this->RegisterVariableString('LiveControlStatus', 'Wallboxsteuerung: Status', '', 190);
        $this->RegisterVariableString('LastWallboxCommand', 'Letzter Wallboxbefehl', '', 200);
        $this->RegisterVariableString('FullChargeStatus', 'Vollladung / automatische Fertigmeldung', '', 210);
        $this->EnableAction('Mode');
        $this->EnableAction('Paused');
        // HTML-SDK Typ 1 (ab Symcon 7.1). Die benannte Konstante gibt es erst in neueren Versionen.
        $this->SetVisualizationType(1);
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        // Idempotent upgrade repair: keep the existing instance and its object IDs.
        // RegisterVariable* can be called again for an existing variable (no deletion if the type matches).
        $this->RegisterVariableString('EnergyManagerStatus', 'Energiemanager Prognose Status', '', 110);
        $this->RegisterVariableFloat('EnergyManagerEvKwh', 'Energiemanager PV-Ladeenergie bis Abfahrt (kWh)', '', 120);
        $this->RegisterVariableString('PlanPreview', 'Ladeplanung (Vorschau)', '', 130);
        $this->RegisterVariableString('ForecastSource', 'Aktive Prognosequelle', '', 140);
        $this->RegisterVariableFloat('EnergyManagerCoverage', 'SEM-Prognose Abdeckung (%)', '', 150);
        $this->RegisterVariableString('EnergyManagerSnapshot', 'SEM Forecast ID', '', 160);
        $this->RegisterVariableString('ActiveApiSession', 'Charge Amps Session-ID', '', 170);
        $this->RegisterVariableString('SessionSyncStatus', 'Ladesitzung: Verbindungsabgleich', '', 180);
        $this->RegisterVariableString('LiveControlStatus', 'Wallboxsteuerung: Status', '', 190);
        $this->RegisterVariableString('LastWallboxCommand', 'Letzter Wallboxbefehl', '', 200);
        $this->RegisterVariableString('FullChargeStatus', 'Vollladung / automatische Fertigmeldung', '', 210);
        $this->SetTimerInterval('Tick', 60000);
        // Keine Netzabfrage; nur bereits gespeicherte Symcon-Variablen.
        $this->Tick();
    }

    public function GetConfigurationForm()
    {
        $form = json_decode((string)file_get_contents(__DIR__ . '/form.json'), true);
        if (!is_array($form)) return '{}';
        $panel = LunaUiTheme::formPanel('Smartphone: Optik und Design');
        $panel['items'][] = ['type' => 'Label', 'caption' => 'Vorschau der derzeit gespeicherten Farbwahl:'];
        $panel['items'][] = ['type' => 'Image', 'image' => LunaUiTheme::previewUri($this->uiTheme()), 'width' => '430px', 'center' => true];
        $form['elements'][] = $panel;
        return (string)json_encode($form, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function GetVisualizationTile()
    {
        $html = (string)file_get_contents(__DIR__ . '/module.html');
        $theme = $this->uiTheme();
        $photoUri = LunaUiTheme::photoUri($theme, __DIR__ . '/../imgs/renault-twingo-2026.webp');
        $data = $this->buildPayload($this->state(), time());
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
        // Die Instanzkonfiguration ist der globale Standard. Pro Browser kann die UI
        // eine rein lokale Gestaltung unter einem instanzspezifischen Schluessel merken.
        // Keine Server-Aktion, kein Einfluss auf die Laderegelung.
        $themeJson = json_encode($theme, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP |
            JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
        return str_replace(
            ['__LUNA_PHOTO__', '__LUNA_INITIAL__', '__LUNA_DEMO__', '__LUNA_THEME_CSS__',
             '__LUNA_IMAGE_VISIBILITY__', '__LUNA_UI_MODE__', '__LUNA_GLOBAL_THEME__', '__LUNA_INSTANCE_ID__'],
            [$photoUri, $json ?: '{}', 'false', LunaUiTheme::css($theme),
             !empty($theme['UiShowPhoto']) ? '' : '.hero-image{display:none}',
             (($theme['UiMode'] ?? 'dark') === 'light' ? 'light' : 'dark'), $themeJson ?: '{}', (string)$this->InstanceID],
            $html
        );
    }

    /** Read-only JSON bridge for the separately installed Dashboard instance. */
    public function GetDashboardData(): string
    {
        $payload = $this->buildPayload($this->state(), time());
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
        return $json === false ? '{}' : $json;
    }

    /** Von der Kachel (HTML-SDK) ODER Symcon-Variablenaktion aufgerufen; keine Token im HTML. */
    public function RequestAction($Ident, $Value)
    {
        $sem = 'LunaSmartCharge_' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($sem, 1200)) throw new RuntimeException('SmartCharge ist beschaeftigt. Bitte erneut versuchen.');
        try {
        $state = $this->state();
        $action = $Ident;
        $p = [];
        if ($Ident === 'UI') {
            $request = json_decode((string)$Value, true);
            if (!is_array($request)) throw new InvalidArgumentException('Ungueltige UI-Daten');
            $action = (string)($request['action'] ?? '');
            $p = is_array($request['data'] ?? null) ? $request['data'] : [];
        }
        switch ($action) {
            case 'Mode':
                if (!in_array((int)$Value, [0, 1], true)) throw new InvalidArgumentException('Modus 0 oder 1');
                $state['mode'] = (int)$Value === 1 ? 'now' : 'smart';
                break;
            case 'mode':
                $value = (string)($p['value'] ?? '');
                if (!in_array($value, ['now', 'smart'], true)) throw new InvalidArgumentException('Modus unbekannt');
                $state['mode'] = $value;
                break;
            case 'Paused':
                $this->setUserPause($state, (bool)$Value, time());
                break;
            case 'pause':
                $this->setUserPause($state, (bool)($p['value'] ?? true), time());
                break;
            case 'skip':
                if ($state['active'] !== null) {
                    $state['entryRequired'] = false;
                    $state['active']['entrySkipped'] = true;
                }
                break;
            case 'trip':
                $this->setTrip($state, $p);
                break;
            case 'createManual':
                $new = LunaVehicleModel::createManualSession($p, time());
                array_unshift($state['history'], $new);
                usort($state['history'], static fn(array $a, array $b): int => ($b['plugTs'] ?? 0) <=> ($a['plugTs'] ?? 0));
                $state['history'] = array_slice($state['history'], 0, 50);
                $state['learned'] = LunaVehicleModel::learn($state['history'], $state['active'], $this->capacity());
                break;
            case 'entry':
                $id = (string)($p['sessionId'] ?? 'active');
                $where = -1;
                if ($id === 'active' && $state['active'] !== null) {
                    LunaVehicleModel::saveEntry($state['active'], $p, time());
                    $state['entryRequired'] = false;
                } else {
                    foreach ($state['history'] as $index => $row) {
                        if ((string)$row['id'] === $id) { $where = $index; break; }
                    }
                    if ($where < 0) throw new InvalidArgumentException('Sitzung nicht mehr vorhanden');
                    LunaVehicleModel::saveEntry($state['history'][$where], $p, time());
                    if (array_key_exists('manualEnergyAcKwh', $p) && $p['manualEnergyAcKwh'] !== '' && $p['manualEnergyAcKwh'] !== null) {
                        LunaVehicleModel::overrideHistoricalEnergy($state['history'][$where], $p['manualEnergyAcKwh']);
                    }
                }
                $this->setTrip($state, $p);
                $state['learned'] = LunaVehicleModel::learn($state['history'], $state['active'], $this->capacity());
                break;
            case 'refresh':
                break;
            default:
                throw new InvalidArgumentException('Aktion nicht erlaubt: ' . $action);
        }
        $this->saveState($state);
        } finally { IPS_SemaphoreLeave($sem); }
        $this->Tick();
    }

    /**
     * A manual resume is a new operator request, NOT an automatic PV restart.
     * It must still pass all live/connection, sensor, amp and RAW-ack gates.
     */
    private function setUserPause(array &$state, bool $pause, int $now): void
    {
        $wasPaused = (bool)($state['paused'] ?? false);
        $state['paused'] = $pause;
        if ($pause) {
            $state['resumeRequestedAt'] = 0;
            return;
        }
        if ($wasPaused) {
            $state['resumeRequestedAt'] = $now;
            // Legacy state migration: older builds did not record whether the
            // last STOP came from the user's Pause button. Without this, the
            // automatic PV anti-cycling timer could block a manual resume.
            if (($state['lastCommandTarget'] ?? '') === 'stop'
                && !isset($state['lastStopOrigin'])) {
                $state['lastStopOrigin'] = 'manual';
            }
        }
    }

    /** Haupttakt: liest nur Symcon-RAM, 1x/60s, 0 Cloud-GETs. */
    public function Tick(): void
    {
        $sem = 'LunaSmartCharge_' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($sem, 150)) return;
        try {
            $now = time();
            $state = $this->state();
            // One daily automatic default (local Symcon timezone), no extra timer.
            if (!empty($state['departureAuto'])) {
                $state['departure'] = self::autoDepartureTs($now, (string)($state['departureTime'] ?? '07:30'));
            } elseif ((int)$state['departure'] <= 0) {
                $state['departure'] = self::autoDepartureTs($now, (string)($state['departureTime'] ?? '07:30'));
            }
            $d = $this->inputData($now);
            // For a live start/increase, require two DISTINCT fresh Charge-Amps polls.
            // Calling the UI twice against the same snapshot must not re-arm after offline.
            $this->updateLiveHealthyPolls($state, $d);
            // Stable physical plug session across cloud outages / API reboots.
            // Never infer unplugging from stale status, Faulted or one Available.
            $d['capacityKwh'] = $this->capacity();
            LunaSessionTracker::observe(
                $state, $d, $now,
                (float)$this->ReadPropertyInteger('VehicleAcMaxW') / 1000.0,
                $this->ReadPropertyInteger('SessionDisconnectConfirmS'),
                $this->ReadPropertyInteger('SessionMaxGapHours')
            );
            // Glaettung ohne sekundenlange Timer: zwei gueltige Tick-Messungen bis PV-Start.
            if ($d['sensorsFresh']) {
                $instant = min(max(0.0, (float)$d['pvW']), max(0.0, (float)$d['wallboxW'] - (float)$d['gridW']
                    - max(0.0, (float)$d['batW']) - $this->ReadPropertyInteger('ExportMarginW')));
                $oldEma = $state['surplusEmaW'];
                $state['surplusEmaW'] = $oldEma === null ? $instant : round(0.35 * $instant + 0.65 * (float)$oldEma);
                $minPower = 6 * 230 * $this->ReadPropertyInteger('Phases');
                $state['surplusPositiveTicks'] = $instant >= $minPower
                    ? min(5, (int)$state['surplusPositiveTicks'] + 1) : 0;
                $d['smoothedSurplusW'] = $state['surplusEmaW'];
            } else {
                $state['surplusPositiveTicks'] = 0;
            }
            // Read SEM only during the 60-second control tick. HTML/dashboard fetch cached data.
            $this->refreshSemSnapshot($now);
            $planning = $this->planningContext($now, (int)$state['departure']);
            $cfg = $this->regulatorConfig();
            $decision = LunaChargeRegulator::decide($state, $d, $cfg, $planning['selectedKwh'], $now);
            // In live mode the tighter grid/charger freshness checks are mandatory.
            // A stale mandatory feed cannot keep a previous nonzero setpoint alive.
            if ($this->mayLive() && !$d['controlFresh'] && (int)$decision['amps'] > 0) {
                $decision['amps'] = 0;
                $decision['reason'] = 'LIVE: Messwerte fuer Regelung zu alt; Ladung wird gestoppt, sofern Luna erreichbar';
            }
            // The 3-minute anti-cycling hold applies to AUTOMATIC PV pauses,
            // never to an explicitly resumed MANUAL pause. A manual resume
            // still obeys PV availability, amp limits and all live safety gates.
            $lastSwitch = (int)($state['lastSwitchTs'] ?? 0);
            $autoStop = (string)($state['lastStopOrigin'] ?? '') !== 'manual';
            if ($state['mode'] === 'smart' && !$decision['urgent'] && $autoStop && $lastSwitch > 0
                && ($now - $lastSwitch) < 180
                && ($state['lastCommandTarget'] ?? '') === 'stop'
                && $decision['amps'] > 0) {
                $decision['amps'] = 0;
                $decision['reason'] = 'PV-Ladepause: 3 Minuten Mindestruhe';
            }
            $state['targetCurrent'] = (int)$decision['amps'];
            $state['reason'] = (string)$decision['reason'];
            // Kein reiner Zeitstempel im Persistenzattribut: vermeidet unnoetige Flash-Schreibvorgaenge.
            $this->maybeSendCommand($state, $d, $decision, $now);
            $this->saveState($state);
            $this->outputVariables($state, $decision, $d, $planning, $now);
            // Bis inkl. Symcon 9.0 akzeptiert UpdateVisualizationValue nicht zuverlaessig PHP-Arrays.
            // Als JSON-String senden. window.handleMessage() in module.html parst JSON bereits.
            $payload = json_encode($this->buildPayload($state, $now, $d, $decision, $planning),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($payload === false) {
                throw new RuntimeException('SmartCharge: Visualisierungsdaten konnten nicht codiert werden.');
            }
            $this->UpdateVisualizationValue($payload);
        } catch (Throwable $e) {
            $this->SendDebug('TickError', $e->getMessage(), 0);
            IPS_LogMessage('LunaSmartCharge', 'Fehler: ' . $e->getMessage());
        } finally {
            IPS_SemaphoreLeave($sem);
        }
    }

    private function state(): array
    {
        $decoded = json_decode($this->ReadAttributeString('State'), true);
        if (!is_array($decoded)) return LunaVehicleModel::freshState();
        // Migration: future, long-range manual plans (>48 h) are preserved.
        // Other old default dates receive the new automatic-day policy,
        // keeping the last configured clock time, including e.g. 06:30.
        if (!array_key_exists('departureAuto', $decoded)) {
            $dep = (int)($decoded['departure'] ?? 0);
            $decoded['departureAuto'] = ($dep <= time() + 2 * 86400);
        }
        if (!isset($decoded['departureTime']) || !preg_match('/^\d{2}:\d{2}$/D', (string)$decoded['departureTime'])) {
            $dep = (int)($decoded['departure'] ?? 0);
            $decoded['departureTime'] = $dep > 0 ? date('H:i', $dep) : '07:30';
        }
        return array_replace(LunaVehicleModel::freshState(), $decoded);
    }

    private function saveState(array $state): void
    {
        $new = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($new !== false && $this->ReadAttributeString('State') !== $new) {
            $this->WriteAttributeString('State', $new);
        }
    }

    private function setTrip(array &$state, array $p): void
    {
        if (array_key_exists('tripKm', $p)) {
            $v = filter_var($p['tripKm'], FILTER_VALIDATE_INT);
            if ($v === false || $v < 0 || $v > 2500) throw new InvalidArgumentException('Strecke 0 bis 2500 km');
            $state['tripKm'] = $v;
        }
        if (array_key_exists('desiredSoc', $p)) {
            $v = filter_var($p['desiredSoc'], FILTER_VALIDATE_FLOAT);
            if ($v === false || $v < 0 || $v > 100) throw new InvalidArgumentException('Ziel-SoC 0 bis 100 %');
            $state['desiredSoc'] = $v;
        }
        if (array_key_exists('reserveSoc', $p)) {
            $v = filter_var($p['reserveSoc'], FILTER_VALIDATE_FLOAT);
            if ($v === false || $v < 0 || $v > 70) throw new InvalidArgumentException('Reserve 0 bis 70 %');
            $state['reserveSoc'] = $v;
        }
        if (!empty($p['departure'])) {
            $potential = is_numeric($p['departure']) ? (int)$p['departure'] : (int)strtotime((string)$p['departure']);
            if ($potential > 0) $state['departureTime'] = date('H:i', $potential);
        }
        if (array_key_exists('departureAuto', $p)) {
            $state['departureAuto'] = (bool)$p['departureAuto'];
        } elseif (!empty($p['departure'])) {
            // Old clients specifying a concrete date imply a manual choice.
            $state['departureAuto'] = false;
        }
        if (!empty($state['departureAuto'])) {
            $state['departure'] = self::autoDepartureTs(time(), (string)($state['departureTime'] ?? '07:30'));
        } elseif (!empty($p['departure'])) {
            $ts = is_numeric($p['departure']) ? (int)$p['departure'] : (int)strtotime((string)$p['departure']);
            if ($ts < time() - 300 || $ts > time() + 30 * 86400) {
                throw new InvalidArgumentException('Abfahrt muss innerhalb der naechsten 30 Tage liegen');
            }
            $state['departure'] = $ts;
        }
    }

    /** Auto date in local Symcon timezone. Keep previously chosen departure clock time. */
    private static function autoDepartureTs(int $now, string $clock = '07:30'): int
    {
        if (!preg_match('/^(\d{2}):(\d{2})$/D', $clock, $matches)) $clock = '07:30';
        [$hour, $minute] = array_map('intval', explode(':', $clock));
        if ($hour > 23 || $minute > 59) { $hour = 7; $minute = 30; }
        $current = (new DateTimeImmutable('@' . $now))->setTimezone(new DateTimeZone(date_default_timezone_get()));
        $departure = $current->setTime($hour, $minute, 0);
        if ((int)$current->format('G') >= 12 || $departure->getTimestamp() <= $now) {
            $departure = $departure->modify('+1 day');
        }
        return $departure->getTimestamp();
    }

    private function capacity(): float
    {
        return max(10.0, $this->ReadPropertyInteger('BatteryCapacityWh') / 1000.0);
    }

    private function id(string $ident): int
    {
        $parent = $this->ReadPropertyInteger('LunaParentID');
        if ($parent <= 0 || !IPS_ObjectExists($parent)) return 0;
        $id = @IPS_GetObjectIDByIdent($ident, $parent);
        return $id !== false && IPS_VariableExists($id) ? (int)$id : 0;
    }

    private function sensor(int $id, int $now, int $maxAge): array
    {
        if ($id <= 0 || !IPS_VariableExists($id)) return [null, false, null];
        $meta = IPS_GetVariable($id);
        $age = max(0, $now - (int)($meta['VariableUpdated'] ?? 0));
        $v = GetValue($id);
        if (!is_numeric($v) || !is_finite((float)$v)) return [null, false, $age];
        return [(float)$v, $age <= $maxAge, $age];
    }

    private function inputData(int $now): array
    {
        $age = $this->ReadPropertyInteger('MaxDataAgeS');
        $idRaw = $this->id('CA_LUNA_RAW');
        $rawUpdated = $idRaw ? (int)(IPS_GetVariable($idRaw)['VariableUpdated'] ?? 0) : 0;
        $rawAge = $rawUpdated > 0 ? $now - $rawUpdated : PHP_INT_MAX;
        $statusID = $this->id('CA_LUNA_CONNECTOR_STATUS');
        $status = $statusID ? strtolower(trim((string)GetValue($statusID))) : '';
        $statusAge = $statusID ? $now - (int)(IPS_GetVariable($statusID)['VariableUpdated'] ?? 0) : PHP_INT_MAX;
        // CA_LUNA_CP_STATUS comes from status.status and can indicate that the
        // charger is offline EVEN IF connectorStatuses[] still says Charging.
        $cpId = $this->id('CA_LUNA_CP_STATUS');
        $cpStatus = $cpId ? strtolower(trim((string)GetValue($cpId))) : '';
        $cpAge = $cpId ? $now - (int)(IPS_GetVariable($cpId)['VariableUpdated'] ?? 0) : PHP_INT_MAX;
        $cloudOffline = in_array($cpStatus, ['offline', 'unavailable', 'disconnected', 'not connected'], true)
            && $cpAge >= 0 && $cpAge <= $age;
        $fault = preg_match('/^(?:faulted|faultet|fault|error|fehler|stoerung|störung)(?:$|[\s:;()\-\/])/ui', $status) === 1
            || preg_match('/^(?:faulted|faultet|fault|error|fehler)(?:$|[\s:;()\-\/])/ui', $cpStatus) === 1;
        $connected = !$fault && in_array($status, ['connected', 'preparing', 'charging', 'suspendedev', 'suspendedevse', 'finishing', 'finished', 'complete', 'completed'], true);
        $apiId = $this->id('CA_LUNA_SESSION_ID');
        $meterID = $this->id('CA_LUNA_TOTAL_KWH');
        $powerID = $this->id('CA_LUNA_POWER_KW');
        $enableID = $this->id('CA_LUNA_ENABLE');
        $currentID = $this->id('CA_LUNA_MAX_CURRENT');
        $m = $meterID ? GetValue($meterID) : null;
        $meter = is_numeric($m) && is_finite((float)$m) && (float)$m >= 0 ? (float)$m : null;
        $meterUpdated = $meterID ? (int)(IPS_GetVariable($meterID)['VariableUpdated'] ?? 0) : 0;
        $powerUpdated = $powerID ? (int)(IPS_GetVariable($powerID)['VariableUpdated'] ?? 0) : 0;
        $wallboxW = $powerID ? max(0, (float)GetValue($powerID) * 1000.0) : 0.0;
        [$pv, $fpv, $pvAge] = $this->sensor($this->ReadPropertyInteger('PvPowerID'), $now, $age);
        [$grid, $fgrid, $gridAge] = $this->sensor($this->ReadPropertyInteger('GridPowerID'), $now, $age);
        [$batSoc, $fbatsoc, $socAge] = $this->sensor($this->ReadPropertyInteger('BatterySocID'), $now, $age);
        [$bat, $fbat, $batAge] = $this->sensor($this->ReadPropertyInteger('BatteryPowerID'), $now, $age);
        [$house, $fhouse] = $this->sensor($this->ReadPropertyInteger('HousePowerID'), $now, $age);
        [$heat, $fheat] = $this->sensor($this->ReadPropertyInteger('HeatPumpPowerID'), $now, $age);
        $chargerFresh = $rawAge >= 0 && $rawAge <= $age && $status !== ''
            && $statusAge >= 0 && $statusAge <= $age && !$cloudOffline;
        // Zur Anzeige einer aktuellen Stoerung reicht auch eine frisch
        // aktualisierte Connector-Statusvariable. Ein veraltetes RAW bleibt
        // dabei fuer Ladebefehle/Leistungsregelung weiterhin UNGUELTIG.
        $faultFresh = $fault && ($chargerFresh || ($statusAge >= 0 && $statusAge <= $age)
            || ($cpAge >= 0 && $cpAge <= $age));
        // Software reaction limit only; not a substitute for electrical protection.
        // The grid meter must be much fresher than the slowly updated storage meter.
        $controlFresh = $chargerFresh && $fpv && $fgrid && $fbatsoc && $fbat
            && $gridAge !== null && $gridAge <= 90
            && $pvAge !== null && $pvAge <= 180
            && $socAge !== null && $socAge <= 210
            && $batAge !== null && $batAge <= 210
            && $rawAge <= 210 && $statusAge <= 210;
        return [
            'connected' => $connected, 'chargerFresh' => $chargerFresh, 'chargerFault' => $fault,
            'chargerOffline' => !$chargerFresh || $cloudOffline, 'chargePointStatus' => $cpStatus,
            'rawUpdated' => $rawUpdated, 'meterUpdated' => $meterUpdated, 'wallboxPowerUpdated' => $powerUpdated,
            'maxDataAgeS' => $age,
            'chargerFaultFresh' => $faultFresh,
            'chargerAge' => $rawAge === PHP_INT_MAX ? null : $rawAge,
            'connectorStatus' => $status, 'apiSessionId' => $apiId ? (string)GetValue($apiId) : '',
            'meterKwh' => $meter, 'wallboxW' => $wallboxW,
            'enableID' => $enableID, 'currentID' => $currentID,
            'chargerEnable' => $enableID ? (bool)GetValue($enableID) : false,
            'chargerCurrent' => $currentID ? (int)GetValue($currentID) : 0,
            'pvW' => $pv === null ? null : $pv * $this->ReadPropertyInteger('PvSign'),
            'gridW' => $grid === null ? null : $grid * $this->ReadPropertyInteger('GridSign'),
            'batW' => $bat === null ? null : $bat * $this->ReadPropertyInteger('BatterySign'),
            'batSoc' => $batSoc, 'houseW' => $house, 'heatW' => $heat,
            'sensorsFresh' => $chargerFresh && $fpv && $fgrid && $fbatsoc && $fbat,
            'controlFresh' => $controlFresh, 'gridAge' => $gridAge,
            'pvAge' => $pvAge, 'batteryAge' => $batAge, 'statusAge' => $statusAge,
            'wpFresh' => $fheat, 'houseFresh' => $fhouse,
        ];
    }

    private function forecastSlots(int $now): array
    {
        $id = $this->ReadPropertyInteger('ForecastJsonID');
        if ($id <= 0 || !IPS_VariableExists($id)) return [];
        return LunaChargePlanner::parseForecast((string)GetValue($id), $now);
    }

    /**
     * Reads a PRECOMPUTED SEM cache snapshot only once per controller tick.
     * This method must never be invoked from GetVisualizationTile/GetDashboardData.
     * A failed/expired snapshot replaces an older valid snapshot, avoiding unsafe reuse.
     */
    private function refreshSemSnapshot(int $now): void
    {
        $instance = $this->ReadPropertyInteger('EnergyManagerInstanceID');
        if ($instance <= 0) return;
        $consumer = trim($this->ReadPropertyString('EnergyManagerConsumerId'));
        $result = [
            'valid' => false, 'status' => 'SEM-v1: noch nicht verfuegbar',
            'forecastId' => null, 'generatedAt' => null, 'validUntil' => null,
            'horizonStart' => null, 'horizonEnd' => null, 'slots' => [],
            'semStatus' => 'unavailable', 'issues' => [],
        ];
        if ($consumer === '') {
            $result['status'] = 'SEM-v1: Verbraucherkennung fehlt';
        } elseif (!IPS_InstanceExists($instance)) {
            $result['status'] = 'SEM-v1: Energiemanager-Instanz nicht gefunden';
        } elseif (!class_exists('LunaSemForecastV1', false)) {
            $result['status'] = 'SEM-v1: Parser fehlt! libs/SemForecastV1.php im GitHub-Repository nachladen';
        } elseif (!function_exists('SEM_GetForecast')) {
            $result['status'] = 'SEM-v1: SEM_GetForecast im Energiemanager noch nicht implementiert';
        } else {
            try {
                // Cached, read-only producer getter. NO API call, NO recalculation request.
                $raw = SEM_GetForecast($instance, $consumer);
                $result = LunaSemForecastV1::inspect(
                    is_string($raw) ? $raw : '', $now, $consumer,
                    $this->ReadPropertyInteger('EnergyManagerMaxAgeS'), false
                );
            } catch (Throwable $e) {
                $result['status'] = 'SEM-v1: Getter-Fehler (' . substr($e->getMessage(), 0, 150) . ')';
            }
        }
        // Do not persist the derived ageS, which otherwise changes every minute.
        unset($result['ageS']);
        $result['boundInstanceId'] = $instance;
        $result['boundConsumerId'] = $consumer;
        $serialized = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($serialized !== false && $this->ReadAttributeString('SEMForecastCache') !== $serialized) {
            $this->WriteAttributeString('SEMForecastCache', $serialized);
        }
    }

    /** Use cached SEM results, not SEM_GetForecast (prevents getter/dashboard loops). */
    private function semPlanning(int $now, int $departure): array
    {
        $instance = $this->ReadPropertyInteger('EnergyManagerInstanceID');
        $consumer = trim($this->ReadPropertyString('EnergyManagerConsumerId'));
        $manager = [
            'configured' => true, 'valid' => false, 'provider' => 'SEM-v1',
            'status' => 'SEM-v1: auf ersten Controller-Tick warten',
            'availableKwh' => null, 'coverage' => 0.0, 'ageS' => null,
            'forecastId' => null, 'consumerId' => $consumer, 'validUntil' => null,
        ];
        if (!class_exists('LunaSemForecastV1', false)) {
            $manager['status'] = 'SEM-v1: Parserdatei fehlt; DWD-Fallback bleibt verfuegbar';
            return $manager;
        }
        $cached = json_decode($this->ReadAttributeString('SEMForecastCache'), true);
        if (!is_array($cached) || ($cached['boundInstanceId'] ?? 0) !== $instance
            || ($cached['boundConsumerId'] ?? '') !== $consumer) return $manager;
        $manager['status'] = (string)($cached['status'] ?? 'SEM-v1: keine Daten');
        $manager['forecastId'] = $cached['forecastId'] ?? null;
        $manager['validUntil'] = $cached['validUntil'] ?? null;
        $manager['ageS'] = is_int($cached['generatedAt'] ?? null)
            ? max(0, $now - $cached['generatedAt']) : null;
        if (empty($cached['valid'])) return $manager;
        if (!is_int($cached['generatedAt'] ?? null) || !is_int($cached['validUntil'] ?? null)
            || $cached['generatedAt'] > $now + 120 || $cached['validUntil'] <= $now
            || $now - $cached['generatedAt'] > max(300, $this->ReadPropertyInteger('EnergyManagerMaxAgeS'))) {
            $manager['status'] = 'SEM-v1: zwischengespeicherte Prognose abgelaufen';
            return $manager;
        }
        $cfg = $this->regulatorConfig();
        $forecast = LunaSemForecastV1::estimateAvailableKwh(
            (array)($cached['slots'] ?? []), $now, $departure,
            (int)$cfg['phases'], (int)$cfg['minA'], (int)$cfg['maxA'],
            (int)$cfg['vehicleAcW'],
            $this->ReadPropertyInteger('EnergyManagerRequiredCoveragePct') / 100.0
        );
        $manager['coverage'] = $forecast['coverage'];
        $manager['availableKwh'] = $forecast['kwh'];
        $manager['valid'] = $forecast['kwh'] !== null;
        $manager['status'] = $manager['valid']
            ? (string)$cached['status'] . ' / Abdeckung ' . round(100 * $forecast['coverage']) . '%'
            : 'SEM-v1: ' . $forecast['status'];
        return $manager;
    }

    /**
     * Choose one complete forecast path. SEM-v1 is already NET of house/storage.
     * Never run it through the old gross-PV/BaseLoadForecastW parser.
     * No external SEM getter calls from UI/dashboard / GetDashboardData.
     */
    private function planningContext(int $now, int $departure): array
    {
        $dwd = LunaChargePlanner::expectedAcKwh(
            $this->forecastSlots($now), $now, $departure,
            (float)$this->ReadPropertyInteger('BaseLoadForecastW'),
            (float)$this->ReadPropertyInteger('VehicleAcMaxW') / 1000.0
        );
        $manager = [
            'configured' => false, 'valid' => false, 'status' => 'Nicht konfiguriert',
            'provider' => 'Keine', 'forecastId' => null, 'validUntil' => null,
            'availableKwh' => null, 'coverage' => 0.0, 'ageS' => null,
        ];
        $semInstance = $this->ReadPropertyInteger('EnergyManagerInstanceID');
        if ($semInstance > 0) {
            // Explicit SEM-v1 binding has priority over (but does not remove) the legacy source.
            $manager = $this->semPlanning($now, $departure);
        } else {
            // Legacy v1.2.5 JSON-variable path remains fully backwards compatible.
            $id = $this->ReadPropertyInteger('EnergyManagerForecastJsonID');
            if ($id > 0) {
                $manager['configured'] = true;
                $manager['provider'] = 'Legacy-JSON';
                if (!IPS_VariableExists($id)) {
                    $manager['status'] = 'Symcon-Variable nicht gefunden';
                } else {
                    $raw = GetValue($id);
                    $data = LunaEnergyManagerForecast::inspect(
                        is_string($raw) ? $raw : '', $now,
                        $this->ReadPropertyInteger('EnergyManagerMaxAgeS')
                    );
                    $manager['ageS'] = $data['ageS'];
                    if (!$data['valid']) {
                        $manager['status'] = $data['status'];
                    } else {
                        $cfg = $this->regulatorConfig();
                        $forecast = LunaEnergyManagerForecast::estimateAvailableKwh(
                            $data['slots'], $now, $departure,
                            (int)$cfg['phases'], (int)$cfg['minA'], (int)$cfg['maxA'],
                            (int)$cfg['vehicleAcW']
                        );
                        $manager['availableKwh'] = $forecast['kwh'];
                        $manager['coverage'] = $forecast['coverage'];
                        $manager['valid'] = $forecast['kwh'] !== null;
                        $manager['status'] = $manager['valid'] ? 'OK / ' . $data['status'] : $forecast['status'];
                    }
                }
            }
        }
        $enabled = $this->ReadPropertyBoolean('EnergyManagerUseForPlanning');
        $useManager = $enabled && $manager['valid'];
        $selected = $useManager ? $manager['availableKwh'] : $dwd;
        $source = $useManager
            ? ($semInstance > 0 ? 'SEM-v1' : 'Energiemanager')
            : ($dwd === null ? 'Keine' : ($enabled && $manager['configured'] ? 'DWD (Ersatzprognose)' : 'DWD'));
        return [
            'selectedKwh' => $selected, 'selectedSource' => $source,
            'manager' => $manager, 'dwdKwh' => $dwd,
        ];
    }

    private function regulatorConfig(): array
    {
        return [
            'phases' => in_array($this->ReadPropertyInteger('Phases'), [1, 3], true) ? $this->ReadPropertyInteger('Phases') : 3,
            'minA' => 6, 'maxA' => max(6, min(32, $this->ReadPropertyInteger('MaxCurrentA'))),
            'vehicleAcW' => max(1400, $this->ReadPropertyInteger('VehicleAcMaxW')),
            'capacityKwh' => $this->capacity(),
            'batteryReservePct' => $this->ReadPropertyInteger('BatteryReservePct'),
            'exportMarginW' => max(0, $this->ReadPropertyInteger('ExportMarginW')),
            'maxGridImportW' => $this->ReadPropertyInteger('MaxGridImportW'),
        ];
    }

    /** Gründe für eine noch gesperrte produktive Wallboxsteuerung. */
    private function liveGateIssues(): array
    {
        $issues = [];
        if (!$this->ReadPropertyBoolean('LiveControl')) $issues[] = 'LiveControl in der Instanz noch ausgeschaltet';
        if (!$this->ReadPropertyBoolean('CurrentControlVerified')) $issues[] = 'Ladestrom-Aktion an der Luna nicht geprueft';
        if (!$this->ReadPropertyBoolean('HardwareProtectionConfirmed')) $issues[] = 'Unabhaengige Absicherung / Lastmanagement nicht bestaetigt';
        if (!$this->ReadPropertyBoolean('PhasesVerified')) $issues[] = 'Aktive Phasen und Twingo-AC-Lader nicht bestaetigt';
        $phases = $this->ReadPropertyInteger('Phases');
        $maxA = $this->ReadPropertyInteger('MaxCurrentA');
        $vehicleW = $this->ReadPropertyInteger('VehicleAcMaxW');
        if (!in_array($phases, [1, 3], true)) $issues[] = 'Phasenzahl muss 1 oder 3 sein';
        if ($maxA < 6 || $maxA > 16) $issues[] = 'MaxCurrentA muss zwischen 6 und 16 A liegen';
        if ($vehicleW < 6 * 230 * $phases) $issues[] = 'Fahrzeugladeleistung liegt unter 6 A je eingestellter Phase';
        if ($this->ReadPropertyInteger('MaxGridImportW') <= 0) $issues[] = 'MaxGridImportW muss begrenzt und konfiguriert sein';
        if ($this->ReadPropertyBoolean('EnergyManagerUseForPlanning')) {
            if (!$this->ReadPropertyBoolean('EnergyManagerControlVerified')) $issues[] = 'Energiemanager-Planung nicht freigegeben';
            if ($this->ReadPropertyInteger('EnergyManagerInstanceID') > 0 && !$this->ReadPropertyBoolean('SEMControlVerified')) {
                $issues[] = 'SEM-v1-Livefreigabe nicht bestaetigt';
            }
        }
        return $issues;
    }

    private function mayLive(): bool
    {
        return $this->liveGateIssues() === [];
    }

    /** Nur ein neuer, erfolgreicher RAW-Poll zaehlt als neue Live-Messung. */
    private function updateLiveHealthyPolls(array &$state, array $data): void
    {
        if (empty($data['controlFresh']) || empty($data['connected']) || !empty($data['chargerFault'])) {
            $state['healthyControlPolls'] = 0;
            $state['lastHealthyRawTs'] = 0;
            return;
        }
        $rawTs = (int)($data['rawUpdated'] ?? 0);
        if ($rawTs > (int)($state['lastHealthyRawTs'] ?? 0)) {
            $state['healthyControlPolls'] = min(3, (int)($state['healthyControlPolls'] ?? 0) + 1);
            $state['lastHealthyRawTs'] = $rawTs;
        }
    }

    /** A Symcon action must be assigned, not just a writable variable. */
    private function actionAvailable(int $id): bool
    {
        if ($id <= 0 || !IPS_VariableExists($id)) return false;
        $meta = IPS_GetVariable($id);
        if (!array_key_exists('VariableCustomAction', $meta) && !array_key_exists('VariableAction', $meta)) {
            // Fallback for older test doubles. Real Symcon returns these fields.
            return true;
        }
        $custom = (int)($meta['VariableCustomAction'] ?? 0);
        $standard = (int)($meta['VariableAction'] ?? 0);
        return $custom > 1 || ($custom === 0 && $standard > 0);
    }

    /**
     * Track command acknowledgement by a NEW Charge-Amps status poll, never
     * by an optimistic local variable update alone. Stop remains prioritized.
     */
    private function reconcileLiveCommand(array &$state, array $d, int $now): void
    {
        $pending = $state['livePending'] ?? null;
        if (!is_array($pending)) return;
        $kind = (string)($pending['kind'] ?? '');
        $value = (int)($pending['value'] ?? 0);
        $rawTs = (int)($pending['rawTs'] ?? 0);
        $sentTs = (int)($pending['sentTs'] ?? 0);
        $observed = $kind === 'current'
            ? (int)$d['chargerCurrent'] === $value
            : (bool)$d['chargerEnable'] === ($kind === 'start');
        if (!empty($d['chargerFresh']) && (int)$d['rawUpdated'] > $rawTs && $observed) {
            $state['livePending'] = null;
            $state['liveControlStatus'] = 'LIVE: Befehl ' . (string)($pending['text'] ?? $kind) . ' bestaetigt';
            $state['lastCommandError'] = '';
        } elseif ($now - $sentTs > 240) {
            // An unconfirmed current/start must never result in blind repeat starts.
            $state['livePending'] = null;
            $msg = 'Befehl ' . (string)($pending['text'] ?? $kind) . ' nicht binnen 240 s durch einen neuen Luna-Poll bestaetigt';
            $state['lastCommandError'] = $msg;
            if ($kind !== 'stop') $state['liveCommandFault'] = $msg;
            $state['liveControlStatus'] = 'LIVE: ' . $msg;
            IPS_LogMessage('LunaSmartCharge', 'WARNUNG: ' . $msg);
        }
    }

    private function maybeSendCommand(array &$state, array $d, array $decision, int $now): void
    {
        $state['liveControlStatus'] = '';
        $issues = $this->liveGateIssues();
        if ($issues !== []) {
            $state['resumeRequestedAt'] = 0;
            $state['liveControlStatus'] = 'Simulation / gesperrt: ' . implode('; ', $issues);
            // Disabling live does NOT mean a remote STOP command is possible or sent.
            $state['livePending'] = null;
            $state['healthyControlPolls'] = 0;
            $state['lastHealthyRawTs'] = 0;
            $state['liveCommandFault'] = '';
            return;
        }
        $this->reconcileLiveCommand($state, $d, $now);
        if (empty($d['chargerFresh']) || !empty($d['chargerFault']) || !empty($d['chargerOffline'])) {
            $state['liveControlStatus'] = 'LIVE: Luna offline/gestoert; kein Cloudbefehl moeglich (Laden kann weiterlaufen)';
            return;
        }
        if (empty($d['connected'])) {
            $state['liveControlStatus'] = 'LIVE: kein Fahrzeug verbunden; warte auf einen sicheren Anschlussstatus';
            return;
        }
        if (!$this->actionAvailable((int)$d['enableID'])) {
            $state['liveControlStatus'] = 'LIVE GESPERRT: CA_LUNA_ENABLE hat keine aktive Symcon-Aktion';
            return;
        }
        $targetA = (int)$decision['amps'];
        $maxA = min(16, $this->ReadPropertyInteger('MaxCurrentA'),
            (int)floor($this->ReadPropertyInteger('VehicleAcMaxW') /
                (230 * $this->ReadPropertyInteger('Phases'))));
        if ($targetA !== 0 && ($targetA < 6 || $targetA > $maxA)) {
            $state['liveControlStatus'] = 'LIVE GESPERRT: ungueltiger Soll-Ladestrom';
            return;
        }
        // A stop only needs ENABLE; a missing current action must not inhibit
        // an otherwise possible emergency pause/stop request.
        if ($targetA > 0 && !$this->actionAvailable((int)$d['currentID'])) {
            $state['liveControlStatus'] = 'LIVE GESPERRT: CA_LUNA_MAX_CURRENT hat keine aktive Symcon-Aktion';
            return;
        }
        $isOn = (bool)$d['chargerEnable'];
        $currentA = (int)$d['chargerCurrent'];
        // A single, time-limited operator resume may bypass the *previous*
        // STOP's command interval. It never bypasses RAW polling, pending
        // acknowledgements, connector status or measured import limits.
        $resumeAt = (int)($state['resumeRequestedAt'] ?? 0);
        $resumeRequested = !(bool)$state['paused'] && $resumeAt > 0
            && $resumeAt <= $now && ($now - $resumeAt) <= 600;
        if (!$resumeRequested && $resumeAt > 0) {
            $state['resumeRequestedAt'] = 0;
        }
        $pending = $state['livePending'] ?? null;
        $fault = trim((string)($state['liveCommandFault'] ?? ''));
        // A stop is permitted even if a previous current command is pending.
        // Pausing always has priority over cloud-rate throttling of start/increase.
        if ($targetA === 0) {
            if (!$isOn) {
                $state['liveControlStatus'] = $resumeRequested
                    ? 'LIVE: Fortsetzen angefordert, aber noch keine Freigabe: ' . (string)$decision['reason']
                    : 'LIVE: Ladefreigabe aus (Soll 0 A)';
                return;
            }
            if (is_array($pending) && ($pending['kind'] ?? '') === 'stop') {
                $state['liveControlStatus'] = 'LIVE: Stoppbefehl gesendet, bestaetigende Luna-Messung ausstehend';
                return;
            }
            if (($state['lastCommandTarget'] ?? '') === 'stop'
                && $now - (int)($state['lastCommandTs'] ?? 0) < 20) {
                $state['liveControlStatus'] = 'LIVE: Stopp-Wiederholung kurzzeitig gesperrt';
                return;
            }
            $this->sendLiveCommand($state, $d, 'stop', false, $now);
            return;
        }
        if ($fault !== '') {
            $state['liveControlStatus'] = 'LIVE GESPERRT: ' . $fault . ' (LiveControl AUS/EIN zum erneuten Freigeben)';
            return;
        }
        if (!$d['controlFresh']) {
            $state['liveControlStatus'] = 'LIVE: Energiedaten zu alt; keine neue Ladefreigabe';
            return;
        }
        // Two independent valid Charge-Amps polls after outage/restart.
        // Decreasing current is allowed sooner, but starting/increasing is not.
        $wantsReduction = $isOn && $currentA > $targetA && $currentA >= 6;
        if (!$wantsReduction && (int)($state['healthyControlPolls'] ?? 0) < 2) {
            $state['liveControlStatus'] = 'LIVE: sichere Messwerte werden mit zweitem Luna-Poll bestaetigt';
            return;
        }
        if (is_array($pending)) {
            $state['liveControlStatus'] = 'LIVE: ' . (string)($pending['text'] ?? 'Befehl') . ' - Statusbestaetigung ausstehend';
            return;
        }
        $needsCurrent = $currentA !== $targetA;
        if (!$needsCurrent && $isOn) {
            $state['resumeRequestedAt'] = 0;
            $state['liveControlStatus'] = 'LIVE: Regler aktiv, Luna auf ' . $targetA . ' A';
            return;
        }
        $last = (int)($state['lastCommandTs'] ?? 0);
        $interval = max(60, $this->ReadPropertyInteger('CommandIntervalS'));
        // Reduce charging current earlier to react to load/PV change.
        if ($wantsReduction) $interval = min($interval, 20);
        if ($now - $last < $interval && !$resumeRequested) {
            $state['liveControlStatus'] = 'LIVE: Cloud-Befehlspause; Soll ' . $targetA . ' A';
            return;
        }
        if ($needsCurrent) {
            // Set the current first. The charging enable may only follow a
            // separate, newer RAW status poll showing the requested current.
            $this->sendLiveCommand($state, $d, 'current', $targetA, $now);
            return;
        }
        if (!$isOn) {
            $this->sendLiveCommand($state, $d, 'start', true, $now);
        }
    }

    private function sendLiveCommand(array &$state, array $d, string $kind, $value, int $now): void
    {
        $text = $kind === 'current' ? 'Ladestrom ' . (int)$value . ' A'
            : ($kind === 'stop' ? 'Laden stoppen' : 'Laden freigeben');
        $id = $kind === 'current' ? (int)$d['currentID'] : (int)$d['enableID'];
        try {
            // RequestAction invokes the user-installed CA_LUNA_* action script,
            // not a local SetValue and not a second cloud client.
            $ok = RequestAction($id, $value);
            if ($ok === false) throw new RuntimeException('RequestAction lieferte FALSE');
            $state['livePending'] = [
                'kind' => $kind, 'value' => $kind === 'current' ? (int)$value : (int)(bool)$value,
                'text' => $text, 'sentTs' => $now, 'rawTs' => (int)$d['rawUpdated'],
            ];
            $state['lastCommandTs'] = $now;
            $state['lastCommandTarget'] = $kind === 'current' ? 'current=' . (int)$value : $kind;
            if ($kind === 'stop') {
                $state['lastStopOrigin'] = !empty($state['paused']) ? 'manual' : 'automatic';
                // An automatic safety or PV stop cancels a previous resume wish.
                if (empty($state['paused'])) $state['resumeRequestedAt'] = 0;
            }
            if ($kind === 'start') $state['resumeRequestedAt'] = 0;
            $state['lastCommandError'] = '';
            $state['liveControlStatus'] = 'LIVE: ' . $text . ' an Luna gesendet; Bestaetigung ausstehend';
            if ($kind === 'start' || $kind === 'stop') $state['lastSwitchTs'] = $now;
            IPS_LogMessage('LunaSmartCharge', $text . ' | ' . (string)($state['reason'] ?? ''));
        } catch (Throwable $e) {
            $message = substr($e->getMessage(), 0, 250);
            $state['lastCommandTs'] = $now;
            $state['lastCommandError'] = $message;
            $state['liveControlStatus'] = 'LIVE: Aktion fehlgeschlagen: ' . $message;
            if ($kind !== 'stop') $state['liveCommandFault'] = 'Letzter Befehl fehlgeschlagen: ' . $message;
            IPS_LogMessage('LunaSmartCharge', 'WARNUNG: ' . $text . ' fehlgeschlagen: ' . $message);
        }
    }

    private function outputVariables(array $state, array $decision, array $d, array $planning, int $now): void
    {
        $est = $this->displayEstimate($state, $decision['estimate']);
        $this->writeIfChanged('Mode', $state['mode'] === 'now' ? 1 : 0);
        $this->writeIfChanged('Paused', (bool)$state['paused']);
        $this->writeIfChanged('EntryRequired', (bool)$state['entryRequired']);
        $this->writeIfChanged('VehicleSoC', (float)($est['soc'] ?? 0));
        $this->writeIfChanged('VehicleRange', (float)($est['rangeKm'] ?? 0));
        $this->writeIfChanged('ChargeEnergy', (float)($state['active']['energyAcKwh'] ?? 0));
        $this->writeIfChanged('ActiveApiSession', (string)($state['active']['apiSessionId'] ?? ''));
        $this->writeIfChanged('SessionSyncStatus', (string)($state['sessionSync'] ?? 'ok'));
        $fullText = 'Keine abgeschlossene 100%-Ladung erkannt';
        if (is_array($state['active'] ?? null)) {
            $session = $state['active'];
            if ((int)($session['chargeCompleteTs'] ?? 0) > 0) {
                $fullText = '100 % automatisch erkannt: fertig, Stecker noch angeschlossen';
            } elseif ((int)($session['fullCandidateSince'] ?? 0) > 0) {
                $elapsed = max(0, $now - (int)$session['fullCandidateSince']);
                $fullText = '100%-Bestaetigung: ' . min(15, (int)floor($elapsed / 60)) . ' / 15 Minuten';
            }
        }
        $this->writeIfChanged('FullChargeStatus', $fullText);
        $this->writeIfChanged('TargetCurrent', (int)$decision['amps']);
        $this->writeIfChanged('Reason', (string)$decision['reason']);
        $this->writeIfChanged('Simulation', !$this->mayLive());
        $this->writeIfChanged('LiveControlStatus', (string)($state['liveControlStatus'] ?? 'Nicht initialisiert'));
        $this->writeIfChanged('LastWallboxCommand', (string)($state['lastCommandTarget'] ?? '-') .
            ' | ' . ((int)($state['lastCommandTs'] ?? 0) > 0 ? date('d.m. H:i:s', (int)$state['lastCommandTs']) : 'noch keiner'));
        $sync = (string)($state['sessionSync'] ?? 'ok');
        $this->writeIfChanged('DataQuality', $est['quality'] . ($d['sensorsFresh'] ? '' : ' | Energiedaten nicht aktuell') .
            ($sync === 'ok' ? '' : ' | Sitzung: ' . $sync));
        $manager = $planning['manager'];
        $this->writeIfChanged('EnergyManagerStatus', (string)$manager['status']);
        $this->writeIfChanged('ForecastSource', (string)$planning['selectedSource']);
        $this->writeIfChanged('EnergyManagerCoverage', (float)round(100 * (float)$manager['coverage'], 1));
        $this->writeIfChanged('EnergyManagerSnapshot', (string)($manager['forecastId'] ?? ''));
        $this->writeIfChanged('EnergyManagerEvKwh', (float)($manager['availableKwh'] ?? 0.0));
        $plan = LunaChargingPlan::summarize(
            $decision['neededAcKwh'], $planning['selectedKwh'], $now,
            (int)$state['departure'], (int)$this->regulatorConfig()['phases'],
            (int)$this->regulatorConfig()['maxA'],
            $this->ReadPropertyInteger('VehicleAcMaxW'),
            $planning['selectedSource'], (string)$manager['status']
        );
        $this->writeIfChanged('PlanPreview', $plan['note'] . ' | Quelle: ' . $planning['selectedSource'] .
            ' | Netz-Ergaenzung ca. ' . ($plan['minGridAcKwh'] === null ? '?' : number_format($plan['minGridAcKwh'], 1, ',', '.')) . ' kWh');
    }

    /**
     * Display-only fallback: if the API meter becomes unreliable, show the
     * LAST known estimate rather than visually resetting the progress bar.
     * The charge regulator itself continues to use its strictly verified
     * estimate and never consumes this display-only value.
     */
    private function displayEstimate(array $state, array $regulatorEstimate): array
    {
        if (!empty($regulatorEstimate['valid']) || empty($state['active'])
            || ($state['active']['socAnchorPct'] ?? null) === null) {
            return $regulatorEstimate;
        }
        $sample = $state['active'];
        $sample['meterValid'] = true; // only known, already accepted kWh in state
        $known = LunaVehicleModel::estimate($sample, $this->capacity(), $state['learned']);
        if (empty($known['valid'])) return $regulatorEstimate;
        $known['stale'] = true;
        $known['quality'] = 'Letzter bestaetigter SoC-Stand; Zaehlerluecke noch offen';
        return $known;
    }

    private function writeIfChanged(string $ident, $value): void
    {
        $id = $this->GetIDForIdent($ident);
        if (GetValue($id) !== $value) {
            $this->SetValue($ident, $value);
        }
    }

    private function buildPayload(array $state, int $now, ?array $d = null, ?array $decision = null, ?array $planning = null): array
    {
        if ($d === null) $d = $this->inputData($now);
        if ($planning === null) $planning = $this->planningContext($now, (int)$state['departure']);
        if ($decision === null) {
            $decision = LunaChargeRegulator::decide($state, $d, $this->regulatorConfig(), $planning['selectedKwh'], $now);
        }
        $cfg = $this->regulatorConfig();
        $planSummary = LunaChargingPlan::summarize(
            $decision['neededAcKwh'], $planning['selectedKwh'], $now,
            (int)$state['departure'], (int)$cfg['phases'], (int)$cfg['maxA'],
            (int)$cfg['vehicleAcW'], $planning['selectedSource'], (string)$planning['manager']['status']
        );
        $learningEvidence = LunaVehicleModel::learningEvidence($state['history'], $state['active'], $this->capacity());
        $history = [];
        foreach (array_slice($state['history'], 0, 12) as $row) {
            $history[] = [
                'id' => $row['id'], 'plugTs' => $row['plugTs'], 'unplugTs' => $row['unplugTs'],
                'energyAcKwh' => $row['energyAcKwh'], 'energySource' => $row['energySource'] ?? 'api', 'meterValid' => $row['meterValid'],
                'odoKm' => $row['odoKm'], 'socAnchorPct' => $row['socAnchorPct'],
                'socAnchorMoment' => $row['socAnchorMoment'],
                'actualEndSocPct' => $row['actualEndSocPct'],
                'endSocSource' => $row['endSocSource'] ?? null,
                'chargeCompleteTs' => $row['chargeCompleteTs'] ?? null,
                'externallyCharged' => $row['externallyCharged'], 'entrySkipped' => $row['entrySkipped']
            ];
        }
        $displayEstimate = $this->displayEstimate($state, $decision['estimate']);
        return [
            'now' => $now, 'isDemo' => false, 'isLive' => $this->mayLive(),
            'liveStatus' => (string)($state['liveControlStatus'] ?? 'Noch kein Regelzyklus'),
            'liveGateIssues' => $this->liveGateIssues(),
            'liveHealthyPolls' => (int)($state['healthyControlPolls'] ?? 0),
            'livePending' => $state['livePending'] ?? null,
            'liveCommandFault' => (string)($state['liveCommandFault'] ?? ''),
            'connected' => $d['connected'], 'chargerFresh' => $d['chargerFresh'],
            'chargerOffline' => $d['chargerOffline'], 'chargePointStatus' => $d['chargePointStatus'],
            'chargerFault' => $d['chargerFault'], 'chargerFaultFresh' => $d['chargerFaultFresh'],
            'sensorsFresh' => $d['sensorsFresh'], 'chargerAge' => $d['chargerAge'],
            'connectorStatus' => $d['connectorStatus'], 'chargerEnabled' => $d['chargerEnable'],
            'mode' => $state['mode'], 'paused' => $state['paused'], 'entryRequired' => $state['entryRequired'],
            'active' => $state['active'] === null ? null : [
                'id' => $state['active']['id'], 'plugTs' => $state['active']['plugTs'],
                'apiSessionId' => (string)($state['active']['apiSessionId'] ?? ''),
                'apiSessionIds' => $state['active']['apiSessionIds'] ?? [],
                'energyAcKwh' => $state['active']['energyAcKwh'], 'meterValid' => $state['active']['meterValid'],
                'meterIssue' => $state['active']['meterIssue'], 'odoKm' => $state['active']['odoKm'],
                'socAnchorPct' => $state['active']['socAnchorPct'],
                'socAnchorMoment' => $state['active']['socAnchorMoment'],
                'entrySkipped' => $state['active']['entrySkipped'],
                'actualEndSocPct' => $state['active']['actualEndSocPct'] ?? null,
                'endSocSource' => $state['active']['endSocSource'] ?? null,
                'chargeCompleteTs' => $state['active']['chargeCompleteTs'] ?? null,
                'fullCandidateSince' => (int)($state['active']['fullCandidateSince'] ?? 0),
            ],
            'history' => $history,
            'sessionSync' => (string)($state['sessionSync'] ?? 'ok'),
            'sessionGapStartTs' => (int)($state['sessionLastGapFrom'] ?? 0),
            'sessionGapEndTs' => (int)($state['sessionLastGapTo'] ?? 0),
            'sessionLastRecoveredKwh' => (float)($state['sessionLastRecoveredKwh'] ?? 0),
            'sessionOfflineSince' => (int)($state['sessionOfflineSince'] ?? 0),
            'sessionDisconnectPending' => ((int)($state['disconnectCandidateSince'] ?? 0) > 0),
            'estimate' => $displayEstimate, 'learned' => $state['learned'],
            'learningEvidence' => $learningEvidence,
            'energyManager' => $planning['manager'], 'planning' => $planSummary,
            'forecastSource' => $planning['selectedSource'], 'dwdForecastAcKwh' => $planning['dwdKwh'],
            'targetSoc' => $decision['targetSoc'], 'targetCurrent' => $decision['amps'],
            'reason' => $decision['reason'], 'urgent' => $decision['urgent'],
            'routeImpossible' => $decision['routeImpossible'],
            'neededAcKwh' => $decision['neededAcKwh'], 'forecastAcKwh' => $decision['forecastAcKwh'],
            'tripKm' => $state['tripKm'], 'departure' => $state['departure'],
            'departureAuto' => !empty($state['departureAuto']), 'departureTime' => (string)($state['departureTime'] ?? '07:30'),
            'desiredSoc' => $state['desiredSoc'], 'reserveSoc' => $state['reserveSoc'],
            'houseBatteryReservePct' => $this->ReadPropertyInteger('BatteryReservePct'),
            'pvW' => $d['pvW'], 'gridW' => $d['gridW'], 'batteryW' => $d['batW'],
            'batterySoc' => $d['batSoc'], 'houseW' => $d['houseW'], 'heatPumpW' => $d['heatW'],
            'wallboxW' => $d['wallboxW'], 'chargerCurrent' => $d['chargerCurrent'],
            'lastCommandError' => $state['lastCommandError'],
            'lastCommandTarget' => $state['lastCommandTarget'] ?? '',
            'lastCommandTs' => (int)($state['lastCommandTs'] ?? 0),
            'controlFresh' => $d['controlFresh'], 'gridAge' => $d['gridAge'],
            'learningCapacityKwh' => $this->capacity()
        ];
    }
    private function uiTheme(): array
    {
        $cfg = [];
        foreach (LunaUiTheme::defaults() as $key => $default) {
            if (is_int($default)) $cfg[$key] = $this->ReadPropertyInteger($key);
            elseif (is_bool($default)) $cfg[$key] = $this->ReadPropertyBoolean($key);
            else $cfg[$key] = $this->ReadPropertyString($key);
        }
        return $cfg;
    }

}
