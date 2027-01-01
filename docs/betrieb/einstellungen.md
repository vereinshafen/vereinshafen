# Einstellungen

Alle Einstellungen sind Umgebungsvariablen. Die ersten beiden stehen in der
Datei `.env` (Vorlage: `.env.example`), die Compose beim Start liest. Die Datei
gehört nicht ins Repository.

| Variable | Pflicht | Bedeutung |
|----------|---------|-----------|
| `APP_SECRET` | ja | Geheimnis von Symfony für Sitzungen und Signaturen: eine lange Zufallszeichenfolge, z. B. aus `openssl rand -hex 32`. Nicht leer. |
| `POSTGRES_PASSWORD` | ja | Passwort der Datenbank. Darf kein `@`, `:`, `/`, `?` oder `#` enthalten, weil Compose daraus die `DATABASE_URL` baut. |
| `DATABASE_URL` | ja | Adresse der PostgreSQL-Datenbank. `compose.yaml` setzt sie aus `POSTGRES_PASSWORD`; ändere sie nur, wenn du eine andere Datenbank nutzt. |
| `SERVER_NAME` | nein | Adresse, auf der der Webserver lauscht. `compose.yaml` setzt `:80` (reines HTTP im Container). |
| `TRUSTED_PROXIES` | nein | Welchen Proxys die Anwendung glaubt, dass eine Seite über HTTPS geöffnet wurde. Leer (Standard): kein Proxy wird vertraut. `private_ranges` passt zu einem Proxy auf demselben Server und vertraut jeder privaten Adresse. `compose.yaml` reicht den Wert als `SYMFONY_TRUSTED_PROXIES` an die Anwendung weiter. |
| `APP_ENV` | nein | Das Image setzt `prod`; nicht ändern. |

`app:check-settings` prüft beim Start `APP_SECRET` und `DATABASE_URL`, siehe
[Befehle](befehle.md).

## Mail-Einstellungen

Die Zugangsdaten des Mailservers (SMTP) stehen nicht in der `.env`, sondern
werden in der Anwendung auf der Seite „Einstellungen“ (`/settings`) in der Karte „Mail“ eingetragen
und in der Datenbank gespeichert. Das Passwort liegt dort unverschlüsselt.

| Feld | Bedeutung |
|------|-----------|
| Server | Name des SMTP-Servers. Pflicht. |
| Port | Port des Servers, 1 bis 65535. Vorgabe: 587. |
| Benutzername | Anmeldename am Server. Leer: Die Anwendung meldet sich nicht an. |
| Passwort | Passwort zum Benutzernamen. Leer lassen, um das gespeicherte Passwort zu behalten. |
| Absender | Mailadresse, von der aus die Anwendung sendet. Pflicht. |
| Zertifikat des Servers prüfen | Eingeschaltet (Vorgabe): Die Verbindung gilt nur mit einem gültigen Zertifikat. Ausschalten nur für einen Server mit selbst ausgestelltem Zertifikat. |

Die Verbindung ist immer verschlüsselt: Port 465 nutzt TLS von Beginn an, jeder
andere Port STARTTLS. Ein Server ohne Verschlüsselung wird abgelehnt. Der Server hat je 10 Sekunden zum Verbinden und für
jede Antwort. Ist etwas nicht in Ordnung, steht der Grund im Protokoll der
Anwendung (`docker compose logs app`).

Unter den Einstellungen verschickt „Testmail senden“ eine Mail an die
Adresse im Feld „Empfänger“, um die Einstellungen zu prüfen.
