# Luna SmartCharge v1.2.10 (Build 16)

Datum: 29.11.2026. Grundlage ist das **vollständige v1.2.9-GitHub-Paket** inklusive aller Bibliotheken und des gerätespezifischen Designs.

## Fehlerkorrektur: Charge Amps `Faulted` (auch `Faultet`)

Vorher wurde `CA_LUNA_CONNECTOR_STATUS=Faulted` nur als `connected=false` ausgewertet. Die Smartphone-UI meldete daher irreführend „nicht verbunden“ beziehungsweise „nicht angesteckt“.

- Der Controller erkennt nun `Faulted`, `Faultet`, `Fault`, `Error` und einige Schreibvarianten ausdrücklich als Fehlerzustand.
- Die Smartphone-Kachel zeigt **Wallbox-Störung / STÖRUNG** mit rotem Rahmen, deutlichem roten Glow und dem Hinweis, Stecker bzw. Wallbox zu prüfen. Das **separate Dashboard** zeigt die Störung ebenfalls.
- Fehler haben Vorrang vor „nicht verbunden“, „Laden pausiert“, alten Leistungswerten und dem Ladeziel.
- Der Laderegler liefert bei aktueller Fehlermeldung `0 A` als Sollvorgabe und den Grund „Luna meldet Stoerung (…)“. Eine Fehlermeldung gibt niemals neue Ladebefehle frei. Die vorhandenen Live-Sicherheitsfreigaben werden **nicht** geändert.
- Bei einem vorübergehenden `Faulted` wird eine bestehende Ladesitzung **nicht** als abgesteckt archiviert. Erst eine eindeutige spätere Statusmeldung (`Available`) beendet sie; bei Wiederaufnahme wird dieselbe Sitzung weiterverwendet.
- `Unavailable` bzw. `Reserved` werden in der Visualisierung nicht als „nicht angesteckt“ ausgegeben. Unbekannte bzw. veraltete Statusdaten werden als „Status prüfen“ angezeigt.
- Wenn `CA_LUNA_RAW` veraltet ist, aber `CA_LUNA_CONNECTOR_STATUS` frisch einen Fehler meldet, bleibt der **Fehlerhinweis sichtbar**, die RAW-/Leistungsdaten gelten aber ausdrücklich **nicht** als frisch genug für Ladebefehle.

`Faulted` bedeutet: Die Luna meldet eine Störung. Ein nicht vollständig eingesteckter Stecker kann ein Grund sein, aber andere Fehler sind möglich. SmartCharge stellt keine Fehlerdiagnose aus dem Status allein.

## Glow sichtbarer

- Fahrzeugkarte **lädt: grün**, **pausiert: gelb**, **fertig: blau** mit etwas kräftigerem statischem Rahmen und zweistufigem Außenschein.
- Bei **Störung: rot**, ebenfalls ohne Blinken oder Animation. Eine Störung wird nicht als Ladestatus dargestellt.
- Die bestehende Smartphone-Oberfläche, lokale Light-/Dark-Einstellungen und gespeicherte Gerätefarben bleiben erhalten. Keine zusätzlichen Cloud-Abfragen oder Timer.

## Kompatibilität

- Unveränderte Modul-GUIDs; **vorhandene Instanz 14264 behalten**, nicht neu anlegen.
- SEM-v1-/DWD-Integration, Fahrzeugmodell und Ladeplanung bleiben erhalten.
- Vollständiges ZIP enthält `SmartCharge/`, `Dashboard/`, alle `libs/`, `imgs/`, `docs/`, `tests/`, `library.json`.
- Version: **v1.2.10, Build 16**. Smartphone-UI unter Details: **UI v1.2.10**.
- **Keine Änderung an bestehenden LiveControl-Freigaben**: Wer vorher Simulation hatte, bleibt in Simulation; wer bereits Live aktiviert hat, behält die bisherige Konfiguration. Eine Hardwareprüfung erfolgt durch diesen Patch nicht.

## Prüfungen (ohne echte Charge-Amps-Hardware)

- `php tests/test_charger_fault_status.php`: Faulted, Faultet, frische/stale Daten, 0-A-Soll, Sitzungs-Erhalt und keine ausgelösten RequestAction-Befehle.
- `python3 tests/test_charger_status_browser.py`: 10 Zustandsvarianten × 3 Smartphone-Breiten, Anzeigen/Glow/Details, keine JS-Fehler und kein Horizontal-Overflow.
- `python3 tests/test_dashboard_fault_browser.py`: Warnung auch im separaten Dashboard.
- Bestehende Modul-/SEM-/Fahrzeug-/Formulartests.

**Hinweis:** Echte Fehlercodes und API-Synchronisation der verwendeten Charge-Amps-Luna-Instanz lassen sich erst am laufenden Symcon-System prüfen. Das Paket sendet selbst keine Cloud-Abfragen.
