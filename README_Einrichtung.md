## v1.2.15 (Build 21): 100 %-Ladeende nach 15 Minuten automatisch dokumentieren

Wenn die Luna bei weiterhin verbundenem Fahrzeug einen Ladeabschluss (`Finishing`, `Finished` oder Fahrzeugpause `SuspendedEV` bei aktiver Luna-Freigabe) meldet und SmartCharge anhand gueltiger Ladedaten einen Fahrzeug-SoC >= 99,5 % schaetzt, beginnt eine **15-Minuten-Bestaetigung**. Die Ladung muss waehrenddessen ohne nennenswerte Leistungsaufnahme (< 150 W) und mit mindestens zwei verschiedenen, frischen Luna-Cloudpolls verbunden bleiben. Keine automatische Vollmeldung bei `Faulted`, Offline, manueller Pause, `SuspendedEVSE` ohne eigenen belegten 100%-Stopp, unklaren Messwerten oder fehlenden Fahrzeugdaten. Die Pruefung startet bei einer Unterbrechung neu.

Nach den 15 Minuten wird **`actualEndSocPct = 100.0` mit `endSocSource = automatic_full`** in der bestehenden persistenten Ladesitzung gespeichert. Dieser Wert ist *aus Ladeende und AC-Energie abgeleitet*, **nicht der gemessene Akku-SoC des Renault**. Die Kachel zeigt die als fertig markierte Ladung **sofort unter Meine Ladungen**, obwohl der Stecker noch angeschlossen ist. Die physische Steck-Sitzung bleibt fuer sauberes Offline-Recovery und kumulierte kWh offen und wird erst beim bestaetigten Abstecken einmalig im historischen `history` archiviert. Wird in der Zwischenzeit erneut Strom geladen, nimmt SmartCharge die automatische Fertigmeldung zurueck und verfolgt die gleiche Session-ID weiter. Korrigierbare End-SoC-Daten und Session-ID bleiben erhalten.

Die aus einer Schaetzung abgeleiteten 100 % werden **NICHT** fuer die automatische Kalibrierung des Fahrzeug-/Effizienzmodells als gemessene 100 % genutzt. Ein spaeter manuell dokumentierter echter End-SoC kann das ersetzen. Die Statusvariable `FullChargeStatus` informiert ueber die laufende 15-Minuten-Pruefung und die fertige Ladung.

**Achtung:** Ohne direktes Renault-SoC-Signal kann SmartCharge den echten 100-%-Wert nicht sicher wissen. Wenn die Schaetzung nicht >= 99,5 % anzeigt oder die Luna keinen passenden Ladeendestatus liefert, wird KEINE 100-%-Angabe erfunden. Dann den echten End-SoC bitte manuell in der Ladesitzung eintragen.

**Installation:** Das gesamte Paket in den vorhandenen GitHub-Branch kopieren und Dateien ersetzen; Symcon-Modul aktualisieren, vorhandene Instanz **14264** (nicht loeschen) uebernehmen. Wegen bereits moeglicher LIVE-Ladebefehle nur beaufsichtigt bzw. bei sicherer Ladepause aktualisieren. Die bestehenden Live-Freigaben werden nicht veraendert. Kompatible Modul-GUIDs und Einstellungen bleiben bestehen. Die 15-Minuten-Marke gilt ab dem ersten nach dem Update beobachteten, geeigneten Ladeendestatus (rueckwirkend wird nichts als voll geraten).

Weitere Details: `docs/RELEASE_1_2_15.md`.

---

## v1.2.14 (Build 20): SEM-v1-Instanzauswahl korrigiert

**Problem:** In v1.2.13 war das Formularfeld `EnergyManagerInstanceID` faelschlich als `NumberSpinner` definiert. Deshalb fehlte der Knopf zum Auswaehlen einer Symcon-Instanz.

