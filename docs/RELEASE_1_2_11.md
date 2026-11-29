# Luna SmartCharge v1.2.11 (Build 17) – Offline-Sitzungsverfolgung

**Basis:** vollständiges v1.2.10, unveränderte Controller-/Dashboard-GUIDs und bestehende Instanz 14264.

## Ausgangsfehler

Bisher wurde bei einem kurzzeitig zurückgemeldeten `Available` sofort die bestehende Sitzung geschlossen. Kam die Cloud später wieder mit `Charging`, begann ein neuer Datensatz ohne alte Kilometer-/SoC-Referenz und ohne bisherige kWh. In manchen Fällen kam zusätzlich `CA_LUNA_TOTAL_KWH` zeitverzögert oder mit einem neuen Zählerstand zurück.

## In v1.2.11 umgesetzt

- **Stabile lokale Steck-Sitzung:** bestehende Session-`id`, eingegebene Fahrdaten, Energie und SoC-Anker bleiben im Symcon-Attribut `State` über Offline-/Faulted-Phasen und nach einem Modulneustart erhalten. Keine Neuerstellung nach einmaligem `Available`.
- **Cloud-Transaktionen nach ID:** `CA_LUNA_SESSION_ID` wird mitgeführt. Mehrere APIsessions derselben beobachteten Steckperiode werden in `active.apiSessionIds` gesammelt. Die ID ist die *Cloud-Transaktion*, nicht ein Beweis der physischen Steckdauer.
- **Energie-Abgleich:** nach Rückkehr werden nur plausible **Differenzen des tatsächlichen Cloud-Energiezählers** berücksichtigt; offline wird nichts anhand von Leistung×Zeit erfunden. `meterLastKwh` bleibt bei Ausreißern als Referenz erhalten. Ist der Zählerwert noch nicht aktualisiert oder nur unverändert wiederholt, bleibt der Status `waiting`; ein veralteter Zwischenwert aus der Offlinephase darf keinen erfolgreichen Nachtrag vortäuschen.
- **Zählerwechsel:** ein Rücksprung mit neuer API-ID kann als plausibler neuer Session-Teilzähler zugeordnet werden; Reset **ohne** ID-Wechsel und übermäßige kWh-Sprünge werden als **unvollständig/unsicher** gekennzeichnet und nicht stillschweigend addiert.
- **Sitzungsende entprellt:** Standard 180 s **und mindestens zwei unterschiedliche frische RAW-Polls** mit `Available`, ohne erkennbare positive kWh oder aktive Ladeleistung. `Faulted`, Cloud-Offline, `Unavailable` und unbekannte Zustände beenden keine Sitzung. Liegt beim bestätigten Abstecken kein aktueller Abgleich vor, wird die archivierte Sitzung als **unvollständig** markiert.
- **Gerätestatus:** zusätzlich zu Connector-Status wird `CA_LUNA_CP_STATUS=Offline/Unavailable` berücksichtigt. Eine noch frische RAW-Variable allein darf nicht mehr ein falsches `Charging` vortäuschen, wenn die CP-Statusvariable aktuell offline meldet.
- **UI:** „Luna offline“, der **letzte gesicherte AC-kWh-/SoC-Stand bleibt sichtbar**, zuletzt gemeldete Ladeleistung wird nicht mehr als Live-kW ausgegeben. Nach Rückkehr werden Nachtrag und Messqualität angezeigt; unter **Details → Ladesitzung & Wiederverbindung** sieht man API-ID, Anzahl Cloud-Teilsitzungen und die Meldung.
- **Variable:** `ActiveApiSession` und `SessionSyncStatus`; bisherige `ChargeEnergy` bleibt als AC-kWh der laufenden lokalen Sitzung.
- **Regelung:** weiter keine Ladebefehle mit veralteten Cloud-Daten. Bestehende Freigaben/Parameter werden nicht automatisch geändert. Dashboard ist weiterhin read-only.
- **Konfigurationswerte:** `SessionDisconnectConfirmS` (Standard 180 s), `SessionMaxGapHours` (Standard 36 h). Bei sehr langen **Cloud-Offline-Ausfällen** wird keine Zusammenführung als sicher behauptet; bloßes Parken mit durchgehend online gemeldeter Wallbox löst diese Begrenzung nicht aus.

## Grenzen und technische Ehrlichkeit

`CA_LUNA_TOTAL_KWH` stammt im vorhandenen Charge-Amps-Polling aus `totalConsumptionKwh`. Ob dies bei deiner Luna eine Ladesitzung, einen Steckvorgang oder einen kumulativen Gesamtzähler darstellt, ist **noch nicht anhand eines echten Ladeverlaufs geprüft**. Deshalb kann v1.2.11 die Messungen korrekt *fortsetzen und plausibilisieren*, aber nicht gewährleisten, dass jeder Cloud-Ausfall vollständig nachgetragen werden kann. Wenn die API nie einen späteren Gesamtstand für die vergangene Ladung liefert oder das Auto während des Offline-Zeitraums gewechselt wurde, ist eine sichere Rekonstruktion aus den vorhandenen Variablen **nicht möglich**. Dann ist ein gezielter read-only Abruf des Charge-Amps-Sitzungsberichts über `/api/v5/chargepoints/{chargePointId}/chargingsessions/{chargingSessionId}` im vorhandenen API-Skript der geeignete nächste Schritt. v1.2.11 **implementiert diesen zusätzlichen API-Abruf nicht**; keine neuen Tokens oder Cloud-Anfragen.

**Bereits früher verlorene Sitzungsdaten** werden durch das Update nicht rückwirkend wiederhergestellt. Die bestehende `State`-Attribute und Historie werden nicht gelöscht.

## Testabdeckung

`php tests/test_session_recovery.php`: kurze und lange Offline-Lücken, stabile ID, neue ID und Reset, API-Spike, erneut plausibler Wert, tatsächliches Abstecken, keine Doppelbuchung.

`php tests/test_session_module.php`: Controller-Mock mit frisch gemeldetem CP-Offline, fortgesetzter ID, 2,0 kWh Nachtrag, 0 Schalt-/Cloudbefehle.

`python3 tests/test_session_offline_browser.py`: Smartphone 320/390/430 px, kWh/SoC sichtbar während Offline, veraltete Leistung ausgeblendet, Warten/Nachtrag/Session-ID, JS-frei.

Zudem: alle bisher vorhandenen PHP-/UI-/Dashboard-/SEM-Tests, PHP-Lint, JSON-Prüfung und Paketvollständigkeit.

## Update

1. **Backup:** ggf. Symcon-Sicherung durchführen; bestehende Instanz `14264` nicht löschen.
2. Vollständiges ZIP entpacken und **alle** Dateien/Ordner ins **Root des vorhandenen GitHub-Repositorys** `SymconSmartCharge` hochladen; inklusive `libs/SessionTracker.php` und `libs/VehicleModel.php`.
3. Commit und IP-Symcon Modul aktualisieren; in derselben Instanz „Übernehmen“. Keine neuen Instanzen erzeugen.
4. Im Instanzformular `v1.2.11 / Build 17` und unter Details `UI v1.2.11` prüfen.
5. Beim nächsten echten Offline-Ereignis **keine Live-Freigabe aktivieren**: nur Messwerte/Session-Status kontrollieren. Zur Prüfung `docs/Diagnose_Luna_Sitzung_NUR_LESEN.php` als separates Symcon-Skript verwenden.
