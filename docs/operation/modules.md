# Module

Ein Modul erweitert Vereinshafen um Seiten, Menüpunkte, Rechte und eigene
Tabellen. Ein Modul ist ein Ordner. Composer, ein Installationsbefehl oder
ein Neustart sind nicht nötig.

::: warning Ein Modul ist vertrauenswürdiger Code
Ein eingeschaltetes Modul läuft mit allen Rechten der Anwendung: Es liest
und ändert die Datenbank und die Dateien. Nimm nur Module aus Quellen, denen
du traust. Die Startprüfung unten findet Fehler, keine Bösartigkeit.
:::

## Ein Modul hinzufügen

Kopiere den Ordner des Moduls in das Modulverzeichnis des laufenden
Containers, mit Docker:

```sh
docker compose cp mein-modul app:/app/var/data/modules/mein-modul
```

Öffne dann unter „System > Module“ die Modulseite (nur für die
Administration). Beim Öffnen sieht Vereinshafen nach neuen, geänderten und
entfernten Ordnern. Das neue Modul steht dort als „Ausgeschaltet“; ein
Schalter schaltet es ein. Das Modulverzeichnis liegt im Volume `app-data` und
überlebt ein Erneuern des Containers. Ohne Docker ist es der Ordner
`modules/` im Datenverzeichnis (`VEREINSHAFEN_DATA_DIR`, Standard `var/data`).

Die kopierten Dateien müssen für den Webserver lesbar sein. `docker compose
cp` übernimmt den Benutzer des Rechners; prüfe bei einer Fehlermeldung die
Dateirechte.

Daneben gibt es mitgelieferte Module im Ordner `modules/` der Anwendung. Sie
sind Teil des Images. Hat ein Ordner im Datenverzeichnis denselben
Paketnamen oder dieselbe Modul-Id wie ein mitgeliefertes Modul, gilt das
mitgelieferte, und der Ordner steht als „Nicht verwendet“ in der Liste.

Liegt dasselbe Paket zweimal im Modulverzeichnis (zwei Ordner mit
verschiedenen Namen), gilt die Kopie, aus der Vereinshafen das Modul zuletzt
übernommen hat. Die andere steht als „Nicht verwendet“ mit „The package … is
there twice.“ in der Liste. Gibt es noch keine Aufnahme, gilt der Ordner, der
alphabetisch zuerst kommt. Willst du zur anderen Kopie wechseln, lösche die
gültige (Befehl unter „Ein Modul ersetzen oder entfernen“) und öffne die
Modulseite. Die andere Kopie wird dann übernommen wie ein geänderter
Ordner (siehe unten).

## Mitgelieferte Module

Das Image bringt das Modul „Mitglieder“ (Id `members`) mit. Es steht nach
der Installation ausgeschaltet in der Liste unter „System > Module“; die
Administration schaltet es dort ein (oder mit `vereinshafen:module:enable
members`). Beim Einschalten legt Vereinshafen seine Tabellen `members__*` an;
ausgeschaltet behält es sie samt Daten. Es bringt die Rechte „Mitglieder
ansehen“ (`members.read`) und „Mitglieder bearbeiten“ (`members.write`) mit,
die du in Rollen vergibst, und braucht kein anderes Modul. Siehe das
Benutzerhandbuch, Abschnitt „Mitglieder“.

Das Modul „Serienmail“ (Id `mass_mail`) ist ebenfalls mitgeliefert und
zunächst ausgeschaltet. Es **braucht das Modul `members`**: Schalte es zuerst ein; solange es fehlt oder
aus ist, lässt sich „Serienmail“ nicht einschalten. Beim Einschalten legt es die Tabellen `mass_mail__*` an. Sein
Recht „Serienmails senden“ (`mass_mail.send`) vergibst du in einer Rolle.
Serienmails gehen über die normale Mail-Warteschlange: Ein Durchlauf von
`vereinshafen:cron` sendet etwa 850 Mails, der Rest folgt im nächsten
Durchlauf (jede Minute); die Mail-Einstellungen müssen stimmen. Siehe das
Benutzerhandbuch, Abschnitt „Serienmail“.

## Die Modulseite

Jedes Modul hat eine Zeile mit Namen, Beschreibung, Version und einem
Zustand:

| Zustand | Bedeutung |
|---------|-----------|
| Eingeschaltet | Das Modul läuft: Seiten, Menüpunkte und Rechte sind da. |
| Ausgeschaltet | Es zeigt nichts. Seine Daten bleiben erhalten. |
| Fehlerhaft | Die Startprüfung ist fehlgeschlagen oder ein Update hat das Modul ausgeschaltet. Die Meldung steht in der Zeile. |
| Fehlt | Der Ordner ist nicht mehr da. |
| Pausiert | Ein Modul, das dieses braucht, läuft nicht. |

Ein Schalter schaltet ein oder aus (ohne JavaScript eine Schaltfläche
„Einschalten“ oder „Ausschalten“). Beim Einschalten läuft in dieser
Reihenfolge: den Ordner übernehmen, die Startprüfung, die Migrationen der
Tabellen des Moduls, im Produktivbetrieb das Kompilieren der Assets (nur bei
einem Ordner `assets/`) und schließlich das Speichern des Zustands. Das
dauert einige Sekunden und läuft in einem eigenen PHP-Prozess (höchstens 60
Sekunden); die laufende Anwendung wird nicht unterbrochen. Schlägt ein
Schritt fehl, bleibt der bisherige Stand bestehen, das Modul steht als
„Fehlerhaft“ mit der Meldung in der Liste, und alles andere läuft weiter.
Behebe die Ursache und schalte das Modul erneut ein.

