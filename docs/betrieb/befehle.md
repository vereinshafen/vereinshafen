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
