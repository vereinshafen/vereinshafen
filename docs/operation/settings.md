# Einstellungen

Die Installation wird über Umgebungsvariablen konfiguriert, in `.env` neben
`compose.yaml` (echte Umgebungsvariablen haben Vorrang). Beim Start prüft
die Anwendung sie und hält mit einer Meldung an, die die fehlende oder
falsche Variable nennt.

| Variable | Bedeutung |
|----------|-----------|
| `DATABASE_URL` | Pflicht. `postgresql://...` oder `mysql://...` (MariaDB). Die Compose-Dateien setzen sie. |
| `APP_SECRET` | Pflicht. Mindestens 16 Zeichen. Halte sie geheim und ändere sie später nicht: Das Passwort des Mail-Servers ist mit ihr verschlüsselt gespeichert und lässt sich nach einer Änderung nicht mehr lesen (siehe unten). |
| `APP_URL` | Pflicht. Die Adresse der Installation, eine absolute `http://`- oder `https://`-URL, mit Port, wenn er nicht der Standardport ist. Compose verwendet standardmäßig `http://localhost:8080`. |
| `VEREINSHAFEN_DATA_DIR` | Optional. Wo die Installation ihre Daten ablegt; wird angelegt, falls es fehlt, und muss beschreibbar sein. Standard `var/data` (in Compose ein Volume). |
| `TRUSTED_PROXIES` | Optional. Kommagetrennte IP-Adressen oder Netze von Reverse-Proxys vor der Anwendung, zum Beispiel `127.0.0.1,10.0.0.0/8`. Ohne Proxy leer lassen. |
| `VEREINSHAFEN_SAFE_MODE` | Optional. Leer, `0` oder `1`; alles andere hält den Start mit einer Meldung an. Mit `1` startet die Anwendung nur mit den Kernmodulen (ohne kopierte Module), und `modules.json` bleibt unverändert, sodass sich ein Modul ausschalten lässt, das den Start abstürzen lässt (siehe [Module](./modules#abgesicherter-modus)). Compose reicht den Wert aus `.env` weiter. |
| `APP_SHARE_DIR` | Das Image setzt sie auf `/app/var/share`; ändere sie nicht. Enthält die Sitzungen und die Zähler der Anmeldesperre, sodass sie ein Leeren des Caches überstehen, aber enden, wenn der Container neu erstellt wird (dann müssen sich alle neu anmelden). Ohne sie wird das Cache-Verzeichnis verwendet. |

## Anmeldesperre

Nach 5 fehlgeschlagenen Anmeldungen innerhalb von 15 Minuten lehnt die
Anmeldeseite weitere Versuche ab, auch mit dem richtigen Passwort, und sagt,
wie viele Minuten zu warten sind. Die Grenze gilt je Client-Adresse und
Benutzername; hinter einem Reverse-Proxy musst du `TRUSTED_PROXIES` setzen,
sonst teilen sich alle Benutzer die Adresse des Proxys. Ein Neuerstellen des
Containers setzt die Zähler zurück.

## Mail-Einstellungen

Server, Port, Verschlüsselung (keine, STARTTLS oder TLS), Benutzername,
Passwort, Absenderadresse und Absendername trägt die Administration in der
Oberfläche unter „System > Mail > Mail-Einstellungen“ ein; es gibt dafür keine
Umgebungsvariablen. Sie liegen in der Datenbank, das Passwort verschlüsselt
mit einem Schlüssel aus `APP_SECRET`.

Ändert sich `APP_SECRET`, ist das gespeicherte Passwort unlesbar. Mails
bleiben dann als fehlgeschlagen in der Liste, mit dem Grund; gib das Passwort
unter „Mail-Einstellungen“ neu ein und sende die Mails erneut. Ein Server mit
selbstsigniertem Zertifikat funktioniert nur ohne Verschlüsselung.
