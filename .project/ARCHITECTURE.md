# ARCHITECTURE: Vereinshafen

## Overview

An ordinary Symfony application. The code is divided by subject, not by
technical kind: whoever looks for the roles finds controller, form
and template names under "Access". Modules are ordinary Symfony bundles in the
folder `modules/`. They add to the core through the interfaces in the `Api/`
folders of the subjects and may use every service of the core.

## Folders

```
vereinshafen/
  assets/          styles, scripts, logo
  bin/             console, nothing else
  config/          configuration of Symfony; packages/ holds one file per bundle, as Symfony names them, and is not divided by the folder limit
  docs/            anwender/, betrieb/, entwickler/
  e2e/             browser tests with their compose.yaml
  migrations/      tables of the core
  modules/         installed modules, one folder each; not in git
    enabled.json   the ids of the modules that are enabled
  public/          index.php
  scripts/         php, name, ci, e2e, lint, check-module: for development, not in the image
  src/
    Kernel.php     loads the core and the modules that are enabled
    Module/        finding and reading modules, module page, upload
    Cron/          the scheduled tasks and the command that runs them
    Dashboard/     the page at /
    Layout/        frame of every page: menu, top bar, page slots
    Mail/          direct mail
    Settings/      stored settings of the core and the modules
    Setup/         the page of the first start
    User/          who somebody is: login, users, passwords, invitation
    Access/        what somebody may do: roles, rights, who holds them and where
    Area/          the areas of the club: where something belongs (phase 08)
  templates/       base, narrow and the head they share with the error page; one folder per subject, as in src/
  tests/           PHP tests only, one folder per subject, as in src/
  translations/    messages.de.yaml
  compose.yaml, compose.tools.yaml, Dockerfile, .dockerignore
```

Later layers add one folder each beside these: `Club/` (4),
`Member/` (5), `Finance/` and `Storage/` (6), `MassMail/` (7).

### Inside a folder of src/

Outside by subject, inside fixed folders with the usual names of Symfony, the
same in every subject:

```
src/Finance/
  Api/             interfaces modules implement
  Command/         ImportCommand.php
  Controller/      BookingController.php
  Entity/          Booking.php
  EventListener/   BookingChangeListener.php
  Form/            BookingType.php
  Model/           AccountBalance.php
  Repository/      BookingRepository.php
  Import/          BookingImporter.php, CamtReader.php
  BalanceCalculator.php
```

- `Api`, `Command`, `Controller`, `Entity`, `EventListener`, `Form`, `Model`,
  `Repository` and `Validator` are used in every subject, also when only one file lies in them.
  A folder comes into being with its first file.
- `Model` holds plain data objects that are not in the database and read or write
  nothing themselves (`InstalledModule`). What is stored in the database lies in
  `Entity`. A class that reads or writes a file says so in its name
  (`EnabledModulesFile`).
- `Api` holds only the interfaces a module implements and the core calls, see
  "Extension points". A data object that belongs to one lies in `Model`.
- Checks of our own for input lie in `Validator/` and end in `Constraint`
  (`User/Validator/NewPasswordConstraint`).
- Twig functions, filters and tests that exist for templates only stand together in one class
  per subject, `<Subject>TwigExtension`, with Twig's attributes and without
  `AbstractExtension`. When a class can do the thing anyway and PHP code uses it too, the
  attribute stays at its method (`Settings::get()`, `Menu`, `PageSlots`).
- Templates of mails lie in `mail/` of their subject (`templates/user/mail/`), in a module in
  `templates/mail/`.
- What fits none of them lies directly in the folder of the subject. Several
  such files that belong together get a folder named after their task, such as
  `Finance/Import`.
- A controller takes the request, checks the right and shows the page. It holds
  no logic of the subject.
- The rules for input stand at the entity.
- What is created, renamed or linked to has an id of its own. A pure lookup table with
  fixed names takes the name as its key (`ScheduledTask`, `Setting`).
- A repository exists only for queries of our own.
- A further class exists only where more happens than saving. It is named after
  its task (`BookingImporter`), never Service or Manager.
- A class of our own exists only when it does something itself, never just to hand a call
  on to another service.
- `templates/` and `tests/` have the same folders of subjects; components of
  Twig lie in `templates/components/Core/`.
- In the code modules are enabled and disabled (`enable()`, `disable()`), never
  "switched"; the German texts say "Einschalten" and "Ausschalten".
