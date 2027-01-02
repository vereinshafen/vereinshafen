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
  „Allgemein“ (die Karten der Einstellungen, auch der Titel der Seite), „Rollen“, „Bereiche“ und „Module“, dazu die Seiten,
  die Module hier eintragen. Jeder sieht nur die Seiten, die er öffnen darf.
- Die Seite eines Benutzers, einer Rolle und eines Bereichs hat über dem Titel einen Link
  mit Pfeil zurück zur Liste („Benutzer“, „Rollen“, „Bereiche“).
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
  Kommt keine Mail an, frage den Betreuer des Servers; der Grund steht im Protokoll des Servers.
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
- „Benutzer und Rollen verwalten“ gehört zu den Seiten „Benutzer“ und „Rollen“. Wer es
  hat, kann sich jedes andere Recht geben; das steht auch am Recht in der Rolle.
- „Bereiche verwalten“ gehört zur Seite „Bereiche“ (siehe [Bereiche](#bereiche)).
- Module können weitere Rechte mitbringen; sie erscheinen in der Rolle, sobald das Modul
  eingeschaltet ist.
- In der Rolle stehen die Rechte in Gruppen mit einer Überschrift. Die Rechte des
  Kerns stehen zusammen unter „Verwaltung“, die Rechte eines Moduls unter dem Namen des
  Moduls.

**Überall oder in einem Bereich:** Eine Rolle gilt, wo sie vergeben wird: überall oder
nur in einem [Bereich](#bereiche). Die Rechte des Kerns wirken nur, wenn die Rolle überall
vergeben ist; darauf weist der Hinweis „Wirkt nur mit dem Bereich „Überall“.“
unter dem Recht hin. Ein Modul kann Rechte anbieten, die auch in einem einzelnen Bereich
gelten. Vergeben wird die Rolle auf der Seite des [Benutzers](#benutzer).

Menüeinträge ohne dein Recht siehst du nicht, und die Seite selbst zeigt dir „Für diese
Seite fehlt dir das Recht.“ „Einstellungen“ zeigt nur die Seiten, die du öffnen darfst:
mit „Benutzer und Rollen verwalten“ allein steht darunter nur „Rollen“. Darfst du keine
davon öffnen, fehlt „Einstellungen“ im Menü.

### Rollen

Der Menüeintrag „Einstellungen“ › „Rollen“ (Recht „Benutzer und Rollen verwalten“) öffnet die
Seite `/settings/roles`. Oben steht die Liste „Alle Rollen“, darunter legt „Neue Rolle“ mit
einem Namen, den angekreuzten Rechten und „Anlegen“ eine Rolle an.

- **Ändern:** Ein Klick auf die Rolle öffnet sie. Name und Rechte änderst du und klickst
  „Speichern“.
- **Löschen:** „Rolle löschen“ fragt nach und nennt, wie viele Benutzer die Rolle haben.
  Mit der Rolle endet, was sie vergeben hat. Verweist noch etwas auf die Rolle, etwa der
  Eintrag eines Moduls, steht oben „Die Rolle … kann nicht gelöscht werden, solange noch
  Einträge auf sie verweisen.“, und die Rolle bleibt.
- **Vorstand:** Bei der Einrichtung entsteht die Rolle „Vorstand“ mit allen Rechten, die es
  dann gibt. Sie lässt sich ändern und löschen wie jede andere. Ein Recht, das später
  dazukommt, hakst du von Hand an.
- **Ausgeschaltete Module:** Das Recht eines ausgeschalteten Moduls wird nicht angeboten
  und wirkt nicht. Es bleibt aber in den Rollen, die es tragen, auch wenn du eine solche
  Rolle speicherst.

## Benutzer

Der Menüeintrag „Benutzer“ (Recht „Benutzer und Rollen verwalten“) öffnet die Seite `/users`.
Oben steht die Liste „Alle Benutzer“, zuerst der Administrator, dann die übrigen nach
E-Mail-Adresse; gesperrte sind mit „gesperrt“ markiert. Darunter legt „Neuer Benutzer“
mit einer E-Mail-Adresse einen Benutzer an. Ein Klick auf einen Benutzer öffnet seine Seite.

- **E-Mail-Adresse ändern:** Im Feld ändern und „Speichern“ klicken. Jede Adresse
  gibt es nur einmal.
- **Einladen:** Ein neuer Benutzer hat noch kein Passwort. „Einladung senden“ schickt ihm
  eine Mail mit einem Link, mit dem er sein Passwort setzt. Der Link gilt 7 Tage und nur
  einmal; du kannst die Einladung jederzeit noch einmal senden. Klappt der Versand nicht,
  steht oben „Die Mail an <Adresse> wurde nicht verschickt; der Grund steht im Protokoll
  des Servers.“ Dann bitte den Betreuer des Servers, den Mailserver zu prüfen.
- **Sperren:** Der Schalter „Gesperrt“ sperrt den Benutzer oder hebt die Sperre auf.
  Ein gesperrter Benutzer kann sich nicht anmelden, und seine offenen Sitzungen enden.
- **Löschen:** „Benutzer löschen“ fragt nach; das Löschen lässt sich nicht rückgängig machen.
  Verweist noch etwas auf den Benutzer, steht oben „Der Benutzer … kann nicht gelöscht
  werden, solange noch Einträge auf ihn verweisen.“, und der Benutzer bleibt.
- **Rollen:** Die Karte „Rollen“ auf der Seite des Benutzers zeigt in einer Tabelle jede
  Rolle, die er hat, mit den Spalten „Rolle“ und „Bereich“; im Bereich steht „Überall“ oder
  der Bereich (ein archivierter Bereich trägt das Kennzeichen „archiviert“ wie in der Liste
  der Bereiche). „Entfernen“ nimmt die Zeile weg. Darunter vergibt das Formular eine Rolle:
  Du wählst die „Rolle“ (zuerst steht „Bitte wählen“), bei „Bereich“ „Überall“ oder einen
  Bereich, und klickst „Hinzufügen“. „Bereich“ bietet alle Bereiche an, die nicht
  archiviert sind. Dieselbe Rolle kann er in mehreren Bereichen haben, aber nicht zweimal im selben Bereich
  (oder zweimal überall): Dann steht „Diese Rolle ist für diesen Bereich schon vergeben.“ über
  dem Formular, und nichts ändert sich. Gibt es noch keine
  Rolle, steht dort nur ein Link zu „Rollen anlegen“.
  Beispiel: Die Jugendleiterin soll die Rechte eines Moduls nur für „Jugend“ haben. Lege
  eine Rolle „Jugendleitung“ mit diesen Rechten an, öffne ihre Seite, wähle die Rolle, bei
  „Bereich“ „Jugend“ und klicke „Hinzufügen“. Für andere Bereiche hat sie das Recht nicht.
- **Administrator:** Er steht in der Liste ohne Link, eine eigene Seite hat er nicht. Seine
  E-Mail-Adresse ändert der Server-Betreuer mit dem
  [Befehl `app:admin:email`](../betrieb/befehle.md#appadminemail); sein Passwort
  ändert er selbst im Benutzermenü.

## Bereiche

Ein Bereich ist ein Teil des Vereins, etwa „Jugend“. Rollen lassen sich für einen
Bereich vergeben, sodass ein Benutzer Rechte nur dort hat. Bei der Einrichtung entsteht der
Bereich „Verein“.

Der Menüeintrag „Einstellungen“ › „Bereiche“ (Recht „Bereiche verwalten“) öffnet die Seite
`/settings/areas`. Oben steht die Liste „Alle Bereiche“, darunter legt „Neuer Bereich“ mit
einem Namen und „Anlegen“ einen Bereich an.

- **Umbenennen:** Ein Klick auf den Bereich öffnet ihn. Den Namen änderst du und klickst
  „Speichern“.
- **Archivieren:** Auf der Seite des Bereichs schaltet „Archiviert“ ihn weg, etwa wenn es
  ihn nicht mehr gibt; ein Hinweis darunter sagt, dass er nicht mehr zur Auswahl steht und was zu ihm gehört, erhalten bleibt. Ein archivierter Bereich steht in der Liste als „archiviert“ und wird
  beim Vergeben von Rollen nicht mehr angeboten. Was schon vergeben ist, bleibt: Die Zeile
  steht weiter auf der Seite des Benutzers, mit dem Kennzeichen „archiviert“. Schaltest du „Archiviert“
  wieder aus, ist der Bereich wieder wie vorher.
- **Löschen:** Einen Bereich löschen kannst du nicht, nur archivieren.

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