Liegt die Ursache in einem anderen Modul, das mit einem geänderten Ordner auf
„Übernehmen“ wartet (auch in einem, das dieses Modul braucht), und ist dessen
neuer Ordner kaputt, wird das Modul nicht als „Fehlerhaft“ markiert. Die Seite
meldet stattdessen „Name wurde nicht eingeschaltet. Übernimm oder repariere
zuerst: Name des wartenden Moduls.“ Übernimm den wartenden Ordner oder bring ihn in Ordnung
und schalte dann erneut ein. Ist das Modul selbst kaputt, wird es wie
bisher „Fehlerhaft“.

Braucht ein Modul ein anderes („Braucht: …“), nennt die Seite die Module,
die du zuerst einschalten musst („Schalte zuerst ein: …“) oder umgekehrt
zuerst ausschalten musst. Ein Ausschalten behält die Daten des Moduls; es
gibt noch keinen Befehl, der ein Modul deinstalliert oder seine Tabellen
löscht.

## Ein Modul ersetzen oder entfernen

Ersetze eine Version, indem du den alten Ordner löschst und den neuen
kopierst. Ohne das Löschen landet der neue Ordner im alten. Das Löschen
braucht den Benutzer `root`, weil die kopierten Dateien dem Benutzer des
Rechners gehören:

```sh
docker compose exec -u root app rm -r /app/var/data/modules/mein-modul
docker compose cp mein-modul app:/app/var/data/modules/mein-modul
```

Öffne danach die Modulseite:

- Ist das Modul ausgeschaltet, wird die neue Version sofort übernommen.
- Läuft es, ändert sich nichts, bis du auf „Übernehmen“ klickst; die Zeile
  zeigt bis dahin „Der Ordner wurde geändert.“ „Übernehmen“ schaltet das
  Modul erneut ein und führt damit Startprüfung und Migrationen aus.
  `vereinshafen:update` übernimmt es beim nächsten Start.
- Benennst du den Ordner um oder wechselst du zu einer anderen Kopie, wird
  der Ordner an neuer Stelle gefunden, aber nicht still benutzt: Ein
  laufendes Modul steht als „Pausiert“ mit „Der Ordner ist wieder da.“ in der
  Liste und läuft nicht, bis du auf „Übernehmen“ klickst oder
  `vereinshafen:update` läuft. Ein ausgeschaltetes Modul zieht beim Öffnen
  der Seite um.
- Löschst du den Ordner nur, steht das Modul als „Fehlt“ in der Liste und läuft
  nicht mehr. Kommt der Ordner zurück („Der Ordner ist wieder da.“), bringt
  „Übernehmen“ es in den früheren Zustand zurück.

## Nicht verwendete Ordner

Ein Ordner, der kein Modul ist, steht mit seinem Schlüssel und dem Grund
unter „Nicht verwendet“ und hat keinen Schalter: eine Kopie eines
mitgelieferten Moduls, zwei Kopien desselben Pakets, keine `composer.json`,
ungültiges JSON, keine Manifest-Klasse oder eine ungültige Id. Ein halb
kopierter Ordner wird nach dem nächsten Öffnen der Seite erneut gelesen;
ein unverändert fehlerhafter wird nicht erneut gelesen. Die Ordner stören
die anderen Module nicht.

## Befehle kennen einen neuen Ordner erst später

Die Konsolenbefehle (`vereinshafen:module:list`, `:enable`, `:disable`)
sehen einen neu kopierten Ordner erst, nachdem die Modulseite geöffnet oder
`vereinshafen:update` gelaufen ist. Beide nehmen die Ordner auf. Siehe
[Befehle](./commands).

## Bringt ein Modul eigene Bibliotheken mit?

Ein kopiertes Modul kann einen eigenen Ordner `vendor/` mitbringen; er wird
nur geladen, solange das Modul eingeschaltet, nicht fehlerhaft und
vorhanden ist. Das Image enthält weder Composer noch `git` oder `unzip`:
Das Modul muss fertig gebaut kommen. Bibliotheken, die auch die Anwendung
hat, nimmt sie in ihrer eigenen Version. Ein Modul, das etwas braucht, das
ihre Version nicht kann, ist nach dem Einschalten „Fehlerhaft“.

## Abgesicherter Modus

Stürzt ein eingeschaltetes Modul den Start der Anwendung ab, setze in `.env`
`VEREINSHAFEN_SAFE_MODE=1` und führe `docker compose up -d` aus (ein
`docker compose restart` übernimmt die Einstellung nicht). Die Anwendung läuft dann ohne
jedes Modul, die Modulseite warnt, und die Schalter ändern die Einstellung,
die erst wirkt, wenn der Modus endet. Schalte das fehlerhafte Modul aus
(Modulseite oder `vereinshafen:module:disable <id>`), entferne die Variable
und führe `docker compose up -d` erneut aus.

## Was die Startprüfung findet

Vor dem Einschalten und nach jedem Update läuft die Startprüfung: Start der
Anwendung mit dem Modul, Prüfung des Containers, Aufwärmen des Caches, Prüfung
der Controller, des Doctrine-Mappings und der Templates des Moduls. Dazu
prüft sie die Präfixe: Rechte `<id>.`, Tabellen `<id>__`
und Routennamen `<id>_` beginnen mit der Id des Moduls. Nicht gefunden werden unbelegte
Umgebungsvariablen, ein fehlendes Eltern-Template und ein unbekannter
Routenname in einem Template. Läuft ein solches Modul nicht, hilft der
abgesicherte Modus.
