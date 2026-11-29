# SmartCharge v1.2.8 – konsolidiertes Gesamtpaket (Build 14)

Datum: 29.11.2026

## Ziel

Nach mehreren Teilupdates fehlten bei Nutzern Bibliotheken oder enthielten ältere Klassenstände. v1.2.8 bündelt den funktionierenden Quellstand von v1.2.7 und **alle nachgereichten Hotfixes** als vollständiges Repository-ZIP.

## Bestandteile

- `SmartCharge/module.php` und `SmartCharge/module.html`: bestehender Controller mit Smartphone-UI, Simulation und SEM-v1-Fallback, ohne Änderungen der Steuerungslogik.
- `Dashboard/*`: getrenntes, lesendes Energie-Dashboard.
- `libs/VehicleModel.php`: besitzt nun definitiv `LunaVehicleModel::learningEvidence()`, das in `buildPayload()` benötigt wird.
- `libs/EnergyManagerForecast.php` und `libs/ChargingPlan.php`: zwingend benötigte Klassen sind im ZIP vorhanden.
- `libs/SemForecastV1.php`: SEM-v1-Parser; bei fehlendem SEM-Getter wird keine externe Steuerung ausgelöst.
- `library.json` und Formularkopf auf **v1.2.8 / Build 14** gestellt.
- `SmartCharge/module.html`: Versionsanzeige auf **UI v1.2.8** harmonisiert.
- `tests/test_package_integrity.php`: zusätzliche Prüfung aller Pflichtdateien, Klassenmethoden, Version und UI-Code.

## Kompatibilität und Sicherheit

Vorhandene Modul-GUIDs sowie Instanz-ID 14264 bleiben bestehen. Alle vorhandenen Konfigurations- und Fahrzeugdaten in Symcon sollen beim Update erhalten bleiben. Es gibt keine Änderung an `LunaSmartCharge::Tick`, `RequestAction` oder den Freigabeparametern.

**Vor Livebetrieb weiter prüfen:** `LiveControl=false`, gültige Messwerte, elektrische Leistungsgrenzen, korrekte Vorzeichen/Phasen, Befehlskette und ein unabhängiges geeignetes Lastmanagement. Die SEM-v1-Datenschnittstelle ist erst produktiv, wenn der Energiemanager den Getter tatsächlich implementiert.