- A module is built like one subject, with the same fixed folders in its `src/`.
- Commands of the core start with `app:`, commands of a module with its id
  (`example:import`). Nothing checks this.

### Forms

- A form with input fields is a Symfony form (`Form/`). An action without input
  (enable, disable, later delete) is a plain `<form method="post">` in the
  template with a hidden `_token` of `csrf_token('submit')`, and the controller
  checks it with `isCsrfTokenValid('submit', …)`.
- `submit` is a stateless token of Symfony: it checks that the request comes
  from the own site and needs no session.
- One form theme, on top of Symfony's `bootstrap_5_layout.html.twig`, holds for every form, those
  of modules included, and shows the message of a refused form (UI-13). It extends blocks of Symfony
  and calls their `parent()`; it copies none. A page shows its form with `form_widget(form)`, which
  prints the errors that belong to no field. Controllers set no
  message and no status for it: `render()` answers 422 for a refused form by itself. The settings
  page is the exception: it passes the views of its cards, which `render()` does not see, and sets 422
  itself.
- All of it holds for modules too.

### Migrations

- File and class are named alike, after the timestamp and the content:
  `Version20270104101500_CreateMailSettings`. The timestamp comes from
  Doctrine and holds date and time. The English name is added before the
  migration runs for the first time and never changed afterwards.
- A migration changes one thing only.
- The migrations of the core and the modules run in the order of their timestamps, equal ones by the
  full class name: a small comparator of our own, set through the option of Doctrine Migrations for it
  (by itself Doctrine sorts by the full class name). A migration that refers to a table of the core needs a later
  timestamp than that table.
- A column is changed with the schema API (`Table::modifyColumn`) although it is marked
  as deprecated; DECISIONS.md says until when.
- All of it holds for modules too.

### Relations

For every relation it is decided what happens when its target is deleted, in the core and in
modules, with a foreign key in the migration:

- `onDelete: 'CASCADE'`: the entry is deleted too, such as the grant of a role with its user.
- `onDelete: 'SET NULL'`: the entry stays without the reference, such as a note without its author.
- no `onDelete`: the target cannot be deleted while something refers to it. Right for areas, which are
  only archived. Where the target has a page to delete it, that page shows a message instead of an
  error (`ForeignKeyConstraintViolationException`, UI-27).

A table of a module may refer to a table of the core. The foreign key holds while the module is
switched off too: without a fitting `onDelete` it goes on preventing the deletion in the core.

A folder holds about 12 files at most.

## Components

### Kernel

- Purpose: starts the core together with the modules that are enabled
- Reads `modules/enabled.json` and the `composer.json` of these modules,
  registers their classes, bundles, routes and migrations.
- `getCacheDir()` ends in a hash made of the list and of path, size and time of
  the module files. A changed module therefore gets a new cache directory,
  which Symfony builds with the next request.
- An update of the application itself gets a new cache directory too, also when
  its version number is still the same.
- Before a request is answered on a new cache directory, the pending
  migrations of the core and the modules have run, once, behind a lock.

- The modules folder is a constructor argument of the kernel, `modules/` by
  default; the tests of the core pass a temporary folder. It is the
  container parameter `vereinshafen.modules_directory`. A fourth argument
  `$loadModules` (default true) starts the kernel without any module.
- The core version is the constant `Kernel::VEREINSHAFEN_VERSION` (0.1.0), not
  Composer's root version; a module's `extra.vereinshafen.require`
  is checked against it with composer/semver.
- The kernel loads only the modules that are enabled, fit the core
  version and have their packages (`vendor/` where `require` names one); one
  that `enabled.json` names but has such a reason not to run is not loaded.
- The cache directory is `var/cache/<env>/<hash>`; the hash (xxh128) covers
  the modules folder, `$loadModules`, `enabled.json`, path, size and mtime of
  every file of the enabled modules and of `vendor/composer/autoload_classmap.php`. A changed module or a new build
  of the application therefore gets a new directory (E1, E14); the classmap file
  gets the build time, `COPY` keeps the other mtimes. Hashing costs about 6 µs
  per file, 8 ms for 1000 files, once per request (E11). `vendor/` directly in the folder of a module is
  not walked through, only its `composer/installed.json` counts (5893 files took 749 ms on a mounted folder).
