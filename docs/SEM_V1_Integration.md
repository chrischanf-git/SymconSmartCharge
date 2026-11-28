# SmartCharge ↔ Symcon EnergyManager, Vertrag SEM-v1

**Stand: SmartCharge 1.2.6 / Build 12, 29.11.2026**

## 1. Was dieses Release tatsächlich liefert

SmartCharge enthält einen **lauffähigen, rein lesenden Consumer-Adapter** für die vom Energiemanager vorgeschlagene Schnittstelle. Der Energiemanager selbst ist ein **separates Projekt**. Der Entwurf `SymconEnergyManager_Schnittstelle_v1(1).zip` enthält ausschließlich Spezifikation, Schema und fiktive Daten; der dort angekündigte Getter ist **noch nicht implementiert**. SmartCharge kann daher bereits installiert werden, zeigt bis zur tatsächlichen Implementierung aber den Status „SEM_GetForecast im Energiemanager noch nicht implementiert“ an.

Vorgesehener Aufruf, **ausschließlich einmal im 60-Sekunden-Reglertakt**:

```php
$json = SEM_GetForecast($energyManagerInstanceId, 'smartcharge-main');
```

Die Funktion muss beim Erstellen des Energiemanagers als `public function GetForecast(string $consumerId): string` mit Modulpräfix `SEM` exportiert sein. Sie darf nur fertige Cache-Daten zurückgeben und weder einen Rechenlauf noch eine Wallboxaktion auslösen. Beim gleichen Forecaststand bleiben `forecastId` und `generatedAt` unverändert. Der tatsächliche Produzent muss diese Semantik implementieren.

## 2. Installation – bestehende Instanz behalten

1. In dein bestehendes GitHub-Repository `SymconSmartCharge` die Update-Dateien aus dem beiliegenden ZIP **in gleicher Verzeichnisstruktur** ersetzen/ergänzen, einschließlich der **neuen `libs/SemForecastV1.php`**. Nicht die ZIP selbst hochladen, kein zusätzlicher Ordner über `library.json`.
2. Committen; in IP-Symcon unter **Kern-Instanzen → Modules** aktualisieren.
3. Die bestehende Instanz **14264 (`luna`) nicht löschen**. Die Controller-Version in der Konfiguration muss **1.2.6** anzeigen. Nach dem Update `IPS_ApplyChanges(14264)` ausführen, falls nötig.
4. In der Kachel die Unterseite **Details** öffnen. Dort steht **UI v1.2.6** und unter „Laderegelung“ nun die Prognosequelle samt Energiemanagerstatus. Das unabhängige Dashboard enthält dieselbe Quellenangabe.
5. Die funktionierende DWD-Prognose **Variable 40062** als `ForecastJsonID` belassen. Das bisherige `EnergyManagerForecastJsonID` bleibt für ein altes `symcon.energy-hourly.v1`-Format erhalten und wird nur verwendet, wenn `EnergyManagerInstanceID = 0` ist.

## 3. Neue Konfiguration

Unter **„Energiemanager: SEM-v1 oder bisherige JSON-Stundenprognose“**:

| Eigenschaft | Empfehlung zum Einstieg | Bedeutung |
|---|---|---|
| `EnergyManagerInstanceID` | `0` bis zur SEM-Installation | Echte Energiemanager-Instanz-ID, keine SmartCharge-ID |
| `EnergyManagerConsumerId` | `smartcharge-main` | Muss im SEM registriert sein und exakt zur Antwort passen |
| `EnergyManagerRequiredCoveragePct` | `95` | Minimum gültiger Intervalle bis zur Abfahrt; keine Hochrechnung unbekannter Zeit |
| `EnergyManagerMaxAgeS` | `7200` (zusätzliche Obergrenze) | **`validUntil` geht immer vor**; ab Ablauf kein SEM-Budget |
| `EnergyManagerUseForPlanning` | **AUS** für Diagnose | Bei EIN: gültige SEM-Werte statt DWD zur Vorschauplanung verwenden |
| `EnergyManagerControlVerified` | **AUS** | Bestehende Live-Sicherheitsprüfung |
| `SEMControlVerified` | **AUS** | Zusätzliche Live-Prüfung für den neuen SEM-Adapter |
| `LiveControl` | **AUS** | Solange keine reale Inbetriebnahme erfolgt ist, ändert sich das nicht |

