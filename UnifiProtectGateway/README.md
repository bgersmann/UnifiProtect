# UnifiProtectGateway
Die Schnittstelle zwischen IP-Symcon und der lokalen UniFi Protect Integration API.
Seit Version 2.0 ist das Gateway eine Splitter-Instanz mit vorgelagertem WebSocket Client: Geräte-Updates kommen in Echtzeit per WebSocket, REST wird nur noch für aktive Abfragen (Snapshots, Streams, Einstellungen) und den Fallback-Abgleich genutzt.

### Inhaltsverzeichnis

1. [Funktionsumfang](#1-funktionsumfang)
2. [Voraussetzungen](#2-voraussetzungen)
3. [Software-Installation](#3-software-installation)
4. [Einrichten der Instanzen in IP-Symcon](#4-einrichten-der-instanzen-in-ip-symcon)
5. [Statusvariablen und Profile](#5-statusvariablen-und-profile)
6. [WebFront](#6-webfront)
7. [PHP-Befehlsreferenz](#7-php-befehlsreferenz)

### 1. Funktionsumfang

*  Die Schnittstelle zwischen Symcon und der lokalen Unifi Protect API
*  Echtzeit-Geräte-Updates über den WebSocket-Endpunkt `/subscribe/devices` der Protect Integration API
*  Automatische Einrichtung: Der benötigte native WebSocket Client (übergeordnete Instanz) wird beim Übernehmen der Einstellungen automatisch angelegt und konfiguriert (URL, API-Key-Header, Zertifikatsprüfung)
*  Watchdog: Überwacht die WebSocket-Verbindung, stößt bei Abriss automatisch einen Reconnect an und löst nach Wiederverbindung einen Vollabgleich aller Geräte aus

### 2. Voraussetzungen

- IP-Symcon ab Version 8.2
- UniFi Protect mit aktiviertem API-Zugang und gültigem API-Key

### 3. Software-Installation

* Über den Module Store das 'UnifiProtect'-Modul installieren.

### 4. Einrichten der Instanzen in IP-Symcon

 Unter 'Instanz hinzufügen' kann das 'UnifiProtectGateway'-Modul mithilfe des Schnellfilters gefunden werden.  
	- Weitere Informationen zum Hinzufügen von Instanzen in der [Dokumentation der Instanzen](https://www.symcon.de/service/dokumentation/konzepte/instanzen/#Instanz_hinzufügen)

__Konfigurationsseite__:

Name     | Beschreibung
-------- | ------------------
Unifi Geräte-IP    | IP Adresse der Unifi Protect installation
API-Schlüssel (Öffentliche API, verpflichtend) | API Key "UniFi Protect > Settings > Control Plane > Integrations" erzeugen.
Inoffizielle API aktivieren | Schaltet die inoffizielle Protect-API frei (Muster nach uiprotect); die Funktionen werden je Gerät einzeln aktiviert (Kamera: Privatsphäre/Aufzeichnungs-Modus, UP-AirQuality: Luftqualitätswerte) Die Events-Instanz liest darüber außerdem erkannte Kennzeichen und Namen.
Lokaler UniFi-Benutzer / Passwort | Zugangsdaten eines lokalen UniFi-Benutzers für die inoffizielle API
Anwendungsversion anzeigen |  Erzeugt eine Variable mit der aktuellen Unifi Protect Version.

Der Button **"Zugriff prüfen"** im Aktionsbereich testet den Zugriff auf die öffentliche API (API-Key) und führt einen frischen Login mit dem lokalen Benutzer aus (inoffizielle API); das Ergebnis erscheint als Popup.

__Hinweis WebSocket (ab Version 2.0)__:

Das Gateway benötigt als übergeordnete Instanz den nativen "WS Client" von IP-Symcon. Dieser wird beim Übernehmen der Gateway-Einstellungen automatisch angelegt und vollständig konfiguriert — es ist keine manuelle Einrichtung nötig. Beim Update von einer 1.x-Version genügt ein Neustart von IP-Symcon; der WebSocket Client wird danach automatisch erzeugt.


### 5. Statusvariablen und Profile

Die Statusvariablen/Kategorien werden automatisch angelegt. Das Löschen einzelner kann zu Fehlfunktionen führen.

#### Statusvariablen

| Name         | Typ      | Beschreibung                |
| ------------ | -------- | --------------------------  |
| Application Version         | String   | Unifi Protect version                  |


#### Profile

Keine vorhanden.


### 6. Visualisierung

keine

### 7. PHP-Befehlsreferenz

bool UNIFIPGW_getProtectVersion(int $InstanzID);
Ruft die aktuelle Protect-Version ab.

Beispiel:
UNIFIPGW_getProtectVersion(123456);