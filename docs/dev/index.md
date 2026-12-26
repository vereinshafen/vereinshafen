# Entwicklerhandbuch

Für Mitwirkende und Autorinnen und Autoren von Modulen.

## Einrichtung

Alles läuft in Containern. Dein Rechner braucht:

- Docker mit Compose (Docker Desktop unter Windows und macOS)
- `git`

PHP, Composer, Node und die Datenbanken musst du nicht installieren.

```sh
git clone https://github.com/vereinshafen/vereinshafen.git
cd vereinshafen
cp .env.example .env          # dann die leeren Werte ausfüllen
docker compose -f compose.tools.yaml build
docker compose -f compose.tools.yaml run --rm php composer install
docker compose -f compose.tools.yaml run --rm node npm ci
```

In Git Bash unter Windows setzt du `MSYS_NO_PATHCONV=1` vor jeden Befehl,
der einen Pfad mit `/` am Anfang in einen Container übergibt.

Nach einem `git pull` wiederholst du `composer install` und `npm ci`.
Schlägt danach ein Seitentest mit einem Fehler 500 oder einem
Container-Fehler fehl, stammt das aus einem alten Cache: Lösche
`var/cache/test*`.

Die Werkzeug-Container arbeiten als der Benutzer, dem dein Checkout gehört
(`docker/tools-entrypoint.sh`): Was sie dort anlegen (`vendor`, `var`,
Caches, Berichte), gehört dir und nicht `root`, und du kannst es ohne
erhöhte Rechte löschen. Einzustellen ist dafür nichts.

::: warning Eine Entwicklungsinstallation von vor der Modul-Schnittstelle startet leer
Die Tabellen des Kerns heißen jetzt `core__...` (vorher `core_...`), die
Versionstabelle `core__migration_versions`. Eine ältere Entwicklungs-
datenbank wird nicht umgezogen: Die Installation startet leer und legt die
Tabellen neu an. Richte Vereinshafen neu ein; die alten Tabellen bleiben
unbenutzt liegen. Wer sie loswerden will, löscht das Volume mit
`docker compose down -v` (damit verschwinden alle Daten dieser Installation).
:::

Das Image setzt `APP_SHARE_DIR` (`var/share` in `.env.example`): das
Verzeichnis für Sitzungen und die Anmeldesperre. Ohne sie verwendet Symfony
das Cache-Verzeichnis, das ein Leeren des Caches ebenfalls leert.

## Prüfungen

| Was | Befehl |
|-----|--------|
| Schnelle Tests (alle, parallel) | `docker compose -f compose.tools.yaml run --rm php vendor/bin/paratest -p 8` |
| Schnelle Tests (ein Verzeichnis, eine Datei oder `--filter`) | `docker compose -f compose.tools.yaml run --rm php bin/phpunit tests/<Verzeichnis>` |
| Statische Analyse | `docker compose -f compose.tools.yaml run --rm php vendor/bin/phpstan analyse` |
| Unmaskierte Ausgabe in Templates | `docker compose -f compose.tools.yaml run --rm php sh -c "mkdir -p /tmp/empty && VEREINSHAFEN_DATA_DIR=/tmp/empty php tests/Linter/check-templates.php"` |
| Code-Stil prüfen | `docker compose -f compose.tools.yaml run --rm php vendor/bin/php-cs-fixer check --diff` |
| Code-Stil korrigieren | `docker compose -f compose.tools.yaml run --rm php vendor/bin/php-cs-fixer fix` |
| Build | `docker compose -f compose.tools.yaml run --rm php sh -c "composer validate --strict && bin/console lint:container"` |
| Dokumentation | `docker compose -f compose.tools.yaml run --rm node npm run build` |

