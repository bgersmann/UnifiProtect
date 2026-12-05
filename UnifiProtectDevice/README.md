# UnifiProtectDevice
Repräsentiert ein UniFi Protect Gerät (Kamera, Sensor, Chime, Light, Speaker) in IP-Symcon.
Seit Version 2.0 werden die Gerätedaten in Echtzeit per WebSocket aktualisiert; ein interner Timer gleicht zusätzlich stündlich den kompletten Gerätestand ab, um verpasste Updates (z.B. nach Downtime) abzufangen.

### Inhaltsverzeichnis

1. [Funktionsumfang](#1-funktionsumfang)
2. [Voraussetzungen](#2-voraussetzungen)
3. [Software-Installation](#3-software-installation)
4. [Einrichten der Instanzen in IP-Symcon](#4-einrichten-der-instanzen-in-ip-symcon)
5. [Statusvariablen und Profile](#5-statusvariablen-und-profile)
6. [WebFront](#6-webfront)
7. [PHP-Befehlsreferenz](#7-php-befehlsreferenz)

### 1. Funktionsumfang

- Integration von UniFi Protect Geräten (Kameras, Sensoren, Vape-/Luftqualitätssensoren, Chimes, Lights, Speaker) in IP-Symcon
- Geräte-Updates in Echtzeit per WebSocket (kein Polling-Intervall mehr nötig)
- Interner Fallback-Abgleich alle 60 Minuten für verpasste WebSocket-Updates
- Abruf und Steuerung von Streams und Snapshots
- Verwaltung von Geräte-Einstellungen und Status
- Ereignis- und Bewegungsmeldungen

### 2. Voraussetzungen

- IP-Symcon ab Version 8.2
- UniFi Protect mit aktiviertem API-Zugang und gültigem API-Key

### 3. Software-Installation

* Über den Module Store das 'UnifiProtectDevice'-Modul installieren.

### 4. Einrichten der Instanzen in IP-Symcon

 Unter 'Instanz hinzufügen' kann das 'UnifiProtectDevice'-Modul mithilfe des Schnellfilters gefunden werden.  
	- Weitere Informationen zum Hinzufügen von Instanzen in der [Dokumentation der Instanzen](https://www.symcon.de/service/dokumentation/konzepte/instanzen/#Instanz_hinzufügen)

__Konfigurationsseite__:

Name     | Beschreibung
-------- | ------------------
Aktiv (Updates per WebSocket) | Instanz aktivieren. Daten kommen in Echtzeit per WebSocket; zusätzlich läuft ein interner Fallback-Abgleich alle 60 Minuten.
Gerätetyp | Gerätetyp (Kamera/Sensor/Vape-/Luftqualitätssensor/Licht/Gong/Speaker)
Geräte-ID | Gerätename aus Unifi
ID-Anzeigen | ID als Variable anlegen
Stream Niedrig/Mittel/Hoch | Stream in entsprechender Auflösung anlegen (Schaltet auch Stream in Unifi Protect ein/aus!!)
Snapshot-Timer aktiv / Snapshot-Timer (s) | Snapshot der Kamera zyklisch aktualisieren
Snapshot deaktivieren | Für Fremdkameras (z.B. ONVIF), die keinen Snapshot liefern: entfernt Snapshot-Variable, Medienobjekt und Kachel-Buttons
Block "PTZ-Presets" | Nur Kamera: Checkbox "PTZ-Presets" legt die Variable `Preset` und die Preset-Chips in der Kachel an. Angefahren wird über die offizielle API. Die Namen kommen bei aktivierter inoffizieller API vom Controller (Home wird dabei immer ergänzt, da die Liste des Controllers es nicht enthält), sonst aus einer manuellen Liste (Slot/Name; Slot -1 = Home, ab 0 weitere Presets). Leere Slots werden nicht angezeigt
Block "Patrol" | Nur Kamera, setzt PTZ-Presets voraus: Checkbox "Patrol-Modus", Liste der Patrol-Presets (Auswahl aus der Preset-Liste, Reihenfolge per Verschieben, Verweildauer je Preset; 0 = Standard-Verweildauer), Standard-Verweildauer, Einschwingzeit nach dem Fahren und "Beim Stoppen auf Home fahren". Mit inoffizieller API zusätzlich: Pause bei Bewegung/Smart Detection/Auto-Tracking (mit Nachlaufzeit und Obergrenzen), Erkennung manueller Steuerung mit Pausendauer und Auto-Tracking während der Patrol (Personen oder Personen und Fahrzeuge)
Block "Inoffizielle API" | Einzeln aktivierbare Funktionen der inoffiziellen Protect-API — Kamera: Privatsphäre-Schalter und Aufzeichnungs-Modus; UP-AirQuality: die einzelnen Luftqualitätswerte. Nur bedienbar, wenn die inoffizielle API im Gateway aktiviert und konfiguriert ist
Anzeigename der Kachel (optional) | Überschreibt nur den Titel der HTML-Kachel; Instanz und Gerät werden nicht umbenannt
Temperatur/Luftfeuchtigkeit/… | Je nach Gerätetyp (UP-Sense, UP-AirQuality): Messwert-Variablen per Checkbox aktivieren

### 5. Statusvariablen und Profile

Die Statusvariablen/Kategorien werden automatisch angelegt. Das Löschen einzelner kann zu Fehlfunktionen führen.

#### Statusvariablen

| Name         | Typ      | Beschreibung                |
| ------------ | -------- | --------------------------  |
| Name         | String   | Gerätename                  |
| ID           | String   | Geräte-ID                   |
| Model        | String   | Gerätemodell (modelKey, z.B. "camera") |
| Type         | String   | Hardware-Typ (z.B. "UVC G3"); wird nur angelegt, wenn die Protect-Version das Feld liefert |
| State        | String   | Verbindungsstatus           |
| Is Microphone enabled  | Boolean      | Status Mikrofon |
| Microphone Volume | Integer | Mikrofon Lautstärke |
| Air Quality Index / Vape Index / TVOC / VOC / CO2 / PM1.0 / PM2.5 / PM4.0 / PM10 / NOX | Integer/Float | Luftqualitätswerte des UP-AirQuality. Die Integration API liefert sie derzeit nicht — zum Auslesen die Option "Inoffizielle API nutzen" aktivieren |
| Privacy      | Boolean  | Privatsphäre-Modus der Kamera (inoffizielle API): legt eine bildfüllende Privacy-Zone an, schaltet das Mikrofon stumm und die Aufzeichnung ab; beim Ausschalten werden die vorherigen Werte wiederhergestellt |
| RecordingMode | String  | Aufzeichnungs-Modus der Kamera (inoffizielle API): Adaptiv/Immer/Nie/Zeitplan/nur Ereignisse |
| Preset       | String   | PTZ-Preset anfahren (Wert = Slot, Anzeige = Name). Die Variable ist ein Befehl: sie zeigt das zuletzt erfolgreich gesendete Preset, nicht die aktuelle Position — die API meldet die Position nicht |
| Patrol       | Boolean  | Patrol starten/stoppen. Bleibt über einen Neustart von IP-Symcon erhalten; die Patrol läuft danach weiter |
| Patrol state | String   | Zustand der Patrol: Aus, Fährt, Verweilt, Pause (Bewegung / Smart Detection / manuelle Steuerung), Warte auf Kamera |

#### Profile

keine vorhanden

### 6. Visualisierung

- Anzeige von Live-Streams und Snapshots
- Steuerung von Geräten und Anzeige von Ereignissen
- Visualisierung von Status und Sensorwerten
- Eigene HTML-Kachel für die Kachel-Visualisierung (ab IP-Symcon 8.2), je nach Gerätetyp:
  - Kamera: Verbindungsstatus, Mikrofon, LCD-Nachricht, Snapshot erstellen sowie Buttons zum Öffnen von Stream und Snapshot (Öffnen-Buttons ab Symcon 8.2-Visualisierung); mit aktivierter inoffizieller API zusätzlich Privatsphäre-Schalter und Aufzeichnungs-Modus-Auswahl; mit aktivierten PTZ-Presets ein Chip je Preset zum Anfahren (ohne Markierung des aktiven Presets); mit aktivierter Patrol ein Schalter mit dem aktuellen Patrol-Zustand
  - Speaker: Status, Lautstärken, Modus
  - UP-Sense: Temperatur, Luftfeuchte, Beleuchtung, Batterie
  - UP-AirQuality: Luftqualitätsindex, CO2, Feinstaub und weitere Messwerte
  - Chime/Light: Verbindungsstatus

### 7. PHP-Befehlsreferenz

`string UNIFIPDV_getData(integer $InstanzID);`
Fordert die aktuellen Gerätedaten vom Controller an und aktualisiert Variablen und Kachel.

`void UNIFIPDV_updateSnapshot(integer $InstanzID);`
Erstellt einen neuen Snapshot der Kamera (nur Gerätetyp Kamera).

`bool UNIFIPDV_GotoPreset(integer $InstanzID, integer $Slot);`
Fährt die Kamera auf ein PTZ-Preset (-1 = Home). Nur für Slots aus der aktuellen Preset-Liste; liefert `true`, wenn der Controller den Befehl angenommen hat. Setzt danach die Variable `Preset`.
Ist der Slot auf der Kamera nicht belegt, liefert die Funktion `false` und schreibt eine Warnung ins Meldungsfenster. Die Kachel markiert das Preset gelb. Bei aktivierter inoffizieller API wird die Preset-Liste sofort neu gelesen, sonst muss das Preset in UniFi Protect gespeichert oder aus der manuellen Liste entfernt werden. Beim Schalten über Variable oder Kachel erscheint die Meldung zusätzlich in der Visualisierung.

`bool UNIFIPDV_SetPatrolActive(integer $InstanzID, boolean $Active);`
Startet oder stoppt die Patrol (wie die Variable `Patrol`). Liefert `false`, wenn die Patrol nicht gestartet werden kann, z. B. weil weniger als zwei Patrol-Presets in der Preset-Liste stehen. Die Ursache steht im Meldungsfenster bzw. erscheint beim Schalten in der Visualisierung.

#### Patrol

Die Patrol fährt die ausgewählten Presets in Listenreihenfolge ab und verweilt an jedem für seine Verweildauer. Die Strategien folgen [unifi-ptz-better-patrol](https://github.com/iceteaSA/unifi-ptz-better-patrol). Angefahren wird über die offizielle API; alles Weitere braucht die inoffizielle API, weil nur sie Bewegung, Smart Detection, Tracking und die Kameraposition liefert:

- **Bewegungspause:** Während der Verweildauer fragt die Instanz alle 2–5 Sekunden ab (ein Drittel der Verweildauer). Bei Bewegung, Smart Detection oder Auto-Tracking pausiert die Patrol und fährt danach zum nächsten Preset. Bewegung aus der Einschwingzeit nach dem Fahren zählt nicht, weil der eigene Motor den Bewegungssensor auslöst. Reine Bewegung hält höchstens "Max. Pause bei Bewegung", Smart Detection/Tracking höchstens "Max. Pause bei Smart Detection". Ist der Kamerazustand nicht lesbar oder die Kamera getrennt, hält die Patrol an; das zählt zur Obergrenze für Bewegung.
- **Manuelle Steuerung:** Die Live-Position wird mit der Preset-Position verglichen (Schwellen: Pan 200, Tilt 200, Zoom 30 Motorschritte). Erst nach zwei Lesungen am Ziel gilt das Preset als erreicht, erst zwei Abweichungen in Folge lösen die Pause aus. Solange weiter gesteuert wird, verlängert sich die Pause. Steht die Kamera auf ihrer HomeView, ist Protect nach einer Tracking-Sitzung selbst dorthin gefahren; das zählt nicht als manuelle Steuerung. Ein Preset-Befehl aus IP-Symcon (Variable, Kachel, `UNIFIPDV_GotoPreset`) pausiert die Patrol ebenfalls.
- **Auto-Tracking:** Optional schaltet die Patrol Auto-Tracking einmal beim Start ein und beim Stoppen, beim Deaktivieren der Instanz und beim Herunterfahren von IP-Symcon wieder aus. Während Auto-Tracking an ist, entfällt die Positionsprüfung (eine trackende Kamera weicht absichtlich vom Preset ab); die Patrol pausiert, solange getrackt wird, und fährt danach zum nächsten Preset.
- **Rückkehr zur Ausgangsposition:** Ist sie in Protect aktiv, würde die Kamera nach der eingestellten Zeit mitten im Halt auf Home fahren. Die Patrol schaltet sie beim Start ab (inoffizielle API) und stellt den bisherigen Wert beim Stoppen, beim Deaktivieren der Instanz und beim Herunterfahren von IP-Symcon wieder her. Eine laufende Protect-eigene Patrol wird beim Start gestoppt.
- Ein Preset, das auf der Kamera nicht existiert, wird übersprungen und in der Kachel markiert. Schlägt das Anfahren aus anderen Gründen fehl, versucht es die Patrol mit wachsendem Abstand (bis 120 s) erneut.
- Zeitpläne bildet man in IP-Symcon ab, z. B. mit einem Wochenplan, der die Variable `Patrol` schaltet.

`void UNIFIPDV_Send(integer $InstanzID, string $Api, string $Param1);`
Interne Sende-Funktion zum Gateway (z.B. `getStreams`, `getSnapshot`); wird von den Formular-Buttons verwendet.

Beispiel:
`UNIFIPDV_getData(12345);`