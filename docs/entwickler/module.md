# Module entwickeln

Ein Modul erweitert Vereinshafen um Seiten, Tabellen und Skripte. Es liegt in
einem eigenen Repository.

> Die Modulschnittstelle kann sich vor Version 1.0 noch ändern. Ein Modul
> kann nach einer neuen Version des Kerns Anpassungen brauchen.

## Entwicklung einrichten

Du brauchst nur Git und Docker mit Compose. Alle Befehle laufen im Container; jeder Checkout bekommt eigene Container und eine eigene Testdatenbank:

```bash
scripts/php composer install
scripts/php composer test
scripts/php composer lint
```

`scripts/demo [<Modulordner>]` startet die Anwendung mit Mailpit zum Ansehen, ohne
`.env`, unter `http://127.0.0.1:8080` und `http://127.0.0.1:8025`. Jeder Start leert die
Demo und speichert erfundene Daten neu. Mit einem Modulordner, etwa
`scripts/demo ../module-example`, kopiert das Skript das Modul in die Demo und schaltet
es ein, bevor die Daten entstehen. Liegt im Modul `scripts/demo-data.php`, läuft es nach
den Demo-Daten des Kerns im selben Container, als PHP-Skript über die Standardeingabe;
so kommen Daten des Moduls dazu. Es kann sich auf die Bereiche „Jugend“, „Sommerfest“ und
einen archivierten sowie auf die Rollen „Vorstand“ und „Jugendleitung“ verlassen; ein Recht
deines Moduls bekommt eine Rolle mit `setRights()`. Vorlage ist `scripts/demo-data.php` im
[Beispielmodul](https://github.com/vereinshafen/module-example). Am Ende gibt das Skript Anmeldungen und Passwort aus.

`scripts/ci` führt aus, was auch GitHub prüft: Linter, Tests, Paketprüfung
(`composer audit`, `importmap:audit`) und den Bau des Images. `scripts/e2e` startet
die Anwendung und lässt die Browser-Tests laufen (nur lokal).

## Aufbau eines Moduls

```
module-example/
  composer.json
  assets/controllers/example/
  migrations/
  src/ExampleModule.php
  templates/
  translations/example.de.yaml
  translations/validators.de.yaml
```

Die `composer.json` nennt die Kennung und die Bundle-Klasse:

```json
{
    "name": "vereinshafen/module-example",
    "type": "vereinshafen-module",
    "version": "1.0.0",
    "description": "Ein Beispiel",
    "require": {},
    "require-dev": {
        "vereinshafen/vereinshafen": "dev-main",
        "phpunit/phpunit": "^13.5",
        "symfony/browser-kit": "7.4.*",
        "symfony/css-selector": "7.4.*"
    },
    "repositories": [
        { "type": "vcs", "url": "https://github.com/vereinshafen/vereinshafen" }
    ],
    "config": {
        "allow-plugins": {
            "symfony/flex": false,
            "symfony/runtime": false
        }
    },
    "autoload": { "psr-4": { "Vereinshafen\\Example\\": "src/" } },
    "extra": {
        "vereinshafen": {
            "id": "example",
            "bundle": "Vereinshafen\\Example\\ExampleModule",
            "require": "^0.1"
        }
    }
}
```

Drei Stellen nennen Pakete, jede mit einem eigenen Zweck:

- `extra.vereinshafen.require` nennt die Versionen des Kerns, zu denen das Modul passt
  (Composer-Schreibweise).
- `require` nennt nur die Pakete, die das Modul selbst mitbringt. Ohne eigene Pakete
  bleibt es leer.
- `require-dev` holt für die IDE und die Tests den Kern, `phpunit/phpunit`,
  `symfony/browser-kit` und `symfony/css-selector`. Bis der Kern eine Version
  veröffentlicht hat, steht dort sein Zweig (`dev-main`) mit dem `vcs`-Eintrag in
  `repositories`; danach genügt die Version.

`config.allow-plugins` setzt Flex und Runtime des Kerns auf `false`, sonst fragt Composer
beim Installieren nach ihnen oder verändert den Ordner des Moduls.

Die Bundle-Klasse erweitert Symfonys `AbstractBundle` und bleibt leer:

```php
final class ExampleModule extends AbstractBundle
{
}
```

Der Kern registriert alles Weitere selbst, das Modul schreibt dafür keine
Konfiguration:

- Klassen aus den `psr-4`-Angaben der `composer.json`, auch als Services (siehe
  [Schnittstellen des Kerns](#schnittstellen-des-kerns)).
- Migrationen aus `migrations/` im Namensraum des ersten PSR-4-Präfixes plus
  `Migrations`, hier `Vereinshafen\Example\Migrations`. Datei und Klasse heißen
  `Version<Zeitstempel>_<Inhalt>`, eine Änderung je Migration.
  `doctrine:migrations:generate` schreibt nur `Version<Zeitstempel>`; den Namen
  hängst du vor dem ersten Lauf an und änderst ihn nie mehr. Offene Migrationen laufen
  bei der ersten Anfrage nach einer Änderung.
  Migrationen des Kerns und der Module laufen nach Zeitstempel geordnet, bei gleichem
  Zeitstempel nach dem vollen Klassennamen. Verweist eine Tabelle deines Moduls auf eine
  Tabelle des Kerns, braucht ihre Migration deshalb einen späteren Zeitstempel als die
  Migration dieser Tabelle. Siehe [Beziehungen](#beziehungen-und-fremdschlüssel).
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

`version` und `description` erscheinen auf der Modulseite. Fehlt
`extra.vereinshafen.require` oder passt die installierte Version des Kerns nicht, lässt
sich das Modul nicht einschalten; die Modulseite nennt den Grund. Die frühere Angabe
unter `require` liest der Kern nicht mehr.

### Eigene Pakete

Alles mit einem `/` in `require` ist ein Paket des Moduls. Es liegt im Ordner `vendor/`
des Moduls, den `composer install --no-dev` anlegt. Der Kern lädt es nach seinen eigenen
Klassen und denen der Module. Ein Paket, das der Kern schon hat, gilt deshalb in der
Fassung des Kerns; gib eigenen Klassen einen eigenen Namensraum. Braucht ein Modul
unbedingt seine eigene Version eines Pakets, das auch der Kern hat, muss es selbst für ein
Prefixing sorgen; der Kern unterstützt das nicht weiter.

- Ein Paket, das selbst ein Symfony-Bundle ist, wird nicht eingeschaltet.
- Ein Paket für ein neueres PHP, als die Installation hat, hält die ganze Anwendung an,
  bis `app:module:disable <Kennung>` das Modul ausschaltet.
- Fehlt `vendor/`, obwohl `require` Pakete nennt, lässt sich das Modul nicht einschalten:
  „Dem Modul fehlen seine Pakete (Ordner „vendor“).“

Erscheint ein kopiertes Modul nicht in der Liste, ist seine `composer.json`
unbrauchbar oder die Kennung schon vergeben. Bei einer unbrauchbaren
`composer.json` nennt das Hochladen als ZIP den Grund.

Ein Modul liegt im Ordner `modules/<id>/` und steht mit seiner Kennung in
`modules/enabled.json`, einem JSON-Array. Fehlt die Datei, ist kein Modul
eingeschaltet. Die Modulseite schreibt die Datei beim Ein- und Ausschalten.

## Schnittstellen des Kerns

Es gibt zwei Richtungen:

- **Der Kern nutzt das Modul:** Das Modul implementiert ein Interface, der Kern ruft
  es auf. Diese Interfaces liegen beim jeweiligen Thema im Ordner `Api`:
  `MenuProviderInterface`, `PageSlotInterface`, `SettingsCardInterface`,
  `ScheduledTaskInterface` und `RightProviderInterface`.
- **Das Modul nutzt den Kern:** Ein Modul darf jeden Service des Kerns benutzen, siehe
  [Services benutzen](#services-benutzen).

Der Kern lädt alle Klassen aus `src/` als Services, mit `autowire` und `autoconfigure`.
Ausgenommen sind die Ordner `Entity` und `Model`, auch in Themenordnern wie
`src/Booking/Entity/`. Ein Menüeintrag, ein Block oder eine
Aufgabe erscheint deshalb von selbst, sobald die Klasse da ist.

Braucht ein Service eine besondere Angabe, zum Beispiel einen festen Wert im
Konstruktor, legst du eine eigene `config/services.yaml` an. Der Kern lädt sie danach,
ihre Angaben haben Vorrang:

```yaml
services:
    Vereinshafen\Example\NoteImport:
        autowire: true
        arguments:
            $folder: '/app/import'
```

### Menü

`MenuProviderInterface` (`Vereinshafen\Layout\Api`) fügt Einträge zum Menü links hinzu.
Ein `MenuItem` (`Vereinshafen\Layout\Model`) ist ein Datenobjekt mit einer
übersetzbaren Beschriftung, dem Namen einer Route, dem Recht der Seite und
optional `parent` und `submenu`:

```php
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Layout\Api\MenuProviderInterface;
use Vereinshafen\Layout\Model\MenuItem;

final class ExampleMenu implements MenuProviderInterface
{
    public function menuItems(): array
    {
        return [
            new MenuItem(new TranslatableMessage('menu.list', domain: 'example'), 'example_list', 'example.view')
        ];
    }
}
```

Der dritte Wert ist das Recht der Seite (`null` heißt: jeder Angemeldete); wer es nicht
hat, sieht den Eintrag nicht, siehe [Rechte](#rechte). Der Wert `parent` stellt einen Eintrag eingerückt unter ein Untermenü: Er nennt den
Namen des Untermenüs. Es gibt nur diese eine Unterebene. Ein Eintrag, dessen `parent`
kein Untermenü nennt, steht auf der obersten Ebene. Auf den Namen `settings` des Untermenüs
„Einstellungen“ kannst du dich verlassen.

**Routen unter einem Eintrag:** Der Eintrag ist als offen markiert, wenn die aktuelle
Route seine Route ist oder mit ihrem Namen und `_` beginnt; gelten mehrere, zählt der
längste Name. Hat der Eintrag die Route `example_note`, gehören `example_note_edit`
und `example_note_delete` dazu, `example_notes` nicht. Benenne die Routen unter einer
Seite so.

Ein Untermenü ist selbst ein `MenuItem` ohne Seite: Route und Recht sind `null`, der Name
steht in `submenu`. Es klappt beim Klick auf und zu, ist aufgeklappt, solange eine seiner
Seiten offen ist, und erscheint nur, wenn ein Eintrag darunter für den Benutzer sichtbar
ist:

```php
new MenuItem(new TranslatableMessage('menu.reports', domain: 'example'), null, null, submenu: 'reports')
```

Einen Eintrag darunter stellst du mit `parent: 'reports'`.

**Reihenfolge:** Das Menü, das Untermenü und die Karten der Einstellungen ordnet die
Zahl `priority`; höher steht weiter oben. Ein Modul ohne Angabe hat 0. Die Zahlen liegen
weit auseinander, damit ein Modul dazwischen passt:

| Menüeintrag | Zahl |
|-------------|------|
| Dashboard | 1000 |
| Mitglieder (kommt später) | 800 |
| Finanzen (kommt später) | 700 |
| Massenmails (kommt später) | 600 |
| ein Modul ohne Angabe | 0 |
| Benutzer | -900 |
| Einstellungen | -1000 |

| Unter „Einstellungen“ | Zahl |
|-----------------------|------|
| Allgemein (die Karten) | 1000 |
| Rollen | 900 |
| Bereiche | 800 |
| Module | 700 |
| ein Modul ohne Angabe | 0 |

| Karte der Einstellungen | Zahl |
|-------------------------|------|
| Verein | 1000 |
| ein Modul ohne Angabe | 0 |

Die Zahl nennst du mit dem Attribut von Symfony an der Klasse. Dieses Modul steht
zwischen „Mitglieder“ und „Finanzen“:

```php
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 750)]
final class ExampleMenu implements MenuProviderInterface
```

### Einstellungen

Einstellungen stehen im Menü unter „Einstellungen“. Hat dein Modul wenige, nimm eine
**Karte** auf der Seite „Allgemein“ (`/settings`); hat es viele, oder braucht es mehr als ein
Formular, bau eine **Unterseite**.

**Karte:** `SettingsCardInterface` (`Vereinshafen\Settings\Api`) nennt Name, Titel und
Formular und lädt und speichert die Werte. Der Kern zeigt die Karte, ergänzt den Knopf
„Speichern“, prüft die Eingaben und meldet das Ergebnis. Controller, Route und Template
brauchst du nicht:

```php
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Settings\Api\SettingsCardInterface;
use Vereinshafen\Settings\Settings;

final readonly class ExampleCard implements SettingsCardInterface
{
    public function __construct(private Settings $settings)
    {
    }

    public function name(): string
    {
        return 'example';
    }

    public function title(): TranslatableMessage
    {
        return new TranslatableMessage('card.title', domain: 'example');
    }

    public function formType(): string
    {
        return ExampleSettingsType::class;
    }

    public function load(): array
    {
        return ['greeting' => $this->settings->get('example.greeting')];
    }

    public function save(array|object $data): void
    {
        assert(is_array($data));
        $this->settings->set('example.greeting', $data['greeting']);
    }
}
```

`name()` ist die Kennung des Moduls. `ExampleSettingsType` ist ein gewöhnliches
Symfony-Formular mit dem Feld `greeting`, ohne Knopf. `load()` liefert ein Array oder
ein Datenobjekt, `save()` bekommt dasselbe mit den geprüften Eingaben; ein leeres Feld
ist `null`. Unter dem
Formular jeder Karte liegt der Platz `settings.<Name der Karte>` für einen
[Block](#blöcke-auf-seiten).

In einem Template liest die Twig-Funktion `setting(name)` einen gespeicherten Wert,
zum Beispiel `{{ setting('example.greeting') }}`; ist nichts gespeichert, ist er leer.

Willst du einen Benutzer auf einer Seite nennen, liefert `user_name(user)` für den
Administrator „Administrator“, für alle anderen die E-Mail-Adresse, zum Beispiel
`{{ user_name(app.user) }}`.

**Unterseite:** Das ist eine gewöhnliche Seite deines Moduls mit eigenem Controller. Du
trägst sie nur unter „Einstellungen“ ins Menü ein:

```php
new MenuItem(new TranslatableMessage('menu.settings', domain: 'example'), 'example_settings', 'example.settings', parent: 'settings')
```

### Rechte

Jede Seite nennt mit genau einem `#[IsGranted]` am Controller, wer sie öffnen darf:
`PUBLIC_ACCESS` (alle), `ROLE_USER` (jeder Angemeldete) oder der Name eines Rechts. Eine
Seite ohne oder mit mehreren Angaben bleibt für alle gesperrt (403, ohne Anmeldung die
Anmeldeseite). Schreibe `#[IsGranted]` ohne `methods`: Das Recht gilt für jede
Anfrageart der Methode.

`RightProviderInterface` (`Vereinshafen\Access\Api`) meldet die Rechte deines Moduls an. Ein
`Right` (`Vereinshafen\Access\Model`) hat einen Namen, der mit der Kennung des Moduls
beginnt, und eine übersetzbare Beschriftung:

```php
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;
use Vereinshafen\Access\Api\RightProviderInterface;
use Vereinshafen\Access\Model\Right;

#[AsTaggedItem(priority: 500)]
final class ExampleRights implements RightProviderInterface
{
    public function rights(): array
    {
        return [new Right('example.view', new TranslatableMessage('note.right', domain: 'example'))];
    }

    public function heading(): TranslatableInterface
    {
        return new TranslatableMessage('module.name', domain: 'example');
    }
}
```

`heading()` ist die Überschrift der Gruppe in der Rolle, am besten der Name deines Moduls.
Anbieter mit gleicher Überschrift teilen sich eine Gruppe. Die Gruppen und die Rechte darin
stehen in der Reihenfolge der Anbieter; `priority` ordnet sie wie im Menü, höher steht
weiter oben, ohne Angabe gilt 0. Die Rechte des Kerns stehen mit -1000 (Einstellungen und
Module), -950 (Bereiche) und -900 (Benutzer und Rollen) unter „Verwaltung“ am Ende.

```php
#[IsGranted('example.view')]
#[Route('/example', name: 'example_list')]
```

Ein Recht, das kein Anbieter meldet, verweigert der Kern jedem. Vergeben werden Rechte
über Rollen, der Administrator hat alle. Der Kern meldet `app.settings` („Einstellungen
und Module verwalten“), `app.users` („Benutzer und Rollen verwalten“) und `app.areas` („Bereiche verwalten“).

Ein `Right` kann als dritten Wert einen übersetzbaren Hinweis tragen
(`new Right($name, $label, $hint)`); er steht in der Rolle unter dem Recht. Die Rechte
deines Moduls erscheinen in der Rollenmaske, solange es eingeschaltet ist. Schaltest du
es aus, bleiben sie in den Rollen gespeichert und gelten wieder, wenn es läuft.

Soll ein Recht auch nur in einem Bereich gelten, meldest du es mit `perArea: true` an, siehe
[Bereiche](#bereiche).

### Blöcke auf Seiten

`PageSlotInterface` (`Vereinshafen\Layout\Api`) setzt einen Block in einen Platz einer Seite.
Der Platz des Dashboards heißt `dashboard`. Das Modul erzeugt das fertige HTML
selbst, am einfachsten mit Twig:

```php
use Twig\Environment;
use Vereinshafen\Layout\Api\PageSlotInterface;

final readonly class ExampleDashboardSlot implements PageSlotInterface
{
    public function __construct(private Environment $twig)
    {
    }

    public function slot(): string
    {
        return 'dashboard';
    }

    public function html(): string
    {
        return $this->twig->render('@ExampleModule/dashboard_block.html.twig');
    }
}
```

Eine Seite, die Blöcke anderer aufnehmen soll, ruft in ihrem Template
`{{ page_slot('name') }}` auf; der Name ist frei, das Modul legt ihn fest.

Ein Block prüft das Recht selbst, denn für ihn gibt es kein `#[IsGranted]`: Ohne das Recht
(`AuthorizationCheckerInterface::isGranted()`) gibt `html()` einen leeren Text zurück. Zeigt er
Einträge aus Bereichen, beschränkt er sie wie eine Liste, siehe [Bereiche](#bereiche).

### Geplante Aufgaben

`ScheduledTaskInterface` (`Vereinshafen\Cron\Api`) ist Arbeit im Hintergrund.
`cronExpression()` nennt die Zeiten, `run()` die Arbeit:

```php
use Vereinshafen\Cron\Api\ScheduledTaskInterface;

final class ExampleCleanupTask implements ScheduledTaskInterface
{
    public function cronExpression(): string
    {
        return '0 3 * * *';
    }

    public function run(): void
    {
        // zum Beispiel alte Einträge löschen
    }
}
```

Die Zeiten sind deutsche Zeit. Beispiele für den Ausdruck (Minute, Stunde, Tag
des Monats, Monat, Wochentag):

| Ausdruck | Wann |
|----------|------|
| `*/5 * * * *` | alle 5 Minuten |
| `0 3 * * *` | täglich um 3 Uhr |
| `0 3 * * 1` | wöchentlich, montags um 3 Uhr |
| `0 3 1 * *` | monatlich, am Ersten um 3 Uhr |

Der Befehl `app:cron` startet die fälligen Aufgaben, der Container
`cron` ruft ihn jede Minute auf (siehe [Betrieb](../betrieb/installation.md#hintergrundaufgaben)).
Eine Aufgabe läuft höchstens einmal je Zeit; verpasste Zeiten, etwa nach einem
Neustart, ergeben einen Lauf. Eine Aufgabe, die mit einem Fehler endet, wird
protokolliert und läuft erst zu ihrer nächsten Zeit wieder. Ein ungültiger
Ausdruck wird ebenso protokolliert, die Aufgabe läuft dann nicht. Eine Aufgabe, die
mittendrin abgebrochen wird (der Container wird gestoppt), läuft in der nächsten
Minute noch einmal; sie muss sich deshalb wiederholen lassen.

### Bereiche

Ein Bereich (`Vereinshafen\Area\Entity\Area`) ist ein Teil des Vereins; eine Rolle wird
überall oder in einem Bereich vergeben. Ein Recht gilt in Bereichen, wenn du es so
anmeldest:

```php
new Right('example.view', new TranslatableMessage('note.right', domain: 'example'), perArea: true)
```

Ohne `perArea` gilt ein Recht nur durch eine Rolle, die überall vergeben ist, und die Rolle
weist darauf hin.

Gehört ein Eintrag zu einem Bereich, implementiert seine Entität
`Vereinshafen\Area\Api\BelongsToAreaInterface` mit `getArea(): Area`. Den Eintrag prüft
`#[IsGranted]` mit dem Eintrag als `subject`; der Kern entscheidet nach dem Bereich des
Eintrags:

```php
#[IsGranted('example.view', subject: 'note')]
#[Route('/example/{id}', name: 'example_show')]
public function show(Note $note): Response
```

Eine Liste beschränkst du auf die Bereiche, in denen der Benutzer das Recht hat.
`UserAreas` (`Vereinshafen\Access\UserAreas`) nennt sie: `all($right)` mit den archivierten,
`active($right)` ohne sie. `all()` gehört in die Abfrage, `active()` in die Auswahl eines
Formulars:

```php
$notes = $entityManager->createQuery('SELECT n FROM ' . Note::class . ' n WHERE n.area IN (:areas)')
    ->setParameter('areas', $userAreas->all('example.view'))
    ->getResult();
```

```php
use Vereinshafen\Access\Form\AreaChoiceType;

$builder->add('area', AreaChoiceType::class, ['right' => 'example.create']);
```

`AreaChoiceType` bietet genau die Bereiche von `active($right)` an, nach Namen. Es wählt
nichts vor: zuerst steht „Bitte wählen“, und der Bereich ist Pflicht. Beschriftung, Platzhalter
und Fehlermeldung kommen vom Kern. Mit `'required' => false` entfällt die Pflicht, und das
Formular nennt selbst einen Platzhalter.

Zeigt eine Seite statt des Formulars einen Hinweis („kein Bereich verfügbar“), fragt sie
`$userAreas->active($right)` selbst; die Liste ist dann leer.

### Services benutzen

Einen Service nennst du als Parameter im Konstruktor, Symfony übergibt ihn. Das gilt
für die Services von Symfony und Doctrine genauso wie für die des Kerns:

```php
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

final readonly class NoteCleanup
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger
    ) {
    }
}
```

Module brauchen üblicherweise diese Services:

| Service | Wofür |
|---------|-------|
| `Doctrine\ORM\EntityManagerInterface` | Einträge lesen und speichern |
| `Twig\Environment` | HTML aus einem Template erzeugen |
| `Psr\Log\LoggerInterface` | etwas ins Protokoll schreiben |
| `Symfony\Component\Clock\ClockInterface` | die aktuelle Zeit, in Tests einstellbar |

Dazu kommen zwei Services des Kerns.

**Einstellungen** (`Vereinshafen\Settings\Settings`) speichern Textwerte in der
Datenbank. Der Name eines Moduls beginnt mit seiner Kennung und einem Punkt;
`app.` gehört dem Kern. `get()` liefert `null`, wenn nichts gespeichert ist,
`set()` speichert sofort und ersetzt einen vorhandenen Wert; mit `null` löscht es ihn:

```php
use Vereinshafen\Settings\Settings;

final readonly class NoteLimit
{
    public function __construct(private Settings $settings)
    {
    }

    public function limit(): int
    {
        return (int) ($this->settings->get('example.limit') ?? 10);
    }

    public function change(int $limit): void
    {
        $this->settings->set('example.limit', (string) $limit);
    }
}
```

**Mail** (`Vereinshafen\Mail\Mailer`) verschickt eine Textmail über den Server,
den der Betreiber in `MAIL_*` der `.env` eingetragen hat (siehe
[Einstellungen](../betrieb/einstellungen.md)). `send()` wirft bei
einem Fehler nichts, sondern liefert ein `MailResult` mit `sent` und einem Satz
für die Seite (`message`, eine `TranslatableMessage`); der Grund steht im
Protokoll. Nichts wird gespeichert oder wiederholt:

```php
use Vereinshafen\Mail\Mailer;

final readonly class NoteMailer
{
    public function __construct(private Mailer $mailer)
    {
    }

    public function notify(string $to): bool
    {
        $result = $this->mailer->send($to, 'Neue Notiz', 'Es gibt eine neue Notiz.');

        return $result->sent;
    }
}
```

Jeder Link in einer Mail beginnt mit `APP_URL`, der Adresse der Installation (siehe
[Einstellungen](../betrieb/einstellungen.md)), nie mit dem Host der Anfrage; das gilt
auch in der Hintergrundarbeit, wo es keine Anfrage gibt. Setze ihn aus `APP_URL` und
dem Pfad der Route zusammen; eine absolute Adresse des Routers nähme während einer
Anfrage deren Host:

```php
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

public function __construct(
    private UrlGeneratorInterface $urlGenerator,
    #[Autowire(env: 'APP_URL')]
    private string $appUrl
) {
}

$link = $this->appUrl . $this->urlGenerator->generate('note', ['id' => 1]);
```

Du darfst auch jede andere Klasse des Kerns benutzen; was hier nicht beschrieben ist,
kann sich zwischen zwei Versionen aber eher ändern.

### Ereignisse

Ein Modul reagiert auf Ereignisse von Symfony mit
`#[AsEventListener]` an einer Klasse:

```php
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

#[AsEventListener]
final class ExampleHeaderListener
{
    public function __invoke(ResponseEvent $event): void
    {
        $event->getResponse()->headers->set('X-Example', 'ja');
    }
}
```

### Meldungen bei abgelehnten Eingaben

Ein Formular eines Moduls übergibt die Meldung nicht als fertigen Text, sondern
als Schlüssel, der mit der Kennung des Moduls beginnt. Den deutschen Text liefert
die eigene Datei `translations/validators.de.yaml` des Moduls (die Domain
`validators`, die Symfony für Meldungen nutzt):

```php
new NotBlank(message: 'example.note.empty')
```

```yaml
example:
    note:
        empty: 'Schreib einen Text in die Notiz.'
```

## Beziehungen und Fremdschlüssel

Für jede Beziehung legst du fest, was geschieht, wenn ihr Ziel gelöscht wird, und
schreibst es als Fremdschlüssel in die Migration:

```php
$table->addForeignKeyConstraint('area', ['area_id'], ['id']);                        // ohne onDelete
$table->addForeignKeyConstraint('app_user', ['author_id'], ['id'], ['onDelete' => 'SET NULL']);
$table->addForeignKeyConstraint('note_group', ['group_id'], ['id'], ['onDelete' => 'CASCADE']);
```

- `onDelete: 'CASCADE'`: Der Eintrag wird mit gelöscht, so wie die Vergabe einer Rolle mit
  ihrem Benutzer.
- `onDelete: 'SET NULL'`: Der Eintrag bleibt ohne den Verweis, wie eine Notiz ohne ihren
  Autor. Die Spalte muss dann leer sein dürfen.
- Ohne `onDelete`: Das Ziel lässt sich nicht löschen, solange noch etwas darauf
  verweist. Das passt für Bereiche, die man nur archiviert. Hat das Ziel eine Seite zum
  Löschen (Benutzer, Rolle), zeigt sie statt eines Fehlers eine Meldung.

Eine Tabelle deines Moduls darf auf eine Tabelle des Kerns verweisen (`area`, `app_user`,
`role`). Der Fremdschlüssel gilt auch, solange das Modul ausgeschaltet ist: Ohne passendes
`onDelete` verhindert er weiter das Löschen im Kern. Die Migration braucht einen späteren
Zeitstempel als die der Kerntabelle.

Eine spätere Migration ändert eine Spalte mit `Table::modifyColumn()`, auch wenn Doctrine die
Methode als veraltet markiert.

## Seiten und Formulare

**Eigene Prüfungen** für Eingaben liegen im Ordner `Validator/` ihres Themas und
heißen `<Name>Constraint`, zum Beispiel `src/Note/Validator/NoteTextConstraint.php`.

**Mails** liegen als Templates in `templates/mail/` deines Moduls.

**Twig-Funktionen und -Filter** für Templates stehen pro Thema in einer Klasse
`<Thema>TwigExtension` ohne `AbstractExtension`, mit den Attributen von Twig:

```php
use Twig\Attribute\AsTwigFunction;

final class ExampleTwigExtension
{
    #[AsTwigFunction('example_greeting')]
    public function greeting(string $name): string
    {
        return 'Hallo, ' . $name;
    }
}
```

Eine Seite erweitert `base.html.twig`. Den Seitentitel setzt `Core:PageTitle`; er steht
als `h1` über den Cards. Jede Seite unterhalb einer Liste (die Seite eines Eintrags)
bekommt damit den Link zurück zur Liste: `link` ist die Adresse der Liste, `linkText` ihr
Name. Der Link steht mit einem Pfeil über dem Titel. Seiten, die im Menü stehen, haben
keinen Link.

```twig
<twig:Core:PageTitle title="{{ note.title }}" link="{{ path('example_list') }}" linkText="{{ 'note.list'|trans(domain: 'example') }}" />
<twig:Core:PageTitle title="{{ 'note.title'|trans(domain: 'example') }}" />
```

**Texte:** Nenne bei jedem Text die Übersetzungsdatei deines Moduls, im Template wie in
PHP mit `domain: 'example'`. Symfonys `trans_default_domain` hilft nicht: Es gilt nicht
im Inhalt einer Card.

**Card:** `Core:Card` bringt Rahmen, Titel (`h2`) und Abstand nach unten mit. Der
Inhalt ist frei: Text und Formulare stehen in `card-body`, eine Tabelle steht direkt
in der Card und reicht so bis zum Rand, mit den Klassen `table table-vcenter card-table`.
Ein Formular unter der Tabelle steht in einem eigenen `card-body`. Den Abstand unter
einem Knopf liefert die Card; gib ihm keinen eigenen.

**Tabellen auf dem Handy:** Hat eine Tabelle mehr als zwei oder drei Spalten, bekommt sie die
Klasse `table-mobile-md` von Tabler und jede Zelle mit `data-label` den Namen ihrer Spalte. Auf
schmalen Bildschirmen stehen die Zellen dann untereinander.

```twig
<twig:Core:PageTitle title="{{ 'note.title'|trans(domain: 'example') }}" />
<twig:Core:Card title="{{ 'note.list'|trans(domain: 'example') }}">
    <div class="card-body">Inhalt</div>
</twig:Core:Card>
```

**Formulare mit Eingabefeldern** sind Symfony-Formulare. Der Schutz vor Anfragen
fremder Websites ist für sie schon eingeschaltet. Eine gewöhnliche Formularklasse
genügt: Aussehen, Fehler am Feld und der Satz „Das hat nicht geklappt. Bitte prüfe die
markierten Felder.“ über einem abgelehnten Formular kommen vom Kern. Setze dafür keine
eigene Meldung. Jedes Feld ist Pflicht und trägt einen Stern; ein optionales Feld
bekommt `'required' => false`.

**Aktionen ohne Eingabefelder**, etwa Löschen, sind ein einfaches Formular im
Template:

```twig
<form method="post" action="{{ path('example_delete', {id: entry.id}) }}">
    <input type="hidden" name="_token" value="{{ csrf_token('submit') }}">
    <button class="btn btn-danger">{{ 'note.delete'|trans(domain: 'example') }}</button>
</form>
```

Der Controller prüft das Token, bevor er etwas ändert:

```php
if (!$this->isCsrfTokenValid('submit', $request->getPayload()->getString('_token'))) {
```

Löschen fragt vorher in einem Dialog von Tabler nach, der nennt, was gelöscht wird. Den
Dialog liefert `Core:DeleteDialog`; der Knopf, der ihn öffnet, trägt `data-bs-toggle="modal"`
und `data-bs-target="#<id>"`:

```twig
<button class="btn btn-danger" type="button" data-bs-toggle="modal" data-bs-target="#delete-note">{{ 'note.delete'|trans(domain: 'example') }}</button>
<twig:Core:DeleteDialog id="delete-note" title="{{ 'note.delete'|trans(domain: 'example') }}"
    question="{{ 'note.delete_question'|trans({'%title%': note.title}, domain: 'example') }}"
    action="{{ path('example_delete', {id: note.id}) }}" />
```

`id` ist die Kennung des Dialogs, `title` seine Überschrift, `question` die Frage, `action`
die Adresse, an die das Formular im Dialog (mit Token) sendet. Den Satz, dass sich das
nicht rückgängig machen lässt, und die Texte der Knöpfe bringt der Dialog selbst mit.

**Schieber:** Soll ein Formular schon beim Ändern eines Felds abgeschickt werden,
bekommt es den Stimulus-Controller des Kerns:
`data-controller="submit-on-change" data-action="change->submit-on-change#submit"`.

## Bauen und testen

`scripts/check-module` im Repository des Kerns prüft ein Modul. Es bekommt den Ordner
des Moduls:

```bash
scripts/check-module ../module-example
```

Das Skript arbeitet auf einer Kopie des Ordners (mit nicht eingecheckten Änderungen und
Tests, ohne `vendor/`), schaltet nur dieses Modul ein, installiert seine Pakete ohne
Dev-Pakete, lässt den Linter des Kerns darüber laufen, vergleicht die Migrationen mit den
Entities und führt die Tests in `tests/` aus. Die Linter überspringen einen Ordner
`vendor` des Moduls in jeder Tiefe; nur PHPStan überspringt allein den obersten. Das
Modul braucht dafür keine eigene Konfiguration, und am Kern ändert sich nichts. Die
Tests erweitern `KernelTestCase` oder `WebTestCase` von Symfony.

Für Tests mit Anmeldung gibt es den Trait `Vereinshafen\Tests\LoggedIn`: `administratorClient()`
und `userClient()` liefern einen angemeldeten Client, `createRole()`, `createArea()` und
`grantRole()` legen Rollen, Bereiche und Vergaben an. Jeder Test läuft in einer Transaktion, die am Ende zurückgerollt wird
(dama/doctrine-test-bundle); ein Modul leert also keine Tabelle. Ruf `administratorClient()` nur
einmal pro Test auf. Ein Test, der einen Prozess startet oder festgeschriebene Daten braucht,
trägt `#[SkipDatabaseRollback]` (`DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback`) und
löscht selbst, was er festschreibt.

Damit die IDE die Klassen des Kerns und der Tests findet, legt Composer sie im Ordner des
Moduls in `vendor/`. Du brauchst dafür nur Docker:

```bash
docker run --rm --user "$(id -u):$(id -g)" -e HOME=/tmp -e COMPOSER_HOME=/tmp/c -v "$PWD:/app" -w /app composer:2.11 install --no-progress
```

Die `composer.lock` hält einen Stand des Kerns fest. Mit
`update vereinshafen/vereinshafen` statt `install` holst du einen neueren.

Das Repository [module-example](https://github.com/vereinshafen/module-example) ist die
Vorlage für ein eigenes Modul. Sein `scripts/ci` holt den Kern und ruft das Skript auf.

## Ein Modul neben der Anwendung entwickeln

Der Ordner des Moduls liegt neben dem der Anwendung und wird in die laufende
Installation eingehängt, ohne ihn zu kopieren. Lege neben `compose.yaml` eine
`compose.override.yaml` an; Compose liest sie von selbst. Sie hängt den Ordner
nach `/app/modules/<id>` ein, im Dienst `app` und im Dienst `cron`, damit
auch dessen Aufgaben das Modul sehen:

```yaml
services:
  app:
    volumes:
      - ../module-example:/app/modules/example
  cron:
    volumes:
      - ../module-example:/app/modules/example
```

Die Kennung schaltest du auf der Modulseite ein. Ein geändertes Template oder
eine geänderte Klasse zeigt sich bei der nächsten Anfrage, ein Neuladen der Seite
genügt. Zeigt sich eine
Änderung nicht, speichere die Datei noch einmal: Erfolgte die zweite Änderung in
derselben Sekunde und blieb die Dateigröße gleich, hält der Zwischenspeicher die
erste Fassung. Jede Änderung hinterlässt einen alten Zwischenspeicher-Ordner; der
Kern räumt sie jede Nacht auf.

## Veröffentlichen

Das ZIP ist das, was andere installieren. Es entsteht auf einem Weg, aus dem Stand
von Git, nie aus dem Arbeitsordner:

```bash
build=$(mktemp -d)
mkdir -p "$build/example"
git archive HEAD | tar -x -C "$build/example"
docker run --rm --user "$(id -u):$(id -g)" -e HOME=/tmp -e COMPOSER_HOME=/tmp/c -v "$build/example:/app" -w /app composer:2.11 install --no-dev --no-progress
docker run --rm --user "$(id -u):$(id -g)" -v "$build:/work" -w /work --entrypoint zip composer:2.11 -qr example.zip example
```

Das ZIP liegt danach in `$build/example.zip`, `<id>/` ist seine oberste Ebene. Der Ordner aus
`mktemp -d` ist jedes Mal neu, alte Dateien geraten so nicht ins ZIP. Beide Schritte laufen
im Image `composer:2.11`, das auch `zip` mitbringt; auf dem eigenen Rechner braucht es weder
PHP noch Composer noch zip. `--user` sorgt dafür, dass `vendor/` und das ZIP dir gehören.
`composer install --no-dev` liest die `composer.lock` des Moduls und legt `vendor/` mit den
Paketen an, ohne Dev-Pakete.
`vendor/` gehört nicht in Git, `composer.lock` schon. Was nicht ins ZIP soll (Tests,
Skripte, `.github`), steht in `.gitattributes` mit `export-ignore`:

```
/tests export-ignore
/scripts export-ignore
/.github export-ignore
```

## Installieren

Am einfachsten lädt der Administrator das ZIP auf der Modulseite (`/settings/modules`)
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
