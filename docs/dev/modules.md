# Module bauen

Ein Modul ist ein Ordner mit einer `composer.json`, einer Manifest-Klasse
und einem Symfony-Bundle. Die Schnittstelle ist vorläufig und wird sich
ändern. Die Vorlage ist das Beispielmodul `modules/example` im Repository
(es gehört nicht zum Image): eine Seite mit Notizen, ein Menüpunkt, ein
Recht, eine Karte auf der Übersicht und ein Befehl. Kopiere es als Anfang.

Zum Ausprobieren kopierst du den Ordner in das Modulverzeichnis der
laufenden Installation und öffnest „System > Module“ (siehe das
Betriebshandbuch, Abschnitt „Module“):

```sh
docker compose cp modules/example app:/app/var/data/modules/example
```

## Der Ordner

```
example/
  composer.json            Paketname, Typ, Namensraum, Manifest
  config/routes.yaml       Routen
  config/services.yaml     Dienste
  migrations/              Migrationen der eigenen Tabellen
  src/                     ExampleModule (Manifest), ExampleBundle, ...
  templates/               Namensraum @Example
  translations/            example.de.yaml
  assets/                  optional: styles.css, controllers/
  vendor/                  optional: eigene Bibliotheken
```

Die `composer.json` braucht einen Paketnamen, den Typ
`vereinshafen-module`, die PSR-4-Zuordnung und die Manifest-Klasse:

```json
{
    "name": "webcodingcat/vereinshafen-example",
    "type": "vereinshafen-module",
    "version": "1.0.0",
    "autoload": { "psr-4": { "Vereinshafen\\Example\\": "src/" } },
    "extra": { "vereinshafen": { "module": "Vereinshafen\\Example\\ExampleModule" } }
}
```

Vereinshafen lädt die Klassen selbst über diese Zuordnung; Composer läuft
nicht. Ein Ordner ohne `composer.json`, mit ungültigem JSON, ohne den Typ
oder ohne Manifest-Klasse erscheint auf der Modulseite unter „Nicht
verwendet“, mit dem Grund.

## Manifest und Bundle

Das Manifest implementiert `Module\ModuleInterface`:

```php
final class ExampleModule implements ModuleInterface
{
    public const string USE = 'example.use';

    public function id(): string { return 'example'; }
    public function name(): string { return 'module.name'; }          // Schlüssel in example.de.yaml
    public function description(): string { return 'module.description'; }
    public function version(): string { return '1.0.0'; }
    public function bundle(): string { return ExampleBundle::class; }
    public function requires(): array { return []; }                  // Ids, die laufen müssen
    public function optional(): array { return []; }                  // Ids, die vor diesem geladen werden, wenn sie laufen
    public function rights(): array { return [new Right(self::USE, 'right.use', false)]; }
    public function mailTemplates(): array { return []; }              // siehe „Mail-Vorlagen“
}
```

Die Id besteht aus Kleinbuchstaben, Ziffern und einzelnen Unterstrichen,
beginnt mit einem Buchstaben, endet nicht mit einem Unterstrich, ist nicht
für den Kern reserviert (`core`, `system`, `login`, `logout`, `setup`,
`assets`, `styles`, `controllers`, `vendor`, `tabler`, `bundles`) und nicht
vergeben. Sie ist das Präfix der Tabellen, das URL-Segment (Unterstriche
werden zu `-`) und der Name des Asset-Ordners. Name und Beschreibung sind
Schlüssel der Datei `translations/<id>.de.yaml`; die Modulseite liest sie
auch bei ausgeschaltetem Modul.

Das Bundle erweitert `Module\AbstractModuleBundle`; mehr braucht es nicht.
Die Basisklasse lädt `config/services.yaml` und bildet die Entitäten in
`src/` ab (anders mit `entityDirectories()`; nur vorhandene Ordner zählen).
Die Dienste registrierst du wie in Symfony, mit Autowiring und
Autokonfiguration:

```yaml
services:
    _defaults: { autowire: true, autoconfigure: true }
    Vereinshafen\Example\:
        resource: '../src/'
        exclude: '../src/{ExampleBundle,ExampleModule,Note}.php'
```

## Routen

Die Routen stehen in `config/routes.yaml`; der Kern setzt ihnen das Präfix
`/<id>` voran (Unterstriche der Id als `-`). Der Controller ist deshalb
Teil von `routes.yaml`, nicht des Bundles:

