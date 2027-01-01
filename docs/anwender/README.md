# Anwenderhandbuch

Nach der [Installation](../betrieb/installation.md) öffnest du Vereinshafen im
Browser. Beim ersten Mal legst du auf der Seite „Vereinshafen einrichten“ den
Namen des Vereins sowie E-Mail-Adresse und Passwort (mindestens 10 Zeichen) des
Administrators fest; danach bist du angemeldet. Später meldest du dich mit
E-Mail-Adresse und Passwort an. Angemeldet bleibst du, bis du oben rechts in der Leiste
dein Benutzermenü öffnest und „Abmelden“ wählst oder zwei Stunden lang nichts tust.
Gibst du mehrmals ein falsches Passwort ein, wird die Anmeldung gebremst: Du musst
eine Weile warten, bevor ein neuer Versuch zählt. Die Adresse `/` zeigt das Dashboard mit
der Begrüßung „Hallo, Administrator“ (andere Benutzer begrüßt das Dashboard mit ihrer E-Mail-Adresse).

- Oben läuft eine Leiste mit dem Namen des Vereins (änderbar in der Karte „Verein“), daneben steht das Menü.
- Auf einem Telefon bleibt nur die Leiste. Ihre Schaltfläche öffnet das Menü über
  der Seite; ein Tipp außerhalb schließt es wieder.
- Der Menüeintrag der offenen Seite ist blau hinterlegt.
- „Einstellungen“ ist kein Link, sondern klappt beim Klick auf und zu. Darunter stehen
  „Allgemein“ (die Karten der Einstellungen) und „Module“, dazu die Seiten, die Module
  hier eintragen.
- Hell oder dunkel: Im Benutzermenü steht die Gruppe „Darstellung“ mit „Hell“, „Dunkel“
  und „Automatisch“ (Vorgabe; folgt der Einstellung deines Geräts). Die Wahl gilt für
  dein Konto, auch auf anderen Geräten.
- Lehnt Vereinshafen ein Formular ab, steht über den Feldern „Das hat nicht geklappt.
  Bitte prüfe die markierten Felder.“ und am Feld der Grund. Pflichtfelder tragen einen
  Stern.

## Passwort

- **Passwort ändern:** Im Benutzermenü öffnet „Passwort ändern“ ein Formular. Du gibst
  dein aktuelles Passwort und zweimal das neue ein.
