# Anwenderhandbuch

Nach der [Installation](../betrieb/installation.md) öffnest du Vereinshafen im
Browser. Beim ersten Mal legst du auf der Seite „Vereinshafen einrichten“ den
Namen des Vereins sowie E-Mail-Adresse und Passwort (mindestens 10 Zeichen) des
Administrators fest; danach bist du angemeldet. Später meldest du dich mit
E-Mail-Adresse und Passwort an. Angemeldet bleibst du, bis du oben rechts in der Leiste
dein Benutzermenü öffnest und „Abmelden“ wählst oder zwei Stunden lang nichts tust.
Gibst du mehrmals ein falsches Passwort ein, wird die Anmeldung gebremst: Du musst
eine Weile warten, bevor ein neuer Versuch zählt. Die Adresse `/` zeigt das Dashboard mit
der Begrüßung „Hallo, Administrator“.

## Rechte

Was du siehst und öffnen darfst, bestimmen Rechte. Bisher hat nur der Administrator
welche. Das Recht „Einstellungen und Module verwalten“ gehört zu den Seiten
„Einstellungen“ und „Module“: Menüeinträge ohne dein Recht siehst du nicht, und die
Seite selbst zeigt dir „Für diese Seite fehlt dir das Recht.“

- Oben läuft eine Leiste mit dem Namen des Vereins (änderbar in der Karte „Verein“), daneben steht das Menü.
- Auf einem Telefon bleibt nur die Leiste. Ihre Schaltfläche öffnet das Menü über
  der Seite; ein Tipp außerhalb schließt es wieder.
- Der Menüeintrag der offenen Seite ist blau hinterlegt.
- Ein Pfeil neben einem Eintrag klappt sein Untermenü auf und zu. Ein Klick auf den
  Eintrag selbst öffnet seine Seite.
- Hell oder dunkel folgt der Einstellung deines Geräts.

## Module

Im Menü öffnet der Eintrag „Module“ unter „Einstellungen“ die Seite
`/settings/modules`. Oben stehen die
installierten Module mit Kennung, Beschreibung und Version, darunter lädst du
Module hoch.

- **Einschalten, Ausschalten:** Der Schieber neben dem Modul schaltet es sofort
  ein oder aus, die Rückmeldung steht oben auf der Seite. Ein ausgeschaltetes Modul
  zeigt keine Seiten und keine Menüeinträge.
- **Hochladen:** Im Kasten „Modul hochladen“ wählst du eine ZIP-Datei (bis 20 MB)
  und klickst „Hochladen“. Ein neues Modul kommt ausgeschaltet an; schalte es
  dann ein. Lädst du ein Modul hoch, das schon da ist, ersetzt die neue Version den
  alten Ordner, und das Modul bleibt ein- oder ausgeschaltet. Sie gilt ab der
  nächsten Anfrage.
- **Abgelehnter Upload:** Die Seite nennt den Grund in einem Satz: keine
  ZIP-Datei, nicht genau ein Modulordner in der ZIP-Datei, ein Pfad, der aus dem
  Ordner hinausführt, eine unbrauchbare `composer.json`, ein Modul, das nicht zur
  installierten Vereinshafen-Version passt oder keine nennt, oder eine Datei, die
  größer ist, als der Server annimmt. Auf dem Server ändert sich dabei nichts, eine
  vorhandene Version des Moduls bleibt.
- **Passt nicht:** Ein installiertes Modul kann nicht mehr passen, etwa nach einem
  Update von Vereinshafen oder wenn es von Hand kopiert wurde. Dann läuft es nicht,
  sein Schieber ist aus und gesperrt, und unter der Beschreibung steht der Grund,
  z. B. „Das Modul braucht Vereinshafen ^2.0, installiert ist 0.1.0.“ War es
  eingeschaltet, läuft es wieder, sobald eine passende Version da ist.

## Einstellungen

Der Eintrag „Einstellungen“ im Menü öffnet die Seite `/settings`. Jedes Thema hat dort
eine eigene Karte mit eigenem Knopf „Speichern“; er speichert nur diese Karte.
Oben steht dann „Die Einstellungen sind gespeichert.“ Ist etwas falsch, steht dort „Die
Einstellungen wurden nicht gespeichert.“ und am Feld der Grund. Auch Module können hier
Karten zeigen; Seiten mit vielen Einstellungen stehen im Menü unter „Einstellungen“.

### Verein

In der Karte „Verein“ änderst du den „Namen des Vereins“ und klickst „Speichern“.

### Mail

- **Mailserver eintragen:** Trage in der Karte „Mail“ Server, Port, Benutzername, Passwort
  und Absenderadresse ein und klicke „Speichern“. Server, Port und Absenderadresse sind Pflicht. Das
  Passwort lässt du leer, um das gespeicherte zu behalten. Wozu jedes Feld dient, steht
  in den [Einstellungen](../betrieb/einstellungen.md#mail-einstellungen).
- **Testmail senden:** Trage darunter im Feld „Empfänger“ eine Adresse ein und klicke
  „Testmail senden“. Benutzt werden die gespeicherten Einstellungen. Es klappt, wenn oben
  „Die Mail an <Adresse> ist verschickt.“ steht. Sonst steht dort „Die Mail an <Adresse>
  wurde nicht verschickt; der Grund steht im Protokoll des Servers.“ Dann prüfe die
  Einstellungen oder bitte den Betreuer des Servers um einen Blick ins Protokoll.

Mehr kann die Anwendung in diesem Stand noch nicht.