Ein Modul in einem eigenen Ordner prüfst du mit zusätzlichem
`-f compose.module.yaml`, die lokale Installation mit ihm startest du mit
`-f compose.yaml -f compose.module-dev.yaml`; siehe
[Lokal entwickeln](./module-repository#lokal-entwickeln).

Die schnellen Tests verwenden die Datenbank `vereinshafen_test` des Dienstes
`db` aus `compose.tools.yaml`. Alle Arbeitskopien (`git worktree`) teilen
sich diesen Dienst; damit sich gleichzeitige Testläufe nicht stören, bekommt
jede Arbeitskopie eine eigene Datenbank: `tests/bootstrap.php` liest den Namen
der Arbeitskopie aus `.git`, hängt ihn an (`vereinshafen_test_wt_<name>`) und
legt die Datenbank an, wenn sie fehlt. Den vollständigen Namen schreibt der
Bootstrap in `DATABASE_URL` der Umgebung; Kernel und Prozesse, die ein Test
startet (etwa die Übernahme eines Moduls), erben ihn. Im Hauptverzeichnis heißt
sie `vereinshafen_test`; ein paralleler Lauf (siehe unten) hängt an jeden dieser
Namen noch `_p<n>` an, auch in der CI. Die Datenbanken einer entfernten Arbeitskopie
löschst du mit
`docker compose -f compose.tools.yaml exec db dropdb -U vereinshafen vereinshafen_test_wt_<name>`
und ebenso `vereinshafen_test_wt_<name>_p1` bis `_p8`, die ein paralleler Lauf
dort angelegt hat.

Alle Tests laufen mit ParaTest in acht Prozessen und brauchen so etwa dreieinhalb
Minuten (seriell mit `bin/phpunit` rund 16); setze ein Zeitlimit von etwa acht
Minuten. ParaTest nimmt höchstens einen Pfad. Jeder Prozess `<n>` hält sich
von den anderen fern: Er hängt `_p<n>` an den Namen der Testdatenbank
(`vereinshafen_test_p<n>`, in einer Arbeitskopie `vereinshafen_test_wt_<name>_p<n>`)
und hat eigene Ordner `var/cache/p<n>`, `var/share/p<n>` und
`var/data-test-p<n>`. Eine Testklasse, die `public/assets` der Arbeitskopie anlegt
oder entfernt, trägt das Attribut `#[WritesPublicAssets]`; ihre Tests laufen
nacheinander über alle Prozesse hinweg. Nach einem abgebrochenen Lauf löschst du ein
übrig gebliebenes `public/assets`. Die CI startet vier Prozesse
(`vendor/bin/paratest -p 4`) und gibt dem MariaDB-Benutzer alle
Datenbanken `vereinshafen_test%`, damit er die Datenbanken der Prozesse anlegen kann.

Die Tests des Kerns laufen ohne Kernmodule (`TestKernel`, `KERNEL_CLASS` in
`.env.test`). Ein Test eines Moduls erbt von `ModuleTestCase`;
`MembersTestCase` installiert `members` und meldet die Administration an.
`ModuleTestCase::setPackages()` und `install()` verknüpfen ein Modul aus
`core-modules/` in `<Datenverzeichnis>/delivered/`, jedes andere (auch
`example` aus `modules/example` und die Fixtures unter `tests/Fixtures/`) in
`<Datenverzeichnis>/modules/`. Hilfen wie `storeMember()`, `period()`
(eine Mitgliedschaft für `MemberInput`) und `storeField(..., required: true)`
stehen in `MembersTestCase`.

Die Einstellungen der Test- und der Entwicklungsumgebung liegen in
`config/packages/test/`, `config/packages/dev/`, `config/routes/dev/` und
`config/services_test.yaml`; Image und Archiv lassen sie und die übrigen
Entwicklerdateien weg. Die Installation auf dem Produkt-Image in der Umgebung
`dev` (`compose.module-dev.yaml`) hat deshalb weder den Profiler noch die
Vorschau unter `/_error`. Die Tests wählen die mitgelieferten Module über
`Kernel::deliveredDir()`, die eine benannte Ausnahme, die der Testkernel
ersetzt; sonst liest das Produkt nichts, was nur ein Test setzt.

Dieselben Prüfungen laufen auf GitHub bei jedem Push auf `main` und auf
einen Meilenstein-Branch sowie bei jedem Pull Request.

## Regeln des Baus gegen eingeschleusten Code

Vier Prüfungen halten Stellen fest, an denen Fremdes in Abfragen, Einstellungen
oder Seiten gelangen könnte oder ein Dienst schreibt, ohne zu fragen, wer handelt. Sie laufen mit dem Linter (PHPStan und
`check-templates.php`, in der CI als Schritt des Jobs `checks`) und scheitern
bei jedem Fund. Eine Ausnahme steht immer mit Begründung an ihrer Stelle, nie
in einer Liste, die eine Art von Fund oder eine Datei ausspart.

**Abfragetext** (`vereinshafen.queryText`, `tests/Linter/QueryTextRule.php`).
Der Text einer SQL-Abfrage ist fester Text, jeder Wert ein Parameter. Wo ein
Name aus dem Schema oder aus einer Liste in den Text gehört (Sicherung,
Deinstallation, Hintergrundaufgaben, Listen), steht an der Stelle:

```php
// @phpstan-ignore vereinshafen.queryText (Tabellenname aus dem Schema)
```

Ohne Begründung in Klammern meldet PHPStan die Ausnahme selbst
(`reportIgnoresWithoutComments`). Dateien unter `tests/` und `e2e/` übergeht
die Regel. Nicht gesehen werden Text in Ausdrucksobjekten (`expr()->eq(...)`,
`Orx::add(sprintf(...))`), eine falsche Angabe `literal-string` und Module von
außen: Dort achtest du selbst darauf, dass nur fester Text in die Abfrage gelangt.

**Schreiben ohne Frage nach dem Akteur** (`vereinshafen.unaskedWrite`, `tests/Linter/UnaskedWriteRule.php`).
Eine öffentliche Methode einer Klasse des Kerns oder eines Kernmoduls, die (auch über
andere Methoden derselben Klasse) in die Datenbank schreibt, muss `Actor`
fragen. Die schreibenden Helfer selbst sind an einer Stelle der Regel ohne
Prüfung benannt: die Einstellungen (`Settings`), die Dateiablage (`FileStorage`), die
Moduldatei (`ModuleStateFile`), das Buchungsprotokoll (`BookingLog`) und der
Schreiber der Mitglieder (`MemberWriter`). Eine Methode, die zu Recht nicht fragt
(ein Schritt der Anmeldung, das Spiegeln des Zustands einer Mail), trägt die
Ausnahme mit Begründung an sich:

```php
// @phpstan-ignore vereinshafen.unaskedWrite (rehashing the password is a step of the login)
```

Module von außen prüft die Regel nicht; dort fragst du selbst `Actor`.

**Umgebung** (`vereinshafen.environmentRead`, `tests/Linter/EnvironmentReadRule.php`).
Eine Einstellung liest nur die Klasse `Vereinshafen\Core\Environment\Setting`.
Die Regel meldet jeden Lesezugriff mit Schlüssel auf `$_SERVER` und `$_ENV`
(auch `isset`, `??`, `empty`) und `getenv('NAME')`. Nicht gemeldet werden
Schreibzugriffe, die ganze Umgebung als Feld, `getenv()` ohne Namen, die Namen
`APP_ENV`, `APP_DEBUG` und `APP_BUILD_DIR`, Dateien unter `tests/` und `e2e/`
und `Setting` selbst. Was keine Einstellung ist (Angaben der Anfrage wie
`REQUEST_URI`, `argv`, das Kopieren von `.env.local.php` in die Umgebung),
bekommt eine Ausnahme mit Grund an seiner Stelle. Geprüft werden auch
`bin/module-process` und `bin/module-takeover`. Nicht gesehen werden Zugriffe
über `$GLOBALS`, über eine Kopie von `$_SERVER`, `filter_input()` und
`apache_getenv()`.

**Unmaskierte Ausgabe** (`tests/Linter/TemplateOutput.php`).
`check-templates.php` startet den Testkernel, geht alle Templates des Kerns und
der Kernmodule durch und meldet jedes `raw`, jede Twig-Funktion oder jeden
Filter des Projekts, der als sicher für `html` oder `all` erklärt ist, und jeden
`autoescape`-Block, der nicht `html` ist; auch in eingebetteten Templates.
Erlaubt sind nur die Einträge in `TemplateOutput::ALLOWED` (Template, Ausdruck,
Grund) und die sicheren Funktionen `icon`, `slot` und `mail_html` in
`SAFE_CALLABLES`. Ein Icon schreibst du in einem Template so, nie mit `source(...)` und `raw`:

```twig
{{ icon('search') }}
{{ icon('@Example/icons/x.svg', 'meine-klasse') }}
```

Nicht gesehen werden HTML, das PHP baut, die
eigenen sicheren Funktionen von Symfony und Templates von Modulen von außen.

## Veröffentlichung der Dokumentation

Jeder Versions-Tag `vX.Y.Z` baut diese Seiten mit `--base /docs/` (Workflow
`pages.yml`) und schreibt sie in den Ordner `docs/` des Repositorys
`vereinshafen/vereinshafen.github.io`. Die Datei `docs/.vitepress/config.mts`
setzt deshalb kein `base`; ohne die Angabe läuft `npm run build` für die
lokale Vorschau. Die Homepage liegt im Wurzelordner jenes Repositorys und wird
dort gepflegt, nicht hier.

## Veröffentlichung einer Version

Eine Version entsteht durch einen annotierten Tag mit Text auf `main`:

```sh
git tag -a v0.1.0 -m "Vereinshafen 0.1.0: Kurzfassung der Änderungen"
git push origin v0.1.0
```

Der Text des Tags wird zum Text des Releases; ein leichter Tag oder ein Tag
ohne Text lässt den Workflow scheitern. Die Version muss `X.Y.Z` oder
`X.Y.Z-Zusatz` lauten.

Der Workflow `release.yml` baut dann das Archiv für Webspace
(`vereinshafen-X.Y.Z.zip`), veröffentlicht das Image
`ghcr.io/vereinshafen/vereinshafen` mit den Tags `X.Y.Z` und `latest`, legt
das GitHub-Release mit dem Archiv an und prüft zuletzt, dass sich das Image
ohne Anmeldung laden lässt. Parallel baut `pages.yml` die Handbücher (siehe
oben). Die Versionsnummer schreibt das Build-Argument `VERSION` des
Dockerfiles in `src/Version.php`; ohne das Argument bleibt `0.1.0-dev`:

```sh
docker build --target archive-export --build-arg VERSION=0.1.0 -o release .
```

Einen Probelauf ohne Veröffentlichung startest du in GitHub unter Actions
mit „Run workflow“ und der Version ohne `v`: Er baut Archiv und Image, legt
nur das Archiv als Artefakt ab und veröffentlicht nichts. „Run workflow“
erscheint erst, wenn `release.yml` auf dem Standard-Branch liegt.

Einmalig nach dem ersten Release: Das Container-Paket `vereinshafen` ist
zunächst privat. Stelle es in GitHub unter Packages, Package settings,
Change visibility auf öffentlich; sonst scheitert die letzte Prüfung des
Workflows und `docker compose pull` ohne Anmeldung.

Nach dem Release prüfst du Download und Handbücher und schiebst dann die
Änderungen der Homepage im Repository `vereinshafen/vereinshafen.github.io`
(Links zu den Handbüchern und zum neuesten Release); vorher würden die Links
ins Leere führen.

## Überblick über die Architektur

Vereinshafen ist eine Symfony-Anwendung (der Kern) mit Twig für die Seiten
und Doctrine DBAL für die Datenbank. Sie läuft mit PostgreSQL und MariaDB.
Bisher gibt es:

- **Umgebungsprüfung** (`Environment\EnvironmentCheck`): validiert beim
  Start `DATABASE_URL`, `APP_SECRET`, `APP_URL`, `VEREINSHAFEN_DATA_DIR`,
  `TRUSTED_PROXIES` und `VEREINSHAFEN_SAFE_MODE` und hält mit einer Meldung an, die die erste falsche
  Variable nennt. Jede Einstellung, die das Produkt außerhalb des Containers
  liest, geht durch das Enum `Environment\Setting`; `Setting::cases()` listet
  sie auf. Die Version von PHP prüft die Umgebungsprüfung nicht: `public/index.php`
  und die Plattformprüfung von Composer halten bei PHP unter 8.4 an.
- **Schema-Schritt** (`Schema\MigrationRunner`): führt die ausstehenden
  Doctrine-Migrationen des Kerns aus `migrations/` und die der Module aus.
  `bin/console vereinshafen:update` ruft ihn auf, und der Container führt
  das bei jedem Start aus.
- **Module** (`Module\`): Ein Modul ist ein Ordner, ein Kernmodul in
  `core-modules/` der Anwendung oder kopiert nach `<Datenverzeichnis>/modules/`.
  `Module\ModuleManager` schaltet es ein und aus, `Module\ModuleIntake` und
  `Module\ModuleUpdater` nehmen die Ordner auf, `Module\ModuleStartCheck`
  prüft ein Modul in einem eigenen PHP-Prozess, bevor es läuft. Der Zustand
  steht in `modules.json` im Datenverzeichnis; der `Kernel` lädt nur
  eingeschaltete Module und baut ihr Cache-Verzeichnis. Die Modulseite
  („System > Module“) und die Befehle `vereinshafen:module:*` benutzen
  denselben Dienst. Siehe [Module bauen](./modules).
- **Mail** (`Mail\`): `MailService` legt jede Mail im Postausgang ab
  (Tabelle `core__mail_message`) und löscht sie mit `forget` und
  `forgetAddress`, `SendMailHandler` sendet sie über
  `MailSender` und `SmtpTransportFactory`. Die Seiten unter „System > E-Mail“
  (Liste, Einstellungen, Vorlagen) sind `MailController`,
  `MailSettingsController`, `MailTemplateController` und `MailFrameController`
  (der Rahmen aus Logo, Kopf und Fuß, `MailFrameStore`). Vorlagen kommen aus
  `MailTemplates` (Kern und laufende Module). `MailHtml` macht Mail-HTML sicher,
  setzt Platzhalter ein und bildet den Textteil, `MailComposer` baut die fertige
  Mail; siehe [Module bauen](./modules).
- **Hintergrundarbeit** (`Background\`): `vereinshafen:cron` führt fällige
  `ScheduledTaskInterface`-Aufgaben aus und arbeitet danach die
  Messenger-Warteschlange `async` ab (Tabelle `core__messenger_messages`,
  50 Sekunden je Lauf, eine Sperre in `<Datenverzeichnis>/locks`). In Docker
  ruft der Dienst `cron` ihn jede Minute auf, sonst die Crontab. Nachrichten
  eines nicht laufenden Moduls bleiben liegen (`ParkingSerializer`).
- **Menü** (`Menu\`) und **Slots** (`Slot\`): Module liefern Menüeinträge
  und Inhalt für Stellen in Seiten.
- **Einstellungen** (`Settings\Settings`): Schlüssel-Wert-Einstellungen in
  der Tabelle `core__setting`. Geheime Werte (das SMTP-Passwort) verschlüsselt
  `Settings\SecretBox` mit einem aus `APP_SECRET` abgeleiteten Schlüssel; nach
  einer Änderung von `APP_SECRET` sind sie unlesbar.
- **Anmeldung und Einrichtung** (`Security\`, `Setup\`): eine
  Administration, die auf der Einrichtungsseite angelegt wird, solange es
  keine gibt; jede Route verlangt eine Anmeldung, außer sie ist öffentlich
  (siehe „Öffentliche Routen“). Wer sich anmelden darf, entscheiden
  `Security\AccountProviderInterface`-Dienste (siehe „Anmeldekonten“); die
  Firewall `main` hat nur den `Security\PrincipalUserProvider`, der sie der
  Reihe nach fragt.
- **Bereiche und Rollen** (`Area\`, `Role\`): Seiten für die Administration
  im Seitenmenü unter „System“, Einträge „Bereiche“ und „Rollen“ (siehe
  „Rechte und Zugriffsprüfungen“). `Role\RoleGranting` vergibt und entzieht
  Rollen an einen Principal-Schlüssel (`grant`, `revoke`, `grantsOf`,
  `forget`) und nennt mit `grantable()`, welche Rollen ein Akteur vergeben
  darf: die Administration alle, wer das Recht `core.roles.grant` hat die
  Rollen, die seine Rolle nennt (oder alle, wenn sie alle nennt), sonst keine.
- **Wer handelt** (`Access\Actor`, `Access\SystemScope`): Die schreibenden Dienste
  der Finanzen, der Mitglieder, der Mailentwürfe und die mit Rechteprüfung
  fragen `Actor`. Das ist die angemeldete Person, das
  System (`SystemPrincipal`, hat jedes Recht, kann sich nicht anmelden, steht
  im Protokoll als „System“) oder niemand. `SystemScope` öffnet das System
  für einen Aufruf; der Kern nutzt es für `vereinshafen:cron`, die
  Einrichtung, die Wiederherstellung und die Listener von Schritten des
  Systems. Es ist nicht per Typ einbindbar und gehört nicht zur
  Schnittstelle der Module; ein Modul nutzt es nicht. Siehe „Wer handelt“ in
  [Module bauen](./modules).
- **Zugriff** (`Access\`) und **Listen** (`Listing\`): die beiden
  Erweiterungspunkte weiter unten; dazu **Tabellen** (`Spreadsheet\`),
  **Beträge** (`Money\`) und **Kalendertage** (`Calendar\`), siehe die
  Abschnitte „Beträge und Kalendertage“ und „Tabellen schreiben“.
- **Kernmodule** (`core-modules/`): `members`, `mass_mail` und `finance` gehören zur
  Anwendung. Der Kern erzwingt sie als eingeschaltet, an der einen Stelle,
  die den wirksamen Zustand berechnet (`CoreModules`); weder Liste noch
  Befehle schalten sie, und der abgesicherte Modus lädt sie. Ein Kernmodul,
  das nicht läuft, bricht `vereinshafen:update` ab. Ein Modul braucht sie
  wie jedes andere über `requires()`.
- **Mitglieder** (`core-modules/members`): das erste Kernmodul, siehe
  „Das Mitgliedermodul als Schnittstelle“.
- **Finanzen** (`core-modules/finance`): siehe „Das Finanzmodul“.
- **Layouts, Komponenten und Übersetzungen** (`templates/`,
  `translations/`).

## Mitgelieferte Bibliotheken

Diese Dateien liegen im Repository und werden nicht beim Bauen geholt:

| Bibliothek | Version | Ort | Lizenz |
| --- | --- | --- | --- |
| Tabler (CSS, JavaScript) | 1.8.4 | `assets/tabler/` | MIT |
| Tabler Icons | 3.61.0 | `assets/tabler/icons/` | MIT |
| Jodit (Editor für Mailtexte) | 4.22.3 | `assets/jodit/` | MIT |

Jodit lädt der Stimulus-Controller `mail_editor_controller.js` erst auf Seiten
mit einem Mailtext-Feld.

Alle Symbole stammen aus derselben Version von Tabler Icons. Ein neues Symbol
kopierst du aus genau dieser Version (oder hebst alle gemeinsam an) und
behältst `aria-hidden="true"` bei.

## Sicherheitsprüfungen und Bibliotheksliste

`ci.yml` und `release.yml` führen bei jedem Lauf diese Prüfungen aus und
scheitern bei einem Fund. Das Audit der Import-Map braucht `--env=dev`: Sein
HTTP-Client steht in `config/packages/dev/importmap_audit.yaml`.


```sh
composer audit --locked
bin/console importmap:audit --env=dev
npm audit                      # im Ordner docs/
php bin/third-party --check
```

`ci.yml` läuft zusätzlich einmal pro Woche ohne Änderung, damit eine neu
bekannt gewordene Lücke auffällt; `release.yml` führt sie vor dem Bau eines
Releases aus. `.github/dependabot.yml` schlägt wöchentlich Updates für
Composer, npm (`docs/`) und die GitHub-Workflows vor. Eine aufgegebene
Bibliothek lässt `composer audit` ebenfalls scheitern.

In CI meldet sich die Prüfung der Import-Map mit dem Token des Workflows
(`GITHUB_TOKEN`) bei GitHub an. Lokal läuft sie ohne Token; GitHub erlaubt
dann 60 Anfragen pro Stunde und Adresse. Antwortet GitHub dort mit 403, später
erneut versuchen oder für diesen Befehl `GITHUB_TOKEN` auf ein persönliches
Token setzen.

`THIRD-PARTY.md` listet jede mitgelieferte Bibliothek mit Version, Lizenz und
dem Ort des Lizenztextes: die Composer-Pakete ohne Entwicklungspakete (aus
`composer.lock`), die Pakete der Import-Map (`importmap.php`) und die
kopierten Bibliotheken aus der Liste `licenses/libraries.php` (Tabler,
Tabler Icons, Jodit, die Schriften DejaVu in dompdf, `public.htaccess`).
Fehlende Lizenztexte liegen im Ordner `licenses/`. Die Datei ist erzeugt;
ändere sie nicht von Hand:

```sh
docker compose -f compose.tools.yaml run --rm php php bin/third-party          # schreibt THIRD-PARTY.md
docker compose -f compose.tools.yaml run --rm php php bin/third-party --check  # schreibt nichts, Exit-Code 1 bei Abweichung
```

`--check` scheitert, wenn `THIRD-PARTY.md` nicht zum Stand von
`composer.lock`, `importmap.php` und `licenses/libraries.php` passt, wenn
eine Lizenz nicht zu den erlaubten gehört (MIT, BSD-2-Clause, BSD-3-Clause,
Apache-2.0, ISC, LGPL, GPL-3.0 und AGPL-3.0 sowie die Schriftlizenz
Bitstream-Vera) oder wenn ein Lizenztext fehlt. Ändere Version oder Lizenz
einer kopierten Bibliothek in `licenses/libraries.php`, führe `bin/third-party`
aus und committe das Ergebnis. Release-Archiv und Image enthalten
`THIRD-PARTY.md` und `licenses/`.

Die kopierten Bibliotheken kennt kein Werkzeug als Paket; prüfe sie vor jedem
Release von Hand: Sieh auf den Seiten von Tabler, Tabler Icons und Jodit nach
neuen Versionen und bekannten Sicherheitslücken, heb sie an, wo nötig, und
trage die neue Version in `licenses/libraries.php` und in die Tabelle oben ein. Was die Prüfung
der Sicherheit insgesamt ergab, steht in der [Sicherheitsprüfung](./security-review).

## Schema-Schritt

Eine Migration erweitert `Schema\AbstractOwnedMigration` und ändert
Tabellen nur über das Schema-Objekt von Doctrine. Vor jeder Änderung fragt
sie, ob es sie schon gibt, sodass ein unterbrochener Lauf wiederholt werden
kann. Nutze die Helfer `ensureTable`, `ensureColumn`, `ensureIndex`,
`ensureForeignKey`, `dropTableIfExists` und `dropColumnIfExists`:

```php
final class Version20261201000100 extends AbstractOwnedMigration
{
    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'core__setting', function ($table): void {
            $this->ensureColumn($table, 'name', Types::STRING, ['length' => 190]);
        });
    }
}
```

- `addSql()` wirft eine Ausnahme: Rohes SQL ist für den Schema-Vergleich des
  Runners unsichtbar. Verschiebe Daten in `postUp()` über die Verbindung.
- Migrationen sind nicht transaktional. Die Dateien liegen in `migrations/`
  im Namensraum `Vereinshafen\Core\Migrations`.
- Die ausgeführten Versionen stehen in der Tabelle
  `core__migration_versions`; die eines Moduls in `<id>__migration_versions`.
- Die Tabellenpräfix-Sperre (`Schema\OwnerGuard`) weist eine Migration ab,
  die eine Tabelle oder Sequenz anlegt, ändert oder löscht, deren Name nicht
  mit dem Präfix ihres Eigentümers beginnt (`core__` für den Kern, `<id>__`
  für ein Modul), mit der Meldung „Migration refused: touches tables outside
  core__: ...“. Ein Fremdschlüssel auf eine Tabelle `core__*` ist erlaubt,
  eine Migration, die eine Tabelle löscht und eine andere anlegt, nicht.

## Einstellungen

```php
$settings->set('club.motto', 'Klar Schiff');
$settings->get('club.motto', 'none');   // 'Klar Schiff'
$settings->set('smtp.password', 'x', secret: true);
```

Werte werden als JSON gespeichert; `get()` gibt den Standardwert zurück,
wenn der Schlüssel unbekannt ist. Das Flag `secret` wird mit dem Wert
gespeichert; ein Geheimnis wird in der Oberfläche nie angezeigt, wenn es
einmal gespeichert ist.

## Layouts

Zwei Twig-Layouts, beide erweitern `base.html.twig`:

- `@Core/layout.html.twig`: der Rahmen jeder Seite nach der Anmeldung
  (Seitenmenü, obere Leiste mit dem Vereinsnamen und dem Kontomenü,
  Seitenkopf, Hinweismeldungen). Blöcke: `title`, `subtitle` (eine Zeile
  unter dem Titel, optional), `stylesheets`, `actions`
  (Schaltflächen im Seitenkopf, optional), `back` (der Rückweg über dem
  Titel, optional; meist ein `Core:BackLink`), `content`.
- `@Core/layout_card.html.twig`: eine zentrierte Karte ohne Rahmen, für
  Anmeldung, Einrichtung und Fehlerseiten. Blöcke: `title`, `stylesheets`,
  `content`.

Der Vereinsname erreicht die Templates als Twig-Variable `club_name`.

## Komponenten

Twig-Komponenten in `templates/components/Core/`, verwendet als
`<twig:Core:Name ...>`:

| Komponente | Props und Blöcke |
|------------|------------------|
| `Core:Button` | `variant` (primary, secondary, danger, link), `icon`, `loading`, `disabled`, `type`, `href` (erzeugt einen Link); der Block ist die Beschriftung |
| `Core:Card` | `title`; Blöcke `content` und optional `footer` |
| `Core:BackLink` | `href`, `label`; ein Pfeil und der Name der Seite, zu der er führt, über dem Seitentitel. Setze ihn in den Block `back` des Layouts |
| `Core:FormRow` | `field` (ein Symfony-Formularfeld), `help`; erzeugt Beschriftung, Eingabefeld und Fehler |
| `Core:EmptyState` | `text`, `icon`; der Block enthält die Aktion |
| `Core:Alert` | `type` (success, info, warning, danger); der Block ist die Meldung |
| `Core:Badge` | `color` (primary, secondary, success, warning, danger; Standard secondary); der Block ist der Text |
| `Core:ConfirmDialog` | `id`, `title`, `text`, `confirm` (Beschriftung des Knopfs), `action` (URL), `token` (CSRF-Token); ein Bestätigungsdialog für Löschendes oder Unumkehrbares, der per POST abschickt. Öffne ihn mit einem Knopf, der `data-bs-toggle="modal" data-bs-target="#<id>"` trägt |
| `Core:Date` | `value` (ein `DateTimeImmutable`), `calendar` (Standard false). Ohne `calendar`: ein Zeitstempel in UTC, gezeigt als Datum und Uhrzeit in deutscher Zeit. Mit `:calendar="true"`: ein Kalendertag ohne Zeitzone, gezeigt als `TT.MM.JJJJ` ohne Umrechnung |
| `Core:DashboardCard` | `icon`, `headline`, `text`, `href`, `link`, `color` (Standard primary), `hint`, `hintHref`; eine Karte der Übersicht mit eigener Spalte (`col-sm-6 col-xl-3`), weitere Attribute wie `id` landen an der Spalte. Mit `hint` folgt eine Zeile mit Warnsymbol, die zu `hintHref` führt |
| `Core:Money` | `cents` (ganze Zahl); zeigt einen Betrag als `1.234,56 €` (Twig-Filter `euro`) |
| `Core:DataList` | `list` (Name einer Liste); siehe „Listen“ |

## Beträge und Kalendertage

Beträge sind ganze Cent (`int`), nie Gleitkommazahlen. `Money\Euro` liest und
schreibt die deutsche Schreibweise:

```php
Euro::parse('1.234,56 €')->cents;   // 123456
(new Euro(123456))->format();        // "1.234,56 €" (mit geschütztem Leerzeichen)
```

`parse()` wirft eine `InvalidAmountException` bei allem, was kein Betrag ist
(höchstens 13 Stellen vor dem Komma, 2 danach). Im Formular steht `Money\EuroType`
(Modellwert `?int`, Cent), in Templates `<twig:Core:Money :cents="…" />`.

Die PHP-Zeitzone ist in der Anwendung immer UTC (der Kernel setzt sie, eine
andere `php.ini` ändert das nicht).

Ein Kalendertag (ein Eintrittsdatum, kein Zeitpunkt) ist ein
`DateTimeImmutable` um Mitternacht in der PHP-Zeitzone und wird nicht
umgerechnet. Im Formular steht `Calendar\CalendarDateType` (Eingabe
`TT.MM.JJJJ`, mit einem deutschen Kalender zum Anklicken; Tippen bleibt möglich; unmögliche Daten und Jahre vor 1900 werden abgelehnt). Ein eigenes Textfeld bekommt denselben Kalender mit `data-controller="date-picker"`. In der
Ausgabe `<twig:Core:Date :value="…" :calendar="true" />`. Zeitstempel bleiben in
UTC und gehen ohne `calendar` durch dieselbe Komponente.

## Tabellen schreiben

`Spreadsheet\SpreadsheetWriter` (öffentlicher Dienst, OpenSpout) schreibt eine
`.xlsx`-Datei mit einem Blatt und fetter Kopfzeile und gibt den Pfad einer
temporären Datei zurück, die der Aufrufer löscht:

```php
$path = $writer->write('Mitglieder', ['Name', 'Eintritt'], [
    ['Anna Beispiel', new DateTimeImmutable('2020-03-01')],
]);
```

Ein Wert ist `string`, `int`, `float`, `DateTimeImmutable` oder `null`. Ein Text
bleibt immer Text, auch wenn er mit `=` beginnt (keine Formeln). Ein
`DateTimeImmutable` wird ein echtes Datum im Format `TT.MM.JJJJ`, `null` eine
leere Zelle. Ein Float behält seine volle Genauigkeit; Tabellenprogramme
runden aber ab etwa 15 gültigen Ziffern, schreibe längere Zahlen als Text.
Für Listen braucht es den Dienst nicht direkt, siehe „Listen“.

Ein `Euro` (Geldbetrag in Cent) wird eine Zahlenzelle mit dem exakten Betrag
(Cent geteilt durch 100) im Format `#,##0.00 "€"`.

