# SmartCharge v1.2.2 - leichter Status-Glow (UI)

Die erste Fahrzeugkarte erhaelt einen dezenten, statischen Lichtsaum:
- Gruen: Fahrzeug laedt und es werden > 150 W gemessen.
- Gelb: Manuelle Ladepause oder OCPP-Status SuspendedEV/SuspendedEVSE.
- Blau: OCPP-Status Finishing oder geschaetztes Ladeziel erreicht, bei ruhender Ladeleistung und aktiver Ladung.
- Ohne Glow: nicht verbunden, veraltete Wallboxdaten, Status nicht eindeutig.

**Wichtig:** Ein Fahrzeug das lediglich eingesteckt ist oder gerade keinen Strom bezieht, ist nicht automatisch "fertig". Bei unbekanntem Fahrzeug-Akkustand kann "Fertig" nur ueber den geeigneten OCPP-Status erkannt werden. Die Anzeige aendert keine Ladebefehle oder Regelparameter.

Der Status-Glow ist bewusst ohne CSS-Pulsanimation implementiert, um Rechenlast und visuelle Unruhe gering zu halten. Die originale Smartphone-Vorschau hat unter "Details" eine Auswahl zum Probieren aller drei Farben. Diese Auswahl wird nicht ins Live-Symcon-Modul uebernommen.

Update ueber GitHub: `SmartCharge/module.html` hochladen, bestehende Datei ersetzen und in der Modulverwaltung aktualisieren. **Bestehende Instanz 14264 nicht loeschen.** Das Dashboard und die Ladealgorithmen bleiben unveraendert.
