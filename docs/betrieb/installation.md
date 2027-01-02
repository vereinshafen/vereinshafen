# Installation

Du brauchst einen Server mit Git und Docker samt Compose.

```bash
git clone https://github.com/vereinshafen/vereinshafen.git
cd vereinshafen
cp .env.example .env
```

Trage in `.env` die beiden Pflichtwerte ein (siehe [Einstellungen](einstellungen.md)):

```
APP_SECRET=<geheimer Schlüssel>
DATABASE_PASSWORD=<Passwort der Datenbank>
```

Erzeuge jeden der beiden Werte mit einem eigenen Aufruf von:

```bash
openssl rand -hex 32
```

Dann starte alles:

```bash
docker compose up -d --wait
```

Beim ersten Mal baut Compose das Image. Danach läuft Vereinshafen unter
`http://127.0.0.1:8080`. Fehlt einer der beiden Werte, bricht Compose mit dem
Namen der Variable ab.

Der Port ist nur auf dem Server selbst offen und spricht reines HTTP. Mach
Vereinshafen von außen nur über einen Reverse-Proxy mit HTTPS erreichbar. Trage dann in `.env`
`TRUSTED_PROXIES=private_ranges` ein, wenn der Proxy auf demselben Server läuft
(siehe [Einstellungen](einstellungen.md)). Ohne diese Einstellung ist das
Anmelde-Cookie hinter einem Proxy nicht geschützt. Trage außerdem die
öffentliche Adresse als `APP_URL` ein, etwa `APP_URL=https://verein.example`;
Links in Mails beginnen mit ihr. Ohne die Einstellung zeigen sie auf
`http://127.0.0.1:8080`.

Compose startet die Container `app`, `cron` und `database` und legt drei
Volumes an: `database` (die Datenbank), `var` (Zwischenspeicher und Sperren) und `modules` (die Module, siehe
[Entwicklerhandbuch](../entwickler/module.md#installieren)). Mit
`docker compose down` bleiben sie erhalten, mit `down --volumes` gehen sie
verloren.

Beim Start prüft das Image die Einstellungen mit
[`app:check-settings`](befehle.md) und startet den Webserver nur, wenn sie
stimmen. Stimmen sie nicht, versucht es der Container `app` immer wieder;
`docker compose logs app` nennt den Grund.

Nach einem Neustart des Servers oder von Docker starten alle drei Container von
selbst. Was du mit `docker compose stop` angehalten hast, bleibt aus.

## Einrichten

Beim ersten Öffnen leitet jede Adresse auf `/setup`. Dort gibst du den Namen des
Vereins, die E-Mail-Adresse und das Passwort (mindestens 10 Zeichen) des
Administrators ein und bist danach angemeldet. Die Seite gibt es nur, solange noch
kein Konto existiert; öffne sie deshalb gleich nach dem Start. Ein vergessenes
Passwort setzt [`app:admin:password`](befehle.md#appadminpassword) neu.

## Mail einrichten

Ohne Mailserver verschickt Vereinshafen keine Mails; Einladungen und „Passwort
vergessen?“ brauchen ihn. Trage den Server in `.env` ein und starte neu:

```
MAIL_HOST=mail.verein.example
MAIL_SENDER=vorstand@verein.example
```

```bash
docker compose up -d --wait
docker compose exec app php bin/console app:mail:test jemand@verein.example
```

Port, Benutzername, Passwort und Zertifikatsprüfung stehen unter
[Einstellungen](einstellungen.md), der Befehl unter [Befehle](befehle.md#appmailtest).

## Hintergrundaufgaben

Der Container `cron` startet jede Minute den Befehl
[`app:cron`](befehle.md#appcron), der die fälligen Aufgaben
ausführt. Alle Zeiten sind deutsche Zeit. Beim Stoppen oder Neustarten
(`docker compose stop`, `up --build`) gibt Compose einer laufenden Aufgabe eine
Minute Zeit, fertig zu werden; was dann noch läuft, wird abgebrochen und beginnt
in der nächsten Minute von vorn. Jede Nacht um 3 Uhr entfernt der Kern die
Zwischenspeicher-Ordner früherer Stände von Anwendung und Modulen.

## Module

Module lädt der Administrator auf der Seite „Module“ als ZIP-Datei hoch (bis
20 MB, das Image setzt `upload_max_filesize = 20M` und `post_max_size = 21M`). Sie
liegen im Volume `modules` und sind nach einem Neustart des Containers wieder da,
mit demselben Zustand. Bringt ein Modul die Anwendung zum Absturz, schaltest du es
mit [`app:module:disable`](befehle.md#appmoduledisable) aus.

## Updates

Eine neue Version holst du mit `git pull` und `docker compose up -d --wait --build`.
Offene Datenbankänderungen führt Vereinshafen bei der ersten Anfrage danach
selbst aus. Die JavaScript-Pakete im Ordner `assets/vendor/` (Tabler, Stimulus)
aktualisieren Entwickler mit `php bin/console importmap:update`; Dependabot
schlägt sie nicht vor.