Für ein Blatt ohne feste Kopfzeile gibt es `writeRows()`:

```php
$path = $writer->writeRows('EÜR', [
    new SheetRow(['Einnahmen'], bold: true),
    new SheetRow(['Beiträge', new Euro(125000)]),
    new SheetRow([]),
], [1 => 40, 2 => 18]);
```

Jede `SheetRow` ist eine Zeile; `bold` macht jede Zelle fett, eine leere
Zellenliste eine Leerzeile. Das dritte Argument setzt Spaltenbreiten in
Zeichen, die Spalten zählen ab 1. Die Werte gelten wie bei `write()`.

## Übersetzungen

Die Oberfläche ist deutsch. Jeder Text ist ein Schlüssel der
Übersetzungsdomäne `core` in `translations/core.de.yaml`, verwendet als
`'login.title'|trans({}, 'core')`. Es gibt keine Ausweichsprache: Ein
fehlender Schlüssel ist ein Fehler, und die Tests melden ihn.

## Konventionen

**Sprache.** Code, Kommentare und Commit-Nachrichten sind englisch; die
Oberfläche und die Dokumentation (README und diese Handbücher) sind deutsch.

**Ordner nach Thema.** `src/`, `templates/` und `tests/` sind nach Themen
geordnet: ein Ordner je Thema (`Area`, `Role`, `Security`, ...), und alles,
was zum Thema gehört (Controller, Formular, Entität, Repository, Listener,
Befehl, Ausnahme, Dienst), liegt direkt darin. Es gibt keine Ordner nach Art
wie `Controller/`, `Command/`, `Entity/` oder `Twig/`, auch nicht innerhalb
eines Themas. Die Templates eines Themas liegen in
`templates/<thema_in_snake_case>/`: Der `AreaController` in `src/Area/`
rendert `templates/area/<name>.html.twig`. Templates ohne Thema bleiben
direkt in `templates/`: die Layouts, die Teilstücke mit `_` am Anfang,
`components/` und `bundles/`. `tests/` spiegelt die Themen von `src/`;
gemeinsame Hilfen liegen in `tests/Support/`. Ein Modul folgt derselben
Regel; hat es nur ein Thema, liegen die Klassen flach in seinem `src/`, und
Themenordner kommen mit dem zweiten Thema.

