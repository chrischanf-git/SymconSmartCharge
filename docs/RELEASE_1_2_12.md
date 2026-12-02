# Luna SmartCharge v1.2.12 – echte Wallbox-Steuerung vorbereiten und sicher freigeben

**Version:** 1.2.12, Build 18. Vollständiges GitHub-Modulpaket, bestehende Modul-GUIDs und Instanz bleiben erhalten.

## Neu

Das Smartphone ist kein interaktiver Demo-Prototyp mehr: Die Schaltflächen **Smart laden**, **Jetzt laden** und **Laden pausieren/fortsetzen** beeinflussen die Regelentscheidung der **bestehenden Symcon-Instanz**. Bei freigegebenem Live-Betrieb sendet der Controller über **die bereits eingerichteten Variablenaktionen** `RequestAction(CA_LUNA_MAX_CURRENT, <6..16>)` und `RequestAction(CA_LUNA_ENABLE, <true|false>)` wirkliche Schaltwünsche an das vorhandene Charge-Amps-Luna-Aktionsskript (in dieser Installation üblicherweise Skript **12864**). Es ist kein neuer Cloud-Client oder API-Token eingebaut worden.

Die vorher vorhandene Live-Option wird benutzbar gemacht und mit zusätzlichen Prüfungen und Bestätigungsstatus abgesichert. Ein Update **aktiviert die Live-Steuerung nicht von selbst**. Die Freigabe erfordert einen bewussten Schritt in der Instanzkonfiguration. Neu sind:

- **LiveControlStatus**: erklärt, ob Live konfiguriert, wegen einer Sicherheitsbedingung gesperrt oder ein Befehl noch unbestätigt ist. Anzeige ebenfalls unter **Details → Ladesteuerung**.
- **LastWallboxCommand**: letzter ausgelöster Aktionswunsch und Zeitpunkt; nicht mit einer bestätigten Wallbox-Reaktion zu verwechseln.
- Prüft, ob `CA_LUNA_ENABLE` und `CA_LUNA_MAX_CURRENT` eine gültige Symcon-Aktion haben. `SetValue()` ist niemals ein Steuerbefehl.
- Vor Start oder Stromerhöhung müssen **zwei getrennte aktuelle RAW-Polls** sowie gültige Live-Energiedaten vorliegen. Mehrmaliges Öffnen der UI zählt nicht als neuer Poll.
- Der Strom wird zuerst begrenzt, danach ein neu eingetroffener Luna-/Cloud-Statuspoll mit dem angezeigten Stromsoll abgeglichen. **Erst nach dieser Rückmeldung** darf `CA_LUNA_ENABLE=true` angefordert werden. Eine reine lokale Wertänderung gilt nicht als Nachweis; selbst dieser Statusabgleich beweist keine tatsächliche Stromaufnahme – die Phasenströme müssen beim Inbetriebnahmetest gemessen werden.
- Beim Pausieren und bei unzureichenden Live-Sensordaten wird **bei online erreichbarer, eingesteckter Luna** ein Stop angefordert, ohne das reguläre Start-Befehlsintervall abzuwarten.
- Auf Bestätigung wartende Befehle werden nicht laufend erneut gesendet. Nach 240 s ohne neuen bestätigenden Poll entsteht ein Fehler; nach einem fehlgeschlagenen/ungeklärten Start oder Strombefehl bleibt der Live-Regler für neue Start-/Stromwünsche gesperrt, bis er ausdrücklich in der Instanz ausgeschaltet, übernommen und danach wieder freigegeben wird.
- Mindeststrom 6 A, Höchststrom 16 A, feste 1- oder 3-phasige Installation und über die Fahrzeug-AC-Leistung begrenzter Strom. **Keine automatische Phasenumschaltung.**
- Wenn Daten veraltet sind, wird im Live-Betrieb keine Startfreigabe erteilt. Die eingestellte Netzbezugsgrenze bleibt eine **Softwaregröße** und ist keine elektrische Schutzmaßnahme.
- Wallbox-/Connector-Status `Faulted` bleibt weiterhin ein eigener Störungsstatus. Offline-Sitzungen, Session-IDs, Energie-Rekonstruktion, Fahrzeugdaten, SEM/DWD und gerätebezogenes Design bleiben erhalten.

## Aktivierung in der bestehenden Instanz 14264