- Web and cron containers (E17) run the same image and share `var` as one
  volume, so they share one cache directory per state; Symfony's own lock makes
  parallel first requests build the container once (E11). Cron is one
  container that runs `app:cron` every minute and stops on SIGTERM
  through a `trap`; it gives a running task one minute to finish
  (`stop_grace_period: 1m`, E26) and has no healthcheck, since it serves no
  web request.
- Old cache directories: from phase 03 on a scheduled task, daily at 3, removes all
  but the current one; the kernel removes none. That a single request fails
  because of it is accepted.
- Migrations: `PendingMigrationRunner` runs on the main request (priority 64,
  before routing) and, in phase 03, from `app:cron`. It returns on the
  marker `migrations-done` in the cache directory, else takes a
  `FlockStore` lock in `var/lock` (holds across both containers, needs nothing
  of PostgreSQL, freed at once by a killed holder; E6, E7), checks the marker
  again, runs every available migration not yet executed (direction up, not the
  alias "latest", which fails when a disabled module left executed
  versions) and touches the marker (E5). flock holds on one host only.
- Behind a proxy: `compose.yaml` hands the setting `TRUSTED_PROXIES` on as
  `SYMFONY_TRUSTED_PROXIES`, which Symfony reads by itself. Empty by default:
  no proxy is trusted.
- PHP: `opcache.revalidate_freq=0` in a conf.d file of the image, so a changed
  module file is in use from the next request (E8); two same-size edits within
  one second are not noticed.
- Module classes: the kernel registers its own Composer `ClassLoader` with the
  PSR-4 prefixes of the modules, because the main loader is classmap-authoritative
  in the image (E9).
- Packages of a module: its `vendor/autoload.php` is included and its loader registered anew at the last place, so
  the order is core, classes of the modules, their packages. A package there twice is used in the version of the core.
- Scripts and styles of modules: AssetMapper's server runs in prod
  (`asset_mapper.server: true`, `importmap_polyfill: false`); the kernel
  registers `assets/` as `modules/<id>` and `assets/controllers` as Stimulus
  controller path (E1, E2, E4: 6-10 ms per asset). `public/assets/` must never
  exist, it would freeze module assets. A module cannot add importmap entries.
- Updating a module by copying: a replaced folder or a partial copy makes about
  one or two requests fail (file by file: 500 for about 2 s); the next requests
  use the new state (E13, accepted, Q1).
- Updates of Tabler and Stimulus in `assets/vendor/` are done by hand with
  `importmap:update`; `importmap:audit` runs in `scripts/ci` (Q3). In the CI it asks
  GitHub with the token of the run (`GITHUB_TOKEN`), through a scoped client for
  `https://api.github.com/` in `config/packages/asset_mapper.yaml`, `dev` only.

### Extension points

The core uses a module: the interfaces a module implements and the core calls
lie at their subject in the fixed folder `Api/`, and nothing else lies there;
the namespace follows the folder (`Vereinshafen\Layout\Api\MenuProviderInterface`).
A class of the module that implements one of them is found by itself
(autoconfiguration of Symfony).

| Folder | Interface | What for |
|--------|-----------|----------|
| `Layout/Api/` | `MenuProviderInterface` | entries in the menu, each a `MenuItem` of `Layout/Model/`. It either names the route of a page and the right of that page (null for every user; it must be stated), or it has a submenu and neither page nor right; then it shows when an entry under it does. `parent` names the entry it stands under (one level; one that does not exist or has no submenu means the top level). Modules put their pages under `settings`, which stays fixed, and may bring an entry with a submenu of their own; the layout reads them with the Twig function `menu_items()`, and `menu_current_route()` names the route of the current entry |
| `Layout/Api/` | `PageSlotInterface` | content on a page of the core or of another module: `slot()` gives the name of the slot, `html()` the finished HTML, which the module renders itself; a page shows its slot with the Twig function `page_slot(name)` |
| `Settings/Api/` | `SettingsCardInterface` | a card on the settings page: `name()` (the subject in the core, the id in a module), `title()`, `formType()`, `load()`, `save()`; below its form lies the page slot `settings.<name>` |
| `Cron/Api/` | `ScheduledTaskInterface` | work that runs in the background at the times of a cron expression |
| `Access/Api/` | `RightProviderInterface` | the rights a subject or a module brings, each a `Right` of `Access/Model/`, and the heading of the group they stand under in the role form; two providers with the same heading share one group |
| `Area/Api/` | `BelongsToAreaInterface` | `getArea(): Area`: an entity that lies in an area; the subject of a check (from phase 08 on) |