**Namen.** Die Art einer Klasse steht in ihrem Namen:

| Art | Regel | Beispiel |
|-----|-------|----------|
| Ausnahme | endet auf `Exception` | `InvalidEnvironmentException` |
| Interface | endet auf `Interface` | `PrincipalInterface` |
| Abstrakte Klasse | beginnt mit `Abstract` | `AbstractOwnedMigration` |
| Trait | endet auf `Trait` | |
| Controller | `...Controller` | `LoginController` |
| Formulartyp | `...Type` | `SetupType` |
| Repository | `...Repository` | `AdminRepository` |
| Konsolenbefehl | `...Command` | `UpdateCommand` |
| Event-Listener / -Subscriber | `...Listener` / `...Subscriber` | `IdleSessionListener` |
| Twig-Erweiterung | `...TwigExtension` | `ClubTwigExtension` |
| Security-Voter | `...Voter` | `RightVoter` |
| Entität, Wertobjekt | kein Suffix, ein einfaches Substantiv | `Admin`, `Area`, `Right` |
| Dienst | kein Pflicht-Suffix; der Name sagt, was er tut | `EnvironmentCheck`, `MigrationRunner` |

**Eingebaute Funktionen und Klassen.** Globale Klassen werden mit `use`
importiert; eingebaute Funktionen und Konstanten stehen ohne führenden
Backslash und ohne `use function` oder `use const`:

