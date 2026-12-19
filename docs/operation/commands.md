# Befehle

Einen Befehl führst du in der laufenden Installation aus:

```sh
docker compose exec app php bin/console vereinshafen:update
```

## vereinshafen:update

Bringt die Installation auf den neuesten Stand: führt die
Schema-Migrationen des Kerns aus und kompiliert im Produktivbetrieb die
Assets. Der Container führt ihn bei jedem Start aus; ein Update besteht also
aus `git pull` und anschließend `docker compose up -d --build`. Schlägt das
Update fehl, hält der Container mit der zugehörigen Meldung an.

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
