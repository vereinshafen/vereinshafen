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

Öffne dann unter „System > Module“ die Modulseite (für die
Administration und Mitglieder mit dem Recht „Module und Schalter verwalten“). Beim Öffnen sieht Vereinshafen nach neuen, geänderten und
entfernten Ordnern. Das neue Modul steht dort als „Ausgeschaltet“; ein
Schalter schaltet es ein. Das Modulverzeichnis liegt im Volume `app-data` und
überlebt ein Erneuern des Containers. Ohne Docker ist es der Ordner
`modules/` im Datenverzeichnis (`VEREINSHAFEN_DATA_DIR`, Standard `var/data`).

Stammt das Modul aus einem Release (ein ZIP-Archiv), entpackst du es zuerst
und kopierst den darin liegenden Ordner:

```sh
unzip vereinshafen-example-1.0.0.zip
docker compose cp example app:/app/var/data/modules/example
```

Die kopierten Dateien müssen für den Webserver lesbar sein. `docker compose
cp` übernimmt den Benutzer des Rechners; prüfe bei einer Fehlermeldung die
Dateirechte.

Daneben gibt es Kernmodule im Ordner `core-modules/` der Anwendung. Sie sind
Teil des Images (siehe „Kernmodule“). Hat ein Ordner im Datenverzeichnis
denselben Paketnamen oder dieselbe Modul-Id wie ein Kernmodul, gilt das
Kernmodul, und der Ordner steht als „Nicht verwendet“ in der Liste.

Liegt dasselbe Paket zweimal im Modulverzeichnis (zwei Ordner mit
verschiedenen Namen), gilt die Kopie, aus der Vereinshafen das Modul zuletzt
übernommen hat. Die andere steht als „Nicht verwendet“ mit „The package … is
there twice.“ in der Liste. Gibt es noch keine Aufnahme, gilt der Ordner, der
alphabetisch zuerst kommt. Willst du zur anderen Kopie wechseln, lösche die
gültige (Befehl unter „Ein Modul ersetzen oder entfernen“) und öffne die
Modulseite. Die andere Kopie wird dann übernommen wie ein geänderter
Ordner (siehe unten).

## Ein Modul hochladen

Ohne Kommandozeile lädst du ein Modul als ZIP-Archiv hoch: Öffne „System >
Module“, wähle unter „Modul hochladen“ das Archiv und klicke „Hochladen“. Das
ZIP eines Releases lässt sich unverändert hochladen. Die Karte nennt die
Größe, bis zu der der Server eine Datei annimmt („Höchstens … MB.“); sie
folgt den PHP-Einstellungen `upload_max_filesize` und `post_max_size` des
Servers. Ist das Archiv größer, ändere diese Einstellungen oder kopiere den
Ordner wie oben. Der Upload braucht dasselbe Recht wie die Schalter („Module
und Schalter verwalten“) und geht auch im abgesicherten Modus. Einen Befehl
dafür gibt es nicht.

Schon das Hochladen führt Code des Moduls auf dem Server aus: Vereinshafen
liest die Angaben des Moduls (Name, Version, Voraussetzungen), indem es dessen
Hauptklasse lädt, auch bei einem Archiv, das danach abgewiesen wird. Lade nur
Module hoch, denen du traust, und vergib das Recht „Module und Schalter
verwalten“ nur an Menschen, denen du die Administration anvertraust.

Das Archiv enthält genau ein Modul: entweder einen Ordner mit der Datei
`composer.json` darin (so baut das Release es) oder die Dateien des Moduls
direkt im Archiv. Vereinshafen entpackt das Archiv zuerst in einen
Zwischenordner im Datenverzeichnis, prüft es und legt den Ordner erst dann
als `modules/<Id>` ab. Wird das Archiv abgewiesen, steht der Grund auf der
Karte, und auf dem Server ändert sich nichts. Abgewiesen wird ein Archiv,

- das kein ZIP ist oder mehr als ein Modul enthält,
- dessen Module keine lesbare `composer.json` hat (kein gültiges JSON, kein
  Paketname, nicht der Typ `vereinshafen-module`, keine Modulklasse) oder
  dessen Modulklasse sich nicht lesen lässt,
- dessen Modul nicht zur laufenden Version passt (`requires-core`, siehe
  oben) oder keine Versionen nennt,
- dessen Kennung ungültig oder für die Anwendung reserviert ist, einem
  Kernmodul gehört oder schon von einem anderen Paket verwendet wird,