The order of menu entries, settings cards and groups of rights comes from Symfony's
`#[AsTaggedItem(priority: …)]` at the class, the largest number first; a class without it
has 0. The numbers of the core are in UI-SPEC.md, far apart, so a module can stand between
two entries. Everywhere else the core comes first, then the modules.

They grow with the layers, each at its subject: list and dashboard
section (3), events of members (5). `DocumentationTest` finds them in the `Api/`
folders and checks that the developer handbook names them.

A module uses the core: it may use every service of the core. Such a class lies
at its subject like any other, not in `Api/`, and needs no interface of its own.
The handbook describes the services modules usually need; other classes of the
core are more likely to change between versions. From phase 04 on these are:

| Class | What for |
|-------|----------|
| `Vereinshafen\Mail\Mailer` | send a direct mail; returns a `MailResult` of `Mail/Model/` |
| `Vereinshafen\Settings\Settings` | `get(name)` and `set(name, value)`: text values of the module, names starting with its id; `set` with null deletes; `get` is the Twig function `setting(name)` |
| `Vereinshafen\Access\UserAreas` | `all(right)`: the areas the user has the right for, archived ones included, for lists; `active(right)`: the same without the archived ones, for the choices of a form (from phase 08 on) |
| `Vereinshafen\Access\Form\AreaChoiceType` | the choice of an area in a form, with the option `right`: the areas of `UserAreas::active()`, label, placeholder and message included; the card "Rollen" uses it with `app.users`, optional and with "Überall" as its placeholder |

### Module

- A module is one folder with a `composer.json` of the type
  `vereinshafen-module`. Its `extra.vereinshafen.require` names the versions of
  the core it fits, its `require` only the packages it brings in `vendor/`, its `require-dev` the core for the IDE; its `extra.vereinshafen.bundle` the
  bundle class, its `extra.vereinshafen.id` the id: small letters, digits and
  hyphens. The id is always stated, for every vendor alike, and never derived
  from the name of the package or the folder.
- Its folders, fixed for every module: `src/` (its PSR-4 prefix),
  `migrations/` in the namespace `<its PSR-4 prefix>Migrations`, `assets/`
  served as `modules/<id>/`, with its Stimulus controllers in
  `assets/controllers/<id>/` (named `<id>--<name>`), `templates/`,
  `translations/`. The kernel registers its classes (as services with autowire
  and autoconfigure, all but the folders `Entity` and `Model`, also in
  folders of a subject), bundle,
  `migrations/` and `assets/`. A `config/services.yaml`, for the rare service
  that needs more, is loaded afterwards, so its entries win. Symfony's bundle conventions find `templates/`
  and `translations/`. The bundle class is empty.
- `scripts/check-module <folder>` checks a module inside the core: linter,
  migrations against entities, tests, on a copy with the packages of the module installed without dev packages. `scripts/lint` is the one linter for both, run
  by `composer lint` with or without the folder of a module.
- A module can use the scripts the core ships (Stimulus, Tabler) and its own
  files by relative import; it cannot add entries to the core's importmap.
- Upload: `ModuleInstaller::install()` checks the ZIP (opened read-only,
  exactly one top folder, no entry name that leaves it, a usable
  `composer.json`, a version that fits the core, `vendor/` where `require` names a package), unpacks it into `.upload-<random>` inside the modules
  folder (a rename across file systems fails, E23), and the folder takes the
  place of the folder that holds that id (under any name), or of
  `modules/<id>` for a new module, by renaming; a refusal is a `RefusedArchive` with
  its reason and changes nothing. A new id taken by another folder is refused. Copying a folder over the old one works the same.
  While a module is replaced under load, about one or two requests fail
  (the trial: 75 of 2363 over 50 replacements); the next requests work again
  without a step. This is accepted; there is no folder per version and no
  server command for updates.
- `ModuleReader` finds and reads the modules (folders, `composer.json`) and
  gives one `InstalledModule` per module (id, version, description, whether it
  is enabled, and why it cannot run, if so: the core version does not fit, or its packages are missing); the kernel and
  the module page use it. For an unpacked upload it gives the reason why the
  folder is no module.
  `EnabledModulesFile` is the one class that reads and writes `enabled.json`; the
  reader, the page and the disable command use it.
