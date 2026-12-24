# Betriebshandbuch

Für Administratorinnen und Administratoren, die Vereinshafen installieren
und betreiben.

## Mit Docker installieren

Du brauchst Docker mit Compose. Sonst musst du nichts auf dem Server
installieren.

```sh
git clone https://github.com/vereinshafen/vereinshafen.git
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
docker compose pull
docker compose up -d
```

`docker compose pull` lädt das veröffentlichte Image
`ghcr.io/vereinshafen/vereinshafen:latest`; ohne diesen Schritt baut Compose
das Image aus dem Quellcode.

Öffne die Adresse aus `APP_URL` sofort nach dem Start und gib sie vorher
niemandem weiter, denn die offene Einrichtung kann jeder ausführen (siehe
[Direkt nach dem Start einrichten](./safe-operation#direkt-nach-dem-start-einrichten)).
Solange noch keine
Administration existiert, führt jede Seite zur Einrichtung. Trage den Namen
des Vereins sowie E-Mail-Adresse und Passwort (mindestens 12 Zeichen) der
Administration ein und klicke auf „Weiter“. Auf der zweiten Seite
(„Erstes Mitglied“, siehe unten) schließt du die Einrichtung ab oder
überspringst die Seite. Erst danach ist die Einrichtung geschlossen (sie
antwortet mit „nicht gefunden“) und du meldest dich unter `/login` mit der
E-Mail-Adresse an. Die Einrichtung legt außerdem den Bereich „Verein“ und das Bankkonto
„Bankkonto“ (Stand 0,00 € zum 1. Januar des Jahres) an; beide kannst du
umbenennen oder ändern wie alle anderen.

Die Administration ist das Konto für die Installation und für Notfälle. Die
Arbeit im Alltag machst du als Mitglied: Auf der zweiten Seite der Einrichtung
(„Erstes Mitglied“) legst du ein Mitglied mit den Rollen „Mitglied“ und
„Vorstand“ an; mit dessen E-Mail-Adresse und Passwort meldest du dich an. Das
Mitglied braucht eine andere E-Mail-Adresse als die Administration. Überspringst
du die Seite, legst du später ein Mitglied an und gibst ihm Rollen (siehe
Benutzerhandbuch).

Die Einrichtung legt auch drei Rollen an: „Mitglied“, „Finanzprüfer“ und
„Vorstand“. Das erste Mitglied von Seite 2 bekommt „Mitglied“ und „Vorstand“;
überspringst du die Seite, hat kein Mitglied sie, bis du sie vergibst. Eine
Wiederherstellung und eine bestehende Installation, die schon eingerichtet
war, bekommen diese Rollen nicht.

Eine bestehende Installation hatte früher einen Benutzernamen. Die
Aktualisierung entfernt ihn: Die Administration bleibt angemeldet, meldet sich
künftig aber nur noch mit der E-Mail-Adresse an.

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
`libxml`, `sodium`, `zip`, `bcmath`, `intl`, `mbstring`, `gd`, `openssl`, `xmlwriter` und `pdo_mysql`
(MariaDB) oder `pdo_pgsql` (PostgreSQL), und eine leere Datenbank mit
Benutzer. Die Datenbank muss MariaDB ab Version 11.8 oder PostgreSQL sein;
MySQL und ältere MariaDB-Versionen lehnt die Installation ab.

Lade `vereinshafen-<Version>.zip` vom [neuesten Release auf GitHub](https://github.com/vereinshafen/vereinshafen/releases/latest)
herunter. Gibt es noch kein Release, oder brauchst du einen anderen Stand des
Quellcodes, erzeugst du das Archiv auf einem Rechner mit Docker und dem
Quellcode; `--build-arg VERSION=` setzt die Versionsnummer (ohne die Angabe
bleibt `0.1.0-dev`):

```sh
docker build --target archive-export --build-arg VERSION=0.1.0 -o release .
```

Im Ordner `release/` liegt dann `vereinshafen-0.1.0.zip`. Entpacke das Archiv und lade den
Inhalt des Ordners `vereinshafen/` (einschließlich der versteckten
`.htaccess`-Dateien) in das Hauptverzeichnis der Domain hoch, sodass `public/`
direkt darin liegt. Die `.htaccess` im Hauptverzeichnis leitet alle Anfragen
nach `public/` um und die in `var`, `vendor`, `config`, `src` und
`core-modules` sperren den Zugriff von außen.

### Installation im Browser

Öffne die Domain sofort nach dem Hochladen im Browser, bevor andere sie
kennen; bis die Administration existiert, kann jeder die Installation
übernehmen (siehe
[Direkt nach dem Start einrichten](./safe-operation#direkt-nach-dem-start-einrichten)).
Solange es weder `.env` noch `.env.local.php`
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

Prüfe danach, dass `APP_URL` in `.env.local.php` mit `https://` beginnt, wenn
dein Webspace HTTPS bietet. Meldet dem Server nur der HTTPS-Vorsatz des Hosters
(der Header `X-Forwarded-Proto`), dass die Verbindung verschlüsselt ist, schreibt
die Installation `http://`, und Sicherheitsschlüssel werden nicht angeboten.
Ändere dann in `.env.local.php` per Dateizugriff (FTP oder Dateimanager) die
Adresse bei `APP_URL` auf `https://...`; die Änderung gilt sofort.

Sichere `.env.local.php`: Sie enthält `APP_SECRET`, mit dem das Passwort des
Mail-Servers verschlüsselt ist. Eine vorhandene `.env.local.php` schützt vor
dem Überschreiben; die Installation lehnt sie dann ab.

### Update im Browser

Ein Update spielst du ein, indem du die Dateien der neuen Version über die
alten hochlädst (die Datei `.env.local.php` und das Datenverzeichnis bleiben).
Sobald die Dateien eine andere Version haben als die Installation, zeigt jede
Adresse die Seite „Die Anwendung wird aktualisiert“ (Status 503) und die
Anwendung ist nicht erreichbar. Auch die [Hintergrundarbeit](#hintergrundarbeit-uber-eine-webadresse)
ruht, bis das Update fertig ist.

1. Nur die Administration startet das Update: Melde dich auf dieser Seite mit
   E-Mail-Adresse und Passwort der Administration an und
   klicke auf „Aktualisierung starten“. Alle anderen sehen nur den Hinweis.
   Nach fünf fehlgeschlagenen Anmeldungen von einer Adresse innerhalb von 15
   Minuten lehnt die Seite weitere ab. Hat die Administration einen zweiten
   Faktor eingerichtet, fragt die Seite danach den Code der Authenticator-App
   oder einen Wiederherstellungscode ab. Hat sie einen Sicherheitsschlüssel,
bietet die Seite auch den Schlüssel an (nur über HTTPS, siehe
[Sicher betreiben](./safe-operation#sicherheitsschlussel-und-passkeys)).
2. Die Seite führt Migrationen des Kerns und der Module in Schritten aus,
   zeigt „Schritt n von m“ und lädt sich selbst neu. Schließe sie nicht; nach
   einer Unterbrechung meldest du dich einfach wieder an. Schlägt ein Schritt
   fehl, nennt die Seite den Fehler.
3. Am Ende leitet sie auf die Adresse weiter, die du geöffnet hattest.

Sind die hochgeladenen Dateien älter als die Installation, nennt die Seite
beide Versionen und tut nichts: Ein Zurückgehen auf eine ältere Version wird
nicht unterstützt. Lade die Dateien der neueren Version wieder hoch. Mit
Docker aktualisierst du wie unter [Befehle](./commands#vereinshafen-update)
beschrieben.

### Hintergrundarbeit über eine Webadresse

Mails und geplante Aufgaben brauchen einen Aufruf jede Minute. Ohne
Kommandozeile übernimmt das eine Webadresse: Öffne „System >
Hintergrundarbeit“ (für die Administration), kopiere die Adresse (sie
beginnt mit `APP_URL` und endet mit `/cron/` und einem langen geheimen Teil)
und lasse sie jede Minute aufrufen, entweder vom Cron-Dienst des Hosters

```
* * * * * curl -fsS "https://verein.example/cron/<geheimer Teil>" > /dev/null
```

oder von einem externen Dienst, der eine Adresse regelmäßig aufruft. Ein
Aufruf arbeitet etwa 25 Sekunden und antwortet `ok`, oder `busy`, wenn gerade
ein anderer Aufruf arbeitet. Eine falsche Adresse antwortet 404. Wer die
Adresse kennt, kann die Arbeit anstoßen; gib sie nicht weiter. Sie ändert sich
nur, wenn sich `APP_SECRET` ändert (siehe [Sicherung](./backup#nach-der-wiederherstellung)).
Mit der Kommandozeile bleibt [`vereinshafen:cron`](./commands#vereinshafen-cron) der Weg.

### Module hochladen und deinstallieren

Auch Module brauchen keine Kommandozeile: Unter „System > Module“ lädst du
ein ZIP-Archiv hoch und deinstallierst ein ausgeschaltetes Modul mit seinen
Daten (siehe [Module](./modules#ein-modul-hochladen)).

### Sicherung, Wiederherstellung und Notfälle

Sicherungen im Browser beschreibt die Seite [Sicherung](./backup). Wenn nichts
mehr geht, helfen die Dateien im Ordner `emergency` und ein verlorenes
Passwort der Administration: siehe [Notfälle](./emergency).

## Einstellungen, Befehle und Module

- [Einstellungen](./settings): die Umgebungsvariablen
- [Befehle](./commands): `vereinshafen:update`, `vereinshafen:cron`, Sicherung und die Modulbefehle
- [Module](./modules): Module hinzufügen, hochladen, schalten, ersetzen, deinstallieren; abgesicherter Modus
- [Sicherung](./backup): sichern und wiederherstellen
- [Notfälle](./emergency): Dateien für den Notfall, verlorenes Passwort
- [Sicher betreiben](./safe-operation): Updates, HTTPS, Sicherungen, Passwort der Administration
