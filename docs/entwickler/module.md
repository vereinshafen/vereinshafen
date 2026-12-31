# Module entwickeln

Ein Modul erweitert Vereinshafen um Seiten, Tabellen und Skripte. Es liegt in
einem eigenen Repository.

> Die Modulschnittstelle kann sich vor Version 1.0 noch ändern. Ein Modul
> kann nach einer neuen Version des Kerns Anpassungen brauchen.

## Entwicklung einrichten

Du brauchst nur Git und Docker mit Compose. Alle Befehle laufen im Container:

```bash
docker compose -f compose.tools.yaml run --rm php composer install
docker compose -f compose.tools.yaml run --rm php composer test
docker compose -f compose.tools.yaml run --rm php composer lint
```

`scripts/ci` führt aus, was auch GitHub prüft: Linter, Tests, Paketprüfung
(`composer audit`, `importmap:audit`) und den Bau des Images. `scripts/e2e` startet
die Anwendung und lässt die Browser-Tests laufen (nur lokal).

## Aufbau eines Moduls

```
module-example/
  composer.json
  config/services.yaml
  assets/controllers/example/
  migrations/
  src/ExampleModule.php
  templates/
  translations/example.de.yaml
```

Die `composer.json` nennt die Kennung und die Bundle-Klasse:

```json
{
    "name": "vereinshafen/module-example",
    "type": "vereinshafen-module",
    "version": "1.0.0",
    "description": "Ein Beispiel",
    "require": { "vereinshafen/vereinshafen": "^0.1" },
    "autoload": { "psr-4": { "Vereinshafen\\Example\\": "src/" } },
    "extra": {
        "vereinshafen": {
            "id": "example",
            "bundle": "Vereinshafen\\Example\\ExampleModule"
        }
    }
}
```

Die Bundle-Klasse erweitert Symfonys `AbstractBundle`:

```php
final class ExampleModule extends AbstractBundle
{
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import('../config/services.yaml');
    }
}
```

Der Kern registriert alles Weitere selbst, das Modul schreibt dafür keine
Konfiguration:

- Klassen aus den `psr-4`-Angaben der `composer.json`.
- Migrationen aus `migrations/` im Namensraum des ersten PSR-4-Präfixes plus
  `Migrations`, hier `Vereinshafen\Example\Migrations`. Datei und Klasse heißen
  `Version<Zeitstempel>_<Inhalt>`, eine Änderung je Migration.
  `doctrine:migrations:generate` schreibt nur `Version<Zeitstempel>`; den Namen
  hängst du vor dem ersten Lauf an und änderst ihn nie mehr. Offene Migrationen laufen
  bei der ersten Anfrage nach einer Änderung.
- `assets/` unter der Adresse `modules/<id>/`; Stimulus-Controller in
  `assets/controllers/<id>/` heißen `<id>--<name>`. Ein Modul kann keine
  eigenen Pakete in die Importmap aufnehmen, es nutzt die des Kerns und
  relative Importe der eigenen Dateien.
- Routen, Übersetzungen (`translations/`) und die Doctrine-Zuordnung nach den
  Regeln von Symfony. Der Twig-Namensraum folgt dem Namen der Bundle-Klasse, hier
  `@ExampleModule`.

- Eigene Stile nutzen die Farbvariablen von Tabler (`--tblr-*`) und keine festen
  Farbwerte, damit sie zu hell und dunkel passen.
- Ordner wie bei einem Fachgebiet des Kerns: `Command`, `Controller`, `Entity`,
  `EventListener`, `Form`, `Model`, `Repository`. In `Model` liegen reine
  Datenobjekte, die nicht in der Datenbank stehen und selbst nichts lesen oder
  schreiben; was in der Datenbank steht, liegt in `Entity`.
- Befehle beginnen mit der Kennung des Moduls, zum Beispiel `example:import`.
  `app:` gehört dem Kern.

`version` und `description` erscheinen auf der Modulseite. `require` nennt unter
`vereinshafen/vereinshafen` die Versionen des Kerns, zu denen das Modul passt
(Composer-Schreibweise). Fehlt die Angabe oder passt die installierte Version nicht,
lässt sich das Modul nicht einschalten; die Modulseite nennt den Grund.

