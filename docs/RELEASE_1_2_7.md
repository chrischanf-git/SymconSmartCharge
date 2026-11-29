# SmartCharge 1.2.7 (Build 13) – Reparatur des Modulstarts

**Problem:** Bei einem unvollstaendigen GitHub-Upload der Version 1.2.6 fehlt manchmal `libs/SemForecastV1.php`, obwohl `SmartCharge/module.php` die Datei bereits mit `require_once` anfordert. Dadurch kann PHP das SmartCharge-Modul nicht laden und das Konfigurationsformular nicht anzeigen. Die konkrete Ursache auf einer Nutzerinstallation muss im Symcon-Meldungsprotokoll bestaetigt werden.

**Korrektur:** Die neue SEM-Parserdatei wird beim Modulstart nur dann eingebunden, wenn sie vorhanden ist. Bei fehlender Datei meldet der SEM-Status einen Fehler; der bisherige DWD-/Legacy-Prognoseweg bleibt funktionsfaehig. Kein SEM-Aufruf bei HTML- oder Dashboard-Anfragen. `SEM_GetForecast()` bleibt optional; die Simulation bleibt unveraendert.

**Installationshinweis:** Fuer den vollen SEM-v1-Funktionsumfang **immer** `SmartCharge/module.php` **und** `libs/SemForecastV1.php` an ihre exakten Repository-Pfade hochladen. Daneben `SmartCharge/form.json` und `library.json` aktualisieren. Die bestehende Instanz `14264` **nicht** loeschen. Keine Freigabeschalter veraendern.

Fehlt die Parserdatei weiterhin, laedt die Kachel dank Hotfix wieder, der SEM-v1-Planungsweg wird jedoch nicht verwendet. Ein erfolgreicher Start ersetzt keinen Funktionstest des SEM-Getters.
