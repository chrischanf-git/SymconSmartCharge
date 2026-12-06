# Installation – Luna SmartCharge 1.2.15, Build 21

1. Das VOLLSTAENDIGE Paket entpacken und alle Dateien auf den bestehenden Branch des GitHub-Repositories `SymconSmartCharge` hochladen. Bestehende Dateien ersetzen, keine uebergeordneten Fremdordner erzeugen.
2. In IP-Symcon unter Kern-Instanzen / Modules das Modul aktualisieren.
3. Die bestehende Instanz #14264 (luna) beibehalten, nicht loeschen, Konfiguration kontrollieren und auf Uebernehmen klicken.
4. Smartphone-Kachel neu oeffnen. Unter Details wird UI v1.2.15 angezeigt.
5. Beim naechsten tatsaechlichen Ladeende auf den Variablenstatus `FullChargeStatus` und `CA_LUNA_CONNECTOR_STATUS` achten. Der Timer startet nicht rueckwirkend und braucht stabile Cloud-Werte.

Die LIVE-Freigaben werden NICHT veraendert. Ein Modulupdate bei bereits aktivierter LIVE-Regelung kann beim Uebernehmen einen Regler-Tick ausloesen. Deswegen kontrolliert / nur beaufsichtigt bzw. bei sicherer Ladepause aktualisieren.

Bei 100% Schaetz-SoC >=99,5%, geeignetem Ladeendestatus und 15 Minuten ohne Ladestrom markiert SmartCharge das Ladeende und zeigt sofort 100% "automatisch abgeleitet" unter "Meine Ladungen". Die Daten bleiben in der laufenden Session gespeichert bis zum Abstecken; erst dann historisch archiviert.

Falls keine 100%-Markierung erscheint: pruefen, ob `CA_LUNA_CONNECTOR_STATUS` nach Ladeende `Finishing`, `Finished`, `Completed` oder `SuspendedEV` (bei `CA_LUNA_ENABLE=TRUE`) meldet. Bei `SuspendedEVSE` ohne eindeutig zugeordneten automatischen 100%-Stopp von SmartCharge, `Charging`, ungueltigem Zaehlwert oder zu niedrigem geschaetztem SoC erfolgt aus Sicherheits-/Datenqualitaetsgruenden kein automatischer 100%-Eintrag. Den echten Endwert ggf. manuell nachtragen.

Keine direkte Renault-SoC-Messung, sondern aus Energie und Status abgeleitet. Lernmodell verwendet solche abgeleiteten Endwerte nicht zur Kalibrierung.