Erscheint ein kopiertes Modul nicht in der Liste, ist seine `composer.json`
unbrauchbar oder die Kennung schon vergeben. Bei einer unbrauchbaren
`composer.json` nennt das Hochladen als ZIP den Grund.

Ein Modul liegt im Ordner `modules/<id>/` und steht mit seiner Kennung in
`modules/enabled.json`, einem JSON-Array. Fehlt die Datei, ist kein Modul
eingeschaltet. Die Modulseite schreibt die Datei beim Ein- und Ausschalten.

## Schnittstellen des Kerns

Ein Modul benutzt vom PHP-Code des Kerns nur, was in einem `Api`-Ordner liegt,
zum Beispiel `Vereinshafen\Layout\Api`. Alles andere kann sich jederzeit ändern.

In diesem Stand gibt es noch keine Schnittstelle. Sobald es welche gibt, stehen
hier alle an einer Stelle.

## Seiten und Formulare

Eine Seite erweitert `base.html.twig`. Der Seitentitel steht als `h1` über den
Cards.

**Card:** `Core:Card` bringt Rahmen, Titel (`h2`) und Abstand nach unten mit. Der
Inhalt ist frei: Text und Formulare stehen in `card-body`, eine Tabelle steht direkt
in der Card und reicht so bis zum Rand.

```twig
<h1 class="page-title mb-3">{{ 'example.title'|trans({}, 'example') }}</h1>
<twig:Core:Card title="{{ 'example.list_title'|trans({}, 'example') }}">
    <div class="card-body">Inhalt</div>
</twig:Core:Card>
```

**Formulare mit Eingabefeldern** sind Symfony-Formulare. Der Schutz vor Anfragen
fremder Websites ist für sie schon eingeschaltet.

**Aktionen ohne Eingabefelder**, etwa Löschen, sind ein einfaches Formular im
Template:

```twig
<form method="post" action="{{ path('example_delete', {id: entry.id}) }}">
    <input type="hidden" name="_token" value="{{ csrf_token('submit') }}">
    <button class="btn btn-danger">{{ 'example.delete'|trans({}, 'example') }}</button>
</form>
```

Der Controller prüft das Token, bevor er etwas ändert:

```php
if (!$this->isCsrfTokenValid('submit', $request->getPayload()->getString('_token'))) {
```

**Schieber:** Soll ein Formular schon beim Ändern eines Felds abgeschickt werden,
bekommt es den Stimulus-Controller des Kerns:
`data-controller="submit-on-change" data-action="change->submit-on-change#submit"`.

## Bauen und testen

Teste ein Modul gegen die unveränderte Anwendung: Richte den Kern wie oben ein,
lege den Ordner des Moduls nach `modules/<id>/`, trage die Kennung in
`modules/enabled.json` ein und führe die Tests aus. Der Kern bleibt dabei
unverändert; das Modul bringt alles Nötige selbst mit.

## Veröffentlichen

Packe den Ordner des Moduls als ZIP, sodass `<id>/` die oberste Ebene ist. Das
ZIP ist das, was andere installieren.

## Installieren

Am einfachsten lädt der Administrator das ZIP auf der Modulseite (`/modules`)
hoch: Ein neues Modul kommt ausgeschaltet an, ein vorhandenes wird in einem Schritt
ersetzt. Die Seite lehnt ein ZIP ab, das kein brauchbares Modul ist, und ändert
dann nichts.

Von Hand geht es auch: Entpacke das ZIP in den Ordner `modules/` der Installation (im Compose-Aufbau
das Volume `modules`, nach `/app/modules` im Container) und trage die Kennung in
`modules/enabled.json` ein. Die nächste Anfrage baut den Zwischenspeicher neu
auf und führt die Migrationen des Moduls aus; das gilt auch für eine neue Version.

Wer einen Ordner austauscht, während Anfragen eintreffen, muss mit ein bis zwei
fehlgeschlagenen Anfragen rechnen; danach läuft die neue Version ohne Rest des
alten Stands. Eine unvollständig kopierte Datei lässt die Seiten des Moduls
fehlschlagen, bis sie vollständig ist.
