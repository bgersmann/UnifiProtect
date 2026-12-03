# UniFi Protect Alarmprofile

Diese Instanz liest die in UniFi Protect angelegten Alarmprofile (Arm Profiles) aus, zeigt den
aktuellen Arm-Zustand (ArmMode) des NVR an und erlaubt es, den Alarm scharf bzw. unscharf zu schalten.

> Hinweis: Unterstützt werden der lokale Alarm-Manager (bis Protect 7.3) und der globale Alarm-Manager
> (ab Protect 7.4 mit UniFi OS 6.1, in der Oberfläche "Automations" / "Alarm Security"). Die Betriebsart
> wird automatisch am NVR-Flag `featureFlags.useExternalAlarmManager` erkannt und im
> Konfigurationsformular angezeigt.

## Voraussetzungen

- Eine konfigurierte **UnifiProtectGateway**-Instanz (Server-Adresse + API-Key).

## Funktionsweise

Die Instanz wird als Gerät unter dem UnifiProtectGateway angelegt und greift über das Gateway auf die
offizielle UniFi Protect Integration API (`/proxy/protect/integration/v1`) zu:

| Aktion | Lokaler Alarm-Manager | Globaler Alarm-Manager (ab 7.4) |
| --- | --- | --- |
| Profile auslesen | `GET /arm-profiles` | `GET /external/arm-profiles` |
| Arm-Status auslesen | `GET /nvrs` (Feld `armMode`) | Feld `state` je Profil |
| Profil wählen | `PATCH /arm-profiles/settings` | nur in IP-Symcon (Vorgabe für das Scharfschalten) |
| Alarm scharf schalten | `POST /arm-profiles/enable` | `POST /external/arm-profiles/{id}/actions/arm` |
| Alarm unscharf schalten | `POST /arm-profiles/disable` | `POST /external/arm-profiles/{id}/actions/disarm` |

Im globalen Modus hängt der Zustand am einzelnen Profil, und mehrere Profile können gleichzeitig scharf
sein. Das Modul legt dort je Profil zwei zusätzliche Variablen an:

| Variable | Typ | Beschreibung |
| --- | --- | --- |
| `<Profilname> - Alarm scharf` (`PA_<Profil-ID>`) | Boolean (Schalter) | Schaltet genau dieses Profil scharf bzw. unscharf. |
| `<Profilname> - Alarm-Status` (`PS_<Profil-ID>`) | String | Zustand dieses Profils (`disabled`, `arming`, `armed`, `breach`). |

Die Zustände der API werden dabei auf die bekannten Statuswerte abgebildet (`disarmed` → `disabled`,
`arming`, `armed`, `breaching`/`breached` → `breach`). Die übrigen Variablen bleiben als Gesamtsicht
erhalten: "Alarm scharf" ist wahr, sobald irgendein Profil scharf ist, "Alarm-Status" und "Aktives Profil"
zeigen das Profil mit dem kritischsten Zustand. Der Gesamt-Schalter schaltet beim Einschalten das gewählte
Profil scharf und beim Ausschalten alle scharfen Profile unscharf. Wird ein Profil am Controller gelöscht,
entfernt das Modul dessen Variablen; Namen und Positionen der Variablen werden nach dem Anlegen nicht mehr
verändert.

## Statusvariablen

| Variable | Typ | Beschreibung |
| --- | --- | --- |
| `Alarmprofil` (`CurrentProfile`) | String (Auswahl) | Auswahl des zu verwendenden Alarmprofils. Bei Änderung wird das Profil sofort gesetzt. |
| `Alarm scharf` (`Armed`) | Boolean (Schalter) | Schaltet den Alarm scharf bzw. unscharf. |
| `Alarm-Status` (`ArmStatus`) | String | Aktueller ArmMode-Status (`disabled`, `arming`, `armed`, `disarming`, `breach`). |
| `Aktives Profil` (`ActiveProfile`) | String | Aktuell auf dem Controller aktives Profil (Name). |
| `Scharf seit` (`ArmedAt`) | Integer (Zeitstempel) | Zeitpunkt des Scharfschaltens. |
| `Auslösung erkannt` (`Breach`) | Boolean | Zeigt an, ob eine Alarm-Auslösung erkannt wurde. |

### Scharfschalten

- Beim Scharfschalten wird zunächst das gewählte Profil als aktuelles Profil gesetzt.
- Anschließend wird der Alarm aktiviert – **nur** wenn der aktuelle ArmMode-Status `disabled` ist
  (Vorgabe der UniFi Protect API). Andernfalls bleibt der Zustand unverändert und es wird eine
  Warnung im Log ausgegeben.

## Konfiguration

- **Aktualisierungsintervall (s):** Intervall, in dem der ArmMode-Status (`/nvrs`) neu eingelesen wird (0 = aus).
- **Anzeigename der Kachel (optional):** Überschreibt nur den Titel der HTML-Kachel; die Instanz wird nicht umbenannt.
- **Profile auslesen:** Liest die verfügbaren Alarmprofile vom Controller und aktualisiert die Auswahl.
- **Status aktualisieren:** Liest den aktuellen ArmMode-Status sofort neu ein.

## Visualisierung

Die Instanz bringt eine HTML-Kachel für die Kachel-Visualisierung mit (ab IP-Symcon 8.2): großer Arm-Status,
Schalter zum Scharf-/Unscharfschalten (mit Bestätigung durch zweites Tippen), Profil-Auswahl per Chips
(nur im unscharfen Zustand) und "scharf seit"-Anzeige.
