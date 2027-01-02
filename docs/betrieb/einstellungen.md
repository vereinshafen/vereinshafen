# Einstellungen

Alle Einstellungen stehen in der Datei `.env` (Vorlage: `.env.example`). Die Pflichtwerte
trägst du selbst ein, für die übrigen gilt ohne Angabe der Standard. Die Datei `.env`
enthält Geheimnisse und gehört nicht ins Repository.

| Variable | Pflicht | Bedeutung |
|----------|---------|-----------|
| `APP_SECRET` | ja | Geheimer Schlüssel, mit dem Vereinshafen Anmeldungen schützt. Erzeuge ihn mit `openssl rand -hex 32` und gib ihn nicht weiter. |
| `DATABASE_PASSWORD` | ja | Passwort der Datenbank, in der Vereinshafen alle Daten speichert. Nur Buchstaben und Ziffern verwenden, z. B. aus `openssl rand -hex 32`. Es gilt ab dem ersten Start; ein später geänderter Wert passt nicht mehr zur vorhandenen Datenbank. |
| `TRUSTED_PROXIES` | nein | Nur nötig, wenn ein Reverse-Proxy mit HTTPS vor Vereinshafen steht: Damit erkennt Vereinshafen, dass eine Seite über HTTPS geöffnet wurde, und schützt das Anmelde-Cookie. `private_ranges` passt zu einem Proxy auf demselben Server und vertraut jeder privaten Adresse. Leer (Standard) wird keinem Proxy vertraut. |
| `APP_URL` | nein | Adresse, unter der Vereinshafen erreichbar ist, ohne Pfad und ohne `/` am Ende, etwa `https://verein.example`. Jeder Link in einer Mail beginnt damit, auch wenn die Seite unter einem anderen Namen aufgerufen wurde. Standard: `http://127.0.0.1:8080`. Hinter einem Reverse-Proxy trägst du hier die Adresse ein, unter der Mitglieder Vereinshafen öffnen. |
| `MAIL_HOST` | nein | Name des Mailservers (SMTP), über den Vereinshafen Mails verschickt. Ohne `MAIL_HOST` verschickt Vereinshafen keine Mails. |
| `MAIL_PORT` | nein | Port des Mailservers, 1 bis 65535. Standard: `587`. |
| `MAIL_USERNAME` | nein | Anmeldename am Mailserver, oft die Mailadresse des Kontos. Leer lassen, wenn der Server keine Anmeldung verlangt. |
| `MAIL_PASSWORD` | nein | Passwort zum Benutzernamen. Steht ein Sonderzeichen wie `$` oder `#` darin, setze das Passwort in einfache Anführungszeichen: `MAIL_PASSWORD='p@ss$wort'`. |
| `MAIL_SENDER` | nur mit `MAIL_HOST` | Von dieser Mailadresse verschickt Vereinshafen seine Mails. Meist muss sie zum Mailkonto gehören. |
| `MAIL_VERIFY_CERTIFICATE` | nein | `true` (Standard): Die Verbindung gilt nur mit einem gültigen Zertifikat. `false` nur für einen Server mit selbst ausgestelltem Zertifikat. |

`app:check-settings` prüft beim Start `APP_SECRET`, `APP_URL`, die Verbindung zur
Datenbank und, wenn `MAIL_HOST` gesetzt ist, die `MAIL_*`-Werte, siehe [Befehle](befehle.md).

## Mail

Die Verbindung zum Mailserver ist immer verschlüsselt: Port 465 nutzt TLS von
Beginn an, jeder andere Port STARTTLS. Ein Server ohne Verschlüsselung wird
abgelehnt. Der Server hat je 10 Sekunden zum Verbinden und für jede Antwort.
Nach einer Änderung in `.env` startest du die Container neu
(`docker compose up -d --wait`). Ob es klappt, zeigt
[`app:mail:test`](befehle.md#appmailtest); ist etwas nicht in Ordnung, steht der Grund
auch im Protokoll der Anwendung (`docker compose logs app`).

## Einstellungen in der Anwendung

Auf der Seite „Einstellungen“ (`/settings`) steht in der Karte „Verein“ das Feld
„Name des Vereins“. Du trägst den Namen bei der Einrichtung ein und änderst ihn
hier.
