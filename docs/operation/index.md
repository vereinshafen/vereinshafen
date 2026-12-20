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

## Einstellungen, Befehle und Module

- [Einstellungen](./settings): die Umgebungsvariablen
- [Befehle](./commands): `vereinshafen:update`, `vereinshafen:cron` und die Modulbefehle
- [Module](./modules): Module hinzufügen, schalten, ersetzen; abgesicherter Modus
