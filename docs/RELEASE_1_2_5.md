# Luna SmartCharge v1.2.5 (Build 11) — Energiemanager-Vorbereitung

**Ausgangsbasis:** funktionierendes SmartCharge v1.2.4 in Instanz `14264` (Name `luna`). Keine Neuinstallation; bestehende `SmartCharge/module.json` und Dashboard-GUID bleiben identisch. Die bestätigte Smartphone-Startseite, der grüne Twingo, Light/Dark, Glow und die Bedienelemente bleiben erhalten.

## Was neu ist

1. **Optionale Energiemanager-Schnittstelle:** Neue Eigenschaft `EnergyManagerForecastJsonID` für den JSON-Stundenplan des separaten Haus-Energiemanagers (eigene interne Schnittstelle `symcon.energy-hourly.v1`). 24–72 Uhrzeit-Slots ohne zusätzliche API-Abfragen. Erwartet mindestens `pvW`, `houseW` inkl. Wärmepumpe sowie *entweder* `batteryReserveW` oder ein ausdrücklich berechnetes `evAvailableW`.
2. **Frische- und Plausibilitätsprüfung:** `generatedAt` und bis zu 72 stündliche Slots, DST-sichere Unix-Zeiten, eindeutige volle Stunden, plausible Watt-Werte, kein doppelt abgezogener Wärmepumpenverbrauch. Maximalalter standardmäßig 7.200 s. Fehlende Abschnitte werden nicht extrapoliert; mindestens 90 % Abdeckung bis zur Abfahrt erforderlich.
3. **Physikalisch mögliche Prognose:** Unter der Mindestladeleistung (6 A × feste Phasenzahl × 230 V) wird keine nutzbare EV-Energie angerechnet. Maximale Prognose berücksichtigt die tatsächlichen ganzzahligen Ladestromstufen und den im Fahrzeug eingestellten AC-Lader.
4. **Unverbindliche Ladeplanung:** `PlanPreview` zeigt, ob der Energiebedarf rechnerisch bis zur Abfahrt ladbar ist, wie viel volle Ladezeit mindestens nötig ist und wie viel Netzergänzung *grob* erforderlich bleibt. PV-Energie wird für die Vorschaurechnung um 25 % reduziert. Kein Anspruch auf eine garantierte Netzstrom- oder Abfahrtssicherung.
5. **Lernmodell transparenter:** In **Ladungen → Lernendes Fahrzeugmodell** werden bei vorhandenen echten Messpaaren die zuletzt verarbeiteten 80/20-Berechnungen für Fahrverbrauch und Ladeeffizienz mit Zahlen angezeigt. Die bisherige Lernformel selbst wurde nicht geändert.
6. **Neue Symcon-Variablen:** `EnergyManagerStatus` (Text), `EnergyManagerEvKwh` (Float), `PlanPreview` (Text). Bei fehlendem SoC kein erfundener Ladeplan.

## Wichtige Sicherheitsregel

`EnergyManagerUseForPlanning = false` ist der **Standard**: Der Energiemanager wird nur beobachtet. Das **bisherige DWD-Prognoseverhalten** bleibt für die Regelentscheidung erhalten. Erst wenn du bewusst `EnergyManagerUseForPlanning` aktivierst und das Datenformat in der Simulation geprüft hast, wird die neue Vorhersage für die berechnete Ladeentscheidung verwendet; fehlt sie, fällt die Planung auf DWD zurück.

Wenn `EnergyManagerUseForPlanning` aktiv ist, ist für einen späteren Livebetrieb zusätzlich `EnergyManagerControlVerified = true` erforderlich. Die bestehenden unabhängigen Live-Sicherheitsfreigaben gelten weiterhin. Das Modul schickt im Standardzustand **keinen Befehl** an die Charge Amps Luna; die echte Leistungsmessung und schnell wirkender elektrischer Schutz bleiben unabhängig.

## Update auf GitHub

Nur diese Dateien neu/ersetzen:

```text
library.json
SmartCharge/module.php
SmartCharge/module.html
SmartCharge/form.json
libs/VehicleModel.php
libs/EnergyManagerForecast.php       (NEU)
libs/ChargingPlan.php                (NEU)
docs/RELEASE_1_2_5.md               (NEU)
docs/ENERGIEMANAGER_SCHNITTSTELLE_v1.md (NEU)
docs/Diagnose_Energiemanager_SmartCharge.php (NEU)
```

1. Im **vorhandenen** GitHub-Repository auf **dem von Symcon verwendeten Branch** austauschen und committen; **keinen Ordner auf oberster Ebene zusätzlich** anlegen (Symcon behandelt unbekannte Root-Verzeichnisse als Module).
2. **Kern-Instanzen → Modules → Aktualisieren**. Instanz **`14264`** behalten, nicht löschen; ggf. `IPS_ApplyChanges(14264)` und Kachel neu öffnen.
3. Version in der Instanzkonfiguration: **v1.2.5**. Tiefer in der App **Details → Einstellungen & Design**: **UI v1.2.5**.
4. Neue Konfiguration unter **Energiemanager: Stundenprognose**. Solange das Modul parallel entwickelt wird, `EnergyManagerForecastJsonID = 0` und `EnergyManagerUseForPlanning = aus` belassen.
5. Die DWD-Brücke bleibt unverändert in `ForecastJsonID = 40062`. Die neue JSON-Variable ist ausdrücklich eine **andere Quelle**; die alte DWD-Quelle nicht überschreiben.
6. `LiveControl` **aus** lassen. In `PlanPreview` darf ohne dokumentierten Fahrzeug-SoC kein konkreter Energiebedarf behauptet werden.

## Tests

Reine PHP-Tests für Parser, Leistungsschwelle, 90-%-Abdeckung, Veraltung, Schema, Backup/DWD, Abschlagsplanung, Lernbelege; bestehende Regler- und Mock-Modultests; Chromium-UI bei 320/390/430 px inkl. Klick auf „Lernendes Fahrzeugmodell“. **Kein End-to-End-Test an deiner echten IP-Symcon- oder Charge-Amps-Installation.**
