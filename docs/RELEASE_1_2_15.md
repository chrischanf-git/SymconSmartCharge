# SmartCharge v1.2.15 – automatischer End-SoC 100 % nach Vollladung

**Ausgangspunkt:** vollstaendiges v1.2.14, keine Bibliothek weggelassen; GUIDs unveraendert. v1.2.15 Build 21.

## Verhalten

- Nur bei aktiver physischer Steck-Sitzung, frischem/verlaesslichem Energiezaehler und Fahrzeugstart-SoC (`moment=plug` bzw. `now`) wird aus geladener AC-Energie ein SoC berechnet.
- Steigt diese **Schaetzung auf mindestens 99,5 %** und meldet die Luna `Finishing`, `Finished`, `Complete`/`Completed` oder `SuspendedEV` bei aktiver Luna-Freigabe (oder `SuspendedEVSE` nur bei nachweislichem automatischen SmartCharge-Stopp am 100%-Ladeziel) und Ladeleistung <= 150 W, wird eine 15-Minuten-Frist gestartet.
- Der Start wird mit der bestehenden Lade-ID in Symcon-Attribut `State` festgehalten. Mindestens zwei unterschiedliche, frische Luna-RAW-Polls sind erforderlich. Keine Timer direkt im Browser; `Tick` beobachtet alle 60 Sekunden.
- Unterbrechung, erneut steigende kWh, Faulted, Offline, manuelle SmartCharge-Pause, `SuspendedEVSE` ohne eindeutig zuvor nachgewiesenen 100%-Zielstopp, ungepruefte Zaehler oder fehlendes SoC beenden die aktuelle Pruefung. Der Timer wird erst bei wieder gueltiger Lage neu gestartet.
- Nach >= 900 Sekunden wird die Ladesitzung `chargeCompleteTs` markiert und `actualEndSocPct=100.0`, `endSocSource=automatic_full` geschrieben. Bereits **manuell eingetragene** Endwerte werden nie ueberschrieben.
- Die UI zeigt die Ladung ab diesem Moment als abgeschlossen, inklusive `100 % nach dem Laden (automatisch abgeleitet)` unter **Meine Ladungen**. Diese Zeile ist eine Darstellung der weiterhin aktiven, persistierten Steck-Sitzung. Sie ist noch KEIN zweiter History-Datensatz; erst das bestaetigte Abstecken archiviert die Sitzung. Das vermeidet doppelte Sessions/kWh bei langen Steckerstandzeiten und Offline-Zeiten.
- Beginnt die Luna erneut kWh zu liefern, werden `chargeCompleteTs` und der automatisch abgeleitete 100-%-Wert zurueckgenommen. Keine neue Session-ID, kein Nachladen in separatem falschem Datensatz.
- Das Lade-/Fahrzeugmodell lernt **nicht** aus automatisch abgeleiteten 100 %. Sie sind kein direkter Renault-Akkumesswert. Die Ladeplanung kann die dokumentierte volle Sitzung nur dann als geschaetzt behandeln, nie als vollstaendige Akku-Telemetrie.
- Neue reine Diagnosevariable `FullChargeStatus` fuer den Bestaetigungsstatus.

## Sicherheit

Die autom. Vollladung ist eine **Buchungs-/UI-Funktion**, keine Freigabe zur Erhoehung von Ladeleistungen und kein Beweis fuer physisch 100 % SoC. Die bestehende Stromgrenze, Wallbox-Faulted-/Offline-Sperre, API-Sessionverfolgung, Live-Freigabe und SEM-Konfiguration bleiben erhalten. Bei nicht erreichter SoC-Schaetzung erfolgt kein automatischer 100-%-Eintrag.

## Pruefungen

- `php tests/test_full_charge_auto_complete.php`
- `python tests/test_full_charge_browser.py`
- `php tests/test_session_recovery.php` und `php tests/test_session_module.php`
- `php tests/test_package_integrity.php`
- Kompletter bisheriger PHP-/Browser-Testbestand inkl. manueller Fortsetzung und der SEM-Instanzauswahl.

**Hinweis zum echten Geraet:** Zunaechst nur mit beaufsichtigter realer Ladeendphase gegen den tatsaechlich von der Luna gelieferten `CA_LUNA_CONNECTOR_STATUS` validieren. Die JSON-/PHP-Tests simulieren diesen Status und ersetzen keinen Praxistest.
