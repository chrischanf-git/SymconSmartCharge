# Release 1.2.6 / Build 12 – SEM-v1 Adapter

Neuer **rein lesender SEM-v1-Consumer** nach dem vom Energiemanager vorgelegten, noch nicht produktiven Datenvertrag. `SEM_GetForecast(instanceId, consumerId)` wird nur einmal pro Controller-Tick aufgerufen; `GetDashboardData` und Kachel lesen ausschließlich den SmartCharge-Cache. Fehler, fehlende Getter, veraltete Daten und unbekannte Verbraucherkennung werden angezeigt; automatische DWD-Ersatzplanung bei eingeschalteter SEM-Planungsoption.

**Neue Datei:** `libs/SemForecastV1.php`, ausschließlich Validierung und Integration von Zeitintervallen. Der bestehende ältere `libs/EnergyManagerForecast.php` bleibt für bisherige Nutzer unverändert. Neue Eigenschaften: `EnergyManagerInstanceID`, `EnergyManagerConsumerId`, `EnergyManagerRequiredCoveragePct`, `SEMControlVerified`. Neue Anzeigevariablen: `ForecastSource`, `EnergyManagerCoverage`, `EnergyManagerSnapshot`. In „Details“ der Smartphone-Kachel und im Dashboard ist die Quelle sichtbar. Die bestehende UI bleibt sonst erhalten.

**Wichtig:** `EnergyManagerUseForPlanning` bleibt standardmäßig **false**. `LiveControl` bleibt **false**. Die SEM-v1-Quelle ist ein Planungsbudget und kann niemals die elektrische Anschlussüberwachung ersetzen. Keine API-/Cloudänderungen.

**Bekannte externe Abhängigkeit:** Der SEM-v1-Datenvertrag ist spezifiziert, die Funktion `SEM_GetForecast` ist im parallel entwickelten Energiemanager **noch nicht bereitgestellt**. Bis dahin arbeitet die zuvor konfigurierte DWD-Brücke weiter.
