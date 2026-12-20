# Befehle

Einen Befehl führst du in der laufenden Installation aus:

```sh
docker compose exec app php bin/console vereinshafen:update
```

## vereinshafen:update

Bringt die Installation auf den neuesten Stand: führt die
Schema-Migrationen des Kerns aus, aktualisiert die Module und kompiliert im
Produktivbetrieb die Assets. Der Container führt ihn bei jedem Start aus; ein
Update besteht also aus `git pull` und anschließend
`docker compose up -d --build`. Schlägt ein Schritt des Kerns fehl, hält der
Container mit der zugehörigen Meldung an.

Für die Module legt er das Modulverzeichnis an, nimmt neue Ordner auf
(ausgeschaltet), weist ungültige mit dem Grund ab, markiert fehlende, führt
die Migrationen jedes Moduls aus, auch eines ausgeschalteten, und prüft die
eingeschalteten Module. Ein Modul, das die Prüfung nicht besteht, wird
„Fehlerhaft“ und ausgeschaltet; das Update endet trotzdem erfolgreich, und
die Ausgabe nennt das Modul mit dem Grund. Eine Modul-Id besteht aus
Kleinbuchstaben, Ziffern und einzelnen Unterstrichen, endet nicht mit einem
Unterstrich, ist nicht für den Kern reserviert und noch nicht vergeben.
Gehören Dateien einem anderen Benutzer, sodass PHP sie nicht auffrischen
kann, bittet die Ausgabe um einen Neustart der Anwendung.

## vereinshafen:cron

Führt die fälligen geplanten Aufgaben aus und arbeitet danach die
wartenden Nachrichten (zum Beispiel E-Mails) ab, höchstens 50 Sekunden lang.
Der Befehl gehört in einen Cron-Eintrag, der ihn jede Minute aufruft; in
Docker übernimmt das der Dienst `cron`. Läuft schon ein Aufruf, endet ein
zweiter sofort ohne Fehler. Nachrichten bleiben in der Datenbank, bis sie
bearbeitet sind; ein Neustart verliert also keine. Die Nachricht eines
ausgeschalteten Moduls wartet und wird nach dem Einschalten bearbeitet.

## vereinshafen:module:list

Listet die Module mit Id, Paket, Version, Zustand und Meldung:

```sh
docker compose exec app php bin/console vereinshafen:module:list
```

## vereinshafen:module:enable

Schaltet ein Modul ein: Startprüfung, Migrationen, Zustand. Es endet mit
einem Fehler und einer Meldung, wenn das Modul fehlerhaft ist, fehlt oder
ein anderes Modul zuerst eingeschaltet werden muss; dann bleibt es aus.

```sh
docker compose exec app php bin/console vereinshafen:module:enable example
```

## vereinshafen:module:disable

Schaltet ein Modul aus. Seine Daten bleiben erhalten.

```sh
docker compose exec app php bin/console vereinshafen:module:disable example
```

Die drei Modulbefehle und `vereinshafen:update` starten ohne Module; ein
Modul, das den Start abstürzt, sperrt sie also nicht aus.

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
Passwort an.