```php
use LogicException;

throw new LogicException(sprintf('The right "%s" is registered twice.', $key));
$scheme = strtolower((string) parse_url($database, PHP_URL_SCHEME));
```

**Code-Stil.** Basis ist `@Symfony` mit diesen Festlegungen: ein Leerzeichen
um den Verkettungspunkt (`$projectDir . '/' . $dir`), kein Leerzeichen nach
`fn` (`static fn(string $name): string => ...`), ein leerer Rumpf mit den
Klammern auf zwei Zeilen, kein Komma nach dem letzten Argument eines
mehrzeiligen Aufrufs, ein Aufruf über mehrere Zeilen entweder ganz in einer
Zeile oder mit einem Argument je Zeile, und bei Vergleichen die Variable
links (`if ($database === '')`). Der Fixer wendet das an, mit zwei
Ausnahmen, auf die du selbst achtest: Ein vorhandenes Komma nach dem letzten
Argument entfernt er nicht, und einen Vergleich mit einem Ausdruck in
Klammern (`($host ?? '') === ''`) dreht er nicht um.

```sh
docker compose -f compose.tools.yaml run --rm php vendor/bin/php-cs-fixer fix
```

**Sonst.**

- Tabellen des Kerns beginnen mit `core__`, die eines Moduls mit `<id>__`.
- Eine Route verlangt eine Anmeldung, außer sie ist öffentlich; siehe
  „Öffentliche Routen“.
- Eine Änderung ist fertig, wenn die Prüfungen oben bestehen.

## Ende-zu-Ende-Tests

Sie starten die Compose-Installation in einem Browser, einmal mit
PostgreSQL und einmal mit MariaDB. Sie sind langsam und gehören nicht zu den
schnellen Tests.

```sh
sh e2e/run.sh                      # alle Tests
sh e2e/run.sh --grep "OPS_01"      # Tests, deren Name passt
```

Die Tests der Sicherheitsschlüssel (`IAM_22`, `IAM_23`) brauchen HTTPS. Das
Skript setzt dafür einen Caddy mit einem Wegwerf-Zertifikat vor die
Installation (`e2e/compose.https.yaml`, Adresse
`https://sicher.vereinshafen.test:8443`) und einen virtuellen Authenticator im
Browser. Für den Webspace-Lauf meldet `e2e/compose.https-hosting.yaml` dem
Apache das Schema der Vorschaltung, sodass der Installer eine `https://`-Adresse
schreibt. Gestartet werden sie wie die anderen:
`sh e2e/run.sh --grep "IAM_22|IAM_23"`.

Jeder Test hat höchstens 60 Sekunden; `UI_02` (Handybreite 360 px: keine
Seite des Kerns und der Kernmodule läuft waagerecht über) hat 150 Sekunden,
weil er auf den Hintergrundlauf wartet, der die Einladung verschickt.

Das Skript fügt `E2E_ADMIN_USER` und `E2E_ADMIN_PASSWORD` zu
`.env.test.local` hinzu, wenn sie fehlen (`E2E_ADMIN_USER` ist die E-Mail-Adresse
der Administration; ein Wert ohne „@“ wird durch `e2e-admin@example.org` ersetzt), und entfernt danach die
Test-Volumes.

Vor den Tests kopiert das Skript das Testmodul `testnotes` (der Ordner
`e2e/fixtures/modules/testnotes`, mit seinem eigenen
Stylesheet `assets/styles.css`) mit `docker compose cp` in den laufenden Container; weder ein
Befehl noch ein Neustart ist nötig. `MOD_10` ersetzt den Container und
prüft, dass das kopierte Modul wieder läuft; `--grep MOD_10` führt deshalb
`MOD_01` mit aus.

## Logo, Bilder und Screenshots

Die einzige Quelle für das Logo ist `assets/images/logo.svg`. Die Anwendung
bindet es mit der Twig-Funktion `mapped_asset('images/logo.svg')` ein; sie
liefert die öffentliche URL einer Datei des Asset-Mappers und wirft einen
Fehler, wenn die Datei nicht existiert. Dieselbe Funktion steht Vorlagen von
Modulen zur Verfügung. Das Logo steht in der Seitenleiste, auf den
Anmeldeseiten und als Tab-Symbol. Die Dokumentation hat eine eigene Kopie in
`docs/public/logo.svg`; ändere beide zusammen.

Alles Abgeleitete entsteht aus dem Logo mit einem Befehl:

```sh
sh e2e/branding.sh
```

Er schreibt die Banner (`banner-light.png`, `banner-dark.png`), das Profilbild
(`avatar.png`) und die Linkvorschau (`social-preview.png`) nach
`.github/branding/` sowie `public/favicon.ico` und
`public/apple-touch-icon.png`. Er braucht Docker und lädt beim ersten Mal das
Playwright-Image.

Die Screenshots der README entstehen so:

```sh
sh e2e/screenshots.sh
```

Das Skript startet eine frische Installation unter dem Compose-Projekt
`vereinshafen-screenshots`, legt erfundene Mitglieder und Buchungen an,
lädt das Beispielmodul aus dem neuesten Release von
`vereinshafen/module-example` (dafür muss `gh` angemeldet sein), nimmt die
Bilder auf, kopiert sie nach `.github/branding/screenshots/` und räumt alles
wieder weg.

