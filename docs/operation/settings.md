# Einstellungen

Die Installation wird über Umgebungsvariablen konfiguriert, in `.env` neben
`compose.yaml` (echte Umgebungsvariablen haben Vorrang). Beim Start prüft
die Anwendung sie und hält mit einer Meldung an, die die fehlende oder
falsche Variable nennt.

| Variable | Bedeutung |
|----------|-----------|
| `DATABASE_URL` | Pflicht. `postgresql://...` oder `mysql://...` (MariaDB). Die Compose-Dateien setzen sie. |
| `APP_SECRET` | Pflicht. Mindestens 16 Zeichen. Halte sie geheim und ändere sie später nicht: Das Passwort des Mail-Servers ist mit ihr verschlüsselt gespeichert und lässt sich nach einer Änderung nicht mehr lesen (siehe unten). |
| `APP_URL` | Pflicht. Die Adresse der Installation, auch in den Links der Mails an Mitglieder (Einladung, neues Passwort), eine absolute `http://`- oder `https://`-URL, mit Port, wenn er nicht der Standardport ist. Compose verwendet standardmäßig `http://localhost:8080`. Sicherheitsschlüssel und Passkeys gibt es nur bei `https://` und sind an den Rechnernamen gebunden (siehe [Sicher betreiben](./safe-operation#sicherheitsschlussel-und-passkeys)). |
| `VEREINSHAFEN_DATA_DIR` | Optional. Wo die Installation ihre Daten ablegt; wird angelegt, falls es fehlt, und muss beschreibbar sein. Standard `var/data` (in Compose ein Volume). |
| `TRUSTED_PROXIES` | Optional. Kommagetrennte IP-Adressen oder Netze von Reverse-Proxys vor der Anwendung, zum Beispiel `127.0.0.1,10.0.0.0/8`. Ohne Proxy leer lassen. Hinter einem Proxy, der HTTPS beendet, nötig, damit Sicherheitsschlüssel angeboten werden. |
| `VEREINSHAFEN_SAFE_MODE` | Optional. Leer, `0` oder `1`; alles andere hält den Start mit einer Meldung an. Mit `1` startet die Anwendung nur mit den Kernmodulen (ohne kopierte Module), und `modules.json` bleibt unverändert, sodass sich ein Modul ausschalten lässt, das den Start abstürzen lässt (siehe [Module](./modules#abgesicherter-modus)). Compose reicht den Wert aus `.env` weiter. |
| `APP_SHARE_DIR` | Das Image setzt sie auf `/app/var/share`; ändere sie nicht. Enthält die Sitzungen und die Zähler der Anmeldesperre, sodass sie ein Leeren des Caches überstehen, aber enden, wenn der Container neu erstellt wird (dann müssen sich alle neu anmelden). Ohne sie wird das Cache-Verzeichnis verwendet. |

## Anmeldesperre

Nach 5 fehlgeschlagenen Anmeldungen innerhalb von 15 Minuten lehnt die
Anmeldeseite weitere Versuche ab, auch mit dem richtigen Passwort, und sagt,
wie viele Minuten zu warten sind. Die Grenze gilt je Client-Adresse und
angegebener E-Mail-Adresse; hinter einem Reverse-Proxy musst du `TRUSTED_PROXIES` setzen,
sonst teilen sich alle Benutzer die Adresse des Proxys. Ein Neuerstellen des
Containers setzt die Zähler zurück.

Dieselbe Sperre gilt für Mitglieder, die sich mit ihrer E-Mail-Adresse
anmelden. Ob ein Mitglied sich anmelden darf, hängt an seinen Rollen (siehe das
Benutzerhandbuch); einen Schalter dafür gibt es nicht. Die Mails mit Einladung und
Passwort-Link brauchen einen eingerichteten Mail-Server (siehe
„Mail-Einstellungen“).

Unter „System > Einstellungen“ steht der Schalter „Eigene Daten bearbeiten“. Ist er an, sehen
angemeldete Mitglieder die Seite „Meine Daten“ und ändern dort einen Teil
ihrer Angaben selbst (siehe das Benutzerhandbuch). Die Mails dazu, auch der
Hinweis an die Administration, brauchen ebenfalls den Mail-Server.

## Mail-Einstellungen

Server, Port, Verschlüsselung (keine, STARTTLS oder TLS), Benutzername,
Passwort, Absenderadresse und Absendername trägt die Administration in der
Oberfläche unter „System > E-Mail > Einstellungen“ ein; es gibt dafür keine
Umgebungsvariablen. Sie liegen in der Datenbank, das Passwort verschlüsselt
mit einem Schlüssel aus `APP_SECRET`.

Ändert sich `APP_SECRET`, ist das gespeicherte Passwort unlesbar. Mails
bleiben dann als fehlgeschlagen in der Liste, mit dem Grund; gib das Passwort
unter „Mail-Einstellungen“ neu ein und sende die Mails erneut.

### Rahmen der Mails

Unter „System > E-Mail > Rahmen“ legt die Administration Logo (PNG oder JPEG,
höchstens 200 KB), Kopf und Fuß fest, die um jede Mail stehen. Kopf und Fuß
liegen in der Datenbank, das Logo im Dateispeicher; beides gehört zur
Sicherung. Mails gehen als HTML mit dem Logo als einzigem Bild und immer
zusätzlich als reiner Text hinaus. Eine Testmail von dieser Seite oder von
einer Vorlage zählt zum Limit.

### Zertifikat, Limit und Aufbewahrung

- **Zertifikat des Servers prüfen** ist standardmäßig an. Für einen Server
  mit selbstsigniertem Zertifikat schaltest du die Prüfung aus; dann prüft
  niemand, ob der Server der richtige ist. Der Schalter wirkt nur mit
  Verschlüsselung (STARTTLS oder TLS).
- **Höchstens so viele Mails pro Minute, Stunde oder Tag** begrenzt, wie
  viele Mails hinausgehen. Ein leeres Feld heißt: kein Limit (Standard). Ein
  Zeitraum beginnt mit der ersten Mail, die in ihm gesendet wird; eine Stunde
  sind also 60 Minuten ab dieser Mail, nicht die volle Stunde. Ist das Limit
  erreicht, bleiben Mails „wartend“ und gehen im nächsten Zeitraum hinaus; die
  Testmail wird dann nicht gesendet, und die Seite sagt es. Mails, die schon
  warten, gehen erst hinaus, wenn der Zeitraum zum Zeitpunkt der Änderung
  vorbei ist.
- **Gesendete Mails aufbewahren (Tage)**: Ältere Mails löscht der tägliche Lauf
  aus der Liste unter „System > E-Mail“, ebenso fehlgeschlagene und unklare.
  Wartende Mails bleiben. Ohne gespeicherte Einstellung gilt 90; ein leeres
  Feld oder 0 löscht nichts.
- **Serienmails aufbewahren (Tage)** steht in den Einstellungen unter
  „Serienmail“ (für die Administration und Mitglieder mit dem Recht „Serienmails senden“). Versendete und gestoppte
  Serienmails werden so viele Tage nach dem Ende des Versands gelöscht;
  Entwürfe nie. Ein leeres Feld oder 0 löscht nichts (Standard).

Kann der Mail-Server nicht erreicht werden, versucht Vereinshafen die Mail
höchstens dreimal: etwa 5 Minuten nach dem ersten und etwa 30 Minuten nach
dem zweiten Versuch. Bis dahin steht die Mail als „wartet“ in der Liste;
ihre Seite zeigt den letzten Grund und die Zahl der Versuche. Bei falschem Benutzernamen oder
Passwort ist sie sofort „fehlgeschlagen“. Vereinshafen wartet bis zu 30
Sekunden auf den Server; antwortet er gar nicht, kann die Testmail etwa eine
Minute brauchen, bis die Seite es sagt.

## Dateianhänge und Upload-Grenzen

Serienmails können Anhänge tragen (bis zu 10 Dateien, zusammen 10 MB).
Vereinshafen speichert sie im Datenverzeichnis unter `files/`, getrennt nach
Modul, mit zufälligen Dateinamen; sie liegen nie im Web-Verzeichnis. Nimm
`files/` in jede Sicherung des Datenverzeichnisses auf. Vereinshafen löscht
eine Datei, wenn ihr Anhang entfernt oder die Serienmail gelöscht wird.

Das Docker-Image bringt die nötigen PHP-Grenzen mit (`docker/php.ini`):
`upload_max_filesize = 25M`, `post_max_size = 30M` und `max_input_time = 300`.
Ohne Docker setzt du dieselben Werte in der `php.ini` des Servers; eine
kleinere Grenze je Datei zeigt das Formular der Serienmail an. Steht ein
Reverse-Proxy vor der Anwendung, muss er Anfragen bis 30 MB durchlassen,
bei nginx zum Beispiel `client_max_body_size 30m;`.

Dieselben Grenzen gelten für die Belege des Moduls Finanzen. Ein Beleg ist
eine einzelne Datei; das Formular zeigt die Grenze je Datei (die kleinere von
`upload_max_filesize` und `post_max_size`) an und prüft sie schon im Browser.
Belege liegen ebenfalls unter `files/` im Datenverzeichnis und gehören zur
Sicherung.

## Steuerliche Bereiche

Das Modul Finanzen hat einen Schalter, keine Umgebungsvariable: „Steuerliche
Bereiche verwenden“. Er steht in der Anwendung unter „Finanzen“ >
„Steuerliche Bereiche“ und braucht das Recht „Konten und Kategorien
einrichten“. Er ist anfangs aus. Einschalten geht erst, wenn jede Kategorie,
auch jede archivierte, einen der vier Bereiche (ideeller Bereich,
Vermögensverwaltung, Zweckbetrieb, wirtschaftlicher Geschäftsbetrieb) hat;
dann verlangt das Formular der Kategorie einen. Ausschalten behält die
Zuordnungen. Der Wert liegt in der Tabelle `core__setting` und gehört zur
Datenbanksicherung.