**Loesung:** `SmartCharge/form.json` nutzt jetzt das offizielle Formularelement `SelectInstance` mit unveraendertem Eigenschaftsnamen `EnergyManagerInstanceID`. Im Abschnitt **Energiemanager: SEM-v1 oder bisherige JSON-Stundenprognose** laesst sich die existierende Energiemanager-Instanz aus dem Objektbaum auswaehlen. Es wird nicht automatisch eine Instanz angelegt oder verbunden. Da die Modul-GUID des getrennten Energiemanagers in SmartCharge nicht fest vorgegeben ist, zeigt der Dialog alle Instanzen. Die richtige Energiemanager-Instanz anhand ihres Namens auswaehlen. Ohne installiertes SEM den Wert bei 0 belassen.

**Kompatibilitaet/Sicherheit:** Die bestehende Ganzzahl-Eigenschaft und der zuvor gespeicherte Wert bleiben erhalten. Keine Veraenderung an `SEM_GetForecast()`, Session-Tracking, Laderegelung, Hardwarefreigaben, LiveControl oder Fahrzeugdaten. Das Modulupdate setzt keine Ladebefehle ab. Aktiver Livebetrieb sollte nicht mitten in einem unbeaufsichtigten Ladevorgang aktualisiert werden: vor dem Update die tatsaechliche Luna-Freigabe/Leistungsgrenze kontrollieren.

**Installation:** Das vollstaendige ZIP entpacken und alle Dateien auf den bestehenden GitHub-Branch von `SymconSmartCharge` hochladen, Modul aktualisieren, Management-Konsole neu oeffnen, Instanz **14264** (nicht loeschen) aufrufen und nach `Energiemanager: SEM-v1` suchen. Eine manuelle Eingabe der ID ist nicht mehr notwendig. Nach Wahl der Instanz **Uebernehmen**. Solange die SEM-Prognosefunktion nicht verfuegbar oder nicht geprueft ist, DWD als Fallback belassen und zusaetzliche SEM-Livefreigabe nicht aktivieren.

---

## v1.2.13 (Build 19): Manuelles Fortsetzen repariert

**Problem in v1.2.12:** Nach manueller Pause behandelte der Regler den STOP wie eine automatische PV-Pause (3 Minuten) und blockierte anschließend auch einen expliziten Start wegen der regulären Cloud-Befehlspause (meist 120 Sekunden). Der Klick auf „Ladung fortsetzen“ änderte deshalb lediglich `Paused=false`; der eigentliche `RequestAction(CA_LUNA_ENABLE, true)` blieb zunächst aus.

**Abhilfe:** Die Herkunft des STOP wird festgehalten. Ein manuelles Fortsetzen darf die Sperrzeiten des vorherigen *manuellen* STOP überspringen, jedoch nur nach Bestätigung eines neuen Luna-RAW-Polls und weiterhin mit frischen Sensordaten, gültigem Ladebudget, Mindeststrom, ausreichender PV-Leistung im Smart-Modus und sämtlichen Live-Sicherheitsfreigaben. Falls ein anderer Sollstrom nötig ist, wird zuerst `CA_LUNA_MAX_CURRENT` gesetzt und durch einen neuen RAW-Poll bestätigt. Erst danach wird `CA_LUNA_ENABLE=true` angefordert. Ein unbeantworteter STOP, `Faulted`, Offline und `Available` erlauben keine vorzeitige Ladefreigabe.

**Unterschied der Modi:** „Jetzt laden“ kann bei freigegebenen, aktuellen Daten unmittelbar nach der STOP-Bestätigung weiterladen; „Smart laden“ nur bei ausreichend Überschuss oder durch die bestehende Abfahrts-Priorisierung. Bei fehlendem PV-Überschuss zeigt `LiveControlStatus` den Grund an, statt ein tatsächliches Fortsetzen vorzutäuschen.

Siehe `docs/RELEASE_1_2_13.md` und das nur lesende `docs/Diagnose_Manuelles_Fortsetzen_NUR_LESEN.php`. Vor einer Aktualisierung bei laufender Ladung den sicheren aktuellen Wallboxzustand prüfen. **Instanz 14264 nicht löschen; der Updatevorgang verändert die gespeicherten Fahrzeugdaten nicht.**

---

## v1.2.12: Live-Betrieb der Luna