- **Passwort vergessen:** Auf der Anmeldeseite führt „Passwort vergessen?“ zu einem Formular
  für deine E-Mail-Adresse. Die Antwort ist für jede Adresse dieselbe: „Wenn die
  Adresse zu einem Konto gehört, ist eine Mail mit einem Link unterwegs.“ So verrät die
  Seite nicht, wer ein Konto hat. Der Link in der Mail gilt eine Stunde und nur einmal;
  er führt zu „Neues Passwort“, wo du das neue Passwort zweimal eingibst. Für eine Adresse gehen in 15 Minuten höchstens 5 Links
  hinaus; weitere Anforderungen zeigen denselben Satz, senden aber keine Mail.
  Kommt keine Mail an, prüfe die [Mail-Einstellungen](#mail).
- **Gesperrt:** Ein gesperrter Benutzer sieht nach der Anmeldung „Dein Konto ist
  gesperrt. Wende dich an den Verein.“

## Rechte und Rollen

Was du siehst und öffnen darfst, bestimmen Rechte. Rechte gibst du nicht einzeln, sondern
über Rollen: Eine Rolle bündelt Rechte, und ein Benutzer kann mehrere Rollen haben. Der
Administrator darf alles. Ein Benutzer ohne Rolle sieht das Dashboard mit der Begrüßung,
kann sein Passwort ändern, zwischen hell und dunkel wählen und sich abmelden.

- „Einstellungen und Module verwalten“ gehört zu den Seiten „Allgemein“ und „Module“.
  Wer Module hochladen darf, kann auf dem Server alles tun; das steht auch am Recht in
  der Rolle.
- „Benutzer und Rollen verwalten“ gehört zu den Seiten „Benutzer“ und „Rollen“.
- Module können weitere Rechte mitbringen; sie erscheinen in der Rolle, sobald das Modul
  eingeschaltet ist.

Menüeinträge ohne dein Recht siehst du nicht, und die Seite selbst zeigt dir „Für diese
Seite fehlt dir das Recht.“ „Einstellungen“ zeigt nur die Seiten, die du öffnen darfst:
mit „Benutzer und Rollen verwalten“ allein steht darunter nur „Rollen“. Darfst du keine
davon öffnen, fehlt „Einstellungen“ im Menü.

### Rollen

Der Menüeintrag „Einstellungen“ › „Rollen“ (Recht „Benutzer und Rollen verwalten“) öffnet die
Seite `/settings/roles`. Oben steht die Liste „Alle Rollen“, darunter legt „Neue Rolle“ mit
einem Namen und den angekreuzten Rechten eine Rolle an.

- **Ändern:** Ein Klick auf die Rolle öffnet sie. Name und Rechte änderst du und klickst
  „Speichern“.
- **Löschen:** „Rolle löschen“ fragt nach und nennt, wie viele Benutzer die Rolle haben.
  Mit der Rolle endet, was sie vergeben hat.
- **Vorstand:** Bei der Einrichtung entsteht die Rolle „Vorstand“ mit allen Rechten, die es
  dann gibt. Sie lässt sich ändern und löschen wie jede andere. Ein Recht, das später
  dazukommt, hakst du von Hand an.
- **Ausgeschaltete Module:** Das Recht eines ausgeschalteten Moduls wird nicht angeboten
  und wirkt nicht. Es bleibt aber in den Rollen, die es tragen, auch wenn du eine solche
  Rolle speicherst.

## Benutzer

Der Menüeintrag „Benutzer“ (Recht „Benutzer und Rollen verwalten“) öffnet die Seite `/users`.
Oben steht die Liste „Alle Benutzer“, zuerst der Administrator, dann die übrigen nach
E-Mail-Adresse; gesperrte sind mit „gesperrt“ markiert. Darunter legt „Benutzer anlegen“
mit einer E-Mail-Adresse einen Benutzer an. Ein Klick auf einen Benutzer öffnet seine Seite.

- **E-Mail-Adresse ändern:** Im Feld ändern und „Speichern“ klicken. Jede Adresse
  gibt es nur einmal.
- **Einladen:** Ein neuer Benutzer hat noch kein Passwort. „Einladung senden“ schickt ihm
  eine Mail mit einem Link, mit dem er sein Passwort setzt. Der Link gilt 7 Tage und nur
  einmal; du kannst die Einladung jederzeit noch einmal senden. Klappt der Versand nicht,
  steht oben der Grund; prüfe dann die [Mail-Einstellungen](#mail).
- **Sperren:** Der Schalter „Gesperrt“ sperrt den Benutzer oder hebt die Sperre auf.
  Ein gesperrter Benutzer kann sich nicht anmelden, und seine offenen Sitzungen enden.
- **Löschen:** „Benutzer löschen“ fragt nach; das Löschen lässt sich nicht rückgängig machen.
- **Rollen:** Auf der Seite des Benutzers kreuzt die Karte „Rollen“ an, welche Rollen er
  hat, und „Speichern“ übernimmt das. Gibt es noch keine Rolle, führt ein Link zu „Rollen anlegen“.
- **Administrator:** Er steht in der Liste ohne Link, eine eigene Seite hat er nicht. Seine
  E-Mail-Adresse ändert der Server-Betreuer mit dem
  [Befehl `app:admin:email`](../betrieb/befehle.md#appadminemail); sein Passwort
  ändert er selbst im Benutzermenü.

## Module

Im Menü öffnet „Einstellungen“ › „Module“ die Seite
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

Der Eintrag „Einstellungen“ › „Allgemein“ im Menü öffnet die Seite `/settings`. Jedes Thema hat dort
eine eigene Karte mit eigenem Knopf „Speichern“; er speichert nur diese Karte.
Oben steht dann „Die Einstellungen sind gespeichert.“ Ist etwas falsch, steht über den Feldern der Karte „Das hat nicht geklappt. Bitte prüfe
die markierten Felder.“ und am Feld der Grund. Auch Module können hier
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

