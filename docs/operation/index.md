# Betriebshandbuch

Für Administratorinnen und Administratoren, die Vereinshafen installieren
und betreiben.

## Mit Docker installieren

Du brauchst Docker mit Compose. Sonst musst du nichts auf dem Server
installieren.

```sh
git clone https://github.com/webcodingcat/vereinshafen.git
cd vereinshafen
cp .env.example .env
```

Setze in `.env` `APP_SECRET` auf eine zufällige Zeichenfolge mit mindestens
16 Zeichen, zum Beispiel die Ausgabe von `openssl rand -hex 16`. Setze
`APP_URL` auf die Adresse, unter der die Installation erreichbar ist, mit
Port, zum Beispiel `http://localhost:8080`. Die Beispieldatei enthält
`http://localhost`; das überschreibt den Standardwert der Compose-Datei und
passt nicht zu Port 8080.

```sh
docker compose up -d
```

Öffne die Adresse aus `APP_URL` im Browser. Solange noch keine
Administration existiert, führt jede Seite zur Einrichtung. Trage den Namen
des Vereins sowie Benutzername, E-Mail-Adresse und Passwort (mindestens 12
Zeichen) der Administration ein. Danach ist die Einrichtung geschlossen (sie
antwortet mit „nicht gefunden“) und du meldest dich unter `/login` an.

`docker compose up -d` startet drei Dienste: `app` (die Anwendung), `db` und
`cron`. `cron` ruft jede Minute `vereinshafen:cron` auf; ohne ihn bleiben
Mails in der Warteschlange (siehe [Befehle](./commands#vereinshafen-cron)).

Die Datenbank (PostgreSQL) und das Datenverzeichnis liegen in den
Docker-Volumes `db-data` und `app-data`. Sie bleiben nach
`docker compose down` erhalten; `down -v` löscht sie.

## Mit MariaDB installieren

Starte mit beiden Compose-Dateien; alles andere ist gleich:

```sh
docker compose -f compose.yaml -f compose.mariadb.yaml up -d
```

## Auf Webspace ohne Kommandozeile installieren

Für einen Webspace, auf dem du nur Dateien hochladen kannst. Die Installation
liegt im Hauptverzeichnis einer Domain oder Subdomain, nicht in einem
Unterordner.

Voraussetzungen des Webspace: Apache mit `.htaccess` (`AllowOverride All`),
PHP 8.4 oder neuer mit den Erweiterungen `ctype`, `dom`, `fileinfo`, `iconv`,
`libxml`, `sodium`, `zip`, `bcmath`, `intl`, `mbstring`, `gd` und `pdo_mysql`
(MariaDB) oder `pdo_pgsql` (PostgreSQL), und eine leere Datenbank mit
Benutzer. Die Datenbank muss MariaDB ab Version 11.8 oder PostgreSQL sein;
MySQL und ältere MariaDB-Versionen lehnt die Installation ab.

Es gibt noch kein veröffentlichtes Archiv. Du erzeugst es auf einem Rechner
mit Docker und dem Quellcode:

```sh
docker build --target archive -t vereinshafen-archive .
docker create --name vereinshafen-archive vereinshafen-archive
docker cp vereinshafen-archive:/release ./release
docker rm vereinshafen-archive
```

In `release/` liegt `vereinshafen-<Version>.zip`. Entpacke es und lade den
Inhalt des Ordners `vereinshafen/` (einschließlich der versteckten
`.htaccess`-Dateien) in das Hauptverzeichnis der Domain hoch, sodass `public/`
direkt darin liegt. Die `.htaccess` im Hauptverzeichnis leitet alle Anfragen
nach `public/` um und die in `var`, `vendor`, `config`, `src` und
`core-modules` sperren den Zugriff von außen.

### Installation im Browser

Öffne die Domain im Browser. Solange es weder `.env` noch `.env.local.php`
gibt, erscheint die Installation.

1. Fehlt etwas auf dem Webspace (PHP-Version, eine Erweiterung, ein
   beschreibbarer Ordner), nennt die Seite „Voraussetzungen fehlen“ jeden
   Punkt. Behebe sie beim Hoster und lade die Seite neu. Beschreibbar sein
   müssen das Hauptverzeichnis, `var` und das Datenverzeichnis.
2. Wähle die Datenbank (MariaDB ab 11.8 oder PostgreSQL; bei MySQL oder
   älterem MariaDB bricht die Installation mit einer Fehlermeldung ab), trage Server, optional den
   Port, Name der Datenbank, Benutzer und Passwort ein und klicke auf
   „Installieren“. Die Anwendung prüft den Zugang und schreibt dann
   `.env.local.php` mit `DATABASE_URL`, einem zufälligen `APP_SECRET` und
   `APP_URL` (aus der Adresse, unter der du die Seite geöffnet hast). Ein
   Fehler steht über dem Formular, die Datei bleibt dann ungeschrieben.
3. „Die Datenbank wird eingerichtet“: Die Seite legt in Schritten die Tabellen
   an (Kern, Module, Prüfung) und zeigt „Schritt n von m“. Sie lädt sich
   selbst neu, bis alles fertig ist; schließe sie nicht und öffne sie nach
   einer Unterbrechung einfach wieder. Schlägt ein Schritt fehl, nennt die
   Seite den Fehler und „Erneut versuchen“ wiederholt genau diesen Schritt.
4. Danach folgt die Einrichtung wie [oben](#mit-docker-installieren)
   beschrieben: Name des Vereins und die Administration eintragen.

Sichere `.env.local.php`: Sie enthält `APP_SECRET`, mit dem das Passwort des
Mail-Servers verschlüsselt ist. Eine vorhandene `.env.local.php` schützt vor
dem Überschreiben; die Installation lehnt sie dann ab.

## Einstellungen, Befehle und Module

- [Einstellungen](./settings): die Umgebungsvariablen
- [Befehle](./commands): `vereinshafen:update`, `vereinshafen:cron` und die Modulbefehle
- [Module](./modules): Module hinzufügen, schalten, ersetzen; abgesicherter Modus
