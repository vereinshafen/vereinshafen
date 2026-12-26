# Module bauen

Ein Modul ist ein Ordner mit einer `composer.json`, einer Manifest-Klasse
und einem Symfony-Bundle. Die Schnittstelle ist vorläufig und wird sich
ändern. Die Vorlage ist das Beispielmodul im eigenen Repository
[vereinshafen/module-example](https://github.com/vereinshafen/module-example):
eine Seite mit Notizen, ein Menüpunkt, ein Recht, eine Karte auf der
Übersicht und ein Befehl. Kopiere es als Anfang. Wie ein Modul in einem
eigenen Repository entsteht, getestet und freigegeben wird, steht in
[Ein Modul im eigenen Repository](./module-repository).

Ein Kernmodul entsteht im Ordner `core-modules/` dieses Repositorys; für seine
Tests trägst du es in `composer.json` unter `autoload-dev` ein
(`"Vereinshafen\\MassMail\\": "core-modules/mass_mail/src/"`) und führst
`composer dump-autoload` aus. Ein Modul in `modules/` braucht das nicht. In
PHPUnit bleiben die Klassen von `members` immer ladbar. Die
Schema-Prüfung `SchemaContractTestCase` installiert zuerst die Module, die das
Modul braucht.

Zum Ausprobieren kopierst du den Ordner (hier das ausgecheckte Beispielmodul) in das Modulverzeichnis der
laufenden Installation und öffnest „System > Module“ (siehe das
Betriebshandbuch, Abschnitt „Module“):

```sh
docker compose cp ../vereinshafen-example-module app:/app/var/data/modules/example
```

`members`, `mass_mail` und `finance` sind Kernmodule: Sie laufen immer. Ein Modul, das
`members` in `requires()` nennt, lässt sich daher immer einschalten; eines mit
`optional()` findet es stets vor. Ein Kernmodul hat keinen Schalter und
steht nicht in der Modulliste.

## Wo im Beispielmodul

Zu jedem Erweiterungspunkt zeigt das Beispielmodul eine Stelle zum Abschauen;
der Rest dieser Seite erklärt sie.

| Erweiterungspunkt | Stelle im Beispielmodul |
|---|---|
| Manifest, Rechte, `optional()` | `src/ExampleModule.php` |
| Bundle, optionaler Teil | `src/ExampleBundle.php`, `config/members.yaml` |
| Routen, Seite ohne Anmeldung | `config/routes.yaml`, `src/NoteController.php`, `src/AboutController.php` |
| Tabellen und Migrationen | `migrations/`, `src/Note.php`, `src/Remark.php` |
| Menü | `src/ExampleMenu.php` |
| Widget der Übersicht | `src/DashboardCard.php` |
| Liste | `src/NoteList.php` |
| Kontoart des Finanzmoduls | `core-modules/finance/src/Account/BankAccountKind.php` (das Beispielmodul hat keine) |
| Formularerweiterung | `src/Member/RemarkFormExtension.php` |
| Ereignisse des Mitgliedermoduls | `src/Member/RemarkListener.php` |
| Mail-Vorlage und Mail senden | `mail/`, `src/NoteMailController.php` |
| Nachricht im Hintergrund, geplante Aufgabe | `src/Member/RemoveOldRemarks.php`, `src/Member/RemarksTask.php` |
| Befehl | `src/ListNotesCommand.php` |
| Stylesheet | `assets/styles.css` |

Ein größeres Beispiel mit Live-Komponente und Stimulus-Controllern ist
`core-modules/mass_mail` (siehe „Live-Komponenten und Stimulus-Controller“).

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
    "name": "vereinshafen/module-example",
    "type": "vereinshafen-module",
    "version": "1.0.0",
    "autoload": { "psr-4": { "Vereinshafen\\Example\\": "src/" } },
    "extra": { "vereinshafen": { "module": "Vereinshafen\\Example\\ExampleModule", "requires-core": "^0.1" } }
}
```

`requires-core` nennt die Versionen von Vereinshafen, zu denen das Modul
passt. Ohne die Angabe lässt sich das Modul nicht einschalten (Einzelheiten
in [Ein Modul im eigenen Repository](./module-repository#passende-versionen-angeben)).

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
    public function optional(): array { return ['members']; }         // Ids, die vor diesem geladen werden, wenn sie laufen
    public function rights(): array { return [new Right(self::USE, 'right.use', false)]; }
    public function mailTemplates(): array                            // siehe „Mail-Vorlagen“
    {
        $mail = dirname(__DIR__) . '/mail';

        return [new MailTemplateDefinition('example.notes', 'mail.name', $mail . '/notes.subject.txt', $mail . '/notes.body.txt', ['count', 'notes'])];
    }
}
```

