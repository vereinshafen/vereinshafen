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
  `EventListener`, `Form`, `Repository`.

Ein Ordner in `modules/` ohne `composer.json`, mit unlesbarer oder unvollständiger
(ohne Kennung, Bundle-Klasse oder `psr-4`) wird übersprungen.

Das Modul liegt dann im Ordner `modules/<id>/` und steht mit seiner Kennung in
`modules/enabled.json`, einem JSON-Array. Fehlt die Datei, ist kein Modul
eingeschaltet.

Die Erweiterungspunkte des Kerns (Schnittstellen im Namensraum
`Vereinshafen\ModuleApi`) sind in diesem Stand noch nicht vorhanden; sie kommen
mit späteren Versionen und werden hier beschrieben, sobald es sie gibt.

## Bauen und testen

Teste ein Modul gegen die unveränderte Anwendung: Richte den Kern wie oben ein,
lege den Ordner des Moduls nach `modules/<id>/`, trage die Kennung in
`modules/enabled.json` ein und führe die Tests aus. Der Kern bleibt dabei
unverändert; das Modul bringt alles Nötige selbst mit.

## Veröffentlichen

Packe den Ordner des Moduls als ZIP, sodass `<id>/` die oberste Ebene ist. Das
ZIP ist das, was andere installieren.

## Installieren

Entpacke das ZIP in den Ordner `modules/` der Installation (im Compose-Aufbau
das Volume `modules`, nach `/app/modules` im Container) und trage die Kennung in
`modules/enabled.json` ein. Die nächste Anfrage baut den Zwischenspeicher neu
auf und führt die Migrationen des Moduls aus.

Wer einen Ordner austauscht, während Anfragen eintreffen, muss mit ein bis zwei
fehlgeschlagenen Anfragen rechnen; danach läuft die neue Version ohne Rest des
alten Stands. Eine unvollständig kopierte Datei lässt die Seiten des Moduls
fehlschlagen, bis sie vollständig ist.
