# SmartCharge v1.2.3 - Anzeige- und Update-Fix (28.11.2026)

Dieses Paket behebt eine nachgewiesene Inkonsistenz aus v1.2.2:
- `SmartCharge/form.json` zeigte noch `v1.2.1` in der Instanzkonfiguration, obwohl der Status-Glow bereits im HTML vorhanden war.
- `library.json` meldete noch Version `1.2.0`, Build 8.
- Die Live-Visualisierung nutzte weiterhin die alte Kopfzeile und `MEIN TWINGO`; die zuletzt abgestimmte, reduzierte Vorschau war **nicht** vollständig in das Modul übernommen.

**Jetzt:** `library.json` Version 1.2.3 Build 9; `form.json` zeigt 1.2.3; die Smartphone-Startseite hat kein Icon/Logo links oben, keinen DEMO-/SIMULATION-Badge in der Kopfzeile, keinen Text `MEIN TWINGO`. Statusleiste bleibt. Die Fahrzeugkarte glüht nur bei einem bestätigten Lade-, Pause- oder Fertigzustand; nicht verbunden = kein Glow. Auf der Details-Seite ist ein Versionshinweis sichtbar.

Das bestehende PHP-Lademodul, die Steuerfunktionen, die Dashboard-Instanz, die Sensorkonfiguration und die Dry-Run-Voreinstellung wurden **nicht** verändert. Auch die v1.2.3 UI ist **noch nicht** identisch mit der eigenständigen, weiter entwickelten HTML-Designvorschau (z. B. Lernmodell-Popup). Das erfordert eine gesonderte Integration.

## Installation

1. Zur Sicherheit eine Sicherung der bestehenden Instanz-/Symcon-Daten anlegen.
2. Aus dem Updatepaket die drei Dateien mit denselben Pfaden **im Stammverzeichnis des tatsächlich von Symcon verwendeten Repository-Branches** ersetzen: `library.json`, `SmartCharge/form.json`, `SmartCharge/module.html`.
3. GitHub-Commit ausführen. WICHTIG: Keine zusätzliche Ordnerebene wie `ChargeAmps_SmartCharge_v1/` anlegen.
4. Symcon -> Kern-Instanzen -> Modules -> Auf Aktualisierung prüfen -> Update ausführen. Verwendeten Zweig prüfen.
5. Instanz-ID 14264 **nicht löschen**. Kachel schließen/erneut öffnen (gegebenenfalls Browser hart neu laden).
6. Instanz-Konfigurationskopf muss `v1.2.3` anzeigen; unter Details -> Steuerung steht `UI v1.2.3`.
7. Solange das Fahrzeug nicht angeschlossen ist, erscheint kein Glow. Beim Laden grün, bei Pause gelb, bei Fertig blau, aber nur bei eindeutigen Statusinformationen.

**Bei weiter unveränderter Anzeige:** Im GitHub-Repository auf dem verwendeten Branch prüfen, ob `library.json` Version 1.2.3 und `SmartCharge/module.html` den Text `UI v1.2.3` enthalten. Danach über Symcon `print_r(IPS_GetLibrary('{DC7F39FD-F8F2-47E9-8717-1B8DE6111D96}'));` prüfen, welche Version der Server wirklich geladen hat.
