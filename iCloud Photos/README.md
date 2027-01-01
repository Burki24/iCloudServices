# iCloud Fotos

Ein Fotoalbum als **Widget in der Kachelvisualisierung** oder als optionale
**IPSView-WebContent-Variable**. Einzelbild und Diashow verwenden denselben
lesenden Kontozugang. Es werden keine Bilder hochgeladen, verändert oder gelöscht.

![iCloud-Fotowidget mit Bildanzeige, Aufnahmedatum und Navigation](../docs/images/photos-tile-redacted.png)

*Beispiel der Fotoanzeige mit Vor-/Zurück-Schaltflächen. Der private Dateiname
ist für die Dokumentation unkenntlich gemacht.*

## Voraussetzungen und Einrichtung

Symcon 9.0, PHP 8.5 mit `curl` und `bcmath` sowie ein bereits angemeldetes
[iCloud Konto](../iCloud%20Account/README.md) mit aktiviertem „Wo ist?“.

1. Im Konto unter **iCloud Fotos** den lesenden Fotozugriff aktivieren,
   Ressourcenprofil auswählen und die Konfiguration übernehmen.
2. **Fotozugriff prüfen und Alben laden** wählen. Fotos benötigen den
   [iCloud-Webzugriff](https://support.apple.com/de-de/102630). Bei erweitertem
   Datenschutz kann eine Freigabe auf einem vertrauenswürdigen Gerät nötig sein.
   Das Modul verändert diese Apple-Einstellungen nicht.
3. Eine **iCloud Fotos**-Instanz anlegen und mit diesem Konto verbinden.
   **Alben laden** aktualisiert die Auswahl. Ein persönliches Album, **Favoriten**
   oder **Alle Fotos** auswählen, das Widget aktivieren und übernehmen.
4. **Album synchronisieren** lädt die Vorschauen des gewählten Albums bis zum
   konfigurierten Speicherlimit. Anschließend die Instanz
   als instanzspezifische Kachel hinzufügen. Für IPSView die Ausgabe im
   **IPSView-Designer** aktivieren, übernehmen und **Fotos für IPSView** einbinden.

Der Server wird normalerweise automatisch erkannt. Die optionale Server-URL
enthält nur den HTTP(S)-Ursprung mit gegebenenfalls Port, beispielsweise
`https://symcon.example:3777`, ohne weiteren Pfad. Der Client muss ihn erreichen
können; bei einer HTTPS-Ansicht ist ebenfalls HTTPS erforderlich.

Wenn der WebHook für die Fotoanzeige nicht verfügbar ist, zeigen die
Instanzkonfiguration und die Fotoausgabe einen Hinweis. Beim nächsten
**Übernehmen** versucht das Modul die Registrierung erneut.

Die Geräteinstanzen und die WoIst-Karte sind dafür nicht erforderlich. Für ein
anderes Album kann eine weitere Foto-Instanz am selben Konto verwendet werden;
das Ressourcenbudget des Kontos gilt für alle diese Instanzen gemeinsam.

## Bedienung und Designer

Bei vorhandener Visu Zentrale erscheint die **Gestaltungsquelle** des Visu Toolkits im
Kachel- und im IPSView-Designer. Wähle die gewünschte Instanz und speichere.
Unter **Farbzuordnung** siehst du die übernommenen Werte. In IPSView gilt
die Auswahl nur für den eigenen Stil. Stilvorlagen und Medien bleiben unverändert.

Wähle unter **Gestaltungsquelle** die eigenen Einstellungen, nur die Farben
oder **Vollständiges Design aus Visu Toolkit übernehmen**. Dafür benötigt
die Visu Zentrale ab Toolkit 1.5 eine Kachelvisualisierung mit eigenem Design.
Die Akzentfarbe hat bei Auswahl und Fokus Vorrang. Fehlt sie, bleibt die
bisherige Farbzuordnung erhalten.

**Textkontrast der Auswahl automatisch korrigieren** ist standardmäßig aus.
Bei übernommener Akzentfarbe und weniger als 4,5:1 Kontrast verwendet die
Auswahl Schwarz oder Weiß. Gespeicherte Farben bleiben erhalten.
Du kannst die Korrektur für Kachel und IPSView getrennt aktivieren.

Information kennzeichnet das leere Album, Warnung eine fehlende
Bildvorschau und Fehler eine gestörte Verbindung oder Synchronisierung.
Violett markiert den Tastaturfokus und die aktive Pausentaste. Fotos und
Bildunterschriften behalten ihre Darstellung.

Für gelieferte Werte sind die entsprechenden eigenen Farbfelder gesperrt.
Mit **Aus** gelten wieder deine gespeicherten Farben. Fehlt ein Wert, greift
die lokale Einstellung für dieses Feld. Bestehende Verknüpfungen behalten
unter **Bisherige Einstellung (nur Statusfarben)** die bisherige Warnfarbe
mit Vorrang für eigene Anpassungen.

Im **Kachel-Designer** findest du zuerst **Farben**. Im **IPSView-Designer**
stehen **Ausgabe und Verbindung** sowie **Stil, Farben und Schrift** am Anfang.
Die **Farbzuordnung** am Ende zeigt auch den Hinweis im leeren Rahmen,
den Tastaturfokus und in IPSView die Schatten von Rahmen und Schaltflächen.

Unter **Darstellung und Inhalt** hat jede Ausgabe eigene Vorgaben für Einzelbild
oder Diashow, vollständiges Bild oder zugeschnittenen Rahmen, Beschriftung,
Intervall (5–3600 Sekunden) und zufällige Reihenfolge innerhalb jeder geladenen
Seite. Ohne Zufall folgt die Ausgabe Apples absteigender Albumreihenfolge.
**Alle Fotos** ist nach Hinzufügung sortiert, einzelne Alben nach Aufnahmedatum.

Die Pfeile wechseln das Bild, die Diashow lässt sich pausieren. Das Mausrad über
dem Bild blättert vor/zurück; über langen Beschriftungen scrollt es den Text.
Am Ende wird wieder am Anfang begonnen. Beim Rückwärtsblättern über eine
Seitengrenze wird die vorherige Metadatenseite geladen. Die erste Version zeigt
JPEG-Vorschauen statischer Fotos; Videos, ausgeblendete und gelöschte Bilder
werden übersprungen. Live Photos erscheinen als Standbild. Geteilte Mediatheken,
geteilte Alben, Original-/HEIC-Downloads und Videoausgabe sind nicht enthalten.

Die vorhandenen zentralen Theme- und IPSView-Stilhelper liefern Hell-/Dunkelmodus,
Farben und Schrift. Beide Designer enthalten eine zum Foto-Widget passende
Farbkarte mit den deutschen Feldbezeichnungen. Das Motiv selbst wird nicht
eingefärbt. Die Kachel reserviert Platz für einen sichtbaren Symcon-Titel.

Aktuelles Bild, Pause und Beschriftungs-Scrollposition bleiben bei Datenupdates
und kurzen Verbindungsunterbrechungen erhalten. Sitzungswerte im Client erlauben
auch die Wiederherstellung nach einem Dokumentwechsel, sofern dessen Webview
Sitzungsspeicher unterstützt. Ein anderes Konto/Album beginnt mit einer neuen
Auswahl. Bei entzogenem Zugriff wird das angezeigte Bild entfernt.

## Ressourcen und Daten

| Kontoprofil | Maximal gespeicherte Bilder | Bilddateien auf Datenträger |
| --- | ---: | ---: |
| Kompakt (Standard) | 50 | 100 MiB |
| Standard | 250 | 500 MiB |
| Groß | 1000 | 2 GiB |
| Eigene Grenzen | 1–100000 | 1–65536 MiB |

**Album synchronisieren** gleicht das ausgewählte iCloud-Album manuell ab.
Anhand von Foto-ID und Revision lädt das Konto nur neue oder geänderte Vorschauen.
Bereits gespeicherte identische Vorschauen werden von allen Widgets des Kontos
gemeinsam genutzt. Ein fehlgeschlagener Abgleich erhält den letzten
abgeschlossenen Stand. Nach einem Modulupdate das Album einmal synchronisieren.
Vorhandene gültige Vorschauen können dabei weiterverwendet werden.

Es gilt jeweils die zuerst erreichte Grenze. Bei Platzmangel hat das zuletzt
synchronisierte Album Vorrang. Das Formular zeigt an, wie viele Vorschauen
lokal verfügbar sind und ob das Speicherlimit erreicht wurde. Reduzierte
Grenzen greifen beim Übernehmen. Index und Verschlüsselung benötigen etwas
zusätzlichen Speicher. Für einen laufenden Abgleich brauchen neue
Vorschauen vorübergehend zusätzlichen Platz, bis der neue Stand veröffentlicht
ist. Pro Bild gelten 8 MiB und 20 Millionen Pixel.

Einzelbild und Diashow verwenden ausschließlich den zuletzt synchronisierten
lokalen Stand. Sie lesen die Vorschauen in begrenzten Abschnitten direkt aus
den gespeicherten Bilddateien. Der Browser hält jeweils das angezeigte Bild.
**Alben laden** fragt den Albumkatalog ab. **Album synchronisieren** ist die
ausdrückliche Aktion für den Abgleich mit iCloud.

Apple-Sitzung und signierte Bildadressen bleiben im Konto. Vorschauen und ihre
Albumindizes liegen verschlüsselt unter `iCloudServices/photos/<Konto-ID>/` im
allgemeinen Symcon-Datenverzeichnis. Der Schlüssel bleibt in der Kontoinstanz. Die
Wiedergabe verwendet den geschützten HTTP-Hook. Tokens werden im URL-Fragment
übergeben und anschließend nur als Autorisierungsheader verwendet.
Die Speicherung benötigt OpenSSL mit AES-256-GCM. Beim Update von Beta 0.49
übernimmt das Konto synchronisierte Alben und Vorschauen lokal aus
`user/iPhotos/<Konto-ID>/` oder aus dem früheren privaten Fotoordner. Die
Diashow kann sie sofort weiterverwenden. Ist der Zielordner vorübergehend
unzugänglich, zeigt das Konto einen Speicherfehler an. Sobald der Ordner
wieder zugänglich ist, führt **Übernehmen** im Kontomodul die Migration erneut
aus.
HTML-Variablen und Symcon-Backups enthalten
vertrauliche Daten und müssen entsprechend geschützt werden. Deaktivieren des
Fotozugriffs, Abmelden und Ändern der Kontozugangsdaten leeren den Fotocache.

Apple bietet für diese Web-Anbindung keinen stabil zugesicherten API-Vertrag.
Fehlende Freigaben, vorbereitende Indizierung oder abgelaufene Sitzungen werden
als Hinweis angezeigt; es erfolgt keine automatische Passwort-Neuanmeldung.

## Konfiguration und IPSView-Variable

| Formularfeld | Property | Typ | Standard | Bedeutung |
| --- | --- | --- | --- | --- |
| Foto-Widget aktivieren | `Enabled` | bool | aus | Anzeige der lokal synchronisierten Vorschauen einschalten |
| Album | `AlbumID` | string | keine Auswahl | Persönliches Album, Favoriten oder Alle Fotos |

Das **Diashow-Intervall** wird im jeweiligen Designer eingestellt und beträgt
standardmäßig 30 Sekunden.

Das Modul legt keine Variablen für jedes einzelne Foto an. Bei aktivierter
IPSView-Ausgabe dient die String-Variable **Fotos für IPSView** (`IPSViewPhotos`)
als Einbindung. Die native Kachel wird direkt aus der Foto-Instanz dargestellt.
Bei Status **104** Aktivierung und Albumauswahl prüfen; bei **202** die Hinweise
zum Fotozugriff im verbundenen Konto beachten.

## PHP-Funktionen

| Funktion | Wirkung |
| --- | --- |
| `ICPH_RefreshAlbums(int $InstanceID): bool` | Albumkatalog lesend aktualisieren |
| `ICPH_Refresh(int $InstanceID): bool` | Konfiguriertes Album ausdrücklich synchronisieren |
| `ICPH_GetIPSViewHTML(int $InstanceID): string` | Geschützte HTTP-Ausgabe einbetten |

## Skriptbeispiel und Rückgabeverträge

`AlbumID` ist ein String (Vorgabe `''`) aus der Albumauswahl des verbundenen
Kontos beziehungsweise `ICAC_GetPhotoAlbums`. Ein Albumname oder eine Apple-URL
ist keine Kennung. Auch `smart:favorites` und `smart:all` sind nur bei passendem
verfügbarem Katalog auswählbar. `Enabled` hat die Vorgabe `false`.
Die folgenden Angaben gelten für die **Foto-Instanz**, nicht für das Konto.

```php
$instanceID = 12345; // Durch die eigene Foto-Instanz ersetzen.
$result = ICPH_GetIPSViewHTML($instanceID); // Lokale Einbindung, keine Apple-Anfrage.
```

`RefreshAlbums=true` bestätigt einen aktualisierten Albumkatalog im Konto.
`Refresh=true` bestätigt den Abgleich des gewählten Albums bis zum
konfigurierten Speicherlimit. Diese beiden Funktionen
können Apple-Anfragen auslösen. Bei deaktivierter Instanz, fehlendem Album,
fehlender Verbindung, parallelem Vorgang oder abgewiesenem Zugriff ist `false`
möglich. Kontoschutz und Wartefristen bleiben wirksam. Der Fehlerhinweis steht
im Formular; aus `false` darf keine leere Bibliothek abgeleitet werden.
`GetIPSViewHTML` liefert die lokale HTML-Einbindung als String. Auch eine
zurückgegebene Einbindung oder Fehlerseite bestätigt kein erfolgreich geladenes
Foto. Die Einbindung enthält einen vertraulichen Lesezugang und gehört nicht in Logs oder Nachrichten.

Die Designer verwenden die Präfixe `Tile` und `IPSView`: `PhotoMode` ist ein
String mit `single` (Vorgabe) oder `slideshow`, `PhotoFit` ein String mit
`contain` (Vorgabe) oder `cover`, `PhotoSeconds` ein Integer mit Vorgabe 30,
`PhotoShuffle` ein Boolean mit Vorgabe `false` und `PhotoCaption` ein Boolean
mit Vorgabe `true`. Die zugehörigen Formularfelder heißen Darstellungsmodus,
Bildanpassung, Diashow-Intervall in Sekunden, zufällige Reihenfolge innerhalb
jeder geladenen Seite und **Dateiname und Datum anzeigen**. Das Diashow-Intervall
wird auf 5 bis 3600 Sekunden begrenzt. Die Felder wirken auf die Darstellung, nicht auf die Konto-Anmeldung. Die konkrete
Bedienung und Grenzen stehen in den Designerabschnitten. `IPSViewServerURL`
ist ein String mit Vorgabe `''`; eine gesetzte Adresse muss vom Client als
HTTP(S)-Ursprung erreichbar sein. Native Kachel und IPSView verwenden die
beschriebenen eigenen Ausgaben; eine separate WebFront-Diashow wird nicht
zugesichert.

## Lizenz

PolyForm Noncommercial License 1.0.0; siehe [LICENSE](../LICENSE).

## Spenden

In der Instanzkonfiguration öffnet das PayPal-Logo unter **Spenden / Schenkung** die PayPal.Me-Seite des Autors.
