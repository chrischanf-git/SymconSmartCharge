# Schnittstellenentwurf: Energiemanager ↔ Luna SmartCharge

Dies ist ein **projektspezifischer Datenaustausch**, kein offiziell festgelegtes Symcon- oder OCPP-Format. Das bestehende DWD-Wetterskript und die Wallbox-Cloudanbindung bleiben unverändert.

## Aufgabenteilung

- **Energiemanager**: Hausanschluss, PV-Prognose, Hausverbrauchsprognose inkl. Wärmepumpe, Hausspeicher-Ladebedarf. Er darf das Budget `evAvailableW` berechnen; damit wird nur **prognostizierter PV-Strom** für das E-Auto freigegeben, nicht Netz-/Speicherenergie.
- **SmartCharge**: Twingo-SoC-/Reichweitenmodell, Abfahrt, Ladesitzungen, Ladeentscheidung und **als einziges** Modul ggf. Stellbefehle an `CA_LUNA_*`.
- Der Energiemanager darf **nicht gleichzeitig** die Charge-Amps-Ladestromvariable steuern.

## JSON-Version 1

In eine normale **Symcon String-Variable** schreiben und in `EnergyManagerForecastJsonID` auswählen. Ein Beispiel für zwei **illustrative** Stunden (bei realer Nutzung fortlaufend 24–48 Stunden liefern):

```json
{
  "schema": "symcon.energy-hourly.v1",
  "generatedAt": "2026-11-29T08:00:00+01:00",
  "houseIncludesHeatPump": true,
  "slots": [
    {
      "ts": "2026-11-29T08:00:00+01:00",
      "pvW": 5200,
      "houseW": 1700,
      "heatPumpW": 650,
      "batteryReserveW": 900
    },
    {
      "ts": "2026-11-29T09:00:00+01:00",
      "pvW": 6500,
      "houseW": 1900,
      "heatPumpW": 1050,
      "evAvailableW": 3900
    }
  ]
}
```

`generatedAt` und `ts`: Unixsekunden als Integer oder ISO-8601 **mit Zeitzone**. Der Slotzeitpunkt ist immer der **Beginn einer vollen Stunde**, `ts` bis `ts+3600` ist ein 60-Minuten-Intervall. UTC-Unixzeit verhindert falsche Zuordnung bei Sommer-/Winterzeitwechseln. Jeder Slot enthält **mittlere elektrische Leistung in Watt**, nicht Energie in Wh/kWh. `houseW` enthält WP/Haushalt bereits. `heatPumpW` ist optional nur zur Anzeige/Plausibilitätskontrolle, es wird **nicht erneut abgezogen**.

**Entweder** `batteryReserveW`: Vom PV-Rest nach Hausverbrauch reservierte Speicherladung/Reserve. SmartCharge bildet `max(0, pvW − houseW − batteryReserveW)`. **Oder** `evAvailableW`: Vom Energiemanager **bereits nach Haus und Speicher** zugeteiltes reines PV-Budget. Ist es vorhanden, verwendet SmartCharge es direkt und zieht Haus/WP nicht nochmals ab. `evAvailableW` darf `pvW` nicht übersteigen. Die Wallbox rechnet weiterhin mit tatsächlich zugeordnetem Phasenmodus und begrenzt auf die Fahrzeug-AC-Obergrenze.

**Wertebereiche:** 0–60.000 W, keine negativen Wattwerte, 1–72 Slots (24–48 empfohlen). Eindeutige volle Stunden; keine doppelten Zeitpunkte. Prognose-Erstellungszeit maximal `EnergyManagerMaxAgeS` alt (Default 7.200 s), nicht über 120 s in der Zukunft. Mindestens 90 % des Zeitraums bis zur Abfahrt müssen abgedeckt sein. Bei Fehlern wird **nicht geschätzt oder hochgerechnet**, sondern auf die separate DWD-Prognose (`ForecastJsonID = 40062`) zurückgefallen.

## Beispiel: physikalische Mindest-Ladeleistung

Bei festem Dreiphasenbetrieb benötigt die Luna bei 6 A mindestens ca. `3 × 230 V × 6 A = 4.140 W`. Wenn für eine Stunde nur 2.600 W PV-Budget übrig bleiben, zählt SmartCharge **0 kWh** als unmittelbar PV-ladbar. Bei Einphasenbetrieb wäre dieselbe Stunde grundsätzlich ausreichend, sofern Fahrzeug/Wallbox/Installation den festen Modus unterstützen. Ein automatisches Umschalten zwischen Phasen wird **nicht** implementiert.

## Schrittfolge

1. Energiemanager erstellt eine eigene **Stringvariable** mit dem angegebenen JSON aus einem **einzigen** zusammenhängenden Zeitpunkt-Datenstand.
2. In SmartCharge v1.2.5 `EnergyManagerForecastJsonID` auf diese Variable setzen und `EnergyManagerUseForPlanning` **aus** lassen.
3. Status der drei neuen SmartCharge-Variablen prüfen und vor allem Lücken/Prognose-Vollständigkeit beobachten.
4. Nach Validierung `EnergyManagerUseForPlanning` nur **im Simulationsbetrieb** aktivieren. Damit wird das Stunden-PV-Budget statt der starren DWD-Grundlastprognose verwendet. Bei Ausfall DWD-Fallback.
5. Vor Livebetrieb Stromstufen, Absicherung, Messwertvorzeichen und das tatsächliche dynamische Verhalten der Charge Amps Luna verifizieren. `EnergyManagerControlVerified` erst nach bestandenen Tests setzen; **alle bisherigen Live-Freigaben bleiben nötig**.

## Was das Format noch NICHT abbildet

- Keine Ladepreisoptimierung oder Börsenstromtarife.
- Kein stundenweiser Netzstrom-Lastmanagement-Sollwert. Der tatsächliche Hausanschlusswert und die Hardwareabsicherung bleiben maßgeblich.
- Kein direktes SoC-Telegramm des Twingo. Der Fahrzeug-Akku wird aus tatsächlich eingetragenen SoC-Werten und AC-Ladeenergie geschätzt.
- Keine garantierte WP-Prognosequalität. Eine fehlende Prognose darf die Fahrbereitschaft nicht fälschlich als gesichert darstellen.

## Ressourcen

JSON lesen/parsen **einmal pro 60-s-Regeltakt** (bei erneuter Kachelanfrage zusätzlich). Keine weitere Wetter- oder Charge-Amps-API-Abfrage, keine Datenbank, keine neuen WebHooks. Neue Symcon-Statusvariablen werden nur geschrieben, wenn sich der Wert ändert.
