# Changelog

## Unveröffentlicht

- **Patrol und Rückkehr zur Ausgangsposition:** Ist in Protect "Rückkehr zur Ausgangsposition" aktiv, schaltet die Patrol sie für ihre Laufzeit ab und stellt den alten Wert beim Stoppen, beim Deaktivieren der Instanz und beim Herunterfahren wieder her. Sonst fuhr die Kamera bei kurzer Rückkehrzeit mitten in der Verweildauer auf Home. Eine laufende Protect-eigene Patrol wird beim Start gestoppt.
- **Patrol-Modus für PTZ-Kameras:** Neuer Block "Patrol" in der Kamera-Instanz: Presets auswählen, Reihenfolge festlegen, Verweildauer je Preset. Gestartet und gestoppt wird über die neue Variable `Patrol`, die Kachel oder `UNIFIPDV_SetPatrolActive`; die Variable `Patrol state` zeigt den Zustand. Mit inoffizieller API nach dem Vorbild von [unifi-ptz-better-patrol](https://github.com/iceteaSA/unifi-ptz-better-patrol): Pause bei Bewegung, Smart Detection und Auto-Tracking (motorbedingte Bewegung nach dem Fahren wird ignoriert), Erkennung manueller Steuerung über die Kameraposition inklusive HomeView-Rückkehr, adaptive Abfrage während der Verweildauer und optional Auto-Tracking, das einmal beim Start eingeschaltet und beim Stoppen und Herunterfahren wieder ausgeschaltet wird.
- **PTZ-Presets für Kameras:** Neue Checkbox "PTZ-Presets" in der Kamera-Instanz. Die String-Variable `Preset`, die Kachel-Chips und `UNIFIPDV_GotoPreset` fahren ein gespeichertes Preset an (offizielle API, `ptz/goto/{slot}`, Slot -1 = Home). Die Preset-Namen liest das Modul bei aktivierter inoffizieller API vom Controller, sonst aus einer manuellen Slot/Name-Liste. Leere Slots werden ausgeblendet. Die Liste wird beim Übernehmen und beim stündlichen Abgleich aktualisiert. Die Variable ist ein Befehl und zeigt nicht die aktuelle Position, da die API diese nicht meldet.
- **Home bei inoffizieller API:** Die Preset-Liste der inoffiziellen API enthält Home (Slot -1) nicht. Das Modul ergänzt es jetzt immer, da es laut Integration API auf jeder PTZ-Kamera existiert.
- **Fehlende Presets:** Meldet die Kamera einen Slot als nicht belegt (`NOT_FOUND`, entity `preset`), schreibt das Modul eine Warnung mit Preset-Name und Slot ins Meldungsfenster, gibt sie in der Visualisierung aus und markiert den Chip in der Kachel gelb. Bei aktivierter inoffizieller API wird die Preset-Liste sofort neu gelesen. Andere Fehler nennen HTTP-Code und Fehlertext des Controllers. Der Gateway-Status bleibt davon unberührt.

## Version 2.4 (2026-12-03)

- **Alarmprofile mit Protect 7.4:** Ab Protect 7.4 (mit UniFi OS 6.1) läuft die Alarmverwaltung über den globalen Alarm-Manager ("Automations" / "Alarm Security"), die bisherigen Endpunkte liefern dort keine Profile mehr. **UnifiProtectAlarmProfiles** unterstützt jetzt beide Betriebsarten und erkennt sie automatisch am NVR-Flag `useExternalAlarmManager`.
- **Mehrere Profile gleichzeitig:** Im globalen Modus gibt es je Profil einen eigenen Schalter und Status; die Kachel zeigt eine Zeile je Profil. Die bisherigen Variablen bleiben als Gesamtsicht erhalten.
- **Webhook-Automations automatisch:** **UnifiWebhook** liest die Automations mit Webhook-Auslöser selbst vom Controller und bietet je Automation eine Checkbox "Aktiv in IP-Symcon" (Auslöse-Variable und Kachel-Button). Benötigt die im Gateway aktivierte inoffizielle API; die manuelle Webhook-Liste bleibt nutzbar.

## Version 2.3 (2026-11-27)

### Inoffizielle API: Privatsphäre & Aufzeichnungs-Modus (Beitrag von demel42, danke!)

Das Gateway kann zusätzlich zur offiziellen Integration API die inoffizielle Protect-API nutzen (Anmeldung mit lokalem UniFi-Benutzer, Muster nach [uiprotect](https://github.com/uilibs/uiprotect)). Kameras erhalten damit zwei neue Funktionen:

- **Privatsphäre-Schalter** (`Privacy`): legt eine bildfüllende Privacy-Zone an, schaltet das Mikrofon stumm und die Aufzeichnung ab; beim Ausschalten werden die vorherigen Werte wiederhergestellt.
- **Aufzeichnungs-Modus** (`RecordingMode`): Adaptiv / Immer / Nie / Zeitplan / nur Ereignisse.

**Konfiguration:** Im Gateway wird die inoffizielle API per Checkbox aktiviert und mit Zugangsdaten (lokaler Benutzer + Passwort) versehen; der neue Button **"Zugriff prüfen"** testet API-Key und den Login des lokalen Benutzers (mit erzwungenem frischem Login). In den Geräten liegen die zugehörigen Funktionen in einem eigenen Block "Inoffizielle API" und sind **einzeln** aktivierbar (Kamera: Privatsphäre-Schalter, Aufzeichnungs-Modus). Beide Funktionen sind auch in der HTML-Kachel der Kamera bedienbar (Schalter + Modus-Chips mit Beschriftung).

**Abruf-Strategie:** Die privAPI wird sparsam abgefragt — beim Übernehmen der Einstellungen, beim Vollabgleich (fullSync/stündlicher Fallback) und gesammelt 10 s nach WebSocket-Änderungen (Debounce mit garantierter Ausführung auch bei durchgehendem Event-Strom).

**Nacharbeiten am Beitrag:** Passwort/Token erscheinen nicht mehr im Debug, Retry-/Semaphore-Logik der HTTP-Schicht korrigiert (Endlos-Retry, Mehrfach-Freigabe), invertierte Vergleiche beim Wiederherstellen von Mikrofon/Aufzeichnung behoben.

### Weitere Änderungen

- **UP-AirQuality über die inoffizielle API:** Die Integration API liefert die Luftqualitätswerte des Vape/Air-Quality-Sensors weiterhin nicht — das Modul liest sie jetzt über die inoffizielle API aus (gleiche Abruf-Strategie wie bei den Kameras). Die Werte liegen im Block "Inoffizielle API" und sind einzeln aktivierbar. Neu dabei: der Messwert **NOX** (Stickoxide), den die inoffizielle API zusätzlich bereitstellt.
- Die Optionen im Block "Inoffizielle API" sind nur bedienbar, wenn die API im Gateway aktiviert und mit Zugangsdaten versehen ist; andernfalls sind sie gesperrt und ein Hinweis wird angezeigt. Bestehende Konfigurationen werden migriert: Gateways mit hinterlegten Zugangsdaten bekommen den neuen Schalter automatisch aktiv, die frühere Geräte-Option "Inoffizielle API nutzen" wird auf die Einzel-Optionen übertragen.

## Version 2.2 (2026-11-05)

### HTML-Kacheln für die Kachel-Visualisierung

Alle Geräteinstanzen liefern jetzt eine eigene HTML-Kachel (HTML-SDK, `GetVisualizationTile`), im Design an die Symcon-Kachelvisualisierung angelehnt (gleicher Ansatz wie im UnifiNet-Modul). Gemeinsame Basis: `libs/tile.html` + Trait `libs/UnifiProtectTile.php`; Updates werden per `UpdateVisualizationValue` live an offene Visualisierungen gepusht.

**Neu:**

- **UnifiProtectDevice:** Kachel je nach Gerätetyp — Kamera (Verbindungsstatus, Mikrofon, LCD-Nachricht, Schnappschuss-Button sowie Buttons zum Öffnen von Kamera-Stream und Schnappschuss-Bild; die Öffnen-Buttons erscheinen nur in Visualisierungen ab Symcon 8.2, da sie `openObject` aus dem HTML-SDK nutzen), Speaker (Status, Lautstärken, Modus), UP-Sense (Temperatur, Luftfeuchte, Beleuchtung, Batterie-Balken), UP-AirQuality (AQI-Ring, CO2, PM2.5, weitere Messwerte), Chime/Light (Verbindungsstatus). Datenquelle sind die ohnehin eintreffenden WebSocket-/REST-Updates.
- **UnifiProtectEvents:** Kachel mit Anzahl und Liste der aktiven Ereignisse (Typ, Gerät, Dauer) sowie Chips für die aktivierten globalen Ereignistypen.
- **UnifiProtectAlarmProfiles:** Kachel mit Alarm-Status (Unscharf/Scharf/Auslösung …), Schalter zum Scharf-/Unscharfschalten (mit Bestätigung durch zweites Tippen), Profil-Auswahl per Chips und "scharf seit".
- **UnifiWebhook:** Kachel mit einem Button je konfiguriertem Webhook zum direkten Auslösen.
- Alle vier Instanztypen: optionales Feld "Anzeigename der Kachel" — überschreibt nur den Titel in der HTML-Kachel, ohne die Instanz oder das Gerät umzubenennen.
- **UnifiProtectDevice:** Neue Option "Snapshot deaktivieren" für in Protect eingebundene Fremdkameras (z.B. ONVIF), die keinen Snapshot liefern (die API meldet das nur als unspezifischen Fehler): entfernt Snapshot-Variable, Timer und Medienobjekt samt Datei; die Kachel blendet die Snapshot-Buttons aus.
- **UnifiProtectDevice:** Neue Variable "Typ" mit dem Hardware-Typ des Geräts (z.B. "UVC G3"), den neuere Protect-Versionen im Feld `type` liefern; die Kachel zeigt ihn im Untertitel statt des generischen modelKey. Bei älteren Protect-Versionen ohne das Feld wird die Variable nicht angelegt und alles bleibt wie bisher.

**Behoben:**

- Gateway und Events prüfen jetzt, ob der verbundene WebSocket Client wirklich zur eigenen Subscription gehört (Gateway: `/subscribe/devices`, Events: `/subscribe/events`). Beim Anlegen verbindet Symcon neue Instanzen automatisch mit einem vorhandenen WS Client — landeten Gateway und Events am selben Client, funktionierte eine der Instanzen nicht. Die betroffene Instanz zeigt das jetzt als Fehlerstatus "Falscher WebSocket Client verbunden" an (Prüfung beim Übernehmen und zyklisch per Timer).
- Die Snapshot-Mediendatei wird jetzt konventionsgemäß im media-Verzeichnis von IP-Symcon abgelegt (bisher im Hauptverzeichnis). Eine vorhandene Altdatei `Snapshot_<InstanzID>.jpeg` im Hauptverzeichnis wird beim Übernehmen der Einstellungen automatisch entfernt.
- Event-Variablen konnten auf "aktiv" hängen bleiben, wenn die Endemeldung eines Events ausblieb (z.B. Controller-Update oder WebSocket-Abriss während eines laufenden Events) oder Symcon neu gestartet wurde (Event-Buffer leer, Variablen persistiert — Kachel und Variablen zeigten dann Unterschiedliches). Neu: Beim Übernehmen der Einstellungen und beim Start werden die Variablen mit dem Event-Buffer abgeglichen, und ein Timeout (einstellbar, Standard 300 s, 0 = aus) beendet Events ohne Endemeldung automatisch — Variablen und Kachel werden dabei gemeinsam aktualisiert.
- Gerätekachel zeigte einen roten Status-Punkt, obwohl das Gerät verbunden war: Konnte der Erstabgleich nach einem Symcon-Neustart nicht laufen (Gateway noch nicht verbunden, Protect-Rate-Limit bei vielen Geräten), fehlte der Verbindungsstatus im Kachel-Zustand und wurde als "getrennt" gewertet. Die Kachel belegt Name/Modell/Status jetzt aus den persistierten Variablen vor, und ein unbekannter Status wird neutral (grauer Punkt) statt rot dargestellt.

## Version 2.1 (2026-10-25)

**Behoben:**

- Warnung "Entry in parameter OPTIONS includes unknown sub-parameters" beim Anlegen von Instanzen über den Konfigurator: Die Variablen-Darstellungen (Value Presentation) in UnifiProtectDevice, UnifiProtectEvents und UnifiProtectAlarmProfiles enthielten die ungültigen Unterparameter "Color" und "ColorDisplay". Gültig sind dort nur Value, Caption, IconActive, IconValue, ColorActive und ColorValue.
- Warnungen "Parameter USAGE_TYPE is not defined for this presentation" / "has invalid value" sowie "Parameter DIGITS ist für diese Darstellung nicht definiert": USAGE_TYPE und DIGITS sind bei der Value Presentation nur für Integer-/Float-Variablen definiert (USAGE_TYPE dort nur 0=Keine, 1=Temperatur) — bei Bool-/String-Variablen und in Enumerationen entfernt; fälschlich als "Temperatur" (1) deklarierte Messwerte (Luftfeuchte, Beleuchtung, Luftqualität, Batterie) auf 0 korrigiert. Die Lautstärke-Slider nutzen jetzt USAGE_TYPE 3 (Lautstärke).

## Version 2.0 (2026-08-04)

### Echtzeit-Updates per WebSocket (Breaking Change)

Das Gateway wurde von einer I/O- in eine Splitter-Instanz umgebaut. Geräte-Updates kommen jetzt in Echtzeit über den WebSocket-Endpunkt `/subscribe/devices` der Protect Integration API statt per zyklischem Polling.

**Neu:**

- Gateway nutzt den nativen "WS Client" von IP-Symcon als übergeordnete Instanz. Dieser wird beim Übernehmen der Gateway-Einstellungen automatisch angelegt und konfiguriert (URL, API-Key-Header, Zertifikatsprüfung) — keine manuelle Einrichtung nötig.
- Geräte-Instanzen (Kameras, Sensoren, Chimes, Lights, Speaker) erhalten Änderungen sofort per Push und schreiben nur die tatsächlich geänderten Felder.
- Watchdog im Gateway: überwacht die WebSocket-Verbindung, stößt bei Abriss automatisch einen Reconnect an und löst nach Wiederverbindung einen Vollabgleich aller Geräte aus.
- Interner Fallback-Abgleich pro Gerät alle 60 Minuten, um verpasste WebSocket-Updates (z.B. nach Downtime) abzufangen.

- Neuer Gerätetyp "Vape/Air Quality Sensor" (UP-AirQuality): Temperatur und Luftfeuchte sowie — sobald die Protect Integration API sie bereitstellt — AQI, Vape-Index, TVOC, VOC, CO2 und Feinstaub (PM1.0/PM2.5/PM4.0/PM10), jeweils per Checkbox aktivierbar. Der Konfigurator erkennt den Sensortyp automatisch.

**Geändert:**

- Geräte-Instanzen: Die Timer-Eingabe (Abfrageintervall) wurde entfernt und durch eine Checkbox "Aktiv (Updates per WebSocket)" ersetzt (Standard: aktiv). Der Snapshot-Timer für Kameras bleibt unverändert.
- Durch den Wegfall des Pollings sinkt die Last auf der Protect-API deutlich (Rate-Limit-Probleme bei vielen Geräten entfallen).
- Geräte-Instanzen filtern eingehende Gateway-Broadcasts per ReceiveDataFilter bereits im Kernel auf die eigene Geräte-ID (weniger Overhead bei vielen Geräten).

**Update-Hinweis:**

Nach dem Update auf 2.0 ist einmalig ein Neustart von IP-Symcon erforderlich (Wechsel des Instanz-Typs). Danach legt das Gateway den WebSocket Client automatisch an. Bestehende Geräte-Instanzen und deren Variablen bleiben erhalten; das bisherige Timer-Intervall entfällt ersatzlos.
