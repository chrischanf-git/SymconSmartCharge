# Luna SmartCharge 1.2.14 (Build 20) – SEM-Instanzpicker

## v1.2.14 (Build 20): SEM-v1-Instanzauswahl korrigiert

**Problem:** In v1.2.13 war das Formularfeld `EnergyManagerInstanceID` faelschlich als `NumberSpinner` definiert. Deshalb fehlte der Knopf zum Auswaehlen einer Symcon-Instanz.

**Loesung:** `SmartCharge/form.json` nutzt jetzt das offizielle Formularelement `SelectInstance` mit unveraendertem Eigenschaftsnamen `EnergyManagerInstanceID`. Im Abschnitt **Energiemanager: SEM-v1 oder bisherige JSON-Stundenprognose** laesst sich die existierende Energiemanager-Instanz aus dem Objektbaum auswaehlen. Es wird nicht automatisch eine Instanz angelegt oder verbunden. Da die Modul-GUID des getrennten Energiemanagers in SmartCharge nicht fest vorgegeben ist, zeigt der Dialog alle Instanzen. Die richtige Energiemanager-Instanz anhand ihres Namens auswaehlen. Ohne installiertes SEM den Wert bei 0 belassen.

**Kompatibilitaet/Sicherheit:** Die bestehende Ganzzahl-Eigenschaft und der zuvor gespeicherte Wert bleiben erhalten. Keine Veraenderung an `SEM_GetForecast()`, Session-Tracking, Laderegelung, Hardwarefreigaben, LiveControl oder Fahrzeugdaten. Das Modulupdate setzt keine Ladebefehle ab. Aktiver Livebetrieb sollte nicht mitten in einem unbeaufsichtigten Ladevorgang aktualisiert werden: vor dem Update die tatsaechliche Luna-Freigabe/Leistungsgrenze kontrollieren.

**Installation:** Das vollstaendige ZIP entpacken und alle Dateien auf den bestehenden GitHub-Branch von `SymconSmartCharge` hochladen, Modul aktualisieren, Management-Konsole neu oeffnen, Instanz **14264** (nicht loeschen) aufrufen und nach `Energiemanager: SEM-v1` suchen. Eine manuelle Eingabe der ID ist nicht mehr notwendig. Nach Wahl der Instanz **Uebernehmen**. Solange die SEM-Prognosefunktion nicht verfuegbar oder nicht geprueft ist, DWD als Fallback belassen und zusaetzliche SEM-Livefreigabe nicht aktivieren.

---