**Von Hand bei GitHub.** GitHub bietet keine Schnittstelle für das Profilbild
einer Organisation und für die Linkvorschau eines Repositorys. Nach einer
Änderung des Logos lädst du beides selbst hoch:

- Profilbild: Organisation `vereinshafen`, Settings, General, Profile
  picture: `.github/branding/avatar.png`.
- Linkvorschau: je Repository, Settings, General, Social preview:
  `.github/branding/social-preview.png`.

## Modul-Schnittstelle

Die Modul-Schnittstelle ist vorläufig und wird sich ändern. Wie du ein Modul
baust, steht in [Module bauen](./modules). Heute gibt es diese
Erweiterungspunkte: öffentliche Routen, Rechte, Listen, das Menü, Slots, Widgets
der Übersicht, Formularerweiterungen und Stylesheets von Modulen; dazu kommen Mail-Vorlagen,
Mails, Nachrichten im Hintergrund, geplante Aufgaben, Einstellungskarten,
Dateiablage, Importformate und andere Server (Skripte und ihre Quellen), die in
[Module bauen](./modules) stehen. Auch Menü, Slots, Formularerweiterungen und
Stylesheets sind dort beschrieben, ab [Menü](./modules#menu).

### Öffentliche Routen

Jede Route verlangt eine Anmeldung, außer `/login`, `/setup` und Routen mit
der Routen-Option `public: true`. Ein Modul setzt sie für Seiten, die für
alle gedacht sind. Der Kern setzt `/<id>` voran, die Seite des Moduls
`events` steht also unter `/events/list`:

```php
#[Route('/list', name: 'events_list', options: ['public' => true])]
```

### Entwicklerwerkzeuge

Der Profiler (`/_profiler`, `/_wdt`) und die Fehlerseiten der Entwicklung
(`/_error`) gibt es nur in der Umgebung `dev`. Dort ist die Anmeldung nur für
`/_profiler` und `/_wdt` ausgenommen; `/build/` verlangt sie wieder, und
`/_error` verlangt sie ebenfalls (Routen-Option `login_only`). Der Asset-Mapper
liefert `/assets/` vor der Firewall aus.

### Rechte und Zugriffsprüfungen

Ein Modul nennt seine Rechte in der Methode `rights()` seines Manifests
(siehe [Module bauen](./modules#manifest-und-bundle)); mehr ist nicht nötig.
`Access\RightProviderInterface` ist nur für den Kern: Ein Modul, das es
zusätzlich implementiert, meldet seine Rechte doppelt an. Ein Recht hat einen Schlüssel
`<owner>.<name>` (Kleinbuchstaben, Ziffern und `_`, zum Beispiel
`events.edit`), einen Übersetzungsschlüssel für seine Beschriftung und ein
Flag `areaScoped` (Standard true). Die Beschriftung wird in der
Übersetzungsdomäne gesucht, die wie der Eigentümer heißt; `events.edit`
braucht seine Beschriftung also in `translations/events.de.yaml`.

```php
public function rights(): array
{
    return [
        new Right('events.edit', 'right.edit'),
        new Right('events.export', 'right.export', areaScoped: false),
    ];
}
```

Ein fehlerhafter oder doppelter Schlüssel wirft eine `LogicException`. Jedes
registrierte Recht erscheint als Kästchen im Rollenformular; die
Administration legt daraus Rollen an.

Ein Recht prüfst du in einem Controller oder Template mit `is_granted`. Das
Subjekt ist eine `Area` oder `null`. Mit `null` genügt es, dass das Recht in
irgendeinem Bereich zugewiesen ist; das belegt keinen Zugriff auf alle
Bereiche:

```php
#[IsGranted('events.edit', subject: 'area')]
public function edit(Area $area): Response { /* ... */ }
```

```twig
{% if is_granted('events.edit', area) %}...{% endif %}
```

Die Administration darf jedes registrierte Recht nutzen; alle anderen
brauchen eine Zuweisung einer Rolle, die das Recht hat, entweder für alle
Bereiche oder für den betreffenden Bereich. Ein nicht registriertes Recht
wird für alle abgelehnt. Ohne Bereich oder bei einem Recht ohne
Bereichsbezug zählt jede Zuweisung.

Um Daten zu filtern, injizierst du `Access\AccessControl`:
`allows($principal, $right, $areaId)` beantwortet dieselbe Frage,
`areasFor($principal, $right)` liefert eine `AreaSelection` (`isAll()`,
`ids()`, `contains($areaId)`), mit der du eine Abfrage einschränkst. Ein
Principal ist ein `Security\PrincipalInterface`.

### Anmeldekonten

Ein Principal ist, wer sich anmelden kann: `Security\PrincipalInterface` mit
`key()`, `displayName()` und `isAdministrator()`, dazu Symfonys `UserInterface`
und `PasswordAuthenticatedUserInterface`; `getUserIdentifier()` gibt `key()`
zurück, `getPassword()` null, solange kein Passwort gesetzt ist. Der Schlüssel
der Administration ist `admin`, der eines Mitglieds `member:<id>`. Rollen
werden an diesen Schlüssel vergeben.

Konten bringen nur der Kern und die Kernmodule mit: Ein Modul von außen ist
kein Ort für `Security\AccountProviderInterface`. Bringt es einen Anbieter,
markiert die Modulseite es als fehlerhaft, mit einem Grund, der die Klasse
nennt, und ein schon eingeschaltetes Modul wird beim nächsten Update
ausgeschaltet. Ein Anbieter, der `Security\AccountProviderInterface`
implementiert, bringt eine Art Konten mit; das Modul `login` tagt seinen
selbst als `vereinshafen.account_provider`.
`loadByLogin($login)` findet ein Konto zum eingegebenen Anmeldenamen (getrimmt,
ohne Beachtung der Groß- und Kleinschreibung) oder gibt null zurück;
`loadByKey($key)` lädt das Konto zu einem Schlüssel und gibt null zurück,
wenn es nicht mehr anmelden darf, was eine laufende Sitzung bei der nächsten
Anfrage beendet. Die Anbieter werden der Reihe nach gefragt; der
der Administration steht fest an erster Stelle, sodass ihre Adresse nie zu
einem Mitglied führt. Das Mitgliederkonto des Moduls
`login` (`MemberAccountProvider`) ist das Beispiel. `Security\PrincipalNames::of($key)`
liefert den Anzeigenamen zu einem Schlüssel. `Security\AdministratorContact::address()`
liefert die Adresse der Administration (`MailAddress` ohne Namen) für
Hinweise an sie, etwa mit `MailService::sendTemplate`; ohne eingerichtete
Administration wirft sie `NoAdministratorException`.

### Listen

Eine durchsuchbare, sortierbare, seitenweise Tabelle ist eine Klasse, die
`Listing\ListProviderInterface` implementiert, und wird mit einem Tag
angezeigt:

```php
final class AreaList implements ListProviderInterface
{
    public static function name(): string { return 'core.areas'; }
    public function access(): string { return 'ROLE_ADMIN'; }   // for is_granted
    public function definition(): ListDefinition
    {
        return new ListDefinition(
            domain: 'core',
            columns: [new Column('name', 'area.name', 'a.name', searchable: true, sortable: true)],
            defaultSort: 'name',            // "-name" sorts descending
            rowLink: fn(object $row): string => $this->urls->generate('core_area_edit', ['id' => $row->getId()])
        );
    }
    public function queryBuilder(): QueryBuilder { /* select('a')->from(Area::class, 'a') */ }
}
```

```twig
<twig:Core:DataList list="core.areas" />
```

- `ListDefinition`: die Übersetzungs-`domain` der Beschriftungen, die
  `columns`, die `defaultSort`, ein optionaler `rowLink`-Closure (die erste
  Zelle wird zum Link) und `emptyKey`, der Übersetzungsschlüssel für eine
  leere Liste. Dazu optional `filters`, `searchFields`, `loadRows` und
  `exportKey` (siehe unten).
- `Column`: `name` (im Sortierparameter verwendet), `labelKey`, `field` (ein
  DQL-Ausdruck wie `a.name`), optional `property` (Pfad am Zeilenobjekt,
  Standard der Name), `searchable`, `sortable`, `sortField` (ein DQL-Ausdruck für die Reihenfolge und
  für „leer zuletzt“, Standard `field`) und `template` (ein
  Twig-Template für die Zelle, das `row` und `value` erhält). Weitere
  Parameter: `listed: false` (nur im Export, nicht auf der Seite), `exported:
  false` (nicht im Export), `label` (ein fertiger Titel statt des
  Übersetzungsschlüssels), `value` (ein Closure `fn(object $row): mixed`
  statt des Property-Pfads), `exportValue` (ein Closure für den Wert im Export)
  und `action: true` für eine Spalte, die nur Schaltflächen enthält: Ihre
  Überschrift ist nur für Screenreader da, und ihre Zellen haben kein
  `data-label`.
- Der Query-Builder wählt die Zeilenobjekte unter einem Root-Alias aus. Die
  Suche ist ein „enthält“ ohne Beachtung der Groß- und Kleinschreibung über
  die durchsuchbaren Spalten und über `searchFields` (weitere DQL-Ausdrücke,
  etwa `CONCAT(m.firstName, ' ', m.lastName)`); Akzente werden nicht
  zusammengeführt: Auf PostgreSQL findet „muller“ nicht „Müller“, auf MariaDB
  schon. Bei Gleichstand entscheidet die Id; 25 Zeilen ergeben eine Seite.
  Zeilen ohne Wert in der Sortierspalte stehen in beiden Richtungen am Ende.
- Die Liste ist eine Live-Komponente; Suche, Sortierung und Seite stehen in
  der URL (`q`, `sort`, `page`, `filters[<name>]`). Die Komponente prüft
  `access()` bei jeder Anfrage und wirft ohne Recht eine
  `AccessDeniedException`.

**Filter.** Ein `Listing\ListFilter` hat `name` (`[a-z][a-z0-9_]*`), `labelKey`,
`allKey` (die Beschriftung der leeren Auswahl), `choices` (Wert => fertige
Beschriftung) und `apply`, einen Closure `fn(QueryBuilder $query, string
$value): void`, der die Bedingung ergänzt. Werte, die nicht in `choices`
stehen, verwirft die Liste.

**Verwandte Zeilen laden.** `loadRows` ist ein Closure `fn(array $rows): void`,
das einmal pro Seite (und einmal je Export) mit allen Zeilen läuft; es lädt
verwandte Objekte in einer Abfrage, statt eine je Zeile abzusetzen. Für einen
Wert, der in der Liste aus einem `LEFT JOIN … WITH` kommt, setzt der
Query-Builder den Join, `field` verweist auf dessen Alias.

**Export.** Setzt eine Liste `exportKey` (ein Übersetzungsschlüssel, der
Dateiname und Blattname liefert), zeigt die Komponente den Knopf
„Exportieren“. Die Route `core_list_export` (`/system/lists/<name>/export`)
prüft `access()` und die Filter erneut und liefert alle Treffer in der
Reihenfolge der Seite als `.xlsx`, über alle Seiten, mit jeder Spalte, die
nicht `exported: false` hat (auch `listed: false`). Der Wert einer Zelle ist,
was die Seite zeigt. Ein `exportValue` ist nötig, wenn der Wert kein Text, keine
Zahl, kein `DateTimeImmutable`, kein `null` und kein `Stringable` ist; der
Export wirft sonst eine `LogicException`. Eine Spalte nur mit Schaltflächen
bekommt `exported: false`.

**Auswahl und Sammeländerung.** Setzt eine Liste `bulk:` in der
`ListDefinition` auf ein `Listing\BulkAction`, zeigt die Komponente ein
Kästchen je Zeile (`input[name="ids[]"]`, Wert = Id), eines in der Kopfzeile
und, sobald etwas gewählt ist, eine Leiste mit den Feldern des Formulars. Die
`BulkAction` hat `labelKey` (Text des Knopfs, in der `domain` der Liste),
`right` (Attribut für `is_granted` ohne Objekt; ohne es gibt es weder Kästchen
noch Leiste noch Änderung), `formType` (die Felder der Leiste, als Formular
`bulk`), `handler`, `changedKey` und `leftOutKey` (Übersetzungsschlüssel der
Meldungen, `%count%` und bei `leftOutKey` auch `%reasons%`) und optional
`formOptions`.

```php
bulk: new BulkAction(
    labelKey: 'booking.bulk.apply',
    right: FinanceModule::BOOK,
    formType: BookingBulkType::class,
    handler: fn(ListSelection $selection, mixed $data): BulkResult => $this->changeMany($selection, $data),
    changedKey: 'booking.bulk.changed',
    leftOutKey: 'booking.bulk.left_out',
),
```

Der `handler` erhält eine `Listing\ListSelection` und die Daten des Formulars
und liefert ein `Listing\BulkResult(changed, leftOut)`; `leftOut` bildet einen
fertig übersetzten Grund auf eine Anzahl ab. `ListSelection::ids()` gibt die
gewählten Ids aufsteigend zurück, aber nur die, die die Abfrage der Liste noch
liefert; bei „Alle Treffer“ sind es alle Treffer von Suche und
Filtern (`ListQuery::ids()`). Der Handler prüft selbst, was je Zeile erlaubt
ist, und ändert in einer Transaktion.

Die Leiste schickt per POST an die Route `core_list_bulk`
(`/system/lists/<name>/bulk`, `ListBulkController`) die Felder `bulk[...]` mit
CSRF-Token, `ids[]` oder `all=1` mit `q`, `sort` und `filters[<name>]`, und
`return` (Pfad der Listenseite). Unbekannte Liste oder Liste ohne `bulk` ergibt
404, fehlendes `access()` oder `right` 403; ein Formularfehler, ein ungültiges
Token oder eine leere Auswahl eine Fehlermeldung. Sonst folgen die Meldungen
(Erfolg, bei ausgelassenen Zeilen zusätzlich eine Warnung) und eine
Weiterleitung (303) auf `return`, wenn es mit `/` und nicht mit `//` beginnt,
sonst auf `/`. Die Auswahl hält die Live-Komponente (`selected`, `allHits`);
der Stimulus-Controller `list-select` hakt die Kopfzeile ab und schaltet den
Knopf frei, solange ein Feld der Leiste gewählt ist. Eine neue Suche, Sortierung,
ein neuer Filter oder ein Seitenwechsel löscht die Auswahl.

## Das Mitgliedermodul als Schnittstelle

`core-modules/members` (Id `members`, Kernmodul: immer eingeschaltet) ist das
erste Modul, auf dem andere aufbauen. Wer es nutzt, nennt `members` in
`requires()` oder `optional()` (siehe „Optionale Module“ in [Module
bauen](./modules#optionale-module)). Seine Rechte sind `members.read` und
`members.write` (ohne Bereichsbezug); alle Seiten für Status, Ränge und Felder
brauchen `members.write`.

- **`MemberDirectory`** (öffentlicher Dienst, Namensraum
  `Vereinshafen\Members\Member`): `get(int $id): MemberView` (eine unbekannte
  Id wirft `MemberNotFoundException`), `find(MemberFilter $filter): array`
  (Liste von `MemberView`, nach Nachname, Vorname, Id), `statuses()` und
  `ranks()` (je Id => Name in der Reihenfolge des Moduls). `MemberFilter` ist
  schreibgeschützt mit `statusIds`, `rankIds` (mehrere Ids erweitern, Status und
  Rang zusammen engen ein, eine leere Liste schränkt nicht ein),
  `includeLeft` (Standard `false`: Ausgetretene fehlen), `search` und
  `missingRequired` (Standard `false`; `true` zeigt nur Mitglieder, denen der Wert
  eines Pflichtfelds fehlt, ausgenommen Ja/Nein; Ausgetretene fehlen dann auch
  mit `includeLeft`). `counts(): MemberCounts` liefert `total`, `withoutEmail`
  und `missingRequired` (Zahl der Mitglieder, nicht der Werte), alle ohne
  Ausgetretene.
  `MemberView` ist
  schreibgeschützt und hat `id`, `firstName`, `lastName`, `nickname`,
  `street`, `postalCode`, `city`, `country` (Zeichencode), `email`,
  `joinedOn`, `leftOn` (Kalendertage, die der neuesten Mitgliedschaft),
  `hasLeft`, `periods` (Liste von `MembershipPeriod` mit `joinedOn` und
  `leftOn`, die älteste zuerst), `status` und `rank` (Namen)
  sowie `custom`, die eigenen Felder nach Schlüssel in PHP-Typen (Text,
  Auswahl `string`, Ja/Nein `bool`, Datum `DateTimeImmutable`, Zahl als
  Dezimaltext, `null` ohne Wert).
- **Ereignisse** `MemberSaved` und `MemberDeleted` (je mit der `id`) laufen
  nach dem Schreiben in die Datenbank; bei `MemberDeleted` ist es die Id des
  gelöschten Mitglieds. Ein Listener hängt sich mit dem Symfony-Attribut
  `#[AsEventListener]` ein.
- **Slots**: `members.list.actions` (Schaltflächen im Kopf der Liste),
  `members.member.actions` (Schaltflächen im Kopf der Einzelseite) und
  `members.member.detail` (ein Abschnitt der Einzelseite); die beiden
  letzten erhalten den Kontext `member` mit dem Mitglied.
- **`MemberType`** ist das Formular eines Mitglieds, erweiterbar mit einer
  `AbstractTypeExtension` (siehe „Formularerweiterungen“). Die Felder heißen
  `first_name`, `last_name`, `nickname`, `email`, `street`, `postal_code`,
  `city`, `country`, `status`, `rank`, `periods`; `periods` ist eine
  Collection (`periods[0][joined_on]`, `periods[0][left_on]`) mit einer leeren
  Zeile am Ende, die beim Speichern übergangen wird; die eigenen
  Felder liegen im nicht abgebildeten Unterformular `custom` (je ein Kind
  `f<Feld-Id>`), daneben kann eine Erweiterung eigene Felder anfügen. Die Option `member_id`
  (`int|null`) trägt die Id des Mitglieds, beim Anlegen `null`; so lädt eine
  Erweiterung ihren Wert. Felder einer Erweiterung zeigt das Formular in einer
  eigenen Karte „Weitere Angaben“ (Beispiel: `RemarkFormExtension`).
- **Die Mitgliederliste** heißt `members.members` (siehe „Listen“).

## Das Finanzmodul

`core-modules/finance` (Id `finance`, Kernmodul, Namensraum
`Vereinshafen\Finance`, Paket `vereinshafen/module-finance`, braucht
kein Modul) verwaltet Konten, Kategorien und Buchungen. Rechte:
`finance.read` und `finance.book` (je Bereich) sowie `finance.configure` und
`finance.close` (ohne Bereichsbezug); die Konstanten stehen in `FinanceModule`. Beträge sind
Cent mit Vorzeichen (Ausgabe negativ), Daten Kalendertage.

Tabellen (Migrationen `Version20261225000000` und `Version20261226000000`):

- `finance__account`: Name (einmalig), Art, Bereich, Anfangsstand und -datum.
- `finance__category`: Art (Einnahme oder Ausgabe), Name, Position, optional
  der steuerliche Bereich, `archived_at`. Die Startliste legt die Migration an,
  solange die Tabelle leer ist.
- `finance__booking`: Konto (leer nur bei einer Umbuchung zwischen Bereichen),
  Art (`regular`, `transfer`, `area_transfer`), Datum, Betrag, Gegenseite,
  Zweck, `transfer_partner_id` (einmalig).
- `finance__booking_part`: Teile einer Buchung mit Bereich, optionaler
  Kategorie und Betrag; ihre Summe ist der Betrag der Buchung.
- `finance__receipt`: ein Beleg einer Buchung (Verweis auf die gespeicherte
  Datei); `finance__booking_log`: ein Eintrag je Änderung mit Konto-Schlüssel
  des Urhebers, Aktion und den geänderten Feldern (Migration
  `Version20261227000000`); `finance__closed_year`: ein Satz je
  abgeschlossenem Jahr, `finance__year_guard`: eine Zeile als Sperre aller Schreiber.
- `finance__intake`: Kopf eines Imports mit Schlussstand; jede importierte
  Buchung trägt ihre externe Kennung (Eindeutigkeit je Konto).
- Import (`Import\`, `Intake\`): `ImportController` (`/import`, Vorschau,
  Bestätigen, Verwerfen), `ImportService`, `StatementReader` (liest Datei oder
  ZIP mit dem Format, das sie erkennt), `CamtFormat` und `PayPalCsvFormat`,
  `BookingIntake` (legt die Buchungen an). Weitere Formate: siehe
  „Importformate“ im Handbuch für Module.

Dienste (Namensraum je Thema `Account\`, `Category\`, `Booking\`):

- `BookingService`: `create`, `update`, `split`, `createAreaTransfer`,
  `markTransfer`, `unmarkTransfer`. Er prüft Rechte, Summe der Teile und
  Anfangsdatum und wirft `BookingRefusedException` mit einem `BookingRefusal`
  (auch `UnknownCategory` für eine Kategorie, die es nicht gibt, sowie
  `CategoryArchived` und `AreaArchived` für eine archivierte Kategorie oder einen
  archivierten Bereich, den die Buchung nicht schon hat). Ein Text, der die Regeln von
  `BookingService::constraints()` verletzt (gleiche Regeln wie im Formular:
  Gegenseite höchstens 190 Zeichen, Zweck nicht leer), wirft `InputRefusedException`,
  ebenso `attachReceipt` für einen Beleg, dessen Typ `ReceiptType::MIME_TYPES`
  nicht enthält (Feld `file`);
  Pärchen einer Umbuchung sperrt er mit einer Abfrage.
  Dazu `attachReceipt` und `removeReceipt`. Jeder Schreiber geht in dieser
  Reihenfolge vor: `YearLock::shared()`, dann `BookingRepository::lock()` (nicht
  bei `create()` und `createAreaTransfer()`), dann `YearLock::assertOpen()` mit
  dem Datum jeder gesperrten und der neuen Buchung, erst danach Lazy Loads,
  Prüfungen und Schreiben. Ein abgeschlossenes Jahr wird vor dem Recht
  abgewiesen (`BookingRefusal::YearClosed`). Wer eine weitere schreibende
  Methode für Buchungen baut, hält diese Reihenfolge ein, damit der Abschluss
  eines Jahres (`YearClosing::close()`, sperrt die Zeile exklusiv) nie mit
  einem Schreiber zusammenläuft. Für Seiten gibt es `YearClosing::isClosed()`,
  das keinen Schutz bietet.
- `BookingLog` (`snapshot`, `record`, `recordReceipt`) schreibt das
  Änderungsprotokoll im Aufruf des Dienstes, `BookingLogView` liest es für die
  Seite. `BookingHints` zählt und filtert Buchungen ohne Beleg oder Kategorie
  (`BookingHint`) für Liste und Übersicht.
- `AccountService` und `CategoryService`: Anlegen, Ändern, Archivieren.
  `TaxSpheres`: der Schalter (Einstellung) und die Zuordnung zusammen; gibt die
  Kategorien ohne Bereich zurück, die das Einschalten verhindern. Alle drei
  verlangen `finance.configure`. `AccountService` prüft die Kennung (höchstens
  100 Zeichen, `AccountService::constraints()`) und weist einen archivierten Bereich
  ab (`InputRefusedException`, Feld `area`), außer das Konto hat ihn schon.
- `YearClosing::close()` verlangt `finance.close`, nicht nur `finance.configure`.
  `ImportService` verlangt `finance.book` für den Bereich des Kontos; beim Bestätigen
  ordnet er die Buchungen der Vorschau in der Transaktion neu ein und speichert
  nur, was dann neu ist (nicht in einem abgeschlossenen Jahr, nicht vor dem
  Anfangsdatum, nicht mit Betrag 0, Kennung höchstens 100 Zeichen:
  `IntakeReason::ExternalIdTooLong`).
- `BalanceService`: `balance` und `balances` bis zu einem Tag (heute:
  `BalanceService::today()`, Europe/Berlin); `latestChecks` vergleicht mit
  dem Schlussstand eines `Intake` (zeigt nichts, solange kein Import ihn anlegt).
- `FinanceAccess`: `readable()`, `mayRead`, `mayBook`, `assertMayBook`,
  `bookableAreas` und `restrict` für Abfragen. Jede Seite und Liste geht
  durch ihn; eine Buchung außerhalb der lesbaren Bereiche antwortet mit 404.
- `BookingList` (Liste, siehe „Listen“), `FinanceMenu` (Menüpunkt) und
  `BalancesBox`, `NoCategoryCard` und `NoReceiptCard`
  (Widgets der Übersicht, siehe „Widgets der Übersicht“ in Module bauen).

Core: `Security\PrincipalNames::of($key)` gibt zum Schlüssel eines Kontos
(`PrincipalInterface::key()`) den Anzeigenamen zurück, sonst den Schlüssel
selbst; das Protokoll und der Jahresabschluss benutzen ihn, und Module dürfen
es auch. Jedes Dateifeld mit `data-max-size` (Bytes, meist
`UploadedFile::getMaxFilesize()`) prüft `assets/file_size.js` im Browser und
zeigt `data-max-size-message`; das Belegfeld setzt beide Attribute, ein neues
Dateifeld sollte es ebenso tun.

Nichts wird gelöscht; Konten, Kategorien und Buchungen bleiben, Kategorien
lassen sich archivieren.

Tests des Moduls erben von `Tests\Support\FinanceTestCase`: sie booten nur das
Modul `finance` und legen Bereiche, Konten, Kategorien und Buchungen über
die Entitäten an (`storeAccount`, `storeCategory`, `storeBooking`), nicht
über die Dienste. Die Tests liegen in `tests/Finance/`.