SmartCharge kann die bestehende Charge-Amps-Luna nun mit bestaetigten Aktionen `CA_LUNA_ENABLE` und `CA_LUNA_MAX_CURRENT` regeln. Die Standardinstallation bleibt absichtlich ohne Live-Freigabe. Details: `docs/RELEASE_1_2_12.md`. **Bei Offline kann die Luna weiterladen, auch wenn Symcon auf 0 A plant.** Hardwareseitige Absicherung bleibt zwingend.

# Luna SmartCharge für IP-Symcon – v1.2.11 (Build 17)

**Neu in v1.2.11:** Stabile Ladesitzungen über Luna-Cloud-Ausfälle, Zuordnung von Cloud-Session-IDs, Nachtragen plausibler Energiezähler-Differenzen, vorsichtige Absteck-Erkennung (180 Sekunden und zwei neue RAW-Polls) sowie sichtbare Offline- und Abgleichanzeigen. Der bisherige Ladestand und die Fahrt-/SoC-Angaben bleiben erhalten. Details und Grenzen: `docs/RELEASE_1_2_11.md`.

**Das ist ein vollständiges Paket** (kein partieller Hotfix). Für v1.2.11 sind auch `libs/SessionTracker.php`, `libs/VehicleModel.php` und `libs/ChargeRegulator.php` in der passenden Version enthalten. Im GitHub-Repository **alle Dateien ersetzen**, nicht nur `SmartCharge/module.php`.

- Bestehende Instanz **14264** beibehalten; normales Modulupdate erhält das gespeicherte `State`-Attribut, bestehende Fahrzeugdaten und den lokalen Design-Speicher.
- Die Energiemanager-/DWD-Schnittstelle, die getrennte Smartphone-/Dashboard-UI, Light/Dark und die Glow-Effekte bleiben erhalten.
- Simulationsbetrieb bleibt aktiv, solange er vorher aktiv war. **Keine automatische Freigabe echter Ladebefehle** und **keine neuen Cloud-GETs**.
- Ein echter Charge-Amps-API-Sitzungsbericht wird noch nicht abgefragt; `totalConsumptionKwh`-Bedeutung muss am Gerät geprüft werden.

---

# Basis und bisherige Funktionen: v1.2.10 (Build 16)

**Neu in v1.2.10:** Die Charge-Amps-Meldung `Faulted` (inklusive `Faultet`) wird in Smartphone-Kachel und Dashboard als **Wallbox-Störung** statt als „nicht angesteckt“ angezeigt. Die Fahrzeugkarte erhält einen deutlicheren, statischen Lade-Glow (Grün/Gelb/Blau) und bei Störung einen roten Warn-Glow. Bei Störung wird keine Ladefreigabe erzeugt; eine begonnene Ladesitzung wird nicht durch den Fehler allein geschlossen. Details: `docs/RELEASE_1_2_10.md`.

**Komplettpaket, Stand 29.11.2026.** Dieses Paket konsolidiert die bisherige v1.2.7 und **alle nachträglichen Reparaturen** in einem einzigen GitHub-tauglichen Repository-Stand. Es enthält beide Module, sämtliche PHP-Bibliotheken, das aktuelle Smartphone-HTML, das separate Dashboard, Bildmaterial, Dokumentation und Tests.

**Seit v1.2.9** ist die gerätespezifische Designverwaltung in der Smartphone-Kachel enthalten. **v1.2.10** ergänzt ausschließlich die Auswertung des Wallbox-Fehlerstatus und den Glow; Ladestrategie und Live-Freigaben bleiben unverändert. Alle zuvor zusammengeführten Bibliotheken aus v1.2.9 bleiben vollständig enthalten; die Versionsanzeigen sind auf v1.2.10 / Build 16 aktualisiert. Die bestehenden Instanzen, gespeicherten Daten und Einstellungen bleiben beim normalen Modulupdate erhalten.

## Installationshinweise für die bestehende Installation