1. Das vollständige ZIP entpacken; Dateien **im vorhandenen GitHub-Repository** an gleicher Stelle ersetzen, committen und das IP-Symcon-Modul aktualisieren. Nicht die Instanz löschen!
2. Prüfen, dass das bisherige API-/Aktionsskript **12864** die Chargerwerte zyklisch (beispielsweise ca. 60 s) aktualisiert, `CA_LUNA_ENABLE` und `CA_LUNA_MAX_CURRENT` eine **eigene Aktion** haben und beide manuellen `RequestAction()`-Befehle an der **realen** Luna beobachtbar wirken.
3. Unter **Energiedaten** richtige Symcon-IDs prüfen (typische bekannte Zuordnung: PV `26684`, Netz `37583`, Hausspeicher-SoC `47921`, Hausspeicherleistung `40466`); Vorzeichen + Einheit verifizieren. Netzleistung muss für den Live-Regler jünger als 90 s, PV jünger als 180 s, Speicherwerte jünger als 210 s sein. Das ältere Gesamtlimit `MaxDataAgeS` gilt zusätzlich.
4. Unter **Fahrzeug, Installation und Ladeplanung** die tatsächliche feste **Phasenzahl**, `MaxCurrentA` (6–16 A), `VehicleAcMaxW` und `MaxGridImportW > 0` nach der realen Anlage einstellen. Eine höhere Netzbezugsgrenze **nicht** einfach raten; Anschlussleistung, Absicherung und andere Verbraucher separat berücksichtigen.
5. Unter **LIVE-STEUERUNG** erst nach erfolgter technischer Prüfung die Kästchen `CurrentControlVerified`, `HardwareProtectionConfirmed`, `PhasesVerified` und `LiveControl` aktivieren. Wenn SEM statt DWD für die Planung verwendet wird, sind zusätzlich die bisherigen Energiemanager-Freigaben nötig.
6. **Übernehmen** drücken. Unter **Details → Ladesteuerung** bzw. in der Statusvariable **LiveControlStatus** wird der genaue Zustand angezeigt. Ein Start wartet gegebenenfalls auf zwei unabhängige Luna-Polls. Mit **Jetzt laden** eine beaufsichtigte Ladung starten, tatsächliche L1–L3-Ströme mit dem Stellstrom vergleichen, danach mit **Laden pausieren** testen.
7. Wenn irgendein Start-/Strombefehl unbestätigt bleibt: LiveControl auf AUS setzen und **Übernehmen**, Ursache der fehlenden Bestätigung prüfen, erst nach Korrektur neu freigeben. Die Variablenaktion meldet ggf. eigene API-Fehler im Symcon-Meldungsprotokoll.

## Kritische Grenzen

**Cloud-Offlinestatus ist keine sichere Fernabschaltung.** Die Luna kann mit ihrer zuletzt gesetzten Freigabe und Stromgrenze weiterladen. Symcon kann während der Unterbrechung keinen sicheren Stop erzwingen. Cloudbasierte Regelung ersetzt weder eine geeignete elektrische Absicherung, noch RCD/Schutz-/Überstromüberwachung, noch erforderliches lokales/hardwareseitiges Lastmanagement.

**LiveControl auf AUS** verhindert neue SmartCharge-Befehle, bewirkt aber **keinen automatischen Stop der Wallbox**. Um eine laufende Ladung zu beenden, bei bestehender Verbindung zunächst die Pausenfunktion nutzen und den bestätigten Stop prüfen oder direkt die Hersteller-App/Luna benutzen. Wenn die Cloud offline ist, auf die lokale Anlage beziehungsweise unabhängige Schutzeinrichtungen zurückgreifen.

Die erwartete Abfahrtsenergie beruht auf einer **geschätzten Fahrzeug-SoC**. Keine verbindliche Abfahrts-/SoC-Garantie. Der verwendete Charge-Amps-Settings-Befehl für `maxCurrent` muss am Gerät nachweisbar den Strom regeln; ein HTTP-Erfolg oder ein geänderter Symcon-Wert allein genügt nicht.

## Tests

`php tests/test_live_wallbox_control.php` führt die Sicherheits-/Aktions-Falltests in einer **vollständig simulierten Symcon-Umgebung** aus: vier Freigaben, fehlende Variablenaktion, zwei echte Poll-Zeitpunkte, `current` vor `enable`, Bestätigung, Pause mit Vorrang, Offline, Netzsensor zu alt, kontrolliertes Abschalten des Live-Flags. Weitere vorhandene Controller-/Status-/Sitzungstests und UI-Browsertests laufen unabhängig von einer echten Luna.

Für die reale Installation: `docs/Diagnose_LiveFreigabe_NUR_LESEN.php` als separates Symcon-Skript ausführen. Das Skript liest nur und löst keinerlei Wallbox-Aktionen aus.

Wenn die Luna zusätzlich über die Charge-Amps-App oder eine andere Automatisierung gesteuert wird, können sich die Regler gegenseitig übersteuern. **SmartCharge muss für diese Freigabe und Stromgrenze der einzige aktive Automatik-Schreiber sein.** Einen gewünschten manuellen Ladestopp deshalb in SmartCharge mit **Pause** vornehmen und an der Wallbox kontrollieren. Für Hardware-Notabschaltung sind die dafür vorgesehenen unabhängigen Einrichtungen zuständig.
