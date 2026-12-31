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