```yaml
notes:
    resource: ../src/NoteController.php
    type: attribute
```

```php
#[Route('', name: 'example_index', methods: ['GET', 'POST'])]
```

Die Routennamen beginnen mit `<id>_`. Ein Controller ohne Recht ist für
jede angemeldete Person offen; schütze ihn mit `#[IsGranted(...)]` und dem
Recht des Moduls (siehe „Rechte und Zugriffsprüfungen“). Ein ausgeschaltetes
Modul antwortet mit 404.

## Eigene Tabellen und Migrationen

Alle Tabellen eines Moduls heißen `<id>__<name>`, die ausgeführten Versionen
stehen in `<id>__migration_versions`. Die Migrationen liegen in
`<Paket>/migrations/` im Namensraum des Bundles plus `\Migrations` und
erweitern `Schema\AbstractOwnedMigration` (siehe „Schema-Schritt“):

```php
$this->ensureTable($schema, 'example__note', function ($table): void {
    $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
    $this->ensureColumn($table, 'text', Types::STRING, ['length' => 255]);
});
```

Die Sperre (`Schema\OwnerGuard`) lässt nur eigene Tabellen ändern. Ein
Fremdschlüssel auf eine Tabelle `core__*` ist erlaubt. Eine Migration, die
eine Tabelle löscht und eine andere anlegt, wird abgewiesen.

**Umbenennen ohne Datenverlust.** Benenne eine Tabelle oder Spalte nicht
um. Lege in einer Migration die neue an und kopiere die Daten in
`postUp()`; lösche die alte erst in einer späteren Version.

`vereinshafen:update` und das Einschalten führen die Migrationen aus, das
Update auch die ausgeschalteter Module.

## Menü

Ein Dienst, der `Menu\MenuContributorInterface` implementiert (per
Autokonfiguration mit dem Tag `vereinshafen.menu`), liefert Einträge:

```php
yield new MenuItem('menu', 'example', 'example_index', 'inbox', right: ExampleModule::USE);
```

Die Argumente: Beschriftungsschlüssel, Übersetzungsdomäne, Routenname, Icon,
dann `section` (`MenuItem::CLUB`, Standard, oder `MenuItem::SYSTEM`),
`order` (Standard 100) und `right` (ein Recht für `is_granted`; ohne es sehen
alle den Eintrag). Das Icon ist der Name eines Icons des Kerns
(`assets/tabler/icons/`) oder ein eigener Pfad wie `@Example/icons/x.svg`.

## Slots

Ein Slot ist eine Stelle in einer Seite, an der Module Inhalt einfügen. Die
Seite ruft ihn auf:

```twig
{{ slot('core.dashboard', {}) }}
```

Der Kern bietet `core.dashboard` (die Karten der Übersicht). Ein Modul füllt
einen Slot mit einem Dienst, der `Slot\SlotContributorInterface`
implementiert (Tag `vereinshafen.slot`): `slots()` nennt die Slots,
`render($slot, $context)` liefert das HTML. Prüfe das Recht in `render()`
und gib bei fehlendem Recht `''` zurück. Das Beispielmodul zeigt so seine
Karte. Ein Modul kann in seinen eigenen Seiten Slots aufrufen, in die dann
Erweiterungen anderer Module einfügen.

## Formularerweiterungen

Ein Modul kann das Formular eines anderen ändern (ein Feld, eine Aktion,
einen Abschnitt in dessen Seite). Dazu registriert es eine Symfony-`AbstractTypeExtension` für den
Formulartyp des anderen Moduls und nennt das andere Modul in `requires()`:
Eine Erweiterung läuft nur, solange das Modul läuft, das sie braucht; ist es
ausgeschaltet, fehlerhaft oder weg, ist sie aus und wird auf der Modulseite
„Pausiert“.

```php
final class ItemTypeExtension extends AbstractTypeExtension
{
    public static function getExtendedTypes(): iterable { yield ItemType::class; }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('beta_nickname', TextType::class, ['mapped' => false, 'required' => false]);
    }
}
```

Aktion und Abschnitt kommen über Slots, die das andere Modul in seiner Seite
aufruft (Aufruf von `slot` mit dem Namen `alpha.actions`).

## Optionale Module

