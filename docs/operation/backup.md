# Sicherung und Wiederherstellung

Eine Sicherung ist ein Archiv (`.tar.gz`) mit der Datenbank und den Dateien
des Datenverzeichnisses, zum Beispiel hochgeladenen Belegen und Anhängen.
Die Datenbank steht in einer Form, die nicht an MariaDB oder PostgreSQL
gebunden ist: Du kannst eine Sicherung in einer Installation mit der anderen
Datenbank wiederherstellen.

Nicht in der Sicherung stehen die Ordner `backups`, `restore`, `run`,
`emergency` und `locks` des Datenverzeichnisses sowie `installed.json`.
Auch die Zugangsdaten stehen nicht darin: `DATABASE_URL` und `APP_SECRET`
bleiben bei der Installation (`.env` oder `.env.local.php`). Hebe sie
getrennt von der Sicherung auf.

## Sicherung und Wiederherstellung im Browser

**Sichern.** Öffne „System > Sicherung“ (für die Administration und
Mitglieder mit dem Recht „Sicherung“) und klicke auf „Sicherung erstellen“.
Die Seite arbeitet in Schritten und zeigt „Weiter“, wenn sie nicht von
selbst weiterläuft; lasse sie geöffnet, bis die Sicherung fertig ist. Das
Archiv steht dann mit Name, Datum und Größe in der Liste und lässt sich
herunterladen. Es liegt außerdem im Ordner `backups` des
Datenverzeichnisses. Lade es herunter und bewahre es nicht nur auf dem
Server auf.

**Wiederherstellen.** Wiederherstellen geht nur in eine leere Installation,
also bevor die Einrichtung die Administration angelegt hat. Auf der Seite der
Einrichtung steht „Sicherung wiederherstellen“:

1. Lege das Archiv in den Ordner `restore` des Datenverzeichnisses (bei
   Docker `/app/var/data/restore`) und wähle es in der Liste, oder lade es
   unter „Hochladen“ hoch. Der Name muss auf `.tar.gz` enden; das Hochladen
   ist durch die Upload-Grenze des Servers begrenzt, die Seite nennt sie.
2. Die Seite stellt Dateien, Tabellen und Module in Schritten wieder her.
   Lasse sie geöffnet.
3. Danach meldest du dich unter `/login` mit der Administration der Sicherung
   an.

Eine Installation, die schon eine Administration hat, lehnt die
Wiederherstellung ab; ebenso ein Archiv einer neueren Version der Anwendung
als der laufenden oder eine Datei, die keine Sicherung ist.

Auch eine unvollständige Datei lehnt die Wiederherstellung ab, bevor sie
etwas schreibt; die Meldung beginnt mit „The archive is incomplete“. Eine
Sicherung dieser Version nennt am Ende die Zahl ihrer Einträge, daher fällt
jeder Schnitt auf, auch einer genau zwischen zwei Einträgen. Ältere
Sicherungen werden weiter wiederhergestellt; bei ihnen bleibt ein Schnitt
genau zwischen zwei Einträgen unbemerkt, prüfe darum Größe oder Prüfsumme,
nachdem du sie kopiert hast. Entpackst du eine Sicherung mit `tar`, enthält
sie eine kleine Datei mehr: `end.json`.

## Auf der Kommandozeile

```sh
docker compose exec app php bin/console vereinshafen:backup:create
docker compose exec app php bin/console vereinshafen:backup:create --output=/tmp/verein.tar.gz
docker compose exec app php bin/console vereinshafen:backup:restore /app/var/data/restore/verein.tar.gz
```

`vereinshafen:backup:create` schreibt standardmäßig
`backups/vereinshafen-backup-<Datum>-<Zeit>.tar.gz` (UTC) im
Datenverzeichnis, mit `--output` in die genannte Datei. Es läuft nur ein
Befehl zur Zeit; ein zweiter endet mit einer Fehlermeldung.

`vereinshafen:backup:restore <Datei>` stellt das Archiv in einer
Installation ohne Administration wieder her, mit denselben Prüfungen wie der
Browser.

## Nach der Wiederherstellung

- **Anderes `APP_SECRET`.** Das Passwort des Mail-Servers ist mit `APP_SECRET`
  verschlüsselt. Hat die neue Installation ein anderes `APP_SECRET`, ist es
  unlesbar: Trage es unter „System > E-Mail > Einstellungen“ neu ein. Aus demselben Grund
  ändert sich die Webadresse der
  [Hintergrundarbeit](./#hintergrundarbeit-uber-eine-webadresse); rufe sie
  unter „System > Hintergrundarbeit“ neu ab und trage die neue Adresse beim
  Hoster ein.
- **Module.** Die Module der Sicherung sind wieder da, ihre Stylesheets
  werden am Ende der Wiederherstellung erzeugt. Kann der Webspace keinen
  eigenen PHP-Prozess starten (`proc_open` gesperrt), geschieht das in einem
  weiteren Schritt in der Seite: Lasse sie geöffnet, bis die Anmeldung
  erscheint. Schlägt dieser Schritt fehl, bricht die Wiederherstellung nicht
  ab; die Stylesheets entstehen dann bei der nächsten Änderung an den Modulen
  oder beim nächsten Update, bis dahin kann ein Modul unformatiert aussehen.
- **Version.** Ein Zurückgehen auf eine ältere Version der Anwendung wird
  nicht unterstützt, auch nicht über eine Sicherung.
