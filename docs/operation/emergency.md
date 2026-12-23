# Notfälle

## Notfälle per Datei

Wenn die Anwendung nicht mehr startet oder du nicht mehr hineinkommst,
steuerst du sie über Dateien im Ordner `emergency` des Datenverzeichnisses
(Standard `var/data/emergency/`; lege ihn an, wenn er fehlt). Du brauchst nur
einen Dateimanager oder FTP. Die Dateien werden gelesen, bevor die
Anwendung startet; der Inhalt von `maintenance` und `safe-mode` ist egal.

| Datei | Wirkung |
|-------|---------|
| `maintenance` | Jede Adresse zeigt „Wartungsarbeiten“ (Status 503), auch die Webadresse der Hintergrundarbeit. Lösche die Datei, um die Anwendung wieder zu öffnen. |
| `safe-mode` | Die Anwendung läuft nur mit den Kernmodulen, wie mit `VEREINSHAFEN_SAFE_MODE=1` (siehe [Module](./modules#abgesicherter-modus)); lösche die Datei, um den Modus zu beenden. |
| `disable-module` | Eine Modul-Id pro Zeile. Beim nächsten Aufruf schaltet die Anwendung diese Module und die, die sie brauchen, aus und löscht die Datei. Kernmodule bleiben an. |

Beispiel: Ein Modul `example` bringt die Anwendung zum Absturz. Lege
`var/data/emergency/disable-module` mit dem Inhalt `example` an und öffne die
Anwendung. Danach steht das Modul als „Ausgeschaltet“ auf der Modulseite.

## Ein verlorener zweiter Faktor der Administration

Hat die Administration einen zweiten Faktor eingerichtet, braucht die
Anmeldung neben dem Passwort einen Code aus der Authenticator-App. Ist die App
verloren, meldest du dich mit einem der zehn Wiederherstellungscodes an; jeder
gilt einmal. Danach kannst du auf der Seite „Zweiter Faktor“ neue Codes
erzeugen.

Sind App und Codes verloren, hilft nur die Kommandozeile des Servers:

```sh
docker compose exec app php bin/console vereinshafen:admin:reset-second-factor
```

Der Befehl entfernt den Faktor und die Codes; danach meldet das Passwort allein
an (siehe [Befehle](./commands#vereinshafen-admin-reset-second-factor)). Ohne
Kommandozeile, etwa auf Webspace, gibt es keinen Weg an dem zweiten Faktor
vorbei: Auch ein neuer Passwort-Hash in der Datenbank ersetzt ihn nicht. Bewahre
die Wiederherstellungscodes deshalb sicher auf.

## Ein verlorenes Passwort der Administration

Die Administration ist das Konto für die Installation und für Notfälle; die
Arbeit im Alltag machen Mitglieder mit Rollen. Das Passwort eines Mitglieds
setzt dieses selbst über „Passwort vergessen?“ zurück. Die Schritte unten
gelten für die Administration.

1. **Mit Mail.** Öffne `/login` und klicke auf „Passwort vergessen?“. Gib die
   E-Mail-Adresse der Administration ein. Du bekommst einen Link, der eine
   Stunde gilt und sich einmal verwenden lässt. Das setzt voraus, dass die
   Mail-Einstellungen stimmen und `vereinshafen:cron` oder die
   [Hintergrundarbeit](./#hintergrundarbeit-uber-eine-webadresse) läuft.
2. **Mit Kommandozeile.** `docker compose exec app php bin/console
   vereinshafen:admin:reset-password` (siehe [Befehle](./commands#vereinshafen-admin-reset-password)).
3. **Ohne beides** setzt du einen neuen Hash in der Datenbank, mit dem
   Datenbankwerkzeug des Hosters (zum Beispiel phpMyAdmin oder Adminer).
   Erzeuge den Hash auf einem Rechner mit PHP, nicht auf dem Server:

   ```sh
   php -r 'echo password_hash("mindestens 12 Zeichen", PASSWORD_DEFAULT), "\n";'
   ```

   Ohne installiertes PHP hilft Docker:
   `docker run --rm php:8.4-cli php -r 'echo password_hash("...", PASSWORD_DEFAULT), "\n";'`.
   Trage den Hash in der Tabelle `core__admin` in die Spalte `password_hash`
   ein (es gibt nur eine Zeile):

   ```sql
   UPDATE core__admin SET password_hash = '<der Hash>';
   ```

   Danach meldet nur noch das neue Passwort an.