- A folder whose `composer.json` is missing, unreadable or incomplete, whose
  `type` is not `vereinshafen-module`, or whose id an earlier folder (sorted by
  name) uses, never stops the application: it is left out, and no page
  names it. Uploaded as a ZIP it is refused with the reason. A module that does not fit is listed with its reason
  and a locked switch; its id stays in `enabled.json`. Folders whose name starts with `.` (an upload being
  unpacked) are not listed.
- `app:module:disable <id>` (phase 02) removes the id from `enabled.json`.
  `bin/console` starts the kernel without modules for this command, so it runs
  too when a module keeps the application from working. By hand the same is
  done by deleting the id from `modules/enabled.json`.

### Cron

- One command, `app:cron`, started every minute by a second container
  of the same image. The entity `ScheduledTask` (table
  `scheduled_task`) holds when each task last ran.
- `ScheduledTaskInterface` has two methods: `cronExpression(): string`, such as
  `0 3 * * *` for every day at 3, and `run(): void`. The package
  dragonmantank/cron-expression evaluates it.
- A task is due when one of its times was reached since its last run. A time
  missed while the container stood still is made up for once; a task that never
  ran runs at once.
- Times are German time (`Europe/Berlin`), also in the container.
- A task that ends with an error is logged and counts as run: it runs again at
  its next time. A task with an invalid cron expression is logged in the same
  way each minute and does not run. The other tasks run all the same, and the
  command ends with status 1. Only a task that was cut off, for example by a restart, is not
  recorded and runs again the next minute.
- Symfony Scheduler is not used: it needs the message bus, which is ruled out.

### Settings

- The names of the core's settings start with `app.`, those of a module with its id and a dot.
- `SettingsController` shows every card at `/settings`, core and modules alike, and
  takes their input on the same route: each form is named after its card, so only
  the one sent is submitted. It checks the input, calls `save()` of the card and
  adds the save button. The cards store nothing themselves but call their service
  (`ClubCard` calls `Settings`).
- `/settings` stands as "Allgemein" under the entry "Einstellungen", which has no page itself.
  A subject with many settings has an ordinary page of its own with a menu entry
  under `settings`; the core offers nothing further for it. The module page
  `/settings/modules` is one.

### Mail

- `Mailer::send(to, subject, text)` returns a `MailResult`: sent or failed,
  with one sentence for the page.
- The mail server comes from the environment variables `MAIL_*` only; nothing of it is stored in
  the database. Without `MAIL_HOST` every sending fails as "not sent". `app:check-settings`
  checks the variables, `app:mail:test <address>` tries them.
- A server without TLS is refused before the login; port 465 is TLS from the
  start, every other port STARTTLS. The time limit is a fixed 10 seconds for
  the connect and each answer of the server.

### User and Access

- `User/` says who somebody is, `Access/` what somebody may do. `Access` uses `User`; of `User`
  only the page of a user uses `Access`, to show and grant the roles. The entity `User` knows no roles.
- `Area/` (phase 08) holds the entity `Area`, its page, form, menu entry, the right `app.areas` and
  `BelongsToAreaInterface`. `Access` knows `Area`; `Area` uses of `Access` only
  `RightProviderInterface` and `Right`, to bring its right, as `User` does. The entity `Area` knows
  nothing of roles and rights.
- Entities: `User` (table `app_user`, since `user` is reserved: e-mail address in
  small letters, password or null, administrator; from phase 06 on locked and theme), in `Access/` `Role` (`role`: name
  and the names of its rights as JSON), `RoleGrant` (`role_grant`: user, role, from
  phase 08 on area or null for everywhere), in `Area/` `Area` (`area`: name, archived). The
  sessions lie in the table `sessions` of Symfony's `PdoSessionHandler`.
- From Symfony Security: `form_login` with its CSRF check, `logout`, `login_throttling`
  with its defaults (symfony/rate-limiter), the password hasher, the entity provider. From
  phase 06 on a `UserCheckerInterface` refuses a locked user; `User` implements `EquatableInterface`, so
  an open session ends when the user is locked or the password changes. `session.gc_maxlifetime`
  is two hours, which `PdoSessionHandler` checks on every read; `handler_id` is the
  `DATABASE_URL`, in the tests too (E34, E35). `User` holds no collection of its grants,
  since the whole entity lies in the session.