Wenn der SEM-Getter verfügbar ist: Instanz-ID eintragen, **Planung zunächst AUS lassen**, einen Tick abwarten und Diagnosewerte im Objektbaum prüfen. Erst nach stimmigen Echtwerten `EnergyManagerUseForPlanning` aktivieren und weiter im Simulationsbetrieb beobachten. Danach reale Stromregelung separat und unter elektrotechnischer Absicherung verifizieren. **Dieses Release aktiviert keine Wallbox selbst.**

## 4. Sicherheits- und Bilanzregeln

- `schemaVersion=1`, `producer=SymconEnergyManager`, `consumerId` exakt, `budgetKind=advisory`, `houseScope=excluding_managed_flexible_and_storage`, `storagePolicy=pv_charge_priority_no_flex_discharge`, `isExample=false` sind Pflicht.
- Headerzeitstempel und `now < validUntil` werden geprüft. Ein abgelaufener oder fehlender Snapshot ist unbrauchbar.
- `startTs`/`endTs` sind **[Beginn, Ende)** in Unixsekunden; 25 Teilstundenintervalle sind **keine 25 Stützpunkte**. Zeitumstellungen sind dadurch eindeutig.
- In einem gültigen Slot wird `availableFlexibleW` **direkt** verwendet, **ohne** `BaseLoadForecastW`, Wärmepumpe, Speicherladung, Sicherheitsreserve usw. erneut abzuziehen.
- `valid=false` / `availableFlexibleW=null` = unbekannt, **nicht 0 W**. Nur tatsächlich gültige Sekunden zählen zur Abdeckung. Mindestabdeckung standardmäßig 95 %, sonst vollständiger, als Ersatz gekennzeichneter DWD-Berechnungsweg.
- SEM-Werte sind **nur prognostizierte, nicht exklusiv reservierte** Ladebudgets. Die laufende Reglerentscheidung benötigt weiterhin aktuelle Netz-, PV-, Batterie- und Wallboxmesswerte. Software-Kontrolle ist kein unabhängiger elektrischer Überlastschutz.
- Ladeleistung wird für die Energieprognose an feste Phasen, 6-A-Mindeststrom, ganze Ampere, Maximalstrom und Fahrzeuglader angepasst. Eine prognostizierte Leistung unter dieser Schwelle wird nicht als zukünftige Autoladung gutgeschrieben.
- Der Adapter erkennt defekte Rechenbilanzen, widersprüchliche Qualität, alte Daten, falsche Verbraucherkennung und fehlende Intervalle; nach einem Fehler wird keine veraltete gültige SEM-Prognose weiterverwendet.

## 5. Ressourcen-/Schreibverhalten

Ein aktiver SmartCharge-Controller ruft **maximal einmal je `Tick` (standardmäßig 60 s)** den SEM-Getter auf. **Weder die Smartphone-Kachel noch das Dashboard führen einen SEM-Getter-Aufruf aus.** Als instanzeigener Cache wird nur bei einem geänderten Snapshot oder Diagnosezustand geschrieben; das fortlaufend wachsende Datenalter wird nicht mitgespeichert. Der Getter im Energiemanager sollte selbst keine Rechenarbeit auslösen.

## 6. Diagnose

Das beigefügte `docs/Diagnose_SEM_v1_SmartCharge.php` ist nur lesend. Standardinstanz `14264`.

Neue SmartCharge-Variablen: `EnergyManagerStatus`, `EnergyManagerEvKwh` (kWh bis Abfahrt), `EnergyManagerCoverage` (%), `EnergyManagerSnapshot` (Forecast-ID), `ForecastSource` (SEM-v1 / DWD-Ersatz / DWD / Keine), `PlanPreview`.

**Wenn noch kein SEM existiert, ist Folgendes korrekt:** `EnergyManagerInstanceID=0`, `EnergyManagerUseForPlanning=AUS`, `ForecastSource=DWD` (oder `Keine` bei zu kurzer DWD-Prognose). Eine vollständig fehlende SEM-Funktion ist kein Grund, die funktionsfähige DWD-Integration oder die UI neu aufzubauen.

## 7. Tests

Mitgelieferte Tests: `php tests/test_sem_forecast_v1.php` (vier Originalverträge inkl. Teilstunden, Nullwerte, Lücken, DST, unzulässige Bilanz, falsche Consumer-ID, Sample-Sperre) und `php tests/test_sem_integration.php` (Mock-SEM-Getter, maximal ein Aufruf je Tick, Cache, Fallback, zusätzlicher Live-Gate) und `php tests/test_sem_missing_getter.php` (Betrieb ohne installierten Provider). Alte Tests bleiben erhalten. Keine dieser Prüfungen sendet echte Ladebefehle.
