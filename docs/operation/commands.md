# Befehle

Einen Befehl führst du in der laufenden Installation aus:

```sh
docker compose exec app php bin/console vereinshafen:update
```

## vereinshafen:update

Bringt die Installation auf den neuesten Stand: führt die
Schema-Migrationen des Kerns aus, aktualisiert die Module und kompiliert im
Produktivbetrieb die Assets. Der Container führt ihn bei jedem Start aus; ein
Update besteht also aus `git pull`, `docker compose pull` (holt das
veröffentlichte Image) und anschließend `docker compose up -d`. Willst du den
Quellcode selbst bauen, nimmst du statt `docker compose pull` die Option
`--build` bei `up -d`. Schlägt ein Schritt des Kerns fehl, hält der
Container mit der zugehörigen Meldung an.

Für die Module legt er das Modulverzeichnis an, nimmt neue Ordner auf
(ausgeschaltet), weist ungültige mit dem Grund ab, markiert fehlende, führt
die Migrationen jedes Moduls aus, auch eines ausgeschalteten, und prüft die
eingeschalteten Module. Ein Modul, das nicht zur laufenden Version passt,
überspringt er dabei, seine Tabellen bleiben unberührt (siehe
[Module](./modules#ein-modul-das-nicht-zur-version-passt)). Die Kernmodule (Ordner `core-modules/`, siehe
[Module](./modules#kernmodule)) nimmt er immer eingeschaltet auf und
migriert sie zuerst. Läuft ein Kernmodul nicht, endet das Update mit einem
Fehler und der Meldung, die es nennt; in Docker hält dann der Container an. Ein Modul, das die Prüfung nicht besteht, wird
„Fehlerhaft“ und ausgeschaltet; das Update endet trotzdem erfolgreich, und
die Ausgabe nennt das Modul mit dem Grund. Eine Modul-Id besteht aus
Kleinbuchstaben, Ziffern und einzelnen Unterstrichen, endet nicht mit einem
Unterstrich, ist nicht für den Kern reserviert und noch nicht vergeben.
Gehören Dateien einem anderen Benutzer, sodass PHP sie nicht auffrischen
kann, bittet die Ausgabe um einen Neustart der Anwendung.

## vereinshafen:cron

Führt die fälligen geplanten Aufgaben aus und arbeitet danach die
wartenden Nachrichten (zum Beispiel E-Mails) ab. Neue Nachrichten beginnt er
nur in den ersten 50 Sekunden; eine Aufgabe unterbricht er nicht.
Er muss jede Minute laufen, sonst werden keine Mails gesendet. Läuft schon
ein Aufruf, endet ein zweiter sofort ohne Fehler.

In Docker übernimmt das der Dienst `cron` (er wartet auf einen gesunden
`app` und führt das Update nicht aus). Ein Modul, das du in der Oberfläche
einschaltest, nutzt der nächste Lauf ohne Neustart. Ohne Docker trägst du
eine Zeile in die Crontab des Benutzers ein, der auch den Webserver
betreibt; der Pfad ist der Ordner der Installation:

```
* * * * * cd /pfad/zu/vereinshafen && php bin/console vereinshafen:cron
```

Der Befehl braucht dieselben Umgebungsvariablen wie die Anwendung (siehe
[Einstellungen](./settings)); setze sie in der Crontab. Mit der
PHP-Erweiterung `pcntl` beendet ein Stopp (SIGTERM) den Lauf sauber nach der
Nachricht in Arbeit; das Docker-Image hat sie. Ohne sie bricht ein Stopp
mitten in der Nachricht ab, und die Nachricht kommt nach 10 Minuten noch
einmal an die Reihe.

Nachrichten bleiben in der Datenbank, bis sie bearbeitet sind; ein Neustart
verliert also keine. Eine Nachricht kann in seltenen Fällen (etwa nach einem
harten Abbruch) zweimal bearbeitet werden. Die Nachricht eines
ausgeschalteten Moduls wartet und wird nach dem Einschalten bearbeitet,
meist innerhalb von zehn Minuten. Dass sie wartet, steht als Warnung im Log.

## messenger:failed:show und messenger:failed:retry

Scheitert eine Nachricht auch nach drei Wiederholungen, landet sie in der Liste der gescheiterten
Nachrichten. Das sind die Befehle von Symfony:

```sh
docker compose exec app php bin/console messenger:failed:show
docker compose exec app php bin/console messenger:failed:retry
```

Ohne gescheiterte Nachrichten meldet der erste „No failed messages were
found.“ Fehlgeschlagene E-Mails verwaltest du nicht hier, sondern unter
„System > E-Mail“ (siehe Benutzerhandbuch).

::: warning Modul zuerst einschalten
`messenger:failed:retry` löscht die Nachrichten eines ausgeschalteten
Moduls nach dem vierten Versuch und meldet trotzdem Erfolg. Schalte das
Modul daher ein, bevor du eine Nachricht erneut versuchst.
:::

## vereinshafen:module:list

Listet die kopierten Module mit Id, Paket, Version, Zustand und Meldung; die
Kernmodule stehen nicht darin:

```sh
docker compose exec app php bin/console vereinshafen:module:list
```

## vereinshafen:module:enable

Schaltet ein Modul ein: Startprüfung, Migrationen, Zustand. Es endet mit
einem Fehler und einer Meldung, wenn das Modul fehlerhaft ist, fehlt oder
ein anderes Modul zuerst eingeschaltet, übernommen oder repariert werden
muss; dann bleibt es aus. Mit der Id eines Kernmoduls (`members`,
`mass_mail`, `finance`) endet er mit der Meldung, dass es zur Anwendung gehört und immer
eingeschaltet ist; nichts ändert sich.

```sh
docker compose exec app php bin/console vereinshafen:module:enable example
```

## vereinshafen:module:disable

Schaltet ein Modul aus. Seine Daten bleiben erhalten. Auch hier lehnt er ein
Kernmodul ab.

```sh
docker compose exec app php bin/console vereinshafen:module:disable example
```

Die drei Modulbefehle und `vereinshafen:update` starten ohne Module, auch
ohne Kernmodule; ein Modul, das den Start abstürzt, sperrt sie also nicht aus.

::: tip Neue Ordner
Die Befehle kennen einen neu kopierten Modulordner erst, nachdem die
Modulseite geöffnet oder `vereinshafen:update` gelaufen ist. Siehe
[Module](./modules).
:::

## vereinshafen:admin:reset-password

Setzt ein neues Passwort für die Administration, falls das alte verloren
ist. Der Befehl fragt zweimal nach dem neuen Passwort (die Eingabe wird nicht
angezeigt) und braucht ein interaktives Terminal:

```sh
docker compose exec app php bin/console vereinshafen:admin:reset-password
```

Das Passwort muss mindestens 12 Zeichen haben. Der Befehl bricht ab, wenn
die beiden Eingaben nicht übereinstimmen oder wenn die Einrichtung die
Administration noch nicht angelegt hat. Danach meldet nur noch das neue
Passwort an; die Anmeldung erfolgt mit der E-Mail-Adresse der Administration.

## vereinshafen:admin:reset-second-factor

Entfernt den zweiten Faktor und die Wiederherstellungscodes der
Administration, falls die App und die Codes verloren sind. Danach meldet das
Passwort allein an:

```sh
docker compose exec app php bin/console vereinshafen:admin:reset-second-factor
```

Es ist der einzige Weg zurück ohne Wiederherstellungscode; siehe
[Notfälle](./emergency#ein-verlorener-zweiter-faktor-der-administration). Hatte
die Administration keinen zweiten Faktor, meldet der Befehl, dass nichts zu
entfernen war.

## vereinshafen:backup:create

Schreibt die Datenbank und die Dateien des Datenverzeichnisses in ein
Archiv `.tar.gz`, standardmäßig nach `backups/` im Datenverzeichnis, mit
`--output=<Datei>` in eine andere Datei:

```sh
docker compose exec app php bin/console vereinshafen:backup:create
```

Was in der Sicherung steht und was nicht, steht unter
[Sicherung](./backup).

## vereinshafen:backup:restore

Stellt ein Archiv in einer Installation ohne Administration wieder her;
sonst bricht er mit einer Meldung ab:

```sh
docker compose exec app php bin/console vereinshafen:backup:restore /app/var/data/restore/verein.tar.gz
```

Siehe [Sicherung](./backup#nach-der-wiederherstellung) für das, was danach zu
tun ist.

Ohne Kommandozeile und ohne Mail setzt du das Passwort in der Datenbank, siehe
[Notfälle](./emergency#ein-verlorenes-passwort-der-administration).
