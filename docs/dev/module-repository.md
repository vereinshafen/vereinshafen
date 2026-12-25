# Ein Modul im eigenen Repository

Ein Modul muss nicht im Repository von Vereinshafen leben. Es kann ein
eigenes Repository haben, mit eigenen Tests und eigenen Releases. Das
Vorbild ist das Beispielmodul
[vereinshafen/module-example](https://github.com/vereinshafen/module-example):
Das Repository enthält das Modul selbst (`composer.json`, `src/`, `config/` und so weiter)
im Wurzelordner, dazu `tests/` und `.github/workflows/`. Wie ein Modul
aufgebaut ist, steht in [Module bauen](./modules).

## Lokal entwickeln

Das Modul bleibt in seinem eigenen Ordner mit seinem eigenen Repository. Du
kopierst es nicht in die Anwendung: Docker bindet den Ordner ein.

### Der Arbeitsordner

Lege einen Ordner an, in dem alles nebeneinander liegt, zum Beispiel
`vereinshafen-dev`: die Anwendung, die Homepage und jedes Modul, jedes mit
einem eigenen Repository und eigenen Planungsunterlagen.

```
vereinshafen-dev/
  vereinshafen/         die Anwendung
  vereinshafen.github.io/   die Homepage
  module-example/       ein Modul
```

```sh
mkdir vereinshafen-dev && cd vereinshafen-dev
git clone https://github.com/vereinshafen/vereinshafen.git
git clone https://github.com/vereinshafen/module-example.git
cd vereinshafen
cp .env.example .env
```

Bis zum ersten Release von Vereinshafen liegt die Anwendung im Zweig
`wcc/milestone-1` (`git clone -b wcc/milestone-1 ...`), und das Entwicklerhandbuch
dort.

Fülle in der neuen `.env` die leeren Werte aus (siehe „Einrichtung“ im
[Entwicklerhandbuch](./)) und nenne dort das Modul, das du bearbeitest:

```sh
VEREINSHAFEN_MODULE_DIR=../module-example
VEREINSHAFEN_MODULE_ID=example
```

`VEREINSHAFEN_MODULE_DIR` ist der Ordner des Moduls (von der Anwendung aus
gesehen), `VEREINSHAFEN_MODULE_ID` seine Id, also der Name, unter dem die
Anwendung es sieht. Es ist immer ein Modul auf einmal; für mehrere legst du
eine lokale Override-Datei an, die weitere Ordner einbindet.

Installiere dann die Abhängigkeiten der Anwendung:

```sh
docker compose -f compose.tools.yaml run --rm php composer install
```

### Tests und Prüfungen

Die Datei `compose.module.yaml` bindet den Ordner des Moduls als
`modules/<id>` in den Werkzeug-Container ein. Lege den Ordner vorher selbst
an, damit er dir gehört und nicht root:

```sh
mkdir -p modules/example
docker compose -f compose.tools.yaml -f compose.module.yaml run --rm php bin/phpunit modules/example/tests
```

Alle Befehle unter „Tests gegen die Anwendung“ laufen so, mit den zwei
`-f` vor `run`.

### Die lokale Installation

Mit `compose.module-dev.yaml` startet die Installation aus `compose.yaml` in der
Umgebung `dev` und sieht den Ordner des Moduls (nur lesend) unter
`/app/var/data/modules/<id>`:

```sh
docker compose -f compose.yaml -f compose.module-dev.yaml up -d
```

Öffne `http://localhost:8080`, richte die Installation ein und schalte das Modul
auf der Modulseite ein. Danach gilt:

- Eine geänderte Vorlage oder PHP-Klasse zeigt sich nach dem Neuladen der Seite.
- Ändert sich das Stylesheet des Moduls, zeigt es sich erst nach einer
  Übernahme oder einem Neustart (`docker compose restart app`).
- Ändert sich eine Datei nicht sichtbar, speichere sie noch einmal. Ein
  Editor, der in derselben Sekunde zweimal schreibt, kann eine Änderung
  verschlucken.
- Eine geänderte `version()` übernimmt die Anwendung von selbst beim
  nächsten Seitenaufruf; eine neue Migration ohne neue Version, sobald du
  die Modulseite öffnest oder die Installation neu startest.
- In der Umgebung `dev` hält die Anwendung ein Modul nicht an, während du
  Dateien speicherst, und ein Fehler beim Laden des Manifests erscheint als
  Fehlerseite statt als gesperrtes Modul.

- Das Produkt-Image enthält in `dev` weder den Profiler noch die
  Fehlervorschau unter `/_error`; beide gehören zu den Entwicklerdateien, die
  Image und Archiv weglassen.

Beenden: `docker compose -f compose.yaml -f compose.module-dev.yaml down`
(mit `-v` verschwinden auch die Daten).

## Tests gegen die Anwendung

Tests und Prüfungen nehmen den Ordner des Moduls als Pfad (mit `compose.module.yaml`, siehe oben):

```sh
docker compose -f compose.tools.yaml -f compose.module.yaml run --rm php bin/phpunit modules/example/tests
docker compose -f compose.tools.yaml -f compose.module.yaml run --rm php vendor/bin/php-cs-fixer check --diff modules/example
docker compose -f compose.tools.yaml -f compose.module.yaml run --rm php vendor/bin/phpstan analyse --no-progress --memory-limit=1G modules/example
```

Die Tests erben von `ModuleTestCase`, `MembersTestCase` oder
`SchemaContractTestCase` der Anwendung (Namensraum
`Vereinshafen\Core\Tests\Support`); `ModuleTestCase::install()` findet das Modul
in `modules/<id>`. Der Namensraum der Tests des Moduls (zum Beispiel
`Vereinshafen\Example\Tests`) steht in keiner Autoload-Zuordnung: PHPUnit lädt die
Testdateien selbst, aber eine Hilfsklasse in `tests/` lädt niemand. Lege Hilfen in
die Testklasse oder binde die Datei mit `require_once` ein.

`Vereinshafen\Core\Tests\Support\ExtensionPointCensus` zeigt einem Test, was die
laufende Anwendung von einem Modul sammelt, ohne dass du eine Liste pflegst:

```php
$census = new ExtensionPointCensus($kernel);   // $kernel: der Kernel des Tests
$census->taggedInterfaces();                    // Schnittstelle => Tags
$places = $census->modulePlaces('example');     // ModulePlaces
$places->publicRoutes; $places->sources;        // öffentliche Routen, Quellen anderer Server
$places->styles; $places->controllers;          // Stylesheets, Stimulus-Controller
```

`taggedInterfaces()` nimmt alle Schnittstellen der Anwendung, deren Services
ein Tag erhalten; `modulePlaces()` braucht den gestarteten Kernel der
Testumgebung mit dem installierten Modul (`ModuleTestCase::install()`).

Auf PostgreSQL und MariaDB prüfst du, indem du `DATABASE_URL` in der
Umgebung des Befehls setzt (siehe `.github/workflows/ci.yml` des
Beispielmoduls für die URL zu MariaDB).

Die CI des Beispielmoduls macht dasselbe bei jedem Push, bei jedem Pull
Request, auf Anfrage und einmal pro Woche: Sie wählt die neueste Version
`vX.Y.Z` von Vereinshafen (gibt es noch keine, den Zweig `wcc/milestone-1`),
checkt sie aus, legt das Modul nach `modules/example` und führt Tests auf
PostgreSQL und MariaDB sowie PHP-CS-Fixer und PHPStan aus. Beim manuellen Start
gibst du mit `app_ref` einen anderen Zweig oder Tag vor. GitHub kann den
wöchentlichen Lauf nach 60 Tagen ohne Aktivität abschalten. Kopiere die Datei und
ersetze `modules/example` durch `modules/<id>` deines Moduls; `APP_REPOSITORY`
bleibt, es nennt das Repository von Vereinshafen. In `release.yml` änderst du
den Namen des Archivs, den Ordner `example/` und die Datei deiner Modulklasse.

## Release

Ein Release entsteht aus einem Tag der Form `vX.Y.Z` (Workflow `release.yml`
des Beispielmoduls). Er läuft nur, wenn die Tests bestehen. Dann
baut er mit `git archive` ein ZIP `vereinshafen-example-X.Y.Z.zip`
mit einem Ordner `example` und hängt es an das GitHub-Release; die
Beschreibung stammt aus der Annotation des Tags. Den Stand des Tags schreibt er
als Version in `composer.json` und in `ExampleModule::version()` des Archivs;
im Repository müssen diese Werte nicht vor dem Tag angehoben werden.

Welche Dateien in das Archiv kommen, bestimmt `.gitattributes`: Die Zeilen
`export-ignore` lassen `.github`, `.gitattributes`, `.gitignore` und `tests`
weg. Git liest die Datei aus dem Stand des Tags; sie muss also schon darin
stehen.

Bringt dein Modul Bibliotheken mit (ein Ordner `vendor/`), reicht
`git archive` allein nicht: Der Ordner muss ins Archiv, denn eine Installation
hat kein Composer, das ihn anlegen könnte.
Das Beispielmodul hat keine Bibliotheken, deshalb hat sein Workflow keinen
Schritt dafür. Ergänze ihn so, auf dem Tag mit eingechecktem `composer.lock`:

```sh
git archive --format=tar --prefix=example/ "$TAG" | tar -x
composer install -d example --no-dev --optimize-autoloader
zip -qr example.zip example
```

Das ZIP enthält dann den Ordner samt `vendor/`.

## Installieren

Wer ein Release nutzt, lädt das ZIP von der Seite der Releases, entpackt es
und kopiert den Ordner `example` in den Modulordner der Installation:

```sh
unzip vereinshafen-example-1.0.0.zip
docker compose cp example app:/app/var/data/modules/example
```

Danach öffnet er „System > Module“; dort steht das Modul ausgeschaltet. Das
Betriebshandbuch beschreibt das Ersetzen einer Version, das Entfernen und die
Meldungen (siehe [Module](../operation/modules)).

::: warning Der Paketname ändert sich, die Kennung bleibt
Hat sich der Paketname eines Moduls geändert (zum Beispiel nach dem Umzug
in eine andere GitHub-Organisation), die Kennung aber nicht, entferne das alte Modul zuerst aus der Installation und
kopiere dann die umbenannte Version hinein. Sonst weist die Installation sie
mit der Meldung „The id … is already used by another module“ ab.
:::

## Hochladen und deinstallieren

Das ZIP des Releases lässt sich in „System > Module“ unverändert hochladen:
Es enthält den Ordner `example` mit `composer.json` und `vendor/`. Vereinshafen
entpackt es in einen Zwischenordner, liest `composer.json` und die
Manifest-Klasse und prüft `requires-core`; erst dann legt es den Ordner als
`modules/<Id>` ab. Ein ZIP, dessen Modul die Prüfung nicht besteht, wird mit
dem Grund abgewiesen. Ein Paket, das schon installiert ist, wird ersetzt wie
unter „Eine neue Version übernehmen“. Die Kennung eines Moduls darf nicht
einem anderen Paket gehören.

Beim Deinstallieren löscht Vereinshafen alles, was das Modul unter seiner
Kennung `<id>` angelegt hat. Halte dich deshalb an die Präfixe:

- Tabellen heißen `<id>__…` (auch die Versionstabelle der Migrationen),
- Rechte, Mailvorlagen, Einstellungen und Aufgaben haben Schlüssel, die mit
  `<id>.` beginnen,
- gespeicherte Dateien gehören dem Eigentümer `<id>`; Dateien, die an eine
  Mail im Mail-Protokoll hängen, bleiben.

Was außerhalb dieser Namen liegt, bleibt zurück. Dazu kommen die Ordner des
Pakets im Modulverzeichnis. Ein Modul, das eingeschaltet ist oder von einem
anderen gebraucht wird, lässt sich nicht deinstallieren.

## Passende Versionen angeben

Jedes Modul nennt in der `composer.json` unter `extra.vereinshafen` die
Versionen von Vereinshafen, zu denen es passt:

```json
"extra": {
    "vereinshafen": {
        "module": "Vereinshafen\\Example\\ExampleModule",
        "requires-core": "^0.1"
    }
}
```

`requires-core` ist eine Versionsbedingung wie in Composer. Gängige Fälle,
für die Entwicklungsstände `0.1.0-dev` und `0.1.0`:

| Bedingung | passt zu |
|---|---|
| `^0.1` (empfohlen), `~0.1.0`, `0.1.*` | `0.1.x`, nicht `0.2` |
| `~0.1` | alles unter 1.0, ab 0.1 |
| `>=0.1` | jede Version ab 0.1 |
| `^0.1 \|\| ^0.2` | `0.1.x` und `0.2.x` |
| `*` | jede Version |
| `0.1.0` | genau `0.1.0`, nicht `0.1.0-dev` |

Gib die Bedingung eng an, aber eher `^0.1` als eine einzelne Version:
Vor 1.0 ändert sich die Schnittstelle zwischen Minor-Versionen.
`~0.1` heißt „alles unter 1.0“ und ist selten gemeint.

Passt ein Modul nicht, lässt es sich nicht einschalten. Es steht als
„Fehlerhaft“ in der Liste, mit einer englischen Meldung wie „The module
fits Vereinshafen ^0.1, this is 0.2.0.“. Ohne `requires-core`, oder mit einer
Angabe, die keine Versionsbedingung ist, ist es ebenso fehlerhaft („The module
does not state which versions of Vereinshafen it fits“). Ein Update von
Vereinshafen schaltet ein laufendes Modul aus, das danach nicht mehr passt; seine Daten
bleiben. Die Tabellen eines solchen Moduls rührt weder das Update noch das
Einschalten an. Es kommt nicht von selbst zurück, auch wenn eine spätere Version
wieder passt: Die Administration schaltet es wieder ein.

## Eine neue Version übernehmen

Ersetzt jemand den Ordner eines laufenden Moduls durch eine neue Version,
nimmt die Anwendung sie von selbst auf: Sie hält das Modul an, prüft die neue
Version, führt ihre Migrationen aus und schaltet sie wieder ein. Auf der
Modulseite steht das Modul währenddessen als „Wird übernommen“ und hat
keinen Schalter. Die Übernahme läuft in einem eigenen PHP-Prozess
(`bin/module-takeover`). Ohne `proc_open` führt jede GET-Anfrage einen
Schritt aus und antwortet mit einer Weiterleitung auf die eigene Adresse;
auch der Cron-Aufruf führt sie in Schritten aus.

Die Anwendung hält ein laufendes Modul an, wenn

- `version()` der Manifest-Klasse eine andere Version nennt als die, die sie
  zuletzt übernommen hat,
- die `version` in der `composer.json` nicht zu der übernommenen passt,
- die Manifest-Klasse sich nicht laden lässt oder
- der Ordner nicht mehr der des übernommenen Pakets ist.

Halte deshalb `version()` und die `version` in der `composer.json` bei jeder
Veröffentlichung gleich; das Release des Beispielmoduls setzt beide aus dem
Tag. Die laufende Anwendung hält ein Modul nur wegen einer anderen Version,
einer nicht ladbaren Manifest-Klasse oder eines anderen Pakets an. Eine
Änderung, die die Version nicht ändert, wird erst übernommen, wenn die
Modulseite geöffnet wird oder `vereinshafen:update` läuft. Ein Modul, dessen
Ordner fehlt, wird nicht übernommen: Es steht als „Fehlt“ da, ohne Fehler
und ohne Mail.

Besteht eine Prüfung nicht (Startprüfung, Migration oder Assets), bleibt das
Modul „Fehlerhaft“ und aus; die Meldung steht auf der Modulseite, und der
Administrator bekommt eine Mail, einmal je Version. Alles andere läuft weiter.
Ändert sich der Ordner danach, versucht die Anwendung es von selbst noch
einmal; ein erneutes Einschalten ist nicht nötig.
