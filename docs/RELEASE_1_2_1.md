# Charge Amps Luna SmartCharge 1.2.1

## Aenderungen

- **Naechste Abfahrt:** Automatische Tageswahl beruecksichtigt die lokale Zeitzone der Symcon-Installation. Ab 12:00 Uhr wird immer der kommende Kalendertag gewaehlt (auch Sa/So). Vor 12 Uhr wird heute gewaehlt, falls die eingestellte Abfahrtsuhrzeit noch nicht vorbei ist, sonst morgen.
- **Uhrzeit bleibt erhalten:** Die Uhrzeit kann im Abfahrtsdialog bei aktivierter automatischer Tageswahl angepasst werden (z.B. 06:30). Die Tageswahl ueberschreibt nicht mehr den Uhrzeitwunsch.
- **Manuelle Abfahrt:** Automatik im Dialog abschaltbar. Ein manuell gewaehlter, zukuenftiger Termin wird vom Tageswechsel nicht automatisch ueberschrieben.
- **Migration:** Bereits vorhandene Termine bis 48 Stunden in der Zukunft werden als automatisch vorausgewaehlt; weiter entfernte Termine bleiben manuell. Jeweils gespeicherte Uhrzeit bleibt erhalten. Automatik im Abfahrtsdialog pruefen.
- **Design:** Light Mode und Dark Mode sind separat in beiden Symcon-Instanzen einstellbar. Neue Kachelfarbe sowie bereits vorhandene Hintergrund- und Kartenfarben koennen voneinander getrennt gesetzt werden. Bestehende Farbanpassungen bleiben moeglich.
- **Fahrtdaten:** Nur Fahrdaten im Popup, keine Angaben zur naechsten Fahrt. Diese stehen ausschliesslich unter Naechste Abfahrt.
- **Vorschau:** Standalone-HTML fuer Smartphones mit Light/Dark, Farbwaehlern und Abfahrtsdialog unter docs/previews/SmartCharge_Smartphone_v121.html.

## GitHub Update

1. Geaenderte Dateien aus dem Update-ZIP ins bestehende Repository kopieren. Nicht einen weiteren obersten Ordner erstellen.
2. In IP-Symcon unter Kern-Instanzen -> Modules aktualisieren.
3. **Controller-Instanz 14264 behalten** und die Einstellungen nach Update kontrollieren.
4. Unter *Optik und Design* den Darstellungsmodus (Dark / Light), Kachelfarbe, Hintergrundfarbe und Kartenfarbe waehlen. Speichern/uebernehmen, Kachel neu laden.
5. Unter *Naechste Abfahrt -> Aendern* Automatik einschalten oder deaktivieren. Beim ersten Update die Uhrzeit und den Tag kontrollieren.
6. **Live-Steuerung ausgeschaltet lassen**, bis alle Signale, API-Ladestromgrenzen und Hardware-Schutzmassnahmen verifiziert sind.

Die neue HTML-Datei ist eine separate, offline-bedienbare **Designvorschau mit Beispieldaten**; sie ist keine Symcon-Steuerung. Die tatsaechlichen Symcon-Moduldateien werden durch das GitHub-Update angepasst. Dabei bleibt die bisherige Moduloberflaeche im v1.2-Layout erhalten, bis die neue Standalone-Vorschau vollstaendig in die echte Kachel uebernommen wird.