1. **Sichere** bei Bedarf deine Symcon-Konfiguration und das GitHub-Repository. Die existierende Controller-Instanz **14264 (`luna`) NICHT löschen**. Auch die Dashboard-Instanz, falls vorhanden, behalten.
2. ZIP lokal entpacken. **Den Inhalt des ZIPs in das Hauptverzeichnis des bestehenden GitHub-Repositories** `SymconSmartCharge` hochladen. `library.json` muss unmittelbar im Repository-Hauptverzeichnis liegen; **nicht die ZIP-Datei selbst und nicht einen zusätzlichen übergeordneten Ordner hochladen**.
3. Alle enthaltenen Dateien aus `SmartCharge/`, `Dashboard/`, `libs/`, `imgs/`, `docs/`, `tests/` mitsamt `library.json` vollständig ersetzen/ergänzen. Besonders kontrollieren: `libs/VehicleModel.php`, `libs/EnergyManagerForecast.php`, `libs/ChargingPlan.php`, `libs/SemForecastV1.php`.
4. Falls auf GitHub aus früheren Uploads der Ordner `previews/` **direkt im Repository-Hauptverzeichnis** liegt, diesen separat löschen oder nach `docs/previews/` verschieben. Andernfalls betrachtet Symcon ihn als fehlerhaftes Modul. Im ZIP liegt er bereits ausschließlich unter `docs/previews/`.
5. GitHub **Commit changes** ausführen. Im Symcon-Modulmanager auf **Aktualisierung prüfen / Update** gehen. Auf den korrekten Branch achten.
6. IP-Symcon-Management-Konsole neu öffnen; Instanz **14264** öffnen und **Übernehmen** klicken, gegebenenfalls `IPS_ApplyChanges(14264)` ausführen. Smartphone-Kachel/Browser neu laden. Bestehende Instanz/Variablen **nicht neu anlegen**.
7. In `library.json` / Modulmanager muss **v1.2.11, Build 17** erscheinen; im Formular **v1.2.11**; unter **Details** der Smartphone-Kachel **UI v1.2.11**. Die Kachel darf keine Meldung `learningEvidence()` / `require_once` erzeugen.
8. **LiveControl und technische Freigabeschalter nur nach vollständiger Prüfung bewusst aktivieren (für die Inbetriebnahme weiterhin AUS empfohlen).** Die SEM-Integration ist vorbereitet; bis zur tatsächlichen Implementierung von `SEM_GetForecast()` ist die DWD-Prognose der funktionierende Rückfallweg.

## Aufbau des Repositories

```text
library.json
SmartCharge/
  module.php
  module.json
  form.json
  module.html
Dashboard/
  module.php
  module.json
  form.json
  module.html
libs/
  VehicleModel.php               # inkl. learningEvidence() – Hotfix
  SessionTracker.php             # stabile Sitzungsfortsetzung/Cloud-Abgleich
  ChargePlanner.php
  ChargeRegulator.php
  UiTheme.php
  EnergyManagerForecast.php     # nachgelieferte Bibliothek
  ChargingPlan.php              # nachgelieferte Bibliothek
  SemForecastV1.php             # SEM-v1 Parser
imgs/
  renault-twingo-2026.webp
docs/                          # Dokumentation, Diagnoseskripte, Vorschauen
tests/                         # PHP- und optionale Browsertests
```

## Bereits vorhandene Symcon-Zuordnung

- Controller-Instanz: **14264**; Charge-Amps-Variablenkategorie: **25848**; bestehendes API/Aktionsskript: **12864**.
- Aktuelle DWD-PV-Prognosebrücke: JSON-Variable **40062**. Als `ForecastJsonID` in der vorhandenen Instanz zugeordnet lassen.
- Für die Energiemanager-Anbindung: `SEM_GetForecast($energyManagerInstanceId, 'smartcharge-main')`; zusätzliche Live-Freigabe und Quellenvalidierung vorgesehen. Kein separater Wallbox-Befehl durch das SEM-Modul.
- Die Smartphone-Oberfläche gehört zur Controller-Instanz; das Dashboard ist ein getrenntes, lesendes Modul.

## Kontrollpunkte bei Problemen