- Who may open a page is said by Symfony's `#[IsGranted]` at the controller, with one
  of three values: `PUBLIC_ACCESS`, `ROLE_USER` or the name of a right. There is no
  `access_control` and no `ROLE_ADMIN`; `getRoles()` of every user is `['ROLE_USER']`.
  A listener on `kernel.controller` refuses every controller of a main request for which
  `$event->getAttributes(IsGranted::class)` does not hold exactly one attribute (E33, ROLE-09). It knows no exceptions: an
  address with a slash too many (`/settings/`) is refused instead of redirected, and the
  handbook says that `#[IsGranted]` is used without `methods`, which would leave the
  other methods open.
- `Right(name, label)`, the label as `TranslatableInterface`: the name starts with `app.` or the
  id of the module. Phase 07 adds `hint = null`, a sentence the role form shows beside it, phase
  08 `perArea = false`. The texts lie at their subject: `settings.right` for `app.settings`, 
  `settings.right_help` for its hint, `user.right` and `area.right`; in a module likewise (`note.right`).
  `Settings/SettingsRights` brings `app.settings`, `User/UserRights` `app.users`, both in the
  group "Verwaltung"; `Area/AreaRights` brings `app.areas` into the same group with phase 08.
- `Access/Rights` collects the registered `Right` objects of all `RightProviderInterface` services
  once: `groups()` for the role form, `all()` for the hints there, `names()` for `RightVoter` and the setup.
- `Access/RightVoter` is the only place that decides on a right. It knows the registered
  rights only, so a misspelt one is refused. The administrator holds every one. For others
  a grant counts when its role carries the right and the grant holds everywhere, or the
  right knows areas and the grant holds in the area of the subject; without a subject (the
  list, a menu entry) any area will do. A record is checked
  with `#[IsGranted('example.notes', subject: 'note')]`.
- The role form has one field of checkboxes per group of rights and is saved with the chosen rights plus those the role has that are not
  registered at the moment (ROLE-13).
- The grants of a user are loaded once per request, in one place that the decision on a right and
  `UserAreas` share; nothing is cached beyond the request.
- No unique index guards against the very same grant twice: it would not see two grants
  everywhere, whose area is NULL, and the option for that is PostgreSQL's alone. The check stands at
  the entity (`UniqueEntity` with `ignoreNull: false`).
- `UserAreas::active()` filters `all()`; `all()` asks the `RightVoter` for each area, so that it stays
  the only place that decides. Where no area is
  concerned, as at granting a role, all active areas are offered by the same method.
- The administrator is a column of `User`, not a role. It has no page: the one place where the
  controller loads the user of the address refuses it to everybody. Its e-mail address is changed
  with `app:admin:email`, which checks it with the rules of the entity as the form does.
- `PasswordMailer` makes the link of the invitation (7 days) and of the forgotten password (1 hour)
  and sends its mail, `sendInvitation(User)` and `sendForgotten(User)`; both return the
  `MailResult`. The links come from Symfony's `LoginLinkHandler` as a service of its own in
  `config/services.yaml`, signed over id and password (E32), without `login_link` in the
  firewall: `createLoginLink($user, Request::create($appUrl), $lifetime)`. The public page
  `/password/new` checks the link itself with `consumeLoginLink($request)` when it is
  shown and again when it is sent, saves the password and leads to the login. So the
  link itself is the key to the page, nobody is logged in by it, and no session has to
  remember that somebody came from a mail. `/password` asks for the current one with the
  constraint `UserPassword`.
- The rule for a new password (at least 10 characters, nothing else) is the constraint
  `NewPasswordConstraint`, which extends Symfony's `Compound`. One field type on top of Symfony's
  `RepeatedType` brings it together with the repetition and the hint; setup, "Neues
  Passwort" and "Passwort ändern" use that type, the server command the constraint alone. Message
  and hint take the number from `NewPasswordConstraint::MIN_LENGTH`.
- From layer 5 on every user but the administrator belongs to one member, and `Member/` manages
  the access: inviting, locking, roles. That part of the page needs `app.users` besides the right
  to edit members. The history of statuses stores only the beginning of each entry; the end is the
  beginning of the next. Whether somebody may log in is then asked of the lock and
  of the status of the member; the page and list of users go.
- How a user is shown ("Administrator" or the e-mail address) is decided by the Twig function
  `user_name(user)` of `UserTwigExtension`, which returns plain text, for the bar, the dashboard and the list of users.
- `Setup/` is a subject of its own. `/setup` is open while there is no user; the login page leads there then. It stores the
  name of the club as `app.club_name` in `Settings`, from phase 07 on creates the role
  "Vorstand", from phase 08 on the area "Verein".
