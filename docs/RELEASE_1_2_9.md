# Release v1.2.9 (Build 15) – pro Browser anpassbares Smartphone-Design

- Basierend auf dem vollständigen, getesteten Modulstand v1.2.8. Alle bisherigen PHP-Bibliotheken bleiben enthalten.
- Smartphone: globales Standarddesign aus der Instanzkonfiguration plus lokales, browserprofilspezifisches Design.
- Direkt in der Kachel anpassbar: Light/Dark, Palette, Kachelfarbe, Hintergrundfarbe, Kartenfarbe, Textfarben, Rahmen, Rundung, Abstand, Bildgröße, Bildposition, Bildausschnitt und lokales Fahrzeugbild.
- Live-Vorschau; lokale Speicherung erst durch Speichern; Zurücksetzen entfernt Browser-Override. Keine Designserver-Aktionen.
- Einstellungen werden per `localStorage` unter einem instanzspezifischen Schlüssel gespeichert. Speicherung kann in Symcon-WebViews blockiert sein. In diesem Fall Hinweis und reine Vorschau.
- Das Energiemanager-/DWD-/Fahrzeug-/Laderegelungsmodell und das separate Dashboard bleiben unverändert. LiveControl bleibt aus, sofern zuvor nicht explizit vom Nutzer aktiviert.

## Tests

- `php tests/test_package_integrity.php`
- `php tests/mock_module.php`
- PHP-Syntax und JSON-Prüfung
- Neue Browser-Tests: Anpassung, Speichern, Laden, getrennte Browserprofile und Zurücksetzen
