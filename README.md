# iCloud Services

[![Symcon](https://img.shields.io/badge/Symcon-PHPModul-brown.svg)](https://www.symcon.de)
[![Symcon Version](https://img.shields.io/badge/Symcon%20Version-9.0%2B-blue.svg)](library.json)
[![License](https://img.shields.io/badge/License-PolyForm%20Noncommercial%201.0.0-brightgreen.svg)](LICENSE)
[![Check Style](https://github.com/Burki24/iCloudServices/actions/workflows/style.yml/badge.svg?branch=dev)](https://github.com/Burki24/iCloudServices/actions/workflows/style.yml?query=branch%3Adev)
[![Tests](https://github.com/Burki24/iCloudServices/actions/workflows/tests.yml/badge.svg?branch=dev)](https://github.com/Burki24/iCloudServices/actions/workflows/tests.yml?query=branch%3Adev)
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#spenden)

iCloud Services ist eine unabhängige Integration für ausgewählte Apple-iCloud-Dienste in IP-Symcon. Die Library bietet Apple-Anmeldung mit Zwei-Faktor-Bestätigung, einen Gerätekonfigurator und **iCloud Gerät** zur Anzeige der von Apple gelieferten Geräte-, Akku- und Standortdaten.

**[WoIst](iCloud%20WoIst/README.md)** zeigt die Gerätepositionen eines oder mehrerer ausgewählter iCloud-Konten gemeinsam auf einer Karte mit Kontofilter und optionaler Geräteauswahl in der Kachelvisualisierung oder als IPSView-WebContent. Beide Ausgaben besitzen einen Designer; IPSView kann das Kachel-Design übernehmen. Kalender und iCloud Drive sind nicht enthalten.

**[iCloud Anwesenheit](iCloud%20Presence/README.md)** wertet pro Instanz mehrere
ausgewählte Geräte in gemeinsamen, frei konfigurierbaren Kreiszonen aus. Gesamt-
und Geräteanwesenheit unterscheiden
**Unbekannt**, **Abwesend** und **Anwesend** bezogen auf eine Referenzzone.
Entfernung, Aufenthaltsdauer und GPS-Stabilisierung nutzen denselben Kontocache.
Ausstehende Zonenwechsel werden je Gerät und in der Gruppensumme sichtbar; eine
konfigurierte Bestätigungszeit benötigt eine weitere neuere Apple-Position.

**[iCloud Fotos](iCloud%20Photos/README.md)** zeigt ein Album oder Favoriten als Einzelbild oder Diashow in Kachel und IPSView. Alben werden per Klick synchronisiert. Die Anzeige lädt gespeicherte Vorschauen aus der geschützten Ablage des Kontos.

**[iCloud Kontakte](iCloud%20Contacts/README.md)** stellt ein lesendes, durchsuchbares
Empfängerverzeichnis mit Telefonnummern und E-Mail-Adressen aus dem gemeinsamen
Kontocache bereit. Die vorhandene Sitzung und der Kontoschutz werden verwendet.
Ein Nachrichtenversand ist darin nicht enthalten.

## Welches Modul brauche ich?

| Modul | Aufgabe | Eigene Geräteinstanzen nötig? |
| --- | --- | --- |
| [iCloud Konto](iCloud%20Account/README.md) | Einmalige Anmeldung, gemeinsame Datenabfrage und Kontoschutz | Nein; Ausgangspunkt für alle anderen Module |
| [iCloud Geräte Konfigurator](iCloud%20Device%20Configurator/README.md) | Geräteinstanzen und Anwesenheitsgruppen anlegen | Nein |
| [iCloud Gerät](iCloud%20Device/README.md) | Akku-/Standortvariablen und Aktionen für genau ein Gerät | Dies ist die Geräteinstanz; je gewünschtem Gerät eine |
| [iCloud WoIst Karte](iCloud%20WoIst/README.md) | Gerätepositionen ausgewählter Konten auf einer Karte mit Konto- und Geräteauswahl, optional mit Adressen | Nein |
| [iCloud Anwesenheit](iCloud%20Presence/README.md) | Mehrere ausgewählte Geräte, gemeinsame Zonen und Gesamtanwesenheit | Nein |
| [iCloud Fotos](iCloud%20Photos/README.md) | Album oder Diashow in Kachel und IPSView | Nein |
| [iCloud Kontakte](iCloud%20Contacts/README.md) | Empfängerverzeichnis und bestätigte Übernahme in Benachrichtigungsmodule | Nein |

**Nur die benötigten Module anlegen.** Für eine Karte oder Anwesenheitsgruppe
muss nicht für jedes Handy zusätzlich eine Geräteinstanz erstellt werden.
Alle gewünschten Module werden mit demselben iCloud-Konto verbunden.
Diese Datenverbindung ist unabhängig davon, in welchem Ordner die Instanzen
im Symcon-Objektbaum liegen.

## Voraussetzungen

- IP-Symcon 9.0 mit PHP 8.5 und den PHP-Erweiterungen `curl` und `bcmath`.
- Apple-Account mit aktiviertem „Wo ist?“ und Zugriff auf ein vertrauenswürdiges Gerät für den sechsstelligen Bestätigungscode.
- Das reguläre Apple-Account-Passwort; anwendungsspezifische CalDAV-Passwörter funktionieren hier nicht.
- HTTPS-Verbindung zu Apple. Unterstützt wird der globale iCloud-Dienst; der chinesische iCloud-Dienst und Hardware-Sicherheitsschlüssel/SMS als alternative 2FA-Verfahren sind derzeit nicht implementiert.

Für die automatische Aufbereitung hochgeladener Gerätebilder der Anwesenheit
wird zusätzlich PHP GD verwendet; vorhandene EXIF-Unterstützung berücksichtigt
die Ausrichtung von JPEG-Bildern. Der Fototransport benötigt OpenSSL mit
AES-256-GCM. Diese optionalen Funktionen und ihre Grenzen sind in den jeweiligen
Modulanleitungen beschrieben.

Die Anbindung verwendet Apples Web-Endpunkte. Apple stellt dafür keine zugesicherte öffentliche WoIst-Entwicklerschnittstelle bereit; Änderungen bei Apple können erneute Anmeldung oder Anpassungen erfordern.

## Installation und Einrichtung

**iCloud Services 0.54** ist die erste Stable-Version im Symcon Module Store.

1. Im Symcon Module Store nach **iCloud Services** suchen und installieren.
2. **[iCloud Konto](iCloud%20Account/README.md)** anlegen, aktivieren, Zugangsdaten speichern und **Anmelden** wählen.
3. Den Code vom vertrauenswürdigen Apple-Gerät unter **Zwei-Faktor-Authentifizierung** eingeben und bestätigen. Nach erfolgreicher Anmeldung wird die Geräteliste abgerufen.
4. Bei Bedarf den **[iCloud Geräte Konfigurator](iCloud%20Device%20Configurator/README.md)** anlegen und mit diesem Konto verbinden.
5. Für einzelne Akku-/Standortvariablen und Geräteaktionen die gewünschten **[iCloud-Geräteinstanzen](iCloud%20Device/README.md)** über den Konfigurator anlegen.
6. Für die Kartenansicht **iCloud WoIst Karte** anlegen, mit dem Konto verbinden und in der Kachelvisualisierung hinzufügen. Einzelne Geräteinstanzen sind für die Karte nicht erforderlich.
7. Für Anwesenheit im Konfigurator unter **Anwesenheitsgruppen** eine Gruppe
   anlegen, Geräte auswählen, gemeinsame Zonen definieren und genau eine Referenzzone markieren. Karten- und
   Geräteinstanzen sind dafür nicht erforderlich.
8. Optional den [Fotozugriff](iCloud%20Photos/README.md) oder
   [Kontaktzugriff](iCloud%20Contacts/README.md) im Konto aktivieren und die
   gewünschte Foto- beziehungsweise Kontaktinstanz mit diesem Konto verbinden.

Ein Konto kann mehrere Geräte bedienen; mehrere Apple-Konten verwenden getrennte Kontoinstanzen. Das Konto speichert Sitzung und Gerätecache über Symcon-Neustarts hinweg. Passwörter und Sitzungstokens gehören zu den vertraulichen Instanzdaten; Symcon-Konfiguration und Backups entsprechend schützen.

**Apple-Fehler `-20209` bei der Anmeldung** kann auch auftreten, wenn du
iCloud.com im Browser weiterhin öffnen kannst. Prüfe deinen Apple-Account
über [iforgot.apple.com](https://iforgot.apple.com/) und folge den Anweisungen
von Apple. Im bestätigten Praxisfall funktionierte danach die erneute
Anmeldung in Symcon mit Zwei-Faktor-Authentifizierung (2FA).
Die [Schritte zur Wiederanmeldung](iCloud%20Account/README.md#wiederanmeldung-nach-einer-sperrantwort)
findest du in der Anleitung zu **iCloud Konto**.

Wer bereits **Beta 0.49** installiert hat, kann im bestehenden Store-Eintrag
über **Betaeinstellungen → Kanal wechseln** auf Stable umstellen.
Installationen über Module Control können über die bestehende GitHub-Einbindung
aktualisiert werden.

Beim Update auf iCloud Services behalten bestehende Instanzen ihre
Konfiguration. Die Library erzeugt die IPSView-Einbindungen für Fotos und
WoIst mit den neuen WebHook-Adressen. Wer eine WebHook-Adresse direkt
gespeichert hat, übernimmt die aktuelle Adresse aus der IPSView-Ausgabe.

## Visu Toolkit

Beim iCloud-Gerät gilt die Auswahl für die Gerätekachel. WoIst, Anwesenheit und Fotos bieten die Auswahl getrennt für Kachel und IPSView an. Beide IPSView-Varianten der Anwesenheit verwenden dieselbe Gestaltungsquelle.

Mit dem [Visu Toolkit von Heiko (pitti)](https://community.symcon.de/t/modul-visu-toolkit-html-kacheln-ohne-flackern/145216) kann eine **Visu Zentrale** die Farben mehrerer Ansichten steuern. Die Farben werden automatisch zugeordnet. Die eigene Gestaltung funktioniert auch ohne Toolkit.

1. Richte im Visu Toolkit eine **Visu Zentrale** ein. Für das vollständige Design brauchst du Visu Toolkit ab Version 1.5 und eine Kachelvisualisierung mit eigenem Design. Wähle diese Visualisierung in der Zentrale aus.
2. Öffne den Designer der gewünschten Ausgabe. Wähle unter **Gestaltungsquelle** die Zentrale und den gewünschten Umfang. Bei mehreren Zentralen helfen Name und Instanz-ID bei der Auswahl.
3. Speichere mit **Übernehmen**. Prüfe danach im Designer, welche Farben die Zentrale liefert.

| Gestaltungsquelle | Wirkung |
| --- | --- |
| **Eigene Gestaltung verwenden** | Das ist die Voreinstellung. Mit dieser Wahl gelten wieder die gespeicherten lokalen Einstellungen. |
| **Farben aus Visu Toolkit übernehmen** | Die Ansicht übernimmt die passenden Palettenfarben und Farbrollen. |
| **Vollständiges Design aus Visu Toolkit übernehmen** | Zusätzlich gelten die passenden Designwerte der Kachelvisualisierung, etwa für Hintergrund, Text und Akzent. |

**Farbrollen** beschreiben, wofür eine Farbe steht. Das Toolkit unterscheidet Information (`info`), Erfolg (`ok`), Warnung (`warning`), Fehler (`error`), Ereignis (`event`), Aufgabe (`task`), Neutral (`neutral`) und Alle (`all`). Jede Ansicht nutzt die für sie passenden Rollen.

Bei der Anwesenheit steht **Erfolg** für „Anwesend“ und **Neutral** für „Abwesend“. Für gut unterscheidbare Ringe sollten die beiden Farben deutlich voneinander abweichen.

Beim vollständigen Design hat die **Design-Akzentfarbe** für Auswahl und Fokus Vorrang. Fehlt sie, gilt die bisherige Farbzuordnung.

**Textkontrast der Auswahl automatisch korrigieren (Design-Akzentfarbe)** ist standardmäßig aus. Schalte die Option ein, wenn der Auswahltext auf der übernommenen Akzentfarbe schwer lesbar ist. Bei einem Kontrast unter 4,5:1 wechselt die Schrift zu Schwarz oder Weiß. Die gespeicherten Farben bleiben erhalten.

**Wenn die Auswahl oder Farben fehlen**

- Ohne kompatible Zentrale und ohne gespeicherte Zuordnung bleibt die Auswahl ausgeblendet.
- Beim vollständigen Design bedeutet **16/16**, dass die Zentrale alle 16 Designparameter liefert. Welche davon die Ansicht verwendet, hängt vom Modul ab.
- Fehlt das eigene Design, bleiben die verfügbaren Toolkit-Farben aktiv. Für fehlende Werte und bei Ausfall der Zentrale gelten die bisherigen Einstellungen.

In IPSView gilt die Auswahl für den eigenen Stil. Vorlagen und Medien bleiben unverändert. Bestehende Verknüpfungen für Statusfarben behalten bis zum Wechsel ihre bisherige Wirkung.

## Verhalten

Beim iCloud-Gerät gestaltet der **Kachel-Designer** die Standortkarte und
die Schaltfläche für den Suchton. In der Anwesenheit erklärt die IPSView-
Farbkarte zusätzlich die Rückfallfarbe für Text.

WoIst, Anwesenheit und Fotos haben jeweils einen **Kachel-Designer** und einen
**IPSView-Designer**. Auf die Farben folgen die Anzeigeoptionen und die
modulspezifischen Einstellungen. Die **Farbzuordnung** zeigt am Ende, wo die
Farben wirken. Vorhandene Einstellungen bleiben erhalten.

WoIst kann Gerätepositionen optional über einen eigenen Nominatim-Server oder
Geoapify in Adressen auflösen und diese in Geräteliste und Popup anzeigen. Verbundene
iCloud-Geräteinstanzen können dieselbe Adresse als Variable **Adresse** aus
dem vorhandenen Cache übernehmen. Die Funktion
ist standardmäßig aus; Serveradresse, Sprache, Datenschutz und Cache sind in
der [WoIst-Anleitung](iCloud%20WoIst/README.md#optionale-adressauflösung)
beschrieben.

Das Konto aktualisiert die Geräteliste nach erfolgreicher Anmeldung standardmäßig alle 300 Sekunden. Das Öffnen von Formularen oder das Lesen von Gerätevariablen startet keine Apple-Anmeldung. Nach abgelaufener Sitzung meldet das Konto den erforderlichen Anmeldeschritt; es führt keine automatischen Passwort-Anmeldeschleifen aus.

Optional verkürzt **Schnellere Standortupdates** im Konto den Geräteabruf auf
60 Sekunden und fordert höchstens einmal pro Minute eine frische Apple-Position
an. Kontoschutz und GPS-Wechselbestätigung bleiben erhalten; eine sofortige
Ortung ist nicht garantiert. Der Modus kann den Geräteakku stärker beanspruchen.

Die Abfrage fordert keine aktive Neuortung an. Apple kann deshalb ältere oder keine Standortdaten liefern. Gerätevariablen zeigen die Datenverfügbarkeit und den Standortzeitpunkt gesondert an. Die Geräteinstanz kann über **Handy suchen (Ton abspielen)** ausdrücklich einen Suchton-Auftrag senden. Im Formular lässt sich außerdem der [Verloren-Modus nach Bestätigung aktivieren und deaktivieren](iCloud%20Device/README.md#verloren-modus). Datenupdates lösen diese Aktionen nicht aus. Ein Löschen des Geräts wird nicht angeboten.

## Entwicklung und automatische Versionierung

Auf `dev` erzeugt die CI nach erfolgreichen Tests die Versionsnummer sowie
Build und Datum aus den gepushten Quellcommits. Der anschließende Bot-Commit
ändert ausschließlich `library.json` und löst erneut Tests und Stilprüfung aus.
Die Versionsfelder werden nicht von Hand gepflegt. **Vor weiteren lokalen
Änderungen den Bot-Commit pullen**, damit der Arbeitsstand aktuell bleibt.
Der Ablauf und die Einrichtung sind in
[Automatische Versionierung](docs/automatic-versioning.md) beschrieben.

Die Dokumentationsschaltflächen aller sieben Module führen zu den aktuellen
Anleitungen im Entwicklungszweig `dev`.

[Änderungen](CHANGELOG.md)

## Lizenz

PolyForm Noncommercial License 1.0.0; siehe [LICENSE](LICENSE).

## Spenden

Mit einer freiwilligen Spende kannst du die Weiterentwicklung dieses Projekts unterstützen.

[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://www.paypal.me/BurkhardKneiseler)