`optional()` nennt Module, die dieses nutzt, wenn sie laufen, aber nicht
braucht. Der Kern lädt sie dann vorher. Was ein solches Modul voraussetzt,
registriert das Bundle nur, wenn dessen Id im Container-Parameter
`vereinshafen.modules.enabled` steht (die Ids der laufenden Module):

```php
public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
{
    parent::loadExtension($config, $container, $builder);
    if (in_array('members', $builder->getParameter('vereinshafen.modules.enabled'), true)) {
        $container->import($this->getPath() . '/config/members.yaml');
    }
}
```

Nimm die Klassen dafür in `config/services.yaml` mit `exclude` aus, sonst
werden sie immer registriert.

## Stylesheets von Modulen

Eine Datei `assets/styles.css` im Modul wird auf jeder Seite eingebunden,
solange das Modul läuft (`<link>` mit `data-turbo-track="dynamic"`, damit
Turbo sie beim Wechsel lädt). Weitere Dateien in `assets/` liegen im
Asset-Namensraum der Id; Stimulus-Controller gehören nach
`assets/controllers/<id mit Bindestrichen>/`. Beim Einschalten kompiliert
Vereinshafen die Assets im Produktivbetrieb; ein fehlgeschlagenes Kompilieren
lässt die früheren Dateien stehen.

## Mail-Vorlagen

Ein Modul, das Mails verschickt, liefert deren Texte als Vorlagen mit.
`mailTemplates()` ist Pflicht und gibt eine Liste von
`Mail\MailTemplateDefinition` zurück (leer, wenn das Modul keine hat):

```php
public function mailTemplates(): array
{
    $mail = dirname(__DIR__) . '/mail';

    return [new MailTemplateDefinition('events.invitation', 'mail.invitation',
        $mail . '/invitation.subject.txt', $mail . '/invitation.body.txt', ['name'])];
}
```

Die Argumente: der Schlüssel `<Modul-Id>.<Name>` (höchstens 190 Zeichen), der
Übersetzungsschlüssel des Namens in der Domäne des Moduls, die absoluten
Pfade der Betreff- und der Textdatei (UTF-8) und die Platzhalter. Ein
Platzhalter ist `[a-z][a-z0-9_]*` und steht als `{{name}}` im Text. Die
Startprüfung lehnt ein Modul ab, dessen Schlüssel nicht mit seiner Id
beginnt, dessen Datei fehlt oder dessen Text einen nicht deklarierten
Platzhalter enthält. Die Administration ändert die Texte unter „System >
Mail > Mail-Vorlagen“; ein geänderter Text hat Vorrang vor der Datei und
verschwindet nicht mit dem Modul.

## Mail senden

`Mail\MailService` (öffentlicher Dienst) legt jede Mail im Postausgang ab; die
Hintergrundarbeit sendet sie. Der Aufruf kehrt sofort zurück und liefert die
Id der Mail:

```php
$id = $this->mails->sendTemplate('events.invitation', new MailAddress('anna@example.org'), ['name' => 'Anna'], reference: 'invitation:42');
$id = $this->mails->send(new MailAddress('anna@example.org'), 'Betreff', 'Text');
```

`sendTemplate` braucht für jeden deklarierten Platzhalter einen Wert; der Wert
wird unverändert eingesetzt. Die optionale `reference` ist eine freie
Zeichenfolge, mit der das Modul seine Mail wiederfindet. `retry($id)` und
`retryFailed()` reihen fehlgeschlagene Mails neu ein. Der Dienst schreibt in
einer eigenen Transaktion und flusht nichts vom Aufrufer.

Wechselt eine Mail ihren Status (erneut eingereiht, gesendet, fehlgeschlagen),
löst der Kern das Ereignis `Mail\MailStateChanged` aus (`id`, `reference`,
`state`). Ein Listener, der eine Ausnahme wirft, wird protokolliert und ändert
nichts. Setze in einer Mail keine Links auf die Assets eines Moduls; ein
ausgeschaltetes Modul liefert sie nicht mehr aus.

## Nachrichten im Hintergrund

Arbeit, die nicht in der Anfrage laufen soll, ist eine Symfony-Messenger-Nachricht
mit einem Handler. Die Nachrichtenklasse trägt `#[AsMessage('async')]`:

```php
#[AsMessage('async')]
final readonly class SendInvitation { public function __construct(public int $id) {} }
```

Der Befehl `vereinshafen:cron` arbeitet die Warteschlange ab. Zwei Folgen:

