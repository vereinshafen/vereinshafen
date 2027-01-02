# Befehle

Befehle laufen im Container der Anwendung:

```bash
docker compose exec app php bin/console <befehl>
```

## app:check-settings

Prüft die Einstellungen aus den Umgebungsvariablen: dass `APP_SECRET` nicht
leer ist, dass `APP_URL` eine http- oder https-Adresse ohne Pfad ist und dass die Datenbank über `DATABASE_URL` erreichbar ist. Das Image
führt den Befehl bei jedem Start aus, bevor der Webserver beginnt. Bei Erfolg
gibt er nichts aus und endet mit Status 0. Bei einem Fehler nennt er die
Einstellung und endet mit Status 1, der Container startet dann nicht:

```
APP_SECRET ist leer.
DATABASE_URL ist nicht gesetzt oder die Datenbank ist damit nicht erreichbar.
```

Ist `APP_SECRET` gar nicht gesetzt, nennt Symfony die Variable selbst.

Ist `MAIL_HOST` gesetzt, prüft der Befehl auch die anderen `MAIL_*`-Werte:
`MAIL_PORT` eine ganze Zahl von 1 bis 65535, `MAIL_SENDER` eine Mailadresse und
`MAIL_VERIFY_CERTIFICATE` `true` oder `false`. Jeder Fehler steht in einer Zeile:

```
MAIL_PORT muss eine ganze Zahl von 1 bis 65535 sein.
MAIL_SENDER fehlt oder ist keine E-Mail-Adresse.
MAIL_VERIFY_CERTIFICATE muss true oder false sein.
```

## app:mail:test

Schickt eine Testmail an die Adresse im Argument und sagt, ob sie verschickt wurde.
Er nutzt die `MAIL_*`-Einstellungen; siehe [Einstellungen](einstellungen.md):

```bash
docker compose exec app php bin/console app:mail:test jemand@verein.example
```

Bei Erfolg schreibt er `Die Testmail an jemand@verein.example ist verschickt.`.
Sonst nennt er den Grund und endet mit Status 1, zum Beispiel ohne Mailserver:

```
Die Testmail an a@example.org wurde nicht verschickt: MAIL_HOST and MAIL_SENDER must be set.
```

## app:admin:password

Setzt ein neues Passwort für den Administrator, zum Beispiel wenn er es
vergessen hat. Der Befehl fragt das Passwort ohne Anzeige ab; es braucht
mindestens 10 Zeichen:

```bash
docker compose exec app php bin/console app:admin:password
```

Bei Erfolg schreibt er `Das Passwort des Administrators ist geändert.`. Ist das
Passwort zu kurz, nennt er den Grund und endet mit Status 1. Gibt es noch keinen
Administrator, weil die Einrichtung fehlt, schreibt er `Es gibt noch keinen
Administrator.` und endet mit Status 1.

## app:admin:email

Setzt eine neue E-Mail-Adresse für den Administrator, zum Beispiel wenn er keinen
Zugriff mehr auf die alte hat. Das Argument ist die neue Adresse:

```bash
docker compose exec app php bin/console app:admin:email neu@example.org
```

```
Die E-Mail-Adresse des Administrators ist geändert.
```

Ist die Adresse ungültig, zu lang oder gehört sie schon einem anderen Benutzer,
nennt der Befehl den Grund und endet mit Status 1. Gibt es noch keinen
Administrator, schreibt er `Es gibt noch keinen Administrator.` und endet mit
Status 1.

## app:module:disable

Schaltet ein Modul aus, ohne die Module zu laden. Damit läuft eine Anwendung
wieder, die ein defektes Modul am Starten hindert und deren Modulseite deshalb
nicht mehr zu erreichen ist. Das Argument ist die Kennung des Moduls:

```bash
docker compose exec app php bin/console app:module:disable example
```

```
Das Modul example ist ausgeschaltet.
```

Ist das Modul nicht eingeschaltet, schreibt der Befehl `Das Modul example ist
nicht eingeschaltet.` und endet mit Status 1. Der Befehl nimmt die Kennung aus
`modules/enabled.json`; eingeschaltet wird wieder auf der Modulseite.

## app:cron

Startet die geplanten Aufgaben des Kerns und der Module, die fällig sind, und
führt vorher offene Migrationen aus. Du musst den Befehl nicht selbst aufrufen:
der Container `cron` startet ihn jede Minute (siehe
[Installation](installation.md#hintergrundaufgaben)). Von Hand:

```bash
docker compose exec app php bin/console app:cron
```

Bei Erfolg gibt der Befehl nichts aus und endet mit Status 0. Endet eine Aufgabe
mit einem Fehler, wird er im Protokoll vermerkt, die übrigen Aufgaben laufen
trotzdem, und der Befehl endet mit Status 1. Die fehlgeschlagene Aufgabe läuft
erst zu ihrer nächsten Zeit wieder. Nennt eine Aufgabe ungültige Zeiten, steht das
ebenso mit ihrem Namen im Protokoll; sie läuft dann nicht.