- Accepted: the counters of wrong passwords and of links lie in the cache folder, so they
  start anew when a module or the application changes (E37); a record that does not exist
  answers 404 also without a login (E36).
- The healthcheck of `compose.yaml` asks `/login`: a closed page would store a new session
  every five seconds.
- A module decides itself what its block in a page slot shows, with `Security::isGranted()`.

### Links in mails

- `APP_URL` is the address of the installation without a path, by default
  `http://127.0.0.1:8080`; `compose.yaml` hands it to the web and the cron container, and
  `app:check-settings` refuses one that is no http or https address or has a path.
- A link in a mail is `APP_URL` followed by the path of the route, in a request and in
  the background work alike; the handbook names this for modules. `router.default_uri`
  is set to it too. It does not replace `TRUSTED_PROXIES`.

### Layout

- `templates/base.html.twig` with menu, messages and slots. Every page of the
  core and of a module extends it. Setup and login extend `templates/narrow.html.twig`
  beside it. The part of the `<head>` all three of base, narrow and the error page have is one
  template they include; it needs no database, since the error page must work without one.
- A bar at the top beside the menu on the left: the name of the application
  (from milestone 2 on: of the club), on the right the user menu. On a phone the bar alone, with the button for the menu.
- Light or dark follows the device or the choice of the user (phase 06). A small script sets `data-bs-theme` before
  the page appears.
- One content security policy for all pages, set at one place.
- The PHP side of the menu decides which entry is the current one (UI-22): the route of the entry or
  one that starts with its name and `_`, the longest match counts. Routes of a subject are named so:
  `roles`, `roles_show`, `roles_delete`; in a module likewise (`example_notes`, `example_notes_delete`).
- `Core:PageTitle` is the title of a page, with an optional target and text of the link back (UI-08); a
  template alone like `Core:Card`.
- `Core:DeleteDialog` is the dialog before something is deleted: the id that the button opens, title,
  question and address; the sentence "Das lässt sich nicht rückgängig machen.", the buttons "Abbrechen" and
  "Löschen" and the token are part of it. A template alone.
- `Core:Card` (symfony/ux-twig-component) is a template alone,
  `templates/components/Core/Card.html.twig`, without a PHP class.
- The Stimulus controller `submit-on-change` of the core sends a form when one
  of its fields changes; without JavaScript the switches do nothing.

## Extension to the target vision

- Modules by others, PayPal, EÜR: a new interface in the `Api/` folder of its
  subject, added with the module that needs it.
- Backup, uninstalling, dependencies between modules: new classes in their own
  folder; nothing stored has to change.
- Second factor: an authenticator in the firewall of Symfony and a table; the links of mails
  do not log in, so they cannot pass it by.
- HTML mails: inside `Mailer::send`, the callers stay.
- Change log, closing a year: a table and a service each.
- First release, documentation site, homepage: workflows on GitHub and a tool
  that builds a site from `docs/`; the application does not change.
- MariaDB: no column type, index or function of PostgreSQL alone is used.

## Verified assumptions

- Module scripts and styles are delivered in prod by AssetMapper's server, with
  a cache-dir hash that changes the URLs (E1, E2, E4).
- A flock lock in `var/lock` serialises migrations across both containers; each
  migration runs once (E6, E7).
- A changed module is in use from the next request with
  `opcache.revalidate_freq=0` (E8).
- Modules need their own `ClassLoader` under classmap-authoritative (E9).
- A module bundle's routes, Twig namespace, translations and mapping need no
  core config (E10).
- Parallel first requests on an empty cache are safe; hashing is cheap (E11).
- Replacing a module under load fails one or two requests and heals (E13).
- An application update gets a new cache through the classmap file (E14).
- `docker compose up` starts after `cp .env.example .env`; the image no longer
  contains `.env` (E16, E18).
- In a running installation a module copied in and enabled is served on
  the next request, a newer version copied over it with its new table too, and
  a changed route is in use from the next request (close of phase 01).
- In a running installation a module's Stimulus controller and its CSS
  (linked with `asset()`) are served in prod; after a change the page carries
  new versioned URLs with the new content and the old ones answer 404 (close
  of phase 01).
- Not tried: `docker compose down` with the cron container's grace period (E26),
  MariaDB, two hosts, many simultaneous users, cold OPcache.
