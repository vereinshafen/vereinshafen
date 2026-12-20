# Benutzerhandbuch

Für Vorstand und Kassenwart.

## Einrichtung

Beim ersten Aufruf zeigt Vereinshafen die Einrichtung. Trage den Namen des
Vereins sowie Benutzername, E-Mail-Adresse und Passwort (mindestens 12
Zeichen) der Administration ein und klicke auf „Einrichten“. Danach ist die
Einrichtung geschlossen.

## Anmelden

Auf der Anmeldeseite gibst du Benutzername oder E-Mail-Adresse und das
Passwort ein. Du landest auf der Übersicht mit dem Namen deines Vereins.

Nach fünf fehlgeschlagenen Versuchen innerhalb von 15 Minuten sperrt
Vereinshafen die Anmeldung zeitweise. Die Seite meldet „Zu viele
fehlgeschlagene Anmeldeversuche“ und nennt, wie viele Minuten du warten
musst. Warte so lange und versuche es dann noch einmal.

## Passwort ändern

Öffne das Kontomenü und wähle „Passwort ändern“. Gib das aktuelle Passwort
und zweimal das neue ein (mindestens 12 Zeichen) und klicke auf „Speichern“.

## Bereiche

Unter „System“ im Menü findest du „Bereiche“, die Gliederung des Vereins
(zum Beispiel Abteilungen). Die Liste lässt sich durchsuchen, nach Name
sortieren und seitenweise blättern. „Neuer Bereich“ legt einen an; der Name
ist Pflicht, höchstens 100 Zeichen lang und darf nicht doppelt vorkommen.
Ein Klick auf den Namen öffnet den Bereich zum Bearbeiten. „Archivieren“
nimmt einen Bereich aus dem Gebrauch, ohne ihn zu löschen; er bleibt in der
Liste als „archiviert“ und lässt sich mit „Wiederherstellen“ zurückholen.

## Rollen

Unter „System“ findest du auch „Rollen“. Eine Rolle fasst Rechte zusammen:
„Neue Rolle“ fragt nach einem Namen und zeigt für jedes vorhandene Recht ein
Kästchen. Solange keine Module Rechte mitbringen, steht dort „Es sind noch
keine Rechte vorhanden.“ Ein Klick auf den Namen einer Rolle in der Liste öffnet sie; dort änderst du Namen und Rechte und speicherst mit „Speichern“. Die Administration darf alles, auch ohne Rolle.

## Module

Unter „System“ findest du „Module“ (nur für die Administration). Ein Modul
bringt Seiten, Menüpunkte und Rechte mit. Jedes steht mit Namen,
Beschreibung und Zustand in der Liste: „Eingeschaltet“, „Ausgeschaltet“,
„Fehlerhaft“, „Fehlt“ oder „Pausiert“. Ein Schalter schaltet es ein oder
aus; das dauert einige Sekunden, die Seite zeigt dabei, dass sie arbeitet,
und lädt dann neu. Ein ausgeschaltetes Modul zeigt nichts, behält aber seine
Daten.

Ein neues Modul legt die Person an, die die Installation betreibt (siehe das
Betriebshandbuch); es steht danach ausgeschaltet in der Liste. Ist ein
Modul „Fehlerhaft“, steht der Grund in der Zeile; das Modul bleibt aus und
alles andere läuft weiter. Die Meldung ist technisch und englisch; gib sie
der Person weiter, die die Installation betreibt. Hat sich der Ordner eines
laufenden Moduls geändert, steht „Der Ordner wurde geändert.“ in der Zeile;
„Übernehmen“ nimmt die neue Version in Betrieb. Braucht ein Modul ein
anderes, sagt die Seite, welches du zuerst einschalten musst.

## Mail

Unter „System“ öffnet „Mail“ die Liste aller Mails, die Vereinshafen
verschickt hat oder noch verschicken wird, die neueste zuerst (nur für die
Administration). Jede Zeile zeigt Empfänger, Betreff, Status und Zeitpunkt;
ein Klick öffnet die Mail mit ihrem Text. Der Status ist „wartet“, „wird
gesendet“, „gesendet“ oder „fehlgeschlagen“. Mails werden nicht automatisch
gelöscht. Gesendet werden sie mit dem nächsten Durchlauf der Hintergrundarbeit,
also meist innerhalb einer Minute.

### Mail-Einstellungen

Damit Mails den Server verlassen, trägst du unter „Mail“ > „Mail-Einstellungen“
Server, Port, Verschlüsselung (keine, STARTTLS oder TLS), Benutzername,
Passwort sowie Absenderadresse und Absendername ein und klickst auf
„Speichern“. Lässt du das Passwortfeld leer, bleibt das gespeicherte
Passwort; entfernst du den Benutzernamen, wird auch das Passwort gelöscht.
Ist das Passwort nicht mehr lesbar (nach einer Änderung von `APP_SECRET`, siehe
Betriebshandbuch), gib es neu ein.

Darunter sendest du mit „Testmail senden“ eine Mail an eine Adresse
(vorbelegt mit der der Administration). Sie geht sofort hinaus, und die Seite
sagt, ob sie gesendet wurde oder warum nicht. Fehlen die Einstellungen,
bleibt die Testmail aus.

### Fehlgeschlagene Mails

Gibt es fehlgeschlagene Mails, zeigt die Liste oben einen Hinweis, der zur
Liste „Fehlgeschlagene Mails“ führt. Dort steht der Grund, meist die Meldung
des Mail-Servers auf Englisch. Beheben kannst du die Ursache in den
Einstellungen; danach sendet „Erneut senden“ eine Mail noch einmal und „Alle
erneut senden“ alle auf einmal. Beides geht mit dem nächsten Durchlauf hinaus.

War der Versand unterbrochen, steht eine Mail nach 10 Minuten als „unklar“
in der Liste, mit dem Hinweis, dass sie möglicherweise angekommen ist. Sie
wird nur auf Wunsch und einzeln erneut gesendet.

### Vorlagen

„Mail-Vorlagen“ zeigt die Texte, die Vereinshafen und seine Module
verschicken, mit dem Namen und dem Modul, zu dem sie gehören. Ein Klick auf
den Namen öffnet die Vorlage: Betreff und Text lassen sich ändern. Die
Platzhalter der Vorlage stehen unter dem Textfeld, in doppelten geschweiften
Klammern, zum Beispiel `{{club_name}}`. Ein Text mit einem unbekannten
Platzhalter lässt sich nicht speichern; die Seite nennt ihn. Eine geänderte
Vorlage steht als „angepasst“ in der Liste. „Zurücksetzen“ fragt nach und
stellt danach den mitgelieferten Text wieder her. Schaltest du ein Modul
aus, verschwinden seine Vorlagen aus der Liste; deine Änderungen sind wieder
da, sobald du es einschaltest.

## Abmelden

Öffne das Kontomenü („Kontomenü öffnen“) und wähle „Abmelden“. Nach zwei
Stunden ohne Aktivität wirst du automatisch abgemeldet.