- Eine Nachricht kann zweimal bearbeitet werden (zum Beispiel nach einem
  harten Abbruch des Laufs); der Handler muss das vertragen. Der Kern prüft
  das bei Mails mit einem bedingten Update.
- Läuft das Modul nicht, bleibt die Nachricht in der Warteschlange und wird
  nach dem Einschalten bearbeitet, meist innerhalb von zehn Minuten; bis
  dahin steht eine Warnung im Log.

## Geplante Aufgaben

Eine wiederkehrende Aufgabe implementiert `Background\ScheduledTaskInterface`
(das Tag setzt die Autokonfiguration):

```php
final class CleanupTask implements ScheduledTaskInterface
{
    public function key(): string { return 'events.cleanup'; }      // beginnt mit der Modul-Id und einem Punkt
    public function isDue(DateTimeImmutable $now, ?DateTimeImmutable $lastRun): bool
    {
        return $lastRun === null || $lastRun < $now->modify('-1 day');   // beide Zeiten in UTC
    }
    public function run(): void { /* ... */ }
}
```

`vereinshafen:cron` fragt jede Minute alle Aufgaben in der Reihenfolge ihrer
Schlüssel, ob sie fällig sind. Der Kern merkt sich das Ende jedes Laufs, auch
eines fehlgeschlagenen; eine Ausnahme wird protokolliert und hält die
anderen Aufgaben nicht auf. Ein Lauf, der abgebrochen wurde, zählt nicht und
beginnt von vorn. Eine Aufgabe läuft höchstens einmal pro Minute und wird nicht
unterbrochen. Halte sie kurz: Solange sie läuft, warten alle Mails und
Nachrichten. Für längere Arbeit schickt sie besser eigene Nachrichten ab.

## Befehle, Übersetzungen, Texte

- Ein Konsolenbefehl ist ein normaler Symfony-Befehl mit `#[AsCommand]`,
  Namen `vereinshafen:<id>:...` (Beispiel `vereinshafen:example:notes`).
- Alle Texte stehen in `translations/<id>.de.yaml`; die Domäne heißt wie die
  Id. Constraint-Meldungen übergibst du schon übersetzt in der eigenen
  Domäne. Zeitstempel gibst du mit `<twig:Core:Date :value="...">` aus (ein
  `DateTimeImmutable` in UTC).
- Eine Liste und ihre Zellen: siehe „Listen“.

## Eigene Bibliotheken

Ein Modul kann `vendor/` mitbringen; das Image hat kein Composer. Baue es
mit `composer install --no-dev --optimize-autoloader` gegen die PHP-Version
der Anwendung, ohne andere Module in `vendor/`, mit Abhängigkeiten, die die
Version des Kerns erfüllt. Der Kern liest `vendor/composer/installed.php` und
die Autoload-Karten, nie `vendor/autoload.php`. Die Version einer Bibliothek,
die die Anwendung hat, gewinnt; eine Klasse, die nur die Kopie des Moduls
hat, wird nicht gefunden. Zwei Module dürfen dieselbe Bibliothek mitbringen.
Ein `files`-Eintrag, der eine vorhandene Funktion neu definiert, ist ein
fataler Fehler; die Startprüfung findet ihn und markiert das Modul als
fehlerhaft. Ein mitgeliefertes Modul (`modules/` der Anwendung) hat kein
eigenes `vendor/`.

## Die Startprüfung

Beim Einschalten und nach jedem Update läuft in einem eigenen PHP-Prozess:
Start, `lint:container`, `cache:warmup`, Prüfung der Controller,
`doctrine:schema:validate --skip-sync` und `lint:twig` für die Templates des
Moduls; danach die Präfixe: Rechte `<id>.`, Tabellen `<id>__`, Routennamen
`<id>_`. Ein Fehler macht das Modul „Fehlerhaft“ und lässt es aus. Nicht
gefunden werden nicht gesetzte Umgebungsvariablen, ein fehlendes
Eltern-Template und ein unbekannter Routenname in einem Template; hilft
nichts, setze `VEREINSHAFEN_SAFE_MODE=1`. Die Befehle `vereinshafen:module:*`
und `vereinshafen:update` starten ohne Module. Die Befehle eines neuen
Ordners sind erst bekannt, nachdem die Modulseite geöffnet oder
`vereinshafen:update` gelaufen ist.
