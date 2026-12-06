# Luna SmartCharge 1.2.13 (Build 19) – „Ladung fortsetzen“ / ENABLE

## Fehlerursache im bisherigen 1.2.12-Code

Ein Klick auf „Ladung fortsetzen“ setzte zwar den Zustand `Paused=false`, löste aber in der realen Steuerung **nicht zwangsläufig** `RequestAction(CA_LUNA_ENABLE, true)` aus:

1. Der vorherige manuelle STOP speicherte `lastCommandTarget=stop` und `lastSwitchTs`.
2. Im Smart-Modus behandelte der Regler diesen manuellen STOP irrtümlich wie eine automatische PV-Ladepause und unterdrückte die Ladefreigabe **180 Sekunden**.
3. Danach (beziehungsweise im Modus „Jetzt“) konnte die normale Befehlswartezeit von **120 Sekunden** ab dem letzten STOP den eigentlichen ENABLE-Befehl zusätzlich verzögern.
4. Hinzu kommen absichtliche Sicherheitsbedingungen: erst neuer Luna-RAW-Poll für die STOP-Bestätigung, gegebenenfalls ein vorheriger `CA_LUNA_MAX_CURRENT`-Befehl mit erneuter RAW-Bestätigung, frische Energiedaten, zulässige Ladeleistung und ein geeigneter, wirklich verbundener Connector-Zustand.

Die ersten beiden Sperrzeiten waren für eine **ausdrückliche Bedienhandlung** zu pauschal. Der Fehler ist in einem rein simulierten Symcon-Test gegen v1.2.12 reproduziert worden: Nach bestätigter Pause wurde `CA_LUNA_ENABLE=true` nicht aufgerufen.

## Umsetzung

- `SmartCharge/module.php`: Gemeinsame Behandlung beider Bedienwege `UI:pause` und IP-Symcon-Variablenaktion `Paused`. Merkt `resumeRequestedAt` ausschließlich beim tatsächlichen Übergang von Pause auf Fortsetzen.
- `libs/VehicleModel.php`: Abwärtskompatible Zustandsfelder `lastStopOrigin` und `resumeRequestedAt` ergänzt; alle alten Fahrzeugdaten und die aktive Ladesitzung bleiben unberührt.
- Der Regler unterscheidet beim STOP jetzt die Herkunft **`manual`** und **`automatic`**. Die dreiminütige PV-Anti-Takt-Sperre kann einen manuellen STOP nicht mehr blockieren. Automatische Stopps bleiben vor wiederholtem Einschalten geschützt.
- Das auf **maximal 10 Minuten** begrenzte manuelle Fortsetzen kann die *alte, bestätigte* STOP-Befehlswartezeit überspringen. Ein neuer erforderlicher Stromwert wird vor dem Start über `CA_LUNA_MAX_CURRENT` gesetzt; die Bestätigung durch einen **neueren** RAW-Poll bleibt zwingend. Anschließend wird die **echte Symcon-Variablenaktion** `RequestAction(CA_LUNA_ENABLE, true)` aufgerufen. Es wird nicht einfach lokal `SetValue()` gesetzt.
- Die Bedienmeldung beschreibt nun korrekt „Fortsetzen angefordert“; sie behauptet keine erfolgte Hardwarefreigabe. Unter **Details → Ladesteuerung** und in `LiveControlStatus` sind Wartegründe sichtbar.
- Bestehende Geräte-Designs, Glow, Status `Faulted`, Offline-Sitzungen, Energiemanager, Abfahrtsplanung, Dashboard und Ladehistorie bleiben unverändert.

## Besondere Betriebsfälle

- **Smart laden und zu wenig PV:** Ein manuelles „Fortsetzen“ hebt nur die Benutzerpause auf. Der PV-Regler darf weiterhin 0 A vorgeben. Für sofortige Netzladung muss „Jetzt laden“ gewählt werden. Nur gültiges Ladebudget und die vorhandene Abfahrts-Priorisierung können zusätzlich Strom erlauben.
- **Keine neue Statusmeldung:** Falls die Luna nach einem STOP noch keinen neuen unabhängigen RAW-Poll liefert, bleibt die Startfreigabe ausstehend. Gleiches gilt für eine noch unbestätigte Änderung des maximalen Stroms.
- **`Faulted`, Offline, `Available`, nicht eingesteckt:** keine erzwungene Ladung. „Available“ gilt in dieser Integration nicht als sichere Bestätigung einer bestehenden Steckverbindung.
- **Messwerte veraltet, Limits falsch oder LiveControl deaktiviert:** Der Start bleibt gesperrt. Die Anzeige nennt den Grund.
- **Luna führt einen alten Befehl verzögert aus:** Die Cloud-Reihenfolge ist nicht garantiert; ein unbeantworteter STOP wird nicht durch einen unkontrollierten Start überholt.

## Installation

1. Vor dem Update Zustand der laufenden Ladung prüfen. Projekt/Repository und Symcon-Konfiguration sichern.
2. Vollständiges ZIP **entpacken** und Inhalt des ZIP-Hauptverzeichnisses in das **bestehende** GitHub-Repository `SymconSmartCharge` hochladen, insbesondere `SmartCharge/module.php`, `SmartCharge/module.html`, `libs/VehicleModel.php`, `library.json` **und alle übrigen Dateien**.
3. Änderungen committen und das Modul in IP-Symcon aktualisieren. **Instanz 14264 nicht löschen**. Öffnen und „Übernehmen“.
4. Zunächst beaufsichtigt die bestehende Luna-Freigabe und das Aktionsskript 12864 prüfen. Dann im Modus „Jetzt laden“ Pause → bestätigten RAW-Poll abwarten → Fortsetzen testen. In `LastWallboxCommand` muss danach `start` erscheinen, und die Variable `CA_LUNA_ENABLE` muss eine korrekte Rückmeldung erhalten. Die echte Stromaufnahme am Fahrzeug prüfen.
5. Falls weiterhin kein `start` erscheint, `LiveControlStatus` und `Reason` notieren und das **nur lesende** Skript `docs/Diagnose_Manuelles_Fortsetzen_NUR_LESEN.php` ausführen.

## Tests

- `php tests/test_manual_resume.php`: Deckt manuelle Stopps und Wiederaufnahmen im Modus „Jetzt“ und „Smart“ ab, unterscheidet unabhängige RAW-Statusbestätigungen, Stromvorwahl, fehlenden Überschuss, Faulted/Available und fehlende Live-Freigabe.
- `php tests/test_live_wallbox_control.php`: Bisherige Freigaben, Befehlsreihenfolge und Sperren bleiben erhalten.
- Alle bisherigen PHP- und Browser-Tests werden weiterhin ausgeführt. **Kein Test ersetzt die Überprüfung an der realen Charge Amps Luna.**

**Cloud-Steuerung kann niemals eine lokale, unabhängige Absicherung oder eine sichere Notabschaltung ersetzen.** Während Offline-Phasen kann das Fahrzeug mit dem zuletzt gesetzten Strom weiterladen.