- Modulstatus **102 = aktiv**. Bei Status 105 zuerst das IP-Symcon-Meldungsprotokoll lesen.
- Fatal `Call to undefined method LunaVehicleModel::learningEvidence()`: `libs/VehicleModel.php` wurde nicht vollständig durch die Datei aus diesem Paket ersetzt.
- Fatal `Failed opening required ...EnergyManagerForecast.php` oder `...ChargingPlan.php`: Bibliothek fehlt im Repository/aktiven Modulverzeichnis; den gesamten Ordner `libs/` aktualisieren.
- Instanz zeigt alte Form, obwohl Modulmanager aktualisiert: Konsole schließen und neu öffnen, `IPS_ApplyChanges(14264)`, Kachel neu laden. **Nicht die Instanz löschen.**
- Modulmanager meldet `ungültiges Module previews`: unerlaubten Root-Ordner `previews/` im GitHub-Repository entfernen; Vorschauen liegen unter `docs/previews/`.
- Nur **das Paket als Ganzes** verwenden, keine Hauptdateien neuerer Version mit Bibliotheken älterer Teilupdates mischen.

## Tests und Dokumentation

Im Repository-Hauptverzeichnis mit PHP-CLI:

```bash
php tests/test_package_integrity.php
php tests/run_tests.php
php tests/test_energy_manager.php
php tests/test_sem_forecast_v1.php
php tests/test_sem_integration.php
php tests/test_sem_missing_getter.php
php tests/test_v121.php
php tests/test_charger_fault_status.php
php tests/test_session_recovery.php
php tests/test_session_module.php
python3 tests/test_session_offline_browser.py
python3 tests/test_charger_status_browser.py
python3 tests/test_dashboard_fault_browser.py
```

Die Tests simulieren Symcon und die SEM-Daten und **ersetzen keine Live-Prüfung an der echten Wallbox**. Es werden im PHP-Testlauf keine Wallbox-Befehle über die echte Charge-Amps-API ausgelöst.

Weitere Details: `docs/RELEASE_1_2_11.md`, `docs/RELEASE_1_2_10.md`, `docs/RELEASE_1_2_8.md`, `docs/SEM_V1_Integration.md`, `docs/TECHNIK_KI.md`, `docs/README_Historie_bis_v1_2_7.md`.

## Seit v1.2.9: globales und gerätespezifisches Design

- Unter **Details → Einstellungen & Design** zwischen **Standarddesign** und **Dieses Gerät** wählen. Das Standarddesign stammt aus der Instanzkonfiguration (gilt für alle ohne eigene Anpassung).
- Bei **Dieses Gerät** können Light/Dark, Kachel-, Hintergrund-, Karten-, Akzent-, Text- und Rahmenfarben sowie Rundungen, Abstände und Fahrzeugfoto sofort als Vorschau geändert und **mit „Design auf diesem Gerät speichern“** lokal gespeichert werden.
- **„Standarddesign wiederherstellen“** entfernt das lokale Design und verwendet wieder die Symcon-Instanzkonfiguration. Es gibt **keine** neuen Netzwerkaufrufe oder Wallbox-Steuerbefehle durch die Designverwaltung.
- Die Speicherung erfolgt in `localStorage` der **jeweiligen Browser-/App-Umgebung**, verschlüsselt ist sie nicht. Darin liegen nur Darstellungseinstellungen und eventuell das kleine lokal ausgewählte Foto, **keine** Zugangsdaten und **keine** Fahrzeug-Ladehistorie. Der Schlüssel enthält die Symcon-Instanz-ID.
- **Wichtig:** Je nach Symcon-App bzw. iframe-Sandbox kann `localStorage` gesperrt oder beim Beenden gelöscht werden. Dann wird ein Hinweis angezeigt und die Vorschau kann weiterhin verwendet werden, aber nicht dauerhaft gespeichert. Zwei Browserprofile auf demselben physischen Gerät können unterschiedliche Designs haben; Browserdaten löschen entfernt die lokale Anpassung.
- Das **separate Dashboard** wird bewusst nicht verändert; seine Gestaltung bleibt über die Dashboard-Instanzkonfiguration steuerbar.
