# Befehle

Befehle laufen im Container der Anwendung:

```bash
docker compose exec app php bin/console <befehl>
```

## app:check-settings

Prüft die Einstellungen aus den Umgebungsvariablen: dass `APP_SECRET` nicht
leer ist und dass die Datenbank über `DATABASE_URL` erreichbar ist. Das Image
führt den Befehl bei jedem Start aus, bevor der Webserver beginnt. Bei Erfolg
gibt er nichts aus und endet mit Status 0. Bei einem Fehler nennt er die
Einstellung und endet mit Status 1, der Container startet dann nicht:

```
APP_SECRET ist leer.
DATABASE_URL ist nicht gesetzt oder die Datenbank ist damit nicht erreichbar.
```

Ist `APP_SECRET` gar nicht gesetzt, nennt Symfony die Variable selbst.

## app:module:switch-off

Schaltet ein Modul aus, ohne die Module zu laden. Damit läuft eine Anwendung
wieder, die ein defektes Modul am Starten hindert und deren Modulseite deshalb
nicht mehr zu erreichen ist. Das Argument ist die Kennung des Moduls:

```bash
docker compose exec app php bin/console app:module:switch-off example
```

```
Das Modul example ist ausgeschaltet.
```

Ist das Modul nicht eingeschaltet, schreibt der Befehl `Das Modul example ist
nicht eingeschaltet.` und endet mit Status 1. Der Befehl nimmt die Kennung aus
`modules/enabled.json`; eingeschaltet wird wieder auf der Modulseite.