- mit unzulässigen Pfaden (`..`, absolute Pfade, `\`, Laufwerksbuchstaben,
  Symlinks),
- das entpackt größer als 200 MB ist oder mehr als 20.000 Dateien enthält.

Dateien von macOS (`__MACOSX/`, `._*`, `.DS_Store`) ignoriert Vereinshafen.

Ein neues Modul steht danach ausgeschaltet in der Liste („… ist hochgeladen
und ausgeschaltet.“); ein Schalter schaltet es ein. Hat die Installation das
Paket schon, ersetzt der Upload es (wie „Ein Modul ersetzen oder entfernen“):
Ein ausgeschaltetes Modul bleibt aus, ein laufendes wird übernommen und
steht kurz als „Wird übernommen“ da. Das Archiv darf auch eine ältere Version
enthalten. Vereinshafen macht Migrationen der neueren Version nicht
rückgängig; spiele bei Bedarf eine Sicherung ein.

## Ein Modul deinstallieren

Neben jedem Modul, das ausgeschaltet, fehlerhaft oder „Fehlt“ ist, steht
„Deinstallieren“. Es öffnet eine Seite, die auflistet, was gelöscht wird:
die Tabellen des Moduls (mit Namen), die Zahl der vergebenen Rechte, der
angepassten Mailvorlagen, der Einstellungen und der gespeicherten Dateien
sowie die Ordner im Modulverzeichnis. Erst „Deinstallieren“ auf dieser Seite
löscht sie, und das lässt sich nicht rückgängig machen. Mit dem Modul
verschwinden auch die Einträge zu seinen Aufgaben. Dateien, die an eine
bereits versandte Mail im Mail-Protokoll hängen, bleiben; das Mail-Protokoll
und bestehende Sicherungen bleiben unverändert, aus einer Sicherung holst du
ein Modul samt Daten zurück.

Das Angebot fehlt für eingeschaltete, pausierte und gerade übernommene Module
sowie für ein Modul, das ein anderes installiertes Modul braucht; deinstalliere
dieses zuerst. Kernmodule lassen sich nicht deinstallieren. Wird der Vorgang
unterbrochen, öffne die Seite und deinstalliere noch einmal; es wird
fertig, was fehlt. Das Modul lässt sich danach neu hochladen oder kopieren.

## Ein Modul, das nicht zur Version passt

Jedes Modul nennt in seiner `composer.json` die Versionen von Vereinshafen,
zu denen es passt (`requires-core`). Passt die laufende Version nicht, steht
das Modul beim Öffnen der Modulseite als „Fehlerhaft“ in der Liste, mit einer
englischen Meldung, die die Versionen des Moduls und die laufende Version
nennt. Es lässt sich nicht einschalten. Das gilt auch, wenn
die Angabe fehlt oder keine Versionsbedingung ist. Die Tabellen und Daten des
Moduls bleiben unberührt.

Ein Update von Vereinshafen prüft jedes kopierte Modul erneut. Ein
laufendes Modul, das danach nicht mehr passt, schaltet es aus; `vereinshafen:update`
schreibt dazu eine Zeile mit der Meldung. Das Modul kommt nicht von selbst
zurück, auch wenn eine spätere Version von Vereinshafen wieder zu ihm passt:
Schalte es dann selbst ein. Ersetze es sonst durch eine neuere Version des
Moduls. Ein Ordner, den diese Version gar nicht lesen kann, steht unter
„Nicht verwendet“ mit der Version als Grund.

Ein Modul, das vor dieser Version kopiert wurde und nichts über die
Versionen sagt, schaltet das nächste Update aus, bis sein Autor die Angabe
ergänzt.

## Kernmodule

Die Module „Mitglieder“ (Id `members`), „Serienmail“ (Id `mass_mail`),
„Finanzen“ (Id `finance`) und „Anmeldung“ (Id `login`) gehören zur Anwendung und liegen im Ordner `core-modules/` des Images. Sie
sind immer eingeschaltet: Es gibt keinen Schalter, und sie stehen nicht in
der Liste unter „System > Module“. In einer frischen Installation ist die
Liste deshalb leer. Beim ersten Start und bei jedem Update legt
`vereinshafen:update` ihre Tabellen `members__*`, `mass_mail__*`,
`finance__*` und `login__*` an und führt ihre Migrationen aus; ein Einschalten ist nicht nötig.

Die Befehle `vereinshafen:module:enable` und `:disable` lehnen ihre Ids mit
einer englischen Meldung ab (`"Mitglieder" belongs to the application and is
always on.`); es ändert sich nichts. Ein kopiertes Modul, das `members`
braucht, zeigt weiter „Braucht: Mitglieder“ und lässt sich einschalten, da
das Kernmodul immer läuft.
Kopierst du einen Ordner mit der Id oder dem Paketnamen eines Kernmoduls in
das Modulverzeichnis, steht er als „Nicht verwendet“ in der Liste.

Die Rechte „Mitglieder ansehen“ (`members.read`), „Mitglieder bearbeiten“
(`members.write`), „Serienmails senden“ (`mass_mail.send`), „Finanzen ansehen“
(`finance.read`), „Buchungen erfassen“ (`finance.book`) und „Konten und
Kategorien einrichten“ (`finance.configure`) vergibst du in Rollen; die beiden
ersten der Finanzen gelten auf Wunsch nur für einzelne Bereiche. Serienmails gehen über die normale Mail-Warteschlange: Ein Durchlauf
von `vereinshafen:cron` sendet etwa 850 Mails, der Rest folgt im nächsten
Durchlauf (jede Minute); die Mail-Einstellungen müssen stimmen. Siehe das
Benutzerhandbuch, Abschnitte „Mitglieder“, „Serienmail“ und „Finanzen“.

Läuft ein Kernmodul nicht (unlesbarer Ordner, Fehler beim Start oder beim
Anlegen der Tabellen), bricht `vereinshafen:update` mit einer Meldung ab, die
das Modul nennt. In Docker startet die Anwendung dann nicht, bis die Ursache
behoben ist; anders als ein kopiertes Modul wird ein Kernmodul nie
ausgeschaltet. Ein fehlerhaftes kopiertes Modul wird weiter nur
ausgeschaltet.

::: warning Gelöschte Mitglieder in Kopien
Beim Löschen eines Mitglieds entfernt Vereinshafen seine Daten aus der
Datenbank. Exportierte Listen und Sicherungen der Datenbank, die vorher
entstanden sind, enthalten das Mitglied weiter, bis du sie selbst löschst.
:::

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
| Wird übernommen | Eine neue Version des Ordners wird gerade geprüft und eingerichtet. Der Schalter ist gesperrt, bis es fertig ist. |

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

Braucht ein Modul ein anderes („Braucht: …“), nennt die Seite die Module,
die du zuerst einschalten musst („Schalte zuerst ein: …“) oder umgekehrt
zuerst ausschalten musst. Ein Ausschalten behält die Daten des Moduls. Wie du ein Modul samt
seinen Daten entfernst, steht unter „Ein Modul deinstallieren“.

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
- Läuft es, übernimmt die Anwendung die neue Version von selbst, schon mit
  der nächsten Anfrage irgendeines Besuchers; du musst die Modulseite nicht
  öffnen. Das Modul
  steht als „Wird übernommen“ in der Liste, ohne Schalter, bis Startprüfung
  und Migrationen durch sind, und läuft dann wieder. Schlägt die Übernahme
  fehl, steht es als „Fehlerhaft“ mit der Meldung da, und du bekommst eine
  Mail, einmal je Version; ändere den Ordner, dann versucht die Anwendung es
  noch einmal.
- Benennst du den Ordner um oder wechselst du zu einer anderen Kopie, wird
  er ebenso übernommen. Ein ausgeschaltetes Modul zieht beim Öffnen der Seite
  um.
- Löschst du den Ordner zuerst (wie oben), steht das Modul als „Fehlt“ da,
  bis der neue Ordner kopiert ist; ohne Fehler und ohne Mail. Löschst du ihn nur, steht das Modul als „Fehlt“ in der Liste und läuft
  nicht mehr. Kommt der Ordner zurück, übernimmt die Anwendung ihn wieder und
  schaltet das Modul wieder ein.

## Nicht verwendete Ordner

Ein Ordner, der kein Modul ist, steht mit seinem Schlüssel und dem Grund
unter „Nicht verwendet“ und hat keinen Schalter: eine Kopie eines
Kernmoduls, zwei Kopien desselben Pakets, keine `composer.json`,
ungültiges JSON, keine Manifest-Klasse oder eine ungültige Id. Ein halb
kopierter Ordner wird nach dem nächsten Öffnen der Seite erneut gelesen;
ein unverändert fehlerhafter wird nicht erneut gelesen. Die Ordner stören
die anderen Module nicht.

## Schalten ohne eigenen PHP-Prozess

Kann der Webspace keinen PHP-Prozess starten (`proc_open` ist gesperrt),
läuft der Schalter in Schritten in der Seite: Sie zeigt „Der Schalter wird
umgelegt. Lasse diese Seite geöffnet.“ und „Weiter“, falls sie nicht von
selbst weitergeht. Das Ergebnis ist dasselbe wie sonst.

Ebenso läuft die Übernahme einer neuen Version eines laufenden Moduls ohne
`proc_open`: Jede GET-Anfrage führt einen Schritt aus und antwortet mit einer
Weiterleitung auf die eigene Adresse, bis sie fertig ist. Auch der Aufruf der
Adresse für die Hintergrundarbeit führt sie schrittweise aus.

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
`docker compose restart` übernimmt die Einstellung nicht). Die Anwendung läuft dann nur mit den Kernmodulen, die Modulseite warnt, und die Schalter ändern die Einstellung,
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
abgesicherte Modus; ohne Zugang zu `.env` die Datei `disable-module` unter
[Notfälle](./emergency).