Das Manifest implementiert nur `ModuleInterface`: Es erbt von keiner
eigenen Klasse und benutzt kein Trait aus dem Modul. Bei einer Übernahme
einer neuen Version fragt die Anwendung das Manifest, bevor sie die neuen
Dateien prüft; ein Ladefehler durch Klassen, die zwischen alten und neuen Dateien nicht zusammenpassen, würde
dabei nicht abgefangen. `version()` muss sich mit jedem Release ändern, denn
daran erkennt die Anwendung eine neue Version (siehe
[Eine neue Version übernehmen](module-repository#eine-neue-version-ubernehmen)).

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

Die Routennamen beginnen mit `<id>_`. Jede Seite muss sagen, wer sie
aufrufen darf: mit `#[IsGranted(...)]` und einem Recht des Moduls an der
Klasse oder der Methode (siehe „Rechte und Zugriffsprüfungen“), mit der
Routen-Option `public: true` für eine öffentliche Seite oder mit
`options: ['login_only' => true]`, wenn jede angemeldete Person sie sehen darf
oder der Controller das Recht selbst prüft. Eine Seite, die nichts davon
sagt, beantwortet der Kern mit 403 „access denied“. Ein ausgeschaltetes
Modul antwortet mit 404.

```php
#[Route('/mine', name: 'example_mine', options: ['login_only' => true])]
```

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
Update auch die ausgeschalteter Module. Ein Modul, das nicht zur laufenden
Version passt, überspringen beide.

## Menü

Ein Dienst, der `Menu\MenuContributorInterface` implementiert (per
Autokonfiguration mit dem Tag `vereinshafen.menu`), liefert Einträge:

```php
yield new MenuItem('menu', 'example', 'example_index', 'inbox', right: ExampleModule::USE);
```

Die Argumente: Beschriftungsschlüssel, Übersetzungsdomäne, Routenname, Icon,
dann `section` (`MenuItem::CLUB`, Standard, oder `MenuItem::SYSTEM`),
`order` (Standard 100), `right` (ein Recht für `is_granted`; ohne es sehen
alle den Eintrag), `children` und `activeRoutes`. Das Icon ist der Name eines Icons des Kerns
(`assets/tabler/icons/`) oder ein eigener Pfad wie `@Example/icons/x.svg`.

Weitere Seiten desselben Moduls gehören als Untermenü darunter:

```php
yield new MenuItem('menu', 'example', 'example_index', 'inbox', right: ExampleModule::USE, children: [
    new MenuItem('settings.title', 'example', 'example_settings', '', right: ExampleModule::USE),
]);
```

Die Unterpunkte erscheinen nur, solange der Eintrag oder einer von ihnen
geöffnet ist; Abschnitt, Icon und Reihenfolge eines Unterpunkts zählen nicht,
sein `right` schon. Hat ein Eintrag nur sichtbare Unterpunkte, bleibt er
sichtbar. `activeRoutes` nennt weitere Routen, auf denen der Eintrag als
geöffnet markiert wird (etwa die Bearbeiten-Seite eines Unterpunkts). Für den
Weg zurück von einer Unterseite setzt du im Layout-Block `back` einen
`Core:BackLink` (siehe Komponenten im Entwicklerhandbuch).

## Slots

Ein Slot ist eine Stelle in einer Seite, an der Module Inhalt einfügen. Die
Seite ruft ihn auf:

```twig
{{ slot('members.member.detail', {'member': member}) }}
```

Ein Modul füllt
einen Slot mit einem Dienst, der `Slot\SlotContributorInterface`
implementiert (Tag `vereinshafen.slot`): `slots()` nennt die Slots,
`render($slot, $context)` liefert das HTML. Prüfe das Recht in `render()`
und gib bei fehlendem Recht `''` zurück. Eigene Seiten können unter dem Titel eine Zeile ausgeben, indem sie
den Block `subtitle` des Layouts füllen. Ein Modul kann in seinen eigenen Seiten Slots aufrufen, in die dann
Erweiterungen anderer Module einfügen.

Zwei Slots gehören dem Kern und haben keinen Kontext (`{}`); sie erscheinen
auch für Besucher, die nicht angemeldet sind, denn `render()` läuft ohne
Anmeldung. Prüfe im Dienst also selbst, wem du was zeigst.

| Slot | Stelle |
|------|--------|
| `core.login` | Auf der Anmeldeseite unter dem Formular und dem Verweis „Passwort vergessen“, durch eine Linie abgesetzt. Liefert kein Modul Inhalt, bleibt die Seite wie sie war, auch ohne Linie. |
| `core.notice` | Über dem Inhalt jeder Seite mit dem Rahmen der Anwendung, vor den Meldungen der Seite, und auf jeder Seite im Kartenlayout (Anmeldung, „Passwort vergessen“, Passwort setzen, Bestätigung einer E-Mail-Adresse, Fehlerseiten). Ohne Inhalt bleibt nichts zurück. |

```php
public function slots(): array
{
    return ['core.login', 'core.notice'];
}

public function render(string $slot, array $context): string
{
    return $slot === 'core.notice' ? '<div class="alert alert-info">Am Samstag ist der Hafen gesperrt.</div>' : '';
}
```

Nicht erscheinen die beiden Slots in der Einrichtung, bei der Wiederherstellung
einer Sicherung, auf der Seite des Updates und auf der Wartungsseite.

## Widgets der Übersicht

Die Übersicht besteht aus Widgets; jedes Konto ordnet sie selbst an. Ein Modul
bringt ein Widget mit einem Dienst, der `Core\Dashboard\DashboardWidgetInterface`
implementiert. Das Interface trägt das Tag `vereinshafen.dashboard_widget`
selbst; ein Dienst mit Autokonfiguration braucht nichts weiter.

```php
final class DashboardCard implements DashboardWidgetInterface
{
    public function key(): string { return 'example.notes'; }
    public function label(): string { return $this->translator->trans('widget.label', [], 'example'); }
    public function size(): DashboardWidgetSize { return DashboardWidgetSize::Card; }
    public function inDefaultSet(): bool { return true; }
    public function defaultOrder(): int { return 0; }

    public function render(): string
    {
        if (!$this->authorization->isGranted(ExampleModule::USE)) {
            return '';
        }
        return $this->twig->render('@Example/_dashboard_card.html.twig', ['count' => $count]);
    }
}
```

- `key()` heißt `<Modul-Id>.<Name>` und bleibt stabil, denn unter ihm speichert
  die Übersicht die Anordnung.
- `label()` ist der übersetzte Name in der Auswahl „Widget hinzufügen“.
- `size()` ist `Card` (obere Reihe) oder `Box` (untere Reihe). Das HTML bringt
  seine Spalte selbst mit: eine Karte mit `<twig:Core:DashboardCard>`, ein
  Kasten mit `col-lg-8` oder `col-lg-4` und einer Karte darin.
- `inDefaultSet()` sagt, ob das Widget ohne eigene Wahl erscheint.
  `defaultOrder()` ordnet diese Widgets: höher steht zuerst. Sobald ein Konto
  die Übersicht ändert, gilt seine Reihenfolge; später hinzukommende
  Standard-Widgets stehen hinter ihr.
- `render()` liefert das HTML. Prüfe das Recht dort und gib bei fehlendem Recht
  `''` zurück: Dann wird das Widget weder gezeigt noch zur Auswahl angeboten.

Die Anordnung steht in der Tabelle `core__dashboard_layout` (Konto,
Widget-Schlüssel, Position, versteckt), nur für Konten, die „Anpassen“
benutzt haben. Ein Widget, das es nicht mehr gibt, wird übersprungen. Wird ein
Mitglied gelöscht, löscht der Kern auch seine Anordnung.

## Einstellungskarten

Die Seite „Einstellungen“ im Menü System (`/system/settings`) ist der Ort für
die Schalter von Modulen. Ein Dienst, der `Settings\SettingsContributorInterface`
implementiert (Tag `vereinshafen.settings`), fügt eine Karte mit eigenem
Formular hinzu: `key()` benennt sie, `right()` nennt das Recht, das man zum
Sehen und Speichern braucht, `render()` liefert das HTML der Karte und
`handle($request)` speichert ihr Formular und gibt `true` zurück, wenn die
Anfrage es enthielt. Die Seite zeigt nur Karten, deren Recht der Benutzer hat,
und der Menüeintrag erscheint, sobald mindestens eine Karte erscheint.

`render()` liefert nur die Felder, ohne `<form>`: Der Kern umgibt jede Karte
mit einem eigenen Formular (POST, multipart) samt Feld `_card` und CSRF-Token
und prüft das Token, bevor er `handle()` aufruft. Fehlt es oder ist es falsch,
oder darf die Person die Karte nicht, antwortet er mit „access denied“ und
nichts wird gespeichert.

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

Das Beispiel dafür ist `RemarkFormExtension`, die dem Mitgliedsformular das
Feld „Bemerkung“ gibt. Das Mitgliedsformular zeigt Felder von Erweiterungen in
einer eigenen Karte „Weitere Angaben“. Dazu gilt:

- Die Option `member_id` des Formulars trägt die Id des Mitglieds (beim
  Anlegen `null`); setze damit `data` des Felds. Die Id eines neuen Mitglieds
  gibt es erst nach dem Speichern: Hänge dich dafür an das Ereignis
  `MemberSaved` (`RemarkListener`) und gib den Wert über einen kleinen Dienst
  weiter (`RemarkCarrier`, mit `ResetInterface`).
- Das Feld ist `mapped: false`. Der `POST_SUBMIT`-Listener braucht eine
  negative Priorität (-10); bei 10 meldet `isValid()` auch bei einem
  ungültigen Formular `true`.
- Das Formular hat ein leeres Block-Präfix: Gib dem Feld die Modul-Id als
  Präfix (`example_remark`) und ein eigenes `translation_domain`.
- Mitglied und Wert werden mit zwei `flush()` gespeichert; schlägt der
  Listener fehl, ist das Mitglied schon gespeichert.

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
werden sie immer registriert. Das Beispielmodul macht es so: `optional()`
nennt `members`, `config/members.yaml` registriert `src/Member/`. Fallen:

- Eine Entität speichert die Id nur als einfache Zahl (`Remark::memberId`);
  eine Beziehung zu `Member` lässt die Startprüfung scheitern, wenn
  `members` aus ist oder fehlt.
- Keine Klasse in `src/` außerhalb des optionalen Teils erbt von einer Klasse
  des optionalen Moduls oder implementiert sie. Typangaben, `use` und
  `X::class` schaden nicht.
- Ein Fehler im optionalen Teil fällt erst auf, wenn das andere Modul läuft:
  Es wird dann „Fehlerhaft“ mit dem Fehler deines Moduls. Teste mit beiden
  Modulen eingeschaltet.
- Wird ein Mitglied gelöscht, während dein Modul aus ist, bleibt seine Zeile
  zurück, denn niemand empfängt `MemberDeleted`. Räume sie mit einer
  geplanten Aufgabe auf (`RemarksTask`).

## Stylesheets von Modulen

Eine Datei `assets/styles.css` im Modul wird auf jeder Seite eingebunden,
solange das Modul läuft (`<link>` mit `data-turbo-track="dynamic"`, damit
Turbo sie beim Wechsel lädt). Weitere Dateien in `assets/` liegen im
Asset-Namensraum der Id; Stimulus-Controller gehören nach
`assets/controllers/<id mit Bindestrichen>/`. Beim Einschalten kompiliert
Vereinshafen die Assets im Produktivbetrieb; ein fehlgeschlagenes Kompilieren
lässt die früheren Dateien stehen.

## Live-Komponenten und Stimulus-Controller

Ein Modul kann eine Symfony-UX-Live-Komponente mitbringen; der Kern ändert
dafür nichts. Die Klasse trägt `#[AsLiveComponent('MassMail:Compose',
template: '@MassMail/compose.html.twig')]` und liegt in `src/`, sodass sie
`config/services.yaml` registriert. Beispiel: `core-modules/mass_mail`
(`Compose`, `ComposeController`). Fallen:

- Die Adresse `/_components/<Name>` ist eine eigene Route. Die Klasse trägt
  `#[IsGranted(...)]` mit einem Recht oder `#[LoginOnly]`
  (`Vereinshafen\Core\Access\LoginOnly`), wenn jede angemeldete Person sie
  nutzen darf oder die Komponente das Recht selbst prüft. Trägt sie nichts
  davon, verweigert der Kern die Anzeige, jede Aktion und das Einbetten in
  eine Seite mit 403 „access denied“; eine Seite, die eine Komponente
  einbettet, die die Person nicht nutzen darf, wird als Ganzes verweigert. Bei
  `#[IsGranted]` ohne Bereich genügt ein Recht, das die Person in mindestens
  einem Bereich hat.
- Das Template hat genau ein Wurzelelement mit `{{ attributes }}`.
- Hat die Komponente ein Formular (`ComponentWithFormTrait`), braucht es einen
  Namen. Mit leerem Namen wirft jede Eingabe im Browser `Invalid model name`,
  während `submitForm()` im Test grün bleibt. Die Werte in `formValues` sind
  Zeichenketten. Gruppen von Optionsfeldern und Kästchen zeichnest du von
  Hand (`Core:FormRow` passt nicht) und rufst vor `form_rest` `setRendered()`
  auf. Eine Bedingung wie „mindestens ein Status“ gilt nur für eine
  Auswahl: nutze eine `Callback`-Prüfung.
- Eine Antwort mit 422 erscheint in der Browserkonsole als Fehler.
- Das Senden darf nicht allein an einer Live-Aktion hängen: Ein zweiter Klick
  während einer späten Antwort sendet doppelt. Die Aktion prüft und legt den
  Entwurf an; der letzte Schritt ist ein gewöhnlicher POST mit Weiterleitung
  (303), und der Server hat seine eigene Sperre: ein bedingtes `UPDATE ... SET
  state = 'sending' WHERE state = 'draft'` als erste Anweisung einer
  Transaktion (`MailingService`). Lade und prüfe den Datensatz vor der
  Transaktion, sonst wirft MariaDB bei zwei gleichzeitigen Anfragen eine
  `DeadlockException`. Zählt das `UPDATE` nur Zeilen, deren Wert sich ändert
  (pdo_mysql), ist die Zahl nur dann eine Entscheidung, wenn der Zustand sich
  ändert.
- Ein Dialog innerhalb der Komponente wird mit einem versteckten Knopf mit
  `data-bs-toggle` geöffnet (ein Modul kann Tablers `Modal` nicht
  importieren). „Senden“ muss der erste Absende-Knopf des Formulars sein,
  sonst umgeht die Eingabetaste den Dialog; nach dem Schließen gibst du dem
  Knopf den Fokus zurück.

Ein Stimulus-Controller liegt in `assets/controllers/<id mit
Bindestrichen>/` und heißt dann `<id-mit-Bindestrichen>--<name>`
(`upload_controller.js` in `mass-mail/` wird `mass-mail--upload`).
Nach dem Einschalten ändert sich die Import-Map, Turbo lädt die Seite neu, und
der Controller läuft. Ändert er ein Feld der Komponente, löse das Ereignis
`change` aus, nicht `input`; sonst schickt die Komponente den alten Text:

```js
field.setRangeText(text, field.selectionStart, field.selectionEnd, 'end');
field.dispatchEvent(new Event('change', { bubbles: true }));
```

Im Test treibt `InteractsWithLiveComponents` die Komponente mit dem
angemeldeten Client (`createLiveComponent('MassMail:Compose', [], $client)`;
danach `$client->catchExceptions(true)`). Setze Kästchengruppen mit `set()`
im Ganzen; `submitForm()` verliert leere Listen.

## Mails an viele und Verweise auf Mitglieder

Ein Modul, das auf Mitglieder verweist, speichert sie wie `mass_mail`:
`member_id` ist nullbar mit Fremdschlüssel `ON DELETE SET NULL` (die
Migration setzt `onDelete` mit `ensureForeignKey`), `name` und `email`
werden bei Bedarf kopiert. Ein gelöschtes Mitglied erkennst du an
`member_id IS NULL`, nie an seiner Id: `MemberDeleted` kommt erst nach dem
Löschen. Räume nach dem Ereignis und in einer geplanten Aufgabe auf, denn das
Einschalten eines Moduls hat keinen Haken. Beim Löschen eines Mitglieds
löscht `MemberService` in derselben Transaktion jede Mail an seine Adresse
(`MailService::forgetAddress`, ohne Rücksicht auf Zustand, Verweis und
Schreibweise; hat ein anderes Mitglied dieselbe Adresse, bleiben die Mails, die es beim
Namen nennen).
Hältst du die Id einer Mail, räume sie mit `MailService::forget($ids)` auf.
Gibt es die Mail nicht mehr, behält ein Empfänger seinen letzten Stand, denn
gesendete und fehlgeschlagene Mails verlassen den Postausgang nach der
eingestellten Frist; nur wer noch auf den Versand wartete, gilt dann als
fehlgeschlagen. `mass_mail` macht das in `MailingTracker` so. Eine Mail an eine frühere Adresse
findet `forgetAddress` nicht.

Um den Stand der Empfänger nachzuführen, genügt `MailStateChanged` nicht:
Wurde das Modul ausgeschaltet, während Mails gesendet wurden, oder starb der
Prozess mitten im Versand (Zeile im Postausgang bleibt `sending`), erfährt
niemand davon. `mass_mail` gleicht deshalb jede Minute in einer geplanten
Aufgabe mit dem Postausgang ab (`MailingTracker`, mit Index auf
`mail_message_id`); eine Mail, die über 10 Minuten `sending` bleibt, zählt als
unklar.

Ein Durchlauf von `vereinshafen:cron` sendet etwa 850 Mails in 50 s; der Rest
folgt im nächsten. 1000 Empfänger legt eine Anfrage in rund 4 s in einer
Transaktion ab (3000 in 11 s, die Grenze von 30 s liegt bei etwa 7000).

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

Die Textdatei endet auf `.body.html` (formatierter Text) oder `.body.txt`
(reiner Text, bleibt gültig und wird als HTML mit Absätzen gespeichert). Der
Text einer `.html`-Datei durchläuft beim Speichern und beim Senden den
Sanitizer des Kerns; erlaubt sind Absätze, Überschriften, Listen, Links
(`http`, `https`, `mailto`, oder genau ein Platzhalter), fett, kursiv,
Ausrichtung und Farben, keine Bilder und keine Klassen. Ein Link auf einen
Platzhalter schreibst du so: `<a href="{{link}}">{{link}}</a>`.

Trägt die Mail einer Vorlage einen Anmeldelink oder ein anderes Geheimnis,
setzt die Vorlage als letztes Argument `confidential: true`; der Text einer
solchen Mail erscheint nie auf den Mailseiten, nur ein Hinweis.

Die Argumente: der Schlüssel `<Modul-Id>.<Name>` (höchstens 190 Zeichen), der
Übersetzungsschlüssel des Namens in der Domäne des Moduls, die absoluten
Pfade der Betreff- und der Textdatei (UTF-8) und die Platzhalter. Ein
Platzhalter ist `[a-z][a-z0-9_]*` und steht als `{{name}}` im Text. Die
Startprüfung lehnt ein Modul ab, dessen Schlüssel nicht mit seiner Id
beginnt, dessen Datei fehlt oder dessen Text einen nicht deklarierten
Platzhalter enthält. Die Administration ändert die Texte unter „System >
E-Mail > Vorlagen“; ein geänderter Text hat Vorrang vor der Datei und
verschwindet nicht mit dem Modul.

## Mail senden

`Mail\MailService` (öffentlicher Dienst) legt jede Mail im Postausgang ab; die
Hintergrundarbeit sendet sie. Der Aufruf kehrt sofort zurück und liefert die
Id der Mail:

```php
$id = $this->mails->sendTemplate('events.invitation', new MailAddress('anna@example.org'), ['name' => 'Anna'], reference: 'invitation:42');
$id = $this->mails->send(new MailAddress('anna@example.org'), 'Betreff', 'Text');
$id = $this->mails->sendHtml(new MailAddress('anna@example.org'), 'Betreff', '<p>Text <strong>fett</strong></p>');
```

`sendHtml` nimmt formatierten Text, macht ihn mit `Mail\MailHtml::sanitize`
sicher und leitet den Textteil selbst ab; `send` nimmt reinen Text und
speichert ihn auch als HTML. Beim Senden setzt `MailComposer` den Rahmen (Logo,
Kopf, Fuß) um den Text; das Logo ist das einzige Bild einer Mail. Werte für
Platzhalter setzt `MailHtml::fill` maskiert ein. Für ein Formularfeld mit dem
Editor nimmst du `Mail\MailHtmlType` (Option `placeholders`: eingefügter Text
zu Beschriftung); `MailService::preview` und `sendTest` bauen Vorschau und
Testmail für eine Seite wie die der Vorlagen, `MailTester` prüft dabei Limit
und Zeit.

`sendTemplate` braucht für jeden deklarierten Platzhalter einen Wert; der Wert
wird unverändert eingesetzt. Die optionale `reference` ist eine freie
Zeichenfolge, mit der das Modul seine Mail wiederfindet. `retry($id)` und
`retryFailed()` reihen fehlgeschlagene Mails neu ein; `retry` beginnt wieder
mit drei Versuchen, `retryFailed` lässt unklare Mails aus. Der Dienst schreibt in
einer eigenen Transaktion und flusht nichts vom Aufrufer.

Beide Methoden nehmen als letzten Parameter `attachments`, eine Liste von Ids
aus `FileStorage` (siehe „Dateien speichern“). Die Mail verweist nur auf die
Dateien; beim Senden liest der Kern sie. Fehlt eine, ist die Mail
fehlgeschlagen, mit dem Grund. `cancel($ids)` löscht die wartenden Mails unter
den Ids und beendet die automatischen Versuche der Mails, die gerade gesendet
werden; es liefert die Zahl der gelöschten Mails. Eine Mail, die in diesem
Augenblick unterwegs ist, kann noch ankommen. `forget($ids)` löscht dagegen
Mails in jedem Stand.

Der gespeicherte Stand einer Mail ist `queued`, `sending`, `sent` oder
`failed`. Hat der Server den Empfang nicht eindeutig bestätigt, bleibt die Mail
in `sending` und wird nach 10 Minuten als unklar angezeigt; ein Modul, das
eigene Stände pflegt, speichert dafür `unclear` (so macht es das Serienmail-Modul
in `RecipientState`), denn die Mail im Postausgang kann verfallen. Konnte der
Server nicht erreicht werden, setzt der Kern die Mail nach etwa 5 und etwa 30
Minuten wieder auf `queued`; `MailStateChanged` kommt dabei nicht.

Wechselt eine Mail ihren Status (erneut eingereiht, gesendet, fehlgeschlagen),
löst der Kern das Ereignis `Mail\MailStateChanged` aus (`id`, `reference`,
`state`). Ein Listener, der eine Ausnahme wirft, wird protokolliert und ändert
nichts. Setze in einer Mail keine Links auf die Assets eines Moduls; ein
ausgeschaltetes Modul liefert sie nicht mehr aus.

## Dateien speichern

Ein Modul, das Dateien von Benutzern aufbewahrt, nutzt `File\FileStorage`
(öffentlicher Dienst). Der Dienst legt die Datei unter
`<Datenverzeichnis>/files/<Modul-Id>/` mit zufälligem Namen ab und merkt sich
eine Zeile in `core__file` mit Namen, Typ (aus dem Inhalt erkannt), Größe und
Prüfsumme:

```php
$file = $this->files->store('events', $uploadedFile);   // UploadedFile oder Pfad einer Datei
$id = $file->getId();
$stream = $this->files->open($id);                       // der Aufrufer schließt ihn
$this->files->delete($id);                               // nach dem Commit, nicht in einer Transaktion
```

Der Besitzer ist die Modul-Id (Kleinbuchstaben, Ziffern, Unterstriche). Der
Name wird bereinigt gespeichert: ohne Pfad, ohne Steuerzeichen, höchstens 255
Zeichen. `get($id)` und `open($id)` werfen `FileUnavailableException`, wenn es
die Datei nicht gibt, ihr Inhalt fehlt oder ihre Größe nicht mehr stimmt.
`delete($id)` entfernt zuerst die Zeile, dann den Inhalt; vorher löschst du
deine Verweise und committest, sonst wirft es eine `LogicException`.

Der Dienst liefert keine Datei aus. Das tut der Besitzer nach seiner eigenen
Rechteprüfung, mit `File\FileDownload::response($id, $owner)`: eine
`StreamedResponse`, immer als Anhang (`Content-Disposition: attachment`, mit
`nosniff`), nie im Browser angezeigt. Gehört die Datei einem anderen Besitzer als
`$owner` (der Modul-Id), antwortet der Dienst wie bei einer fehlenden Datei
(`FileUnavailableException`, in der Anwendung 404); ein Modul kommt so nicht
an die Dateien eines anderen. Fremdschlüssel auf `core__file` legt das
Modul selbst an; Beispiele sind `core__mail_attachment` und
`mass_mail__attachment`.

### Uploads für Dienste mit Pfaden

Dienste, die den Pfad einer Datei nehmen (`BookingService::attachReceipt()`,
`MassMail\MailingAttachments::attach()`), legen sie unter dem Dateinamen des
Pfades ab. Ein Upload hat vom Server einen Zufallsnamen; eine Seite oder
Komponente eines Moduls gibt ihn deshalb mit `File\UploadFolder` (öffentlicher
Dienst) weiter:

```php
$path = $this->uploads->place($uploadedFile);   // <Datenverzeichnis>/upload/<Zufall>/<Originalname>
try {
    $this->bookings->attachReceipt($id, $path);
} finally {
    $this->uploads->remove($path);
}
```

`place()` verschiebt den Upload in einen eigenen Ordner und gibt den Pfad
zurück; der Dateiname ist der bereinigte Originalname des Browsers. `remove()`
löscht nur diesen Ordner und nichts anderes; rufe es in einem `finally` auf, wie
`ReceiptController::add()` im Finanzmodul. Ordner, die älter als einen Tag sind,
räumt `place()` beim nächsten Aufruf ab. Eine erzeugte Datei oder ein Download
braucht das nicht: ihr Pfad geht unmittelbar an den Dienst.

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

## Wer handelt

Die Dienste der Finanzen, der Mitglieder und der Mailentwürfe fragen
`Access\Actor`, wer gerade handelt, und nehmen den Namen für das Protokoll von
dort; ein Modul reicht ihnen keinen Autor hinein. Auch die Dienste des
Kerns, die eine Prüfung haben (siehe „Dienste zum Schreiben“), fragen
`Actor`, etwa `Role\RoleGranting::grant()` und `revoke()`. Nur die lesenden Methoden `grantable($actor)` und
`mayRevoke($actor, $grant)` nehmen einen Akteur vom Aufrufer entgegen. Wer
handelt, hängt vom Weg ab:

| Weg | Wer handelt |
| --- | --- |
| Seite oder Aktion in einer Anfrage | die angemeldete Person, ohne Anmeldung niemand |
| Serverbefehl eines Moduls | das System |
| Geplante Aufgabe und Nachricht in der Warteschlange | das System, auch wenn die Webadresse `vereinshafen:cron` auslöst |
| Listener von `SetupCompleted` (Einrichtung) und `MemberDeleted` (Mitglied gelöscht) | das System |
| Listener von `MemberSaved` (Mitglied gespeichert) | wie die Seite, die speichert: die angemeldete Person |

Das System hat jedes Recht, kann sich nicht anmelden und steht im Protokoll
und in den Listen als „System“. Niemand handelt nur in einer Anfrage ohne
Anmeldung; dort verweigert ein Dienst die Änderung oder bricht ab (die
Prüfungen mit Recht werfen `AccessDeniedException`, die Mailentwürfe und das
Buchungsprotokoll eine `LogicException`). Eine Seite verlangt deshalb die
Anmeldung, bevor sie schreibt. Welche Dienste es gibt und was jeder selbst prüft,
steht im Kapitel [Dienste zum Schreiben](#dienste-zum-schreiben).

Eine Seite prüft das Recht, bevor sie Arbeit in die Warteschlange stellt:
Die Nachricht läuft später als System, und der Handler fragt nicht mehr, ob
die Person es durfte.

Ein Modul darf `Actor` selbst einbinden:

```php
$principal = $this->actor->require('events.edit', $areaId);   // AccessDeniedException ohne das Recht
$this->actor->principal();        // die Person, das System oder null
$this->actor->requireOwn($key);   // nur das eigene Konto; das System ist keins
$this->actor->requireSystem();    // nur das System
```

`SystemScope` ist nicht per Typ einbindbar und gehört nicht zur
Schnittstelle der Module; ein Modul nutzt es nicht.

## Dienste zum Schreiben

Wer Daten des Kerns oder eines Kernmoduls schreiben will, ruft deren Dienste
auf, nie die Tabellen. Diese Dienste verlassen sich nicht auf die Seite, die sie
aufruft; wer sie aufruft, ob Seite, Live-Komponente, Serverbefehl oder Modul,
die Prüfung läuft im Dienst. Sie sind wie die übrige Schnittstelle der Module
vorläufig: Namen und Parameter können sich ändern. Die Dienste eines Kernmoduls
braucht nur, wer es in `requires()` seines Manifests nennt (`members`, `finance`,
`mass_mail`, `login`); die Dienste des Kerns stehen jedem Modul offen. Wer dabei
als Akteur gilt, steht in „Wer handelt“ weiter oben; die Tabellen unten nennen je
Dienst alle öffentlichen Methoden und was er selbst prüft.

- Fehlt dem Akteur das Recht, das die Aktion braucht, wirft der Dienst
  `AccessDeniedException`. Gehört die Aktion zu einem Konto (das Passwort der
  Administration, der zweite Faktor), muss der Akteur dieses Konto sein; das
  System ist keins. Was nur aufräumt, etwa `RoleGranting::forget()` nach dem
  Löschen eines Kontos, darf nur das System.
- Verletzt die Eingabe eine Regel, die auch das Formular hat (leer, zu lang,
  falsches Format, ein Passwort unter 12 Zeichen, eine zweite Einrichtung),
  wirft der Dienst `Validation\InputRefusedException`. Sie ist eine
  `InvalidArgumentException` und nennt je Feld die Meldungen
  (`$e->fields`, `$e->of('email')`); die Felder heißen wie im Formular.

```php
try {
    $this->passwords->reset('kurz');
} catch (InputRefusedException $refusal) {
    foreach ($refusal->of('new_password') as $message) {
        echo $this->rules->text($message);   // derselbe deutsche Text wie im Formular
    }
}
```

`Validation\InputRules::check()` prüft Werte gegen Constraints und wirft diese
Ausnahme; `onto($form, $refusal)` hängt die Meldungen an die gleichnamigen
Felder eines Formulars. Ein Modul kann beides für eigene Dienste nutzen. Die
Regeln stehen in der statischen Methode `constraints()` des Dienstes; das
Formular nimmt sie von dort. Andere Verstöße melden eigene Ausnahmen des
Dienstes (ein doppelter Name, ein Datensatz in Benutzung, eine abgelehnte
Buchung); sie stehen in den Docblocks der Methoden.

Ohne eigene Prüfung bleiben: Mails ablegen, abbrechen und vergessen
(`MailService::send*`, `forget`, `cancel`, `forgetAddress`), der Versand samt
Kontingent, `Settings\Settings::set()` (die Speicher darüber prüfen),
`File\FileStorage::store()` und `delete()`, die Schritte der Anmeldung (Prüfung
des zweiten Faktors, Neuberechnen des Passwort-Hashs) und die Schritte von
Einrichtung, Update und Notfall, die ohne Anmeldung laufen. Die Seite oder das
Modul, das sie aufruft, prüft das Recht vorher.

### Bereiche

| Dienst | Methoden | Prüft selbst |
| --- | --- | --- |
| `Core\Area\AreaService` | `create()`, `rename()`, `archive()`, `restore()` | Verlangt `core.roles.manage`. Der Name darf nicht leer, nicht zu lang und nicht schon vergeben sein, sonst wirft der Dienst `InvalidNameException`. |

### Rollen und ihre Vergabe

| Dienst | Methoden | Prüft selbst |
| --- | --- | --- |
| `Core\Role\RoleService` | `create()`, `createIfAbsent()`, `holderCount()`, `delete()`, `update()`, `grant()`, `revoke()` | Verlangt `core.roles.manage`; `grant()` und `revoke()` darf nur das System. Der Name wird wie bei Bereichen geprüft (`InvalidNameException`), ein unbekanntes Recht wirft `UnknownRightException`. `holderCount()` liest nur. |
| `Core\Role\RoleGranting` | `grantable()`, `grant()`, `revoke()`, `mayRevoke()`, `grantsOf()`, `forget()` | `grant()` und `revoke()` fragen den Akteur und lassen nur zu, was er vergeben darf; sonst wirft der Dienst `RoleGrantRefusedException` (nicht erlaubt, Bereich fehlt oder unbekannt, doppelt, unbekannte Vergabe), ohne Akteur `AccessDeniedException`. `forget()` darf nur das System. `grantable()`, `mayRevoke()` und `grantsOf()` lesen nur und nehmen den Akteur vom Aufrufer. |

### Mitglieder mit Status, Rang und eigenen Feldern

| Dienst | Methoden | Prüft selbst |
| --- | --- | --- |
| `Members\Member\MemberService` | `constraints()`, `create()`, `update()`, `delete()` | Verlangt `members.write`. Pflichtangaben, Längen, Adresse, Land, Zeiträume der Mitgliedschaft und Typ und Auswahl der eigenen Felder: `InputRefusedException`, bevor etwas geschrieben wird; die Felder heißen wie im Formular (`first_name`, `email`, `periods`, `custom.f<Id>`). Eine schon vergebene Adresse wirft `MemberEmailTakenException`. Der Autor im Protokoll ist der Akteur. |
| `Members\Status\StatusService` | `create()`, `update()`, `delete()` | Verlangt `members.write`. Der Name wird geprüft (`InvalidNameException`); ein Status, den Mitglieder tragen, lässt sich nicht löschen (`InUseException`). |
| `Members\Rank\RankService` | `constraints()`, `create()`, `update()`, `delete()` | Verlangt `members.write`. Name (`InvalidNameException`) und Beitrag (`InputRefusedException`) werden geprüft; ein Rang in Benutzung lässt sich nicht löschen (`InUseException`). |
| `Members\Field\FieldService` | `create()`, `update()`, `delete()` | Verlangt `members.write`. Bezeichnung (`InvalidNameException`), Auswahlwerte und die Zahl der Felder in der Liste (`InvalidFieldException`); ein Feld in Benutzung lässt sich nicht ändern, wo es Werte entwertet (`InUseException`). |

### Bank- und Kassenkonten

| Dienst | Methoden | Prüft selbst |
| --- | --- | --- |
| `Finance\Account\AccountService` | `constraints()`, `create()`, `update()`, `normalise()` | Verlangt `finance.configure`. `create(string $name, string $kind, Area $area, int $openingBalanceCents, DateTimeImmutable $openingDate, ?string $identifier = null)`; `update()` nimmt vorn das Konto und sonst dieselben Angaben. `$kind` ist der Schlüssel einer Kontoart. Name (`InvalidNameException`), Länge der Kennung, ein bekannter, nicht archivierter Bereich und eine Art, die ein laufendes Modul liefert (`InputRefusedException`, Feld `kind`; `update()` lässt die gespeicherte Art eines Kontos unbekannter Art zu); die Kennung prüft `checkIdentifier()` der Art, ein Verstoß steht im Feld `identifier` (`InputRefusedException`); `update()` lehnt ein Eröffnungsdatum ab, das nach einer Buchung liegt (`OpeningDateException`). `normalise()` ändert nichts und bringt eine Kennung in die gespeicherte Form. |

### Kategorien

| Dienst | Methoden | Prüft selbst |
| --- | --- | --- |
| `Finance\Category\CategoryService` | `create()`, `update()`, `archive()`, `restore()` | Verlangt `finance.configure`. Der Name darf nicht leer, nicht zu lang und in der Art (Einnahme, Ausgabe) nicht schon vergeben sein (`InvalidNameException`). |
| `Finance\Category\TaxSpheres` | `enabled()`, `save()` | `save()` verlangt `finance.configure`. `enabled()` liest nur. |

### Buchungen mit Aufteilungen, Umbuchungen und Belegen

| Dienst | Methoden | Prüft selbst |
| --- | --- | --- |
| `Finance\Booking\BookingService` | `constraints()`, `create()`, `update()`, `changeMany()`, `split()`, `attachReceipt()`, `markNoReceipt()`, `removeReceipt()`, `createAreaTransfer()`, `markTransfer()`, `unmarkTransfer()` | Verlangt `finance.book` für jeden betroffenen Bereich (`AccessDeniedException`). Die Eingabe wird geprüft (`InputRefusedException`; die Regeln in `constraints()`); eine Buchung, die der Dienst ablehnt, wirft `BookingRefusedException` mit dem Grund: unbekannte oder archivierte Kategorie oder Bereich, ein abgeschlossenes Jahr, eine Umbuchung zwischen Bereichen, die sich nicht ändern lässt, Teile, die nicht zur Summe passen. `attachReceipt()` nimmt den Pfad einer Datei (ein Upload über `UploadFolder`, eine erzeugte Datei oder ein Download; siehe [Uploads für Dienste mit Pfaden](#uploads-fur-dienste-mit-pfaden)), prüft ihren Typ am Inhalt, legt sie unter ihrem Dateinamen ab und lässt die Quelldatei an ihrem Platz; ein Pfad ohne lesbare Datei wird wie ein falscher Typ abgelehnt. `changeMany()` lässt abgelehnte Buchungen aus und zählt sie je Grund. |

### Jahresabschluss

| Dienst | Methoden | Prüft selbst |
| --- | --- | --- |
| `Finance\Year\YearClosing` | `years()`, `isClosed()`, `close()` | `close()` verlangt `finance.close`; ein Jahr, das noch nicht vorbei ist oder schon abgeschlossen ist, wirft `YearRefusedException`. `years()` und `isClosed()` lesen nur. |

### Massenmails

| Dienst | Methoden | Prüft selbst |
| --- | --- | --- |
| `MassMail\MailingService` | `constraints()`, `saveDraft()`, `keepDraft()`, `deleteDraft()`, `send()`, `stop()`, `delete()` | Verlangt `mass_mail.send`. `send()` prüft den gespeicherten Entwurf neu wie das Formular (Betreff, Text, Platzhalter, Auswahl) und wirft `InputRefusedException`, ohne etwas zu versenden. Der Autor des Entwurfs ist der Akteur; ohne Akteur wirft der Dienst `LogicException`. |
| `MassMail\MailingAttachments` | `attach()`, `detach()`, `of()` | `attach()` und `detach()` verlangen `mass_mail.send`. `attach()` nimmt die Pfade einer oder mehrerer Dateien (ein Upload über `UploadFolder`, eine erzeugte Datei oder ein Download; siehe [Uploads für Dienste mit Pfaden](#uploads-fur-dienste-mit-pfaden)), legt jede unter ihrem Dateinamen ab und lässt die Quellen an ihrem Platz; es meldet je abgelehnte Datei den Grund (nicht lesbar, zu groß, leer, zu viele, kein Entwurf mehr) und wirft nicht. `of()` liest nur. |
| `MassMail\MailingSettings` | `keepDays()`, `constraints()`, `saveKeepDays()` | `saveKeepDays()` verlangt `mass_mail.configure` und prüft den Wert (`InputRefusedException`). `keepDays()` liest nur. |

### Kontoauszug aus einer Datei lesen

| Dienst | Methoden | Prüft selbst |
| --- | --- | --- |
| `Finance\Import\ImportService` | `upload()`, `preview()`, `commit()`, `discard()` | Verlangt `finance.book` für den Bereich des Kontos. Der Dienst ist der Weg ohne Upload: `upload()` nimmt den Pfad einer Datei, also liest ein Serverbefehl einen Export direkt, ohne dass ihn jemand hochlädt, und gibt ein Token zurück. Mit dem Token zeigt `preview()` die Vorschau, `commit()` legt die Buchungen an und gibt ihre Zahl zurück, `discard()` verwirft den Stand. Ein Konto, das sich nicht importieren lässt, oder eine Datei, die sich nicht lesen lässt, wirft `ImportRefusedException`; ein unbekanntes Token `InvalidArgumentException`. Beim Bestätigen gilt, was in diesem Augenblick zutrifft, nicht die Vorschau. |

### Mail-Einstellungen

| Dienst | Methoden | Prüft selbst |
| --- | --- | --- |
| `Core\Mail\MailSettingsStore` | `constraints()`, `load()`, `loadWithoutPassword()`, `save()`, `limit()`, `saveLimit()`, `keepSentDays()`, `saveKeepSentDays()` | Die schreibenden Methoden verlangen `core.mail.manage` und prüfen den Wert (`InputRefusedException`). Die lesenden prüfen nichts; `load()` wirft `SecretUnreadableException`, wenn das gespeicherte Passwort nicht zu entschlüsseln ist. |

### Hintergrundarbeit einmal laufen lassen

| Dienst | Methoden | Prüft selbst |
| --- | --- | --- |
| `Core\Background\CronRunner` | `run()`, `stop()` | Fragt kein Recht, denn die Arbeit läuft als System. Ein Aufruf `run($seconds)` erledigt die fälligen geplanten Aufgaben und danach die Warteschlange einmal, höchstens `$seconds` Sekunden lang, und gibt `false` zurück, solange ein anderer Lauf die Sperre hält. `stop()` beendet den Lauf nach der Nachricht in Arbeit. |

### Einrichtung und Passwörter

::: warning
Diese Dienste setzen Passwörter und legen die Administration an. Ruf sie nur aus
einem Serverbefehl auf, nie hinter einem Formular und nie hinter einer Adresse des
Moduls: Wer die Seite erreicht, könnte sonst ein fremdes Konto übernehmen.
:::

| Dienst | Methoden | Prüft selbst |
| --- | --- | --- |
| `Core\Setup\AdminSetup` | `constraints()`, `firstMemberConstraints()`, `run()`, `hashAdminPassword()`, `hashMemberPassword()` | `run()` legt den Verein und die Administration an, nur als System: ein angemeldetes Konto wird mit `AccessDeniedException` abgewiesen. Eingaben wie im Formular (`InputRefusedException`), eine zweite Einrichtung ebenso. Die `hash*()`-Methoden prüfen die Länge des Passworts. |
| `Core\Security\AdminPassword` | `constraints()`, `change()`, `reset()` | `reset()` setzt das Passwort der Administration, nur als System: ein angemeldetes Konto wird abgewiesen (`AccessDeniedException`); vor der Einrichtung wirft es `NoAdministratorException`. `change()` darf nur die Administration selbst. Ein Passwort unter 12 Zeichen wirft `InputRefusedException` (Feld `new_password`). |
| `Login\MemberPasswords` | `set()`, `setHash()` | `set()` setzt das Passwort eines Mitglieds nur für das eigene Konto (`member:<id>`) oder als System und wirft `MemberNotFoundException` für ein unbekanntes Mitglied und `InputRefusedException` (Feld `new_password`) unter 12 Zeichen. `setHash()` darf nur das System. |

`Security\AdminRepository::exists()` sagt, ob schon ein Administrator angelegt
ist.

## Importformate

Das Modul Finanzen liest Kontoauszüge mit Diensten, die `Finance\Import\FileFormatInterface`
implementieren (das Tag `finance.file_format` setzt die Autokonfiguration). Ein
Modul fügt so ein Format hinzu, ohne den Kern zu ändern:

```php
final class LinesFormat implements FileFormatInterface
{
    public function key(): string { return 'lines'; }            // steht in finance__intake.source
    public function label(): string { return 'format.lines'; }   // Übersetzungsschlüssel im Text des Moduls
    public function recognises(string $fileName, string $head): bool
    {
        return str_starts_with($head, 'VEREINSHAFEN-LINES');     // $head: die ersten 4096 Bytes
    }
    public function fits(string $kind): bool { return $kind === 'bank'; }   // Schlüssel einer Kontoart
    public function parse(string $path): ParsedStatement { /* ... */ }
}
```

- `recognises()` entscheidet an Dateiname und Anfang der Datei; das erste Format,
  das ja sagt, liest die Datei. In einem ZIP wird jede Datei einzeln befragt.
- `fits()` bekommt den Schlüssel der Kontoart (`bank`, `cash` oder der einer
  Modul-Kontoart, siehe „Kontoarten“) und sagt, ob das Format für sie gilt; sonst
  lehnt der Import die Datei ab.
- `parse()` liefert ein `ParsedStatement`: die IBAN oder Adresse des Kontos laut Datei
  (oder `null`), die `IncomingBooking`s, die `UnreadableEntry`s und den
  Schlussstand (`StatementBalance` oder `null`). Eine Datei, die sich als Ganzes
  nicht lesen lässt, meldet `parse()` mit `UnreadableFileException` (Übersetzungsschlüssel
  und Parameter); sie erscheint in der Vorschau als nicht lesbar.
- Jede `IncomingBooking` braucht eine stabile `externalId` (innerhalb des Kontos
  einmalig und bei jedem Export derselben Buchung gleich); daran erkennt der Import
  bekannte Buchungen. Beträge in Cent mit Vorzeichen.
- Ein `UnreadableEntry` nennt die Nummer des Eintrags (0 für die ganze Datei), einen
  Übersetzungsschlüssel und Parameter. Der Text kommt aus dem Übersetzungsbereich
  des Moduls, das das Format liefert (Modul-Id), `label()` ebenso.

Beispiel: [module-finance-paypal](https://github.com/vereinshafen/module-finance-paypal) liefert eine Kontoart und ein Importformat für PayPal-Aktivitätsdateien.

## Kontoarten

Das Modul Finanzen kennt Kontoarten als Dienste, die `Finance\Account\AccountKindInterface`
implementieren (das Tag `finance.account_kind` setzt die Autokonfiguration). Ein
Modul fügt so eine Kontoart hinzu, ohne den Kern zu ändern:

```php
final class LedgerAccountKind implements AccountKindInterface
{
    public function key(): string { return 'ledger'; }                   // steht in finance__account.kind
    public function label(): string { return 'kind.ledger'; }            // Übersetzungsschlüssel
    public function identifierLabel(): string { return 'kind.ledger.identifier'; }
    public function identifierHelp(): string { return 'kind.ledger.identifier_help'; }
    public function translationDomain(): string { return 'ledger'; }     // die Domäne dieser Schlüssel
    public function checkIdentifier(string $identifier): ?string
    {
        return ctype_digit($identifier) ? null : 'kind.identifier_digits';   // Schlüssel des Grundes oder null
    }
    public function importsFiles(): bool { return true; }
}
```

- `key()` liefert einen festen Text (keine Berechnung, nichts aus dem Konstruktor):
  Kleinbuchstaben, Ziffern und `_`, höchstens 20 Zeichen, in allen Modulen
  einmalig. Der Container liest ihn beim Bau ohne Konstruktor; ein Schlüssel
  außerhalb dieser Form oder doppelt vergeben macht das Modul fehlerhaft, der Bau
  bricht ab. Er ändert sich nie: Er steht in jedem Konto der Art.
- `checkIdentifier()` wird nur für eine Kennung aufgerufen, die nicht leer ist.
- `importsFiles()` sagt, ob Konten der Art einen Dateiimport bekommen; ein
  `FileFormatInterface` nennt in `fits()` den Schlüssel der Art.
- Ein Konto, dessen Art kein laufendes Modul liefert, heißt „Unbekannte Kontoart“,
  bleibt in allen Listen, wird bebucht und bearbeitet und bekommt keinen Import.

## Befehle, Übersetzungen, Texte

- Ein Konsolenbefehl ist ein normaler Symfony-Befehl mit `#[AsCommand]`,
  Namen `vereinshafen:<id>:...` (Beispiel `vereinshafen:example:notes`).
- Alle Texte stehen in `translations/<id>.de.yaml`; die Domäne heißt wie die
  Id. Meldungen zu abgewiesener Eingabe gibst du als Schlüssel dieser Domäne
  an, nicht als fertigen Text (Beispiel unten). Zeitstempel gibst du mit `<twig:Core:Date :value="...">` aus (ein
  `DateTimeImmutable` in UTC).
- Eine Liste und ihre Zellen: siehe „Listen“.

Meldungen abgewiesener Eingabe stehen als Schlüssel in `translations/<id>.de.yaml`.
Das Formular setzt `translation_domain` auf die Id des Moduls; der Kern übersetzt
die Meldung nach der Prüfung in dieser Domäne:

```php
$builder->add('code', TextType::class, [
    'constraints' => [new Assert\NotEqualTo(value: 'falsch', message: 'refused.code')],
]);
$builder->add('count', IntegerType::class, ['invalid_message' => 'refused.count']);

// in einer eigenen Prüfung (Callback-Constraint)
$context->buildViolation('refused.code')->setTranslationDomain('alpha')->addViolation();

public function configureOptions(OptionsResolver $resolver): void
{
    $resolver->setDefaults(['translation_domain' => 'alpha']);
}
```

Das gilt für die Constraint-Meldung, für `invalid_message` und für
`buildViolation()` mit `setTranslationDomain()`.

## Antwortköpfe

Der Kern setzt auf jede Antwort, auch auf die Seiten eines Moduls,
`X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: same-origin` und
`X-Content-Type-Options: nosniff`, über HTTPS außerdem
`Strict-Transport-Security`. Dazu kommt die `Content-Security-Policy`:

```
default-src 'self'; script-src 'nonce-<Schlüssel der Seite>'; style-src 'self' 'unsafe-inline';
img-src 'self' data:; font-src 'self'; connect-src 'self'; frame-src 'self'; object-src 'none';
base-uri 'self'; form-action 'self'; frame-ancestors 'self'
```

Der Schlüssel der Seite ist neu bei jeder Anfrage. Er setzt sich als
`csp_nonce()` in Vorlagen ein. Der Kern setzt die Köpfe nach der Antwort des
Moduls: Ein Kopf gleichen Namens, den ein Modul setzt, wird überschrieben.

## Skripte und fremde Server

Skripte laufen nur mit dem Schlüssel der Seite. Für die Vorlagen eines Moduls
gilt:

- Ein `<script>` im Text einer Vorlage trägt das Attribut `nonce` mit dem Wert
  der Twig-Funktion `csp_nonce()`:

  ```twig
  <script nonce="{{ csp_nonce() }}">…</script>
  ```

- Kein Attribut `on...=` (`onclick` und andere) und kein `javascript:` in
  Verweisen.
- Kein `eval` und kein `new Function`.
- Verhalten gehört in Stimulus-Controller (siehe „Live-Komponenten und
  Stimulus-Controller“).

Lädt ein Modul von einem anderen Server, nennt es ihn in seiner
`composer.json` unter `extra.vereinshafen.sources`:

```json
"extra": {
    "vereinshafen": {
        "sources": {
            "script": ["https://cdn.example.org"],
            "image": ["https://tiles.example.org:8443"]
        }
    }
}
```

Erlaubte Arten sind `script`, `style`, `image`, `font`, `connect` und `frame`;
jede ist eine Liste von Servern der Form `https://host` oder
`https://host:port`. Kein Pfad, kein Platzhalter, kein `'self'` und kein
`http://`. Solange das Modul eingeschaltet ist, gelten die Server auf jeder
Seite der Anwendung. Die Modulseite zeigt sie auch bei einem ausgeschalteten
Modul. Ein Eintrag, den die Anwendung nicht nutzen kann, macht das Modul
fehlerhaft; die Modulseite nennt den Grund, und ein Upload wird abgewiesen.

## Worauf sich ein Modul verlassen kann

Drei Dinge brauchen keine Änderung am Kern. Sie nutzen nur, was die
Anwendung ohnehin als Dienst hat.

**Eine Aktion des Kerns über ihre Route verweigern.** Ein Listener auf
`kernel.request` prüft den Routennamen und setzt eine Antwort. Die Priorität
muss unter der des Routers (32) liegen, sonst ist der Name noch nicht
bekannt; liegt sie über der der Firewall (8), gilt die Sperre auch vor der
Anmeldung.

```php
#[AsEventListener(event: 'kernel.request', priority: 16)]
final class RefuseAreaArchive
{
    public function __invoke(RequestEvent $event): void
    {
        if ($event->isMainRequest() && $event->getRequest()->attributes->get('_route') === 'core_area_archive') {
            $event->setResponse(new Response('Gesperrt.', Response::HTTP_FORBIDDEN));
        }
    }
}
```

Die Namen der Routen des Kerns beginnen mit `core_`; sie stehen in den
Attributen `#[Route]` der Controller unter `src/`.

**Die Zustellung von Mails ersetzen.** Der Versand baut seinen Transport
über `Mail\MailTransportFactoryInterface` (eine Methode,
`create(MailSettings $settings): TransportInterface`); der Kern liefert
`SmtpTransportFactory`. Ein Modul bringt eine eigene Klasse mit und
verweist in seiner `config/services.yaml` die Schnittstelle auf sie:

```yaml
Vereinshafen\Example\MyTransportFactory: ~
Vereinshafen\Core\Mail\MailTransportFactoryInterface: '@Vereinshafen\Example\MyTransportFactory'
```

**Als System Daten schreiben, aus einem Serverbefehl.** Ein Befehl
des Moduls (siehe „Befehle, Übersetzungen, Texte“) bekommt die Dienste des
Kerns wie jeder andere; im Befehl handelt das System (siehe „Wer handelt“).
Das Beispiel legt über `Area\AreaService::create()` einen Bereich an und gibt
seine Id aus; ein Name, den der Dienst ablehnt (`InvalidNameException`), meldet
es als Fehler. Welche Dienste es gibt und was sie selbst prüfen, steht in
[Dienste zum Schreiben](#dienste-zum-schreiben).

```php
#[AsCommand(name: 'vereinshafen:example:create-area', description: 'Creates an area')]
final class CreateAreaCommand extends Command
{
    public function __construct(private readonly AreaService $areas) { parent::__construct(); }

    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $area = $this->areas->create((string) $input->getArgument('name'));
        } catch (InvalidNameException $refusal) {
            $output->writeln(sprintf('<error>The name is refused: %s.</error>', $refusal->reason));

            return Command::FAILURE;
        }

        $output->writeln((string) $area->getId());

        return Command::SUCCESS;
    }
}
```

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
fehlerhaft. Ein Kernmodul (`core-modules/` der Anwendung) hat kein
eigenes `vendor/`.

## Die eigenen Seiten prüfen

Ein Modul prüft in einem Test, dass jede seiner Seiten und Live-Komponenten
sagt, wer sie nutzen darf. `Vereinshafen\Core\Tests\Support\PageWalk` ruft
jede Route und jede Komponente als Besucher, als Konto, das nur das Recht
`login.login` hat, und als Administration auf. Die Controller laufen dabei
nicht, es ändert sich nichts. Ein Test, der von `ModuleTestCase` erbt:

```php
$walk = new PageWalk(self::createClient());   // meldet die Konten selbst an
self::assertSame([], $walk->findings(['events_list' => 'the public list of events'], 'events_'));
```

Das erste Argument nennt die öffentlichen Seiten des Moduls (Routenname =>
Grund), das zweite begrenzt den Gang auf die Routen mit diesem Präfix und die
Komponenten, deren Name so beginnt (`Events:List` ist `events_list`). Ein
Befund hat die Form `<Route oder Komponente>: <Art>`; die Arten sind „names no
right“ (kein Recht genannt), „public but not named“ (öffentlich, aber nicht in
der Liste) und „reached with the login alone but not login_only“ (das Konto mit
nur der Anmeldung kommt hin, die Seite sagt es aber nicht).

## Was der Kern absichert

Für jeden Erweiterungspunkt: was der Kern prüft, ohne dass das Modul etwas
tut, und was das Modul selbst richtig machen muss.

| Erweiterungspunkt | Sichert der Kern | Bleibt beim Modul |
| --- | --- | --- |
| Routen und Controller (`public: true`, `login_only`) | verweigert jede Seite ohne Recht, ohne `login_only` und ohne `public: true` mit 403; schickt Besucher zur Anmeldung | das richtige Recht wählen; bei `login_only` das Recht im Controller prüfen; nur Seiten öffentlich machen, die es sein sollen |
| Live-Komponenten (`#[IsGranted]`, `#[LoginOnly]`) | verweigert Anzeige, Aktionen und Einbetten ohne Recht oder `#[LoginOnly]` | bei `#[LoginOnly]` das Recht selbst prüfen; Eingaben der Aktionen prüfen |
| `MenuContributorInterface` | blendet Einträge aus, deren `right` die Person nicht hat | `right` nennen; die Seite dahinter sichert der Kern wie jede Seite, mit ihrem eigenen Recht |
| `DashboardWidgetInterface` | zeigt und bietet nur Widgets an, deren `render()` nicht leer ist | in `render()` das Recht prüfen und sonst `''` liefern |
| `SettingsContributorInterface` | umgibt die Karte mit Formular und CSRF-Token, prüft Token und `right()` vor `handle()`, zeigt nur erlaubte Karten | die Eingaben in `handle()` prüfen; `right()` richtig wählen |
| `SlotContributorInterface` | ruft `render()` an der Stelle des Slots auf | in `render()` das Recht prüfen; die Slots `core.login` und `core.notice` laufen auch für Besucher |
| `ListProviderInterface` | die Liste ist eine Live-Komponente: Anzeige, Export und Sammelaktionen verlangen `access()` der Liste | `access()` und die Auswahl der Zeilen richtig bestimmen |
| `ScheduledTaskInterface` | ruft die Aufgabe nur über `vereinshafen:cron` auf, nie über eine Seite; eine Ausnahme hält die anderen nicht auf | die Aufgabe tut nur, was sie soll; sie läuft als System mit jedem Recht, also prüft nichts, ob sie es darf |
| `FileFormatInterface` | wird nur vom Import des Finanzmoduls aufgerufen, dessen Seiten das Recht zum Buchen verlangen | die hochgeladene Datei als fremde Eingabe behandeln |
| `AccountKindInterface` | prüft beim Startcheck den Schlüssel (Format, keine Doppelung) und ruft `checkIdentifier()` nur für eine nicht leere Kennung auf; speichert den Schlüssel, der sich nie ändert | die Texte in der eigenen Übersetzungsdomäne; die Kennung richtig prüfen |
| `File\FileStorage` (gespeicherte Dateien) | legt Dateien unter der Modul-Id ab; `FileDownload::response($id, $owner)` gibt Dateien eines anderen Besitzers nicht heraus und liefert immer als Anhang | vor dem Ausliefern das Recht prüfen; `$owner` mit der eigenen Modul-Id setzen |
| `rights()` | meldet die Rechte an und verlangt den Präfix `<id>.` | die Rechte sinnvoll zuschneiden und auf den Seiten verlangen |
| `mailTemplates()` | meldet die Vorlagen an | keine Daten in eine Vorlage einsetzen, die der Empfänger nicht sehen soll |
| `public: true` (öffentliche Routen) | lässt die Route ohne Anmeldung durch | nichts Geschütztes zeigen; Eingaben und Missbrauch (Raten, Masse) selbst begrenzen |
| `extra.vereinshafen.sources` (andere Server) | prüft die Einträge und macht das Modul bei einem ungültigen fehlerhaft | nur Server nennen, denen das Modul traut |
| `assets/styles.css` | bindet das Stylesheet nur bei eingeschaltetem Modul ein | Regeln, die das Aussehen fremder Seiten nicht verändern |
| `assets/controllers/` | lädt die Controller nur bei eingeschaltetem Modul | keine Geheimnisse im Browser; der Server prüft jede Eingabe noch einmal |

Login-Konten bringen nur der Kern und die Kernmodule mit: `Security\AccountProviderInterface` ist
kein Erweiterungspunkt, und ein Modul von außen, das einen Anbieter bringt,
wird als fehlerhaft markiert.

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
