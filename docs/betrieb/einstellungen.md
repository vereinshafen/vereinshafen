# Einstellungen

Die ersten vier Einstellungen trägst du in die Datei `.env` ein (Vorlage:
`.env.example`). Die übrigen setzen `compose.yaml` und das Image schon passend. Die
Datei `.env` enthält Geheimnisse und gehört nicht ins Repository.

| Variable | Pflicht | Bedeutung |
|----------|---------|-----------|
| `APP_SECRET` | ja | Geheimer Schlüssel, mit dem Vereinshafen Anmeldungen schützt. Erzeuge ihn mit `openssl rand -hex 32` und gib ihn nicht weiter. |
| `DATABASE_PASSWORD` | ja | Passwort der Datenbank, in der Vereinshafen alle Daten speichert. Nur Buchstaben und Ziffern verwenden, z. B. aus `openssl rand -hex 32`. Es gilt ab dem ersten Start; ein später geänderter Wert passt nicht mehr zur vorhandenen Datenbank. |
| `TRUSTED_PROXIES` | nein | Nur nötig, wenn ein Reverse-Proxy mit HTTPS vor Vereinshafen steht: Damit erkennt Vereinshafen, dass eine Seite über HTTPS geöffnet wurde, und schützt das Anmelde-Cookie. `private_ranges` passt zu einem Proxy auf demselben Server und vertraut jeder privaten Adresse. Leer (Standard) wird keinem Proxy vertraut. Die Anwendung bekommt den Wert als `SYMFONY_TRUSTED_PROXIES`. |
| `APP_URL` | nein | Adresse, unter der Vereinshafen erreichbar ist, ohne Pfad und ohne `/` am Ende, etwa `https://verein.example`. Jeder Link in einer Mail beginnt damit, auch wenn die Seite unter einem anderen Namen aufgerufen wurde. Standard: `http://127.0.0.1:8080`. Hinter einem Reverse-Proxy trägst du hier die Adresse ein, unter der Mitglieder Vereinshafen öffnen. |
| `DATABASE_URL` | ja | Adresse der Datenbank, mit der sich Vereinshafen verbindet. `compose.yaml` setzt sie mit `DATABASE_PASSWORD` zusammen; ändere sie dort nur, wenn du eine andere PostgreSQL-Datenbank nutzt. |
| `SERVER_NAME` | nein | Adresse, auf der Vereinshafen im Container antwortet. `compose.yaml` setzt `:80` (reines HTTP). |
| `APP_ENV` | nein | Betriebsart der Anwendung. Das Image setzt `prod`; nicht ändern. |

`app:check-settings` prüft beim Start `APP_SECRET`, `APP_URL` und `DATABASE_URL`, siehe
[Befehle](befehle.md).

## Einstellungen in der Anwendung

Auf der Seite „Einstellungen“ (`/settings`) steht in der Karte „Verein“ das Feld
„Name des Vereins“. Du trägst den Namen bei der Einrichtung ein und änderst ihn
hier. Die Karte „Mail“ folgt unten.

## Mail-Einstellungen

Die Zugangsdaten des Mailservers (SMTP) stehen nicht in der `.env`, sondern
werden in der Anwendung auf der Seite „Einstellungen“ (`/settings`) in der Karte „Mail“ eingetragen
und in der Datenbank gespeichert. Das Passwort liegt dort unverschlüsselt.

| Feld | Bedeutung |
|------|-----------|
| Server | Name des SMTP-Servers. Pflicht. |
| Port | Port des Servers, 1 bis 65535. Vorgabe: 587. |
| Benutzername | Anmeldename am Server, oft die Mailadresse des Kontos. Leer lassen, wenn der Server keine Anmeldung verlangt. |
| Passwort | Passwort zum Benutzernamen. Leer lassen, um das gespeicherte Passwort zu behalten. |
| Absenderadresse | Von dieser Mailadresse verschickt Vereinshafen seine Mails. Meist muss sie zum Mailkonto gehören. Pflicht. |
| Zertifikat des Servers prüfen | Eingeschaltet (Vorgabe): Die Verbindung gilt nur mit einem gültigen Zertifikat. Ausschalten nur für einen Server mit selbst ausgestelltem Zertifikat. |

Die Verbindung ist immer verschlüsselt: Port 465 nutzt TLS von Beginn an, jeder
andere Port STARTTLS. Ein Server ohne Verschlüsselung wird abgelehnt. Der Server hat je 10 Sekunden zum Verbinden und für
jede Antwort. Ist etwas nicht in Ordnung, steht der Grund im Protokoll der
Anwendung (`docker compose logs app`).

Unter den Einstellungen verschickt „Testmail senden“ eine Mail an die
Adresse im Feld „Empfänger“, um die Einstellungen zu prüfen.
