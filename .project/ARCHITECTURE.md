# ARCHITECTURE: Vereinshafen

<!-- What other components build on: components, interfaces and their
     meaning, data schema, formats, flows. How a component works inside
     (timeouts, step orders, retries, workarounds) goes into code comments.
     Every phase reads this file. -->

## Overview

Vereinshafen is one Symfony application. The **core** provides login,
areas, roles and rights, mail, background work, file storage, backup, the
interface frame and the module manager. Everything else is a **module**: a
folder in a modules directory that contains one Symfony bundle and a
manifest. Composer installs no module. A **core module** is a module of
this repository that is always switched on (`members`, `mass_mail`,
`finance` including the file import, `login`); every other module is
copied in by the operator and switched on individually. An
**extension** is a module that requires other modules. Any module may
require a core module; two modules that are not core modules are connected
only by an extension that requires both. Modules talk to the
core through the interfaces below and to each other only through the
published interfaces and events of the modules they require. Published
are also the services the developer handbook describes for writing data
(DOC-10) and for login accounts and passwords (DOC-11): a module may call
them, those of a core module when it requires that module; they are
provisional like the rest of the module interface, and the ones for login
accounts and passwords are meant for server commands only. Every service
that writes checks by itself who acts and whether the input may be stored
(SEC-20 to SEC-29, from phase 46 on); pages and forms repeat a check only
to show a message earlier. Who acts is a login account or the system: the
account logged in during a request; the system in server commands, in
background work however it is started, in the setup before an
administrator exists and in the steps the product offers without a login
(the full list is SEC-20). The interface, built in phase 46:
`Access\Actor` is what a writing service asks: `principal()` gives the
login account, the system or nobody; `require(right, ?areaId)`,
`requireOwn(principalKey)` and `requireSystem()` throw Symfony's
`AccessDeniedException` otherwise. It decides in this order: a system
scope is open; an account is logged in; there is no request and PHP runs
on the command line; otherwise nobody. The system is a principal with the
key `system`, the name "System" and every right, which cannot log in.
`Access\SystemScope::run(callable)` opens the system for its callback; the
core opens it around background work, the setup, the restore, redeeming
links, issuing reset links, confirming an e-mail address, the notice mail of a
take-over (`TakeOverMail`), the dispatch of "member deleted" and the
clean-ups of the login module (`LoginListener`). It is registered only as `vereinshafen.system_scope` (private,
excluded from the class import), without a class alias, so a module cannot have it injected by its type;
this stops carelessness, not intent, since a module is trusted code. A
module acts as the system in its commands, scheduled tasks and queued
messages and in a listener the core calls inside a scope. Services never
ask `isGranted()`, which knows no scope, and take no actor or author from
their caller. Input that may not be stored is refused with an exception
that carries translation keys per field, as the finances do (MOD-30), and
the form shows them at its fields; in the core this is
`Validation\InputRefusedException` (an `InvalidArgumentException`) from
`Validation\InputRules::check`, the service and its form type take their
constraints from one static `constraints()` list of the service, and
`InputRules::onto()` puts a refusal on the form. A service that calls another one for
its own work does not ask the actor for a further right: clean-ups
without an author (`forget`, ending sessions) ask for the system and the
calling listener of the core opens the scope; where the author must stay
the account (the own data of a member) both services share a writer
without a check that modules cannot have injected (`Members\Member\MemberWriter`, only under the service id `members.member_writer`). A few helpers stay
without a check, each with its reason at the helper: the key-value
settings (the typed stores above them ask), the file storage, the logs,
and sending, cancelling and forgetting mails. What counts as a writing
service for the check of the build is SEC-29: the PHPStan rule
`vereinshafen.unaskedWrite` (collectors and rule in `tests/Linter`,
registered in `phpstan.dist.neon`) reports a public method of a class under
`Vereinshafen\Core\` or in a file under `core-modules/<id>/src/` that
reaches a Doctrine write or a listed helper (also the finance
`BookingLog` and the members `MemberWriter`), also through its own
methods, without asking `Actor` (or `FinanceAccess::assertMayBook`,
which asks it); a method left
without a check carries an ignore with its reason. A public page of a module
never writes members or bookings by itself: a later module that needs it
(the membership application of the website builder) gets a step without
a login from the module that owns the data. Phases 47 and 48 run side by
side on this interface. The called service keeps its own check. Pages are
rendered on the server with Twig; Turbo and Live Components make them react
without full reloads. Long work is queued in the database and processed by
a command that cron calls every minute, or by calls of a web address
where no command line exists.

## Conventions all components share

- **Names.** Core namespace `Vereinshafen\Core\` in `src/`. A module has an
  id (`[a-z][a-z0-9_]*`, third parties prefix it with their vendor name; the example module
  keeps `example`),
  the namespace `Vereinshafen\<Name>\` for modules of this repository, a
  bundle class, and lives in `core-modules/<id>/` of this repository with a
  `composer.json` of type `vereinshafen-module`.
- **Tables.** Every table name is `<owner id>__<name>`, with two
  underscores: `core__...` for the core, `<module id>__...` for a module;
  names of indexes and keys contain the table name, except the index of
  `core__messenger_messages`, whose name Symfony's transport determines (E30). A module declares its tables as
  Doctrine entities in its own bundle. A foreign key from an own table to a
  table of the core or of a required module is allowed; nothing else may
  touch a foreign table; a database view in the own prefix may read
  tables of the core and of required modules. The id `core` is reserved, and a
  module id must not contain `__` or end with `_`, so the first `__` of a
  table name always separates owner and table.
  Rows of `core__area` are never deleted (archived only), so modules
  reference them freely.
- **Portable schema.** Only Doctrine types that behave the same on
  PostgreSQL and MariaDB: integer and bigint keys, `string`, `text`,
  `boolean`, `date_immutable`, `datetime_immutable` (UTC), `decimal` with
  precision 21 and scale 6 (a string in PHP, E57), `json` only for
  data that is never filtered or sorted in SQL. No native SQL in modules;
  case-insensitive search goes through the list component of the core.
- **Money.** Euro only, stored as a signed integer number of cents
  (`bigint`), in PHP as `int`. The value object
  `Vereinshafen\Core\Money\Euro` parses and formats German notation
  (`1.234,56 €`). No floats anywhere.
- **Dates.** Calendar dates are `date_immutable` without a time zone;
  timestamps are stored in UTC and shown in `Europe/Berlin`. The kernel sets
  PHP's default time zone to UTC, whatever php.ini says.
- **Texts.** Every text of the interface is a translation key in the
  domain of its owner (`core`, or the module id), with a German file
  `translations/<domain>.de.yaml`. The default locale is `de`. A
  message of refused input (constraint `message`, `invalid_message`,
  `buildViolation()`) may be a key of the form's `translation_domain`:
  the core translates it there after validation when `validators`
  lacks it (`Vereinshafen\Core\Validation`, MOD-30); finished texts
  keep working.
- **URLs.** `/setup`, `/login`, `/logout`, `/` (dashboard),
  `/cron/{token}` and `/system/...` belong to the core, and every
  address answers with the update page while an update is pending (only the administrator starts the update there); a module owns `/<module id with
  dashes>/...` and names its routes `<module id>_...`. Nothing assumes that
  the installation answers on one host name only.
- **Folders.** `src/`, `templates/` and `tests/` are ordered by topic, one
  flat folder per topic (`src/Area/`, `templates/area/`, `tests/Area/`);
  there are no folders by kind (`Controller/`, `Entity/`, ...). Only
  templates without a topic (layouts, partials with `_`, `components/`,
  `bundles/`) lie at the root of `templates/`; `tests/Support/` holds
  shared helpers. A module follows the same rule; with a single topic its
  classes lie directly in `src/`, topic folders appear with the second.
- **Class names.** The class name carries the kind: `...Exception`,
  `...Interface`, `Abstract...`, `...Trait`, `...Controller`, `...Type`
  (form), `...Repository`, `...Command`, `...Listener` / `...Subscriber`,
  `...TwigExtension`, `...Voter`. Entities and value objects are plain
  nouns; a service is named by what it does. Reasons and code style:
  `decisions/code-conventions.md`. The fixer does not catch two of its
  points: a comma after the last argument of a multi-line call, and a
  literal on the left of a parenthesised expression.
- **Separation.** What decides and computes is a plain PHP service that
  takes and returns typed values (no request, no session, no template);
  controllers and Live Components only read input, call a service and
  render. Parsers are functions from file content to value objects.

- Closed by default (SEC-05, SEC-06; tried in E163):
  a route that is not `public` must name a right with `#[IsGranted]`
  on its controller class or method, covering the method of the
  request (`ROLE_ADMIN` counts as a right; `IS_AUTHENTICATED_FULLY`, the
  other `IS_*` values, `ROLE_USER` and `PUBLIC_ACCESS` do not; an
  attribute on a parent class does not count, as Symfony ignores it
  too), or carry the route option `login_only: true` (the page shows
  only the account's own data, or checks the right of what it shows
  itself, as the settings page and the list export do). A route with
  neither is answered with 403 for every account, also the
  administrator, so the mistake shows at once
  (`Vereinshafen\Core\Access\NoRightNamedException`, a subclass of
  Symfony's `AccessDeniedException`); a listener on
  `kernel.controller` (priority 20, main requests) decides it from a
  cache file of the `login_only` route names, built like the one of the
  public routes. A Live Component needs `#[IsGranted]` on its class, or
  the class attribute `Vereinshafen\Core\Access\LoginOnly` where it
  checks the right of what it shows itself (`Core:DataList`); the core
  checks this, and the right of the attribute, for requests to
  `/_components/...` and when the component is first rendered inside a
  page, where the library does not evaluate `#[IsGranted]`. The test of
  SEC-07 goes over the router of the test kernel with every fixture
  module that can run, and over the registered Live Components, and is
  offered in `tests/Support/PageWalk.php` (`findings(array $publicPages,
  ?string $routePrefix): list<string>`, the public pages with their
  reasons passed by the caller) to modules in repositories of their own.
- `FileDownload::response(int $id, string $owner)` (SEC-10): `$owner` is
  the module id the file was stored with; a file of another owner is
  answered like a missing one.

## Components

### Core: kernel and module manager

- Purpose: finds installed modules, loads the switched-on ones, keeps their
  tables in step, protects the application from a broken module.
- Every step a server command performs (taking modules in, schema step,
  assets, switching, cron, backup) is a service the command only calls;
  "Core: operation without a command line" gives each a way through the
  browser.
- Interface:
  - A module is a direct subfolder of a modules directory whose
    `composer.json` has the type `vereinshafen-module`, a `name` and
    names its manifest class in `extra.vereinshafen.module`. A module
    outside `core-modules/` states the versions of the application it
    fits as a Composer constraint in `extra.vereinshafen.requires-core`
    (for example `^0.1`); it is compared with the version of the
    application (composer/semver, `InstalledModule::misfit()`) when the
    folder is taken in, when the module is switched on or taken over and
    in every update, before the start check, not inside it, and a
    module that does not fit, states nothing or states an unreadable
    constraint is faulty with that reason and cannot be switched on
    (MOD-15); the update switches a running one off and runs the migrations
    of no module that does not fit, switched on or off. The application states its version in one place of its
    own, `Vereinshafen\Core\Version::CURRENT`, `0.1.0-dev` until the
    release workflow sets the released one;
    the cache directory name uses it (E58). The
    manifest implements
    `Vereinshafen\Core\Module\ModuleInterface`:
    - `id(): string`, `name(): string` and `description(): string`
      (translation keys), `version(): string`, `bundle(): class-string`
    - `requires(): list<string>` ids of modules that must be switched on
    - `optional(): list<string>` ids of modules it uses when they are on;
      the kernel loads those first, and the bundle registers the
      services concerned only when the id is in the container parameter
      `vereinshafen.modules.enabled`
    - `rights(): list<Right>` with `Right(key, labelKey, areaScoped)`
    - `mailTemplates(): list<MailTemplateDefinition>`
    Menu entries, slot contributions, scheduled tasks, list definitions,
    server commands and import formats are ordinary tagged services of the
    bundle (interfaces below). Templates (`@<Bundle>/...`) and
    translations follow the Symfony bundle layout; the kernel imports
    `config/routes.yaml` of every loaded module under its URL prefix; the
    entities of a module are in the topic folders of its `src/` and the
    bundle registers their mapping. A module may ship Stimulus
    controllers in `assets/controllers/` and CSS in `assets/`; it uses
    the JavaScript packages of the core and cannot add its own; it never
    edits files of the application. The core registers the asset and
    controller paths of the switched-on modules; they are compiled when a
    module is switched on and by `vereinshafen:update`. The layout links the CSS of the switched-on modules.
    Script rules (MOD-29): every page of the application is sent with a
    content security policy whose `script-src` holds only a key (nonce)
    made new for each main request; the layout passes it to the import
    map and to `<meta name="csp-nonce">`. The Twig function `csp_nonce()`
    gives the key to a template that needs a `<script>` of its own;
    event attributes (`on...=`), `javascript:` addresses and `eval` do
    not run. Everything else loads from the installation only, unless a
    switched-on module names other servers in its `composer.json` under
    `extra.vereinshafen.sources`: an object with any of the keys
    `script`, `style`, `image`, `font`, `connect` and `frame`, each a
    list of origins of the form `https://host` or `https://host:port`
    (no path, no wildcard, no keyword). The origins of all switched-on
    modules are added to the matching directive of every page. The entry
    is read without loading code of the module (`InstalledModule`), so
    the module page shows it before the module is switched on; another
    key, another form of an origin or a value that is no list makes the
    module faulty with that reason, like an unreadable
    `requires-core`. A module without the entry loads from the
    installation only. Modules delivered with the application are never
    made faulty by the entry; an unusable entry of theirs is ignored.
  - Modules directories: `core-modules/` of the application holds the
    core modules (replaced with every update of the application),
    `<data dir>/modules/` those the operator copies in (kept across
    updates, in the data volume and in the backup). Both are found
    through `ModuleSourceInterface`, the only place that finds modules.
    Every module in `core-modules/` is a core module: the kernel loads it
    whatever `modules.json` says, also in a fresh installation and when
    an update brings a new one, `vereinshafen:update` runs its schema
    step and assets, `ModuleManager::enable` and `disable` and the
    commands `vereinshafen:module:enable` and `:disable` refuse it,
    `ModuleManager::all()`, the module page and
    `vereinshafen:module:list` leave it out, and it
    counts as switched on wherever a module requires it (MOD-13). The
    kernel forces every module of `core-modules/` on in its effective
    state, also in safe mode and when `modules.json` lacks it; a core
    module whose folder or manifest cannot be used, whose migration fails
    or that fails the start check stops the update with a message that
    names it (`CoreModuleBrokenException`) instead of being switched off,
    and `modules.json` stays as it was; core modules are migrated before
    all others; the tests install core modules as
    core modules (E56). Safe mode loads the core modules and no other
    module. The application
    delivers no optional module so far; one that comes later lies in a
    folder of its own, arrives switched off and is listed on the module
    page.
    A package name or module id present in both is taken from the
    application and the copy is reported in the module list. Of two
    copies in `<data dir>/modules/` the one in the folder recorded in
    `modules.json` is used, for a module not known yet the first by
    name; the others are reported as unused. `packages()` and `unused()` of
    `ModuleSourceInterface` take the `ModuleState` for this; `brokenCore()` names the folders of
    `core-modules/` without a usable `composer.json` with the reason (they
    are in `unused()` as well). An enabled
    entry whose package lies only in another folder counts as missing; the
    module is held and taken over by itself by the rules below. Composer
    is never run for a module: the kernel registers the `autoload.psr-4`
    entries of every registered module's `composer.json` in its
    constructor on every start, as an appended autoloader of its own,
    because the classes are needed before the bundles are registered
    (E24). A core module uses the libraries of the application. A
    copied module brings what it needs beyond them in its own `vendor/`,
    built by its author with `composer install --no-dev`. The core
    never runs a module's `vendor/autoload.php` (it would put the
    module's copies in front of the application's and change
    `InstalledVersions`, E25); it reads `vendor/composer/installed.php`
    and the `autoload_*.php` maps, leaves out every package the
    application itself has and every package of type
    `vereinshafen-module`, registers the rest as an appended autoloader
    and requires `files` entries behind Composer's identifier guard. A
    module's vendor is loaded only for a module that runs (switched on,
    not faulty, not missing, not in safe mode, not for the commands
    without modules); its platform check does not run; a fatal error
    from its libraries (such as a global function defined twice) is
    found by the start check and marks the module faulty. `require`
    entries of a module's `composer.json` are not resolved.
    A core module is taken into `modules.json` by `vereinshafen:update`
    only, switched on and with a stored fault cleared; until then the
    kernel builds its entry from the manifest. New folders of
    `<data dir>/modules/` are taken in switched off, a changed
    one is noticed and the entry of a removed folder is marked as
    missing by one service, which the module page calls when it is
    opened and `vereinshafen:update` at every start, so nobody needs a
    command or a restart; a module is updated by replacing its folder.
    The page compares a fingerprint (path, size and times of every file)
    per folder and reads contents only when it differs. A replaced or
    returned folder of a switched-on module is taken over without a
    click (MOD-20 to MOD-23, phase 24), by the same steps as switching
    on (start check, schema step, assets):
    - On every request the kernel compares, for every running module
      outside `core-modules/`, `ModuleInterface::version()` with
      `installedVersion` in `modules.json`, before the compiled
      container is used. When they differ, or the folder or manifest
      class is missing or cannot be parsed, the module is held: its
      bundle is not loaded from that request on, and the kernel never
      crashes over it. It is also held when `version` in its
      `composer.json` differs from the version part of the stored
      reference, so a copy whose manifest file arrives late is noticed
      with the first file that matters. Held is the in-memory state
      "missing" the kernel already has (same cache directory as a
      missing folder). The kernel decides it once per request, in its
      constructor before the module's libraries are registered and
      before its bundle class is looked up, and loads and asks the
      manifest inside a catch of `Throwable` (E121). A manifest class
      implements `ModuleInterface` only and uses no parent class or
      trait of its module, because a compile error between old and new
      files cannot be caught; the developer guide says so. One helper
      gives the kernel and the module page the same answer:
      `ModuleHold::reason()`; `ModuleHold::queued()` reads the take-over
      queue `<data dir>/run/takeover-modules.json`, whose modules are held
      too; `Kernel::heldModules()` lists the held modules of the request.
      In the kernel environment `dev` (MOD-28) the kernel passes
      `live: true`: a queued module is not held and a manifest load error
      is thrown, not turned into a hold; a changed version is still held.
      The folder of the delivered modules comes from
      `Kernel::deliveredDir()` (`core-modules`), the one place the tests
      may replace (decision of 2026-12-25); the module take-over gets the
      real kernel and folder from `ModuleTakeOver::ofApplication()`.
    - A held module is taken over at once; nothing checks whether a
      copy has finished (the user's decision, no file list and no lock
      for an upload). The request that finds it held writes a run file in
      `<data dir>/run/` under the lock of `modules.json` (only one
      request wins). Nobody sees a notice (the user's decision): the
      application keeps answering with the set without the held module.
      The run (start check, schema step, assets, saving the state) is
      done by a process of its own where `proc_open` works. Without it
      the front door, before the kernel, lets a GET request that finds
      the run file advance the run by one step and then redirects it to
      its own address, and `/cron/{token}` advances it as well; one
      kernel per request, guarded by the lease of the step run as in
      the update of the application. `ModuleTakeOverStart` (`start`,
      `retryChanged`, `advanceQueued`) starts it from the request
      (`TakeOverListener`) and from cron; the process is
      `bin/module-takeover` (`ModuleTakeOverMain`), started through a
      backgrounding shell (E122); the front door route is
      `FrontDoorRoute::TakeOver`. The web request that starts the run
      invalidates the OPcache entries of the folder's PHP files (a
      command-line process cannot, E124). A release must not give
      all its files one fixed modification time (OPcache compares
      times).
    - A failed step ends the take-over of that module (the run goes on
      with the other queued modules); the module stays held and is marked
      faulty with the message (as MOD-05), with the fingerprint of the
      folder the attempt saw, and everything else keeps running. One
      mail goes to `AdministratorContact::address()` through the mail
      queue for the first failure of a version, queued by the last step.
      A module that failed this way is tried again by itself as soon as
      its folder has changed: requests compare the fingerprint (path,
      size and times, no contents) of such a module only, one request at
      a time and at most every few seconds, and start a new run when it
      differs. So a take-over that started in the middle of a copy
      succeeds after the copy without anybody acting; the module page
      shows the message until then. Switching the module on by hand
      tries at once.
    - A change that keeps the version (also a folder that returned or
      moved) is noticed by the fingerprint only, on the module page and
      in `vereinshafen:update`, and taken over there by the same rules.
    The take-over is `ModuleTakeOver` (step run "takeover", `advance()`
    starts a new run when the queue is written again after a run ended);
    its failure mail is `TakeOverMail::notify()`.
    There is no "Übernehmen" button and no state that waits for one.
    Switching on does everything the module still needs: start check,
    schema step, assets. The reference of a module is
    `<version from composer.json>@<xxh128 over the sorted relative
    paths and file contents>`, computed only when folders are taken in and
    by the start check, never by other requests, and stored in
    `modules.json` (E26); a folder changed without either keeps its old
    cache directory. Taking a changed folder in gives the PHP files of a changed folder the current time, so
    web requests do not keep running the old code (E23). Upload
    (HOST-12, HOST-15, phase 25): the module page takes a ZIP archive
    from a holder of `core.modules.manage` (PHP `ZipArchive`), unpacks it
    into a folder of its own under `<data dir>/run/`, refuses it there
    when it is no usable module (exactly one module, at the top or in
    one top folder; a usable `composer.json`; no entry whose path leaves
    the folder; not the id or package of a core module) and only then
    moves it to `<data dir>/modules/<module id>` by renaming, the old
    folder of the same package renamed away first and deleted after;
    then the folder is taken in or over as a copied one is. Nothing is
    ever unpacked inside the modules directory. Uninstall (MOD-25,
    phase 25): `ModuleManager::uninstall(id)` for a module that does
    not run (switched off, faulty or missing; refused with
    `ModuleRunningException` otherwise) outside `core-modules/` that no
    installed module requires: drops the tables `<id>__*` with its
    migration record, deletes what the core keeps under the module's id
    (role grants of its rights, adapted mail templates, settings, task
    runs, stored files not attached to a logged mail), removes its
    folders and its entry in `modules.json` last; it runs under the lock
    of `modules.json` and can be repeated after an interruption.
    `ModuleManager::uninstallPreview(id)` returns what would be deleted,
    for the confirmation page. The upload is the service `ModuleUpload`;
    it refuses with `ModuleUploadRefusedException`, whose German message
    key under `module.upload.refused.*` says why.
  - State file `<data dir>/modules.json`: per module id `enabled`,
    `faulty` (message or null), `installedVersion`, `folder` (name of the
    folder it was taken in from, empty for a delivered module; optional), `notified` (the version a take-over failure mail went out for, empty by default; optional). The kernel reads it
    before the container is built and loads the core modules, whatever the
    file says about them, and of the others only the bundles of enabled,
    non-faulty ones; the cache directory name contains a hash of the
    application version and the switched-on modules with their
    references and folders, so a switch or an update takes effect with the next request
    without a manual cache clear. Sessions, rate limits and the
    application cache live in a fixed directory (`var/share`), so a switch
    logs nobody out. The data directory is shared by the web and the cron
    service.
  - `ModuleManager` (service): `all(): list<ModuleStatus>`,
    `enable(id)`, `disable(id)`. `enable` refuses when a required module
    is off (MOD-03), then runs a trial start of the application with the
    new set in a separate process and after it the schema step; when one
    fails, the module is marked faulty with the message and stays off
    (MOD-05). A held or queued module is in the set a trial start, a
    switch-off or a faulty mark checks as missing, as the kernel starts it,
    so the changed folder of another module is not loaded and the checked
    cache directory is the one the next request uses.
    `all()` shows a module in the take-over queue with the condition
    `TakingOver` ("Wird übernommen"); opening the module page
    (`ModuleIntake::look()`) starts the take-over of changed folders.
    The trial builds the container and routes, checks the mappings and
    the syntax of the module's templates, and refuses mail templates with
    a foreign key, a missing file or an undeclared placeholder; an error that only shows when a
    page runs is not found by it, safe mode is the way out then.
    `disable` refuses while an enabled module requires it. Both throw
    `CoreModuleSwitchException` for a core module, before anything is read
    again or written.
  - Server commands: `vereinshafen:module:list`,
    `vereinshafen:module:enable <id>`, `vereinshafen:module:disable <id>`
    (the `vereinshafen:module:*` commands and `vereinshafen:update` start
    the application without any module, core modules included, the way out
    when a module crashes the application; the module commands work on
    `modules.json` and the module folders, and read the manifest of a core
    module only while it is not stored yet), `vereinshafen:update` (schema step for the core and
    every installed module that fits, assets; run by the `app` container at every start
    and by hand after an update on bare metal). The environment variable
    `VEREINSHAFEN_SAFE_MODE=1` starts with the core modules only.
  - `vereinshafen:update` runs the core step under the lock of `modules.json`,
    so two updates at the same time do not collide.
    A switched-on module whose folder changed in the update (references
    compared before and after the intake, `ModuleIntake::changed()`) and
    fails is held faulty with a mail (`TakeOverMail::hold()`); the update
    in the browser keeps that list in `<data dir>/run/update-changed.json`
    between its steps.
  - Schema step, `MigrationRunner::migrate(owner)`: runs the pending
    Doctrine Migrations of one owner (the core or a module). The
    migrations of an owner are the classes in `migrations/` of its
    package (namespace `<owner namespace>\Migrations`); what has run is
    recorded per owner in the table `<owner id>__migration_versions`. A
    migration extends `Vereinshafen\Core\Schema\AbstractOwnedMigration`, changes
    tables only through Doctrine's schema object (database-neutral, no
    raw SQL for the structure), is not wrapped in a transaction, and
    asks before every change whether it is already there (helpers
    `ensureTable`, `ensureColumn`, `ensureIndex`, `ensureForeignKey`,
    `dropTableIfExists`, `dropColumnIfExists`, `dropIndexIfExists`), so a run that was
    interrupted can be repeated (MOD-09). Before a migration is executed
    the runner compares the schema before and after it and refuses the
    migration when a table without the owner's prefix would be created,
    changed or dropped (MOD-08). `addSql()` is refused in `up()` and
    `down()`, because the check cannot see it; data is moved in
    `postUp()` through the connection. Foreign keys and indexes are named
    explicitly. The helpers use the schema methods of DBAL 4 and are the
    one place to adapt for DBAL 5. The migration classes are plain PHP in the package, so
    the step also works for a module that is switched off. The test
    helper `SchemaContractTestCase` of the core checks for a module that
    its migrations produce exactly the tables its entities declare, on
    both databases, leaving out the `*__migration_versions` tables.
- Depends on: nothing.

### Core: accounts, areas, roles and rights

- Purpose: who is logged in and what they may do where.
- Interface:
  - `core__admin` holds exactly one administrator (e-mail, password
    hash; it has no user name, the administrator logs in and is shown
    with the e-mail address only, AUTH-01). When
    the setup form has stored the administrator, the core creates the
    area "Verein" and dispatches the event
    `Vereinshafen\Core\Setup\SetupCompleted` inside the setup transaction (it carries
    the id of that area); the finances module listens and creates the
    bank account "Bankkonto" in it when it has no account (OPS-09).
    In the same transaction three roles are created (ROLE-09): the core
    creates "Vorstand" with every right registered at that moment,
    `login.login` included, and the permission to grant all roles; the
    login module, on `SetupCompleted`, creates "Mitglied" with its right
    to log in; the finances module creates "Finanzprüfer" with its
    right to read only: it builds on "Mitglied" and shows a role that
    only adds rights. They create
    the roles through `RoleService::createIfAbsent(name, rightKeys,
    grantsAll)` of the core, which returns null and leaves the role
    alone when its name exists already. `RoleService` also offers
    `holderCount(role)` (distinct principals holding it) and
    `delete(role)` (ROLE-10: grants and grantable lists go by the
    database cascade; it clears the entity manager afterwards, so
    callers do not keep managed entities across it). The setup asks for the first member on a second page that can
    be skipped (OPS-10); nothing is stored before that page is sent or
    skipped, so the setup transaction and its event run once, at the end;
    `SetupCompleted` carries these data, the password as a hash, when
    the part was filled in (an added, optional property
    `?FirstMember $firstMember`: first name, last name, e-mail, password
    hash). One listener
    of the login module, run after the listeners that create the
    roles, creates the member through the members module (author: the
    system, from phase 46 on), stores the password hash and grants "Mitglied" and "Vorstand"
    everywhere to `member:<id>`, all inside the setup transaction.
    Nothing is created in an installation that was set up before or is
    restored from a backup. The administrator has every right everywhere, is no
    member and alone keeps the own password page, `/setup` and the server
    commands. The hashing algorithm is the configurable Symfony password
    hasher. `AdministratorContact::address(): MailAddress` gives modules
    the address (without a name) for notices to the administrator.
  - `PrincipalInterface`: `key(): string` (`admin`, `member:<id>`, and
    `system` for the system, which `PrincipalNames` names "System"),
    `displayName(): string`, `isAdministrator(): bool`. A principal
    that has a mail address also implements the optional
    `MailRecipientInterface` (`mailAddress(): ?string`); the
    administrator and the member principal do. Further account
    kinds come from services implementing `AccountProviderInterface`, which
    only the core and the core modules may bring (SEC-17: the service
    `Vereinshafen\Core\Security\AccountProviders` holds the
    administrator's provider as fixed first entry, then the tagged ones,
    and serves `PrincipalUserProvider`, `PrincipalNames` and
    `SecondFactor`; the interface carries no autoconfigured tag, a core
    module tags its provider itself, and a compiler pass refuses a module
    from outside whose service carries the tag or implements the
    interface at the start check with a
    message, and removes the tag in a normal start)
    (`loadByLogin(string)` and `loadByKey(string)`, each returning a principal that is also a Symfony user with a password, or null);
    the core ships the administrator provider, the core module `login`
    the one for members. Security has one user provider,
    `PrincipalUserProvider`: at login it asks the account providers by
    priority, the administrator's first, so a login name that is the
    administrator's e-mail address always leads to the
    administrator (IAM-07); on every request it loads the principal
    again with `loadByKey`, and null ends the session (IAM-06). Account
    providers are tagged `vereinshafen.account_provider`; a provider that
    also implements Symfony's `PasswordUpgraderInterface` gets the hash
    upgrades of its accounts. Every
    principal is a Symfony user whose identifier is `key()` and that
    carries its password hash; the login form checks the password
    through the configured hasher and refuses an account without one,
    a changed password ends the other sessions of the account, a changed
    e-mail address does not. The one login form `/login` and its rate
    limit serve all providers (E92). What stores who did something
    stores `key()`; `PrincipalNames::of(string $key): string` gives the
    display name behind it, the key itself when nobody has it. Until
    phase 16 it knows only the administrator, then it asks the account
    providers.
  - Tables: `core__area(id, name, archived_at)`,
    `core__role(id, name, grants_all bool)`,
    `core__role_right(role_id, right_key)`,
    `core__role_grantable(role_id, grantable_role_id)`,
    `core__role_grant(id, role_id, principal_key, area_id NULL)`; a grant
    without area holds everywhere.
  - Rights of the core (ROLE-08), registered like those of a module under
    the owner `core`: `core.roles.grant` (area-scoped), `core.roles.manage`
    (roles and areas), `core.mail.manage` (mail settings, templates,
    outbox), `core.modules.manage` (the module page and the switches
    on the system settings page, see "Core: interface frame"), `core.backup` (making and
    downloading a backup in the browser). The pages under `/system/...`
    check these rights; nothing but the administrator's own password page,
    the background-work page with the secret of the background address
    (`CronToken::get` serves only the administrator and the system) and
    the update page (HOST-04) checks for the administrator. The role form offers all of them.
    A settings page of a module checks a
    right of that module.
  - `RoleGranting` (ROLE-06, ROLE-07): `grantable(PrincipalInterface
    $actor): list<GrantOption(role, areas: AreaSelection, needsArea)>`,
    `grant(string $principalKey, int $roleId, ?int $areaId)`,
    `revoke(int $grantId)` (both take who acts from `Actor`; nobody
    acting is `AccessDeniedException`, an account that may not is
    `RoleGrantRefusedException` NOT_ALLOWED; the administrator and the
    system may grant every role), `mayRevoke(actor, RoleGrant): bool`
    (decides both the "Entziehen" button and `revoke`),
    `grantsOf(string $principalKey)`,
    `forget(string $principalKey)` (removes every grant of a deleted
    account; the system only). An actor may grant and revoke the roles named by
    `core__role_grantable` of the roles through which the actor holds
    `core.roles.grant`, or every role where such a role has `grants_all`;
    holding that role for one area limits the grant to that area, and
    such a granter is not offered a role that also carries a right
    without areas (it would hold everywhere). A role
    without an area-scoped right is granted without an area
    (`needsArea` false). The administrator may grant everything. The
    core has no page for it: the module that owns an account kind shows
    the grants on its page of the account (`login` on the member's page).
  - `AreaRepository`: `active(): list<Area>`, `get(id): Area`.
  - `AccessControl`: `allows(PrincipalInterface, string $right, ?int $areaId): bool`
    (with `null`: the right is held in at least one area or everywhere),
    `areasFor(PrincipalInterface, string $right): AreaSelection` (`all` or a list
    of ids). (The roles of an account, `rolesOf`, are not offered: no
    part of the product uses them; they are built again with the first
    login module that passes roles on as groups.) In controllers and
    templates the same check is `is_granted('<right>', $areaOrNull)`
    through one voter. A right of a module that is switched off does not
    exist.
  - Login with a rate limit per login name and address (AUTH-02); every
    route requires a login unless it is `/login`, `/setup` or carries the
    route option `public: true`, which a module sets for pages meant for
    everyone (AUTH-03). `/setup` exists only while `core__admin` is
    empty. A logged-in principal without any right sees the dashboard
    with its greeting and the menu entries modules give to everyone
    (`MenuItem` with `right` null), nothing else (IAM-08).
- Depends on: kernel.

### Core: settings and configuration

- Purpose: environment variables for what the installation needs to start,
  stored settings for what the administrator changes in the interface.
- Interface:
  - Environment: `DATABASE_URL`, `APP_SECRET`, `APP_URL`,
    `VEREINSHAFEN_DATA_DIR` (default `var/data`), `TRUSTED_PROXIES`
    (optional), `VEREINSHAFEN_SAFE_MODE` (optional). The start checks them
    and stops with a message naming the variable (OPS-03). Where the
    operator cannot set environment variables, the installation in the
    browser writes the same names into `.env.local.php` in the
    application folder, which Symfony reads in their place.
  - The session cookie is `Secure` exactly when `APP_URL` is an `https://`
    address, also behind a front not named in `TRUSTED_PROXIES`: the env
    processor `https_url` (`Security\HttpsUrlEnvVarProcessor`) gives
    `framework.session.cookie_secure: '%env(https_url:APP_URL)%'` (SEC-14).
  - `Environment\Setting` (enum, one case per variable above): every read
    of these variables outside the container goes through
    `Setting::<Case>->in(array $env): string`; the start check goes over
    `Setting::cases()`, and DOC-02 takes them with the variables of the
    container. Symfony's own `APP_ENV`, `APP_DEBUG` and `APP_BUILD_DIR`
    stay outside it by name; the PHPStan rule `vereinshafen.environmentRead`
    reports any other keyed read of `$_SERVER`, `$_ENV` or `getenv()` past
    it; request variables, `argv` and the loops that copy `.env.local.php`
    into the environment are excepted at their place with a reason
    (SEC-18).
  - `Settings`: `get(string $key, mixed $default)`, `set(key,
    value, bool $secret = false)`; `get()` throws
    `SecretUnreadableException` for an unreadable secret;
    table `core__setting(name, value, secret bool)`; `name` is the key of
    the setting (`key` is a reserved word in MariaDB) and `value` holds
    JSON in a text column. Values marked
    secret (the SMTP password) are encrypted with a key derived from
    `APP_SECRET` (libsodium secretbox). A secret that cannot be opened any
    more (changed `APP_SECRET`) is reported as unreadable and has to be
    entered again.
- Depends on: kernel.

### Core: second factor

- Purpose: a second step after the password for every account kind
  (IAM-12, IAM-16 to IAM-20). It is in the core, not in the core module
  `login`, because the administrator's login is in the core.
- Interface:
  - Factors belong to a principal key (`admin`, `member:<id>`):
    `core__second_factor(id, principal, kind totp | webauthn, label,
    data, created_at, last_used_at)` and
    `core__recovery_code(id, principal, code_hash, used_at NULL)`. A
    TOTP secret is encrypted like a secret setting (key from
    `APP_SECRET`); the last accepted time step is stored, so a code
    works once. WebAuthn data is the credential record of the library;
    the record it returns is saved after every login, and no counter
    check of our own is added (synced passkeys report 0).
  - After the password check an account with a factor, or one that
    must set one up, holds a session that reaches only the routes of
    the second step and the logout; every other route answers with a
    redirect there (main requests) or 403 (Live Components and other
    sub-requests). The full session starts, with a new session id, when
    the step is passed.
  - `core__role.second_factor_required` (bool, default false).
    `SecondFactor::requiredFor(PrincipalInterface): bool` is true when
    a role the principal holds, in any area, requires one; never for
    the administrator.
  - Right `core.second_factor.reset` ("Zweiten Faktor zurücksetzen",
    not area-scoped). `SecondFactor::resetFor(string $principal)`
    removes factors and recovery codes; the members page offers it
    through a slot contribution of the core module `login`. Command
    `vereinshafen:admin:reset-second-factor`; there is no emergency
    file for it and none is added (HOST-08).
    `SecondFactor::forget(string $principal)` removes the same without
    a mail; the core module `login` calls it when a member is deleted
    (IAM-14).
  - A TOTP secret that cannot be opened any more (changed `APP_SECRET`,
    for example after a restore elsewhere) does not switch the factor
    off: the step is still asked, and recovery codes and the resets
    work.
  - The update page (HOST-04) logs the administrator in by itself: when
    the administrator has a factor it also asks for a code of the
    authenticator app, a key or a recovery code (the page then carries
    the one script of the key step, with the nonce of the page; its key
    options travel in a signed five-minute cookie, and each one is
    recorded as used in `<data dir>/run/update-key-used.json` until it
    expires, so an answer works once); while the
    tables of the second factor do not exist yet, the password alone
    is enough.
  - TOTP and keys are equal: either alone is a complete second factor.
    The recovery codes are created when the set-up of the first factor
    starts and shown before its first step (IAM-17); a set-up left
    there leaves no codes and no factor.
  - Server requirements: the PHP extensions `xmlwriter` and `openssl`
    join the ones the installer and the start check ask for.
  - Security keys and passkeys (IAM-20 to IAM-22) are the kind
    `webauthn` (`SecurityKeys`, with `RelyingParty` from `APP_URL`); a
    key's `data` is web-auth/webauthn-lib's serialized
    `CredentialRecord`, rewritten after every login.
  - WebAuthn: the origin is scheme, host and port of `APP_URL`, the
    relying-party id its host; attestation "none", user verification
    "preferred", no resident key asked. The browser side uses the
    browser's own functions (`parseCreationOptionsFromJSON`,
    `parseRequestOptionsFromJSON`, `toJSON`) from a Stimulus
    controller, no library; where they or HTTPS are missing the keys
    are not offered.
- Depends on: kernel, accounts and roles, mail.

### Core: mail

- Purpose: every mail of the application leaves through one outbox.
- Interface:
  - SMTP settings are stored settings (`mail.host`, `mail.port`,
    `mail.encryption`, `mail.user`, `mail.password`, `mail.from_address`,
    `mail.from_name`).
  - `MailTemplateDefinition(key, labelKey, subjectFile, bodyFile,
    placeholders)`; the key starts with the module id and a dot, the files
    are absolute paths; `bodyIsHtml()` says whether `bodyFile` ends in
    `.html`, and `MailTemplates::render()` returns the body as HTML
    either way. Mail templates must not link assets of modules (E34);
    the administrator's edited version is in
    `core__mail_template(key, subject, body)`. Placeholders are written
    `{{name}}`; a template contains no logic and is never rendered as
    a Twig template.
  - Mails with a login link (MAIL-18). `MailTemplateDefinition` takes a
    further, optional last argument `confidential` (default false). A
    mail queued from such a template gets `core__mail_message.confidential`
    (bool, default false, set once when the mail is queued), and no page
    shows the subject-independent content of such a row (`body`, `html`):
    the mail pages show a note in its place, for every reader, the
    administrator included. The templates of invitation and password reset
    of the login module (`login.invitation`, `login.reset`) and of the
    address confirmation of the members module (`members.email_confirm`)
    are confidential; a
    module marks its own templates the same way. The SMTP settings stay
    with the right to manage mail.
  - Formatted mails (MAIL-11 to MAIL-16). A body is HTML: a
    `bodyFile` ending in `.html` holds HTML, any other holds plain text
    that is escaped and gets its line breaks as paragraphs.
    `core__mail_template.body` holds HTML; the migration of phase 34
    turns the stored plain texts into such paragraphs. `MailHtml` is the
    one place that makes HTML safe (`sanitize(string): string`: the
    sanitizer's safe elements, links only `http`, `https`, `mailto`, no
    images, no `class`, `style` only with a fixed list of properties and
    never `url(`; the allowed properties are `color`,
    `background-color`, `text-align`, `font-weight`, `font-style` and
    `text-decoration`; no length cut-off; a link target that is exactly
    one declared placeholder survives while stored, and placeholders in
    text and in link targets come out unchanged) and fills placeholders
    (`fill(string $html, array $values): string`: one pass, each value
    escaped and its line breaks turned into `<br>`; then sanitized again, so a value used as a link target is
    checked too); `toText`, `fromText` and `placeholderProblems` (undeclared and broken placeholders) complete it, and the Twig filter `mail_html` shows stored mail HTML sanitized. HTML is sanitized when saved and when sent. The frame
    is the stored settings `mail.frame_head` and `mail.frame_foot`
    (HTML, sanitized) and a logo in the file storage (`mail.frame_logo`,
    PNG or JPEG, at most 200 KB); the skeleton with `<html>`, `<head>`
    and the inline styles is a template of the core, the logo is
    attached inline (`cid:`), and the only image of a mail. The text
    part is made from head, content and foot without the logo, and
    addresses in it are never escaped; for `send` with a text body it is
    that text with head and foot as text. `MailService` gets
    `sendHtml(MailAddress $to, string $subject, string $htmlBody,
    ?string $reference, list<int> $attachments = []): int`; `send(...)` with a text body stays and
    wraps the text as above. `core__mail_message` gets `html` (the
    content without the frame; the frame is added when the mail is
    built for sending) beside `body`, which holds the text part, and
    `test` (bool); a row without `html` (queued before the update) is
    built from `body` as plain text. `MailService::preview(string $subject, string
    $htmlBody, ?MailFrame $frame = null): string` gives the finished
    HTML for a sandboxed `<iframe>` of the page; `sendTest(MailAddress
    $to, string $subject, string $htmlBody, list<int> $attachments = [],
    ?MailFrame $frame = null): int` sends through the outbox and the
    quota with `test` set. `MailTester::send(to, subject, htmlBody, attachments, ?MailFrame): TestMailOutcome` (a type `success | danger | warning | info` and a translated message) checks the limit and sends a test mail once and at once; every test mail of the core and of the mass mail page goes through it, and the mail list marks such a row "Test". The sender builds a row with its own `frame` when it is set. `MailFrame(string $head, string $foot)` is
    an unsaved frame: `sendTest` keeps it in `core__mail_message.frame`
    (JSON, null for every other mail), which is used instead of the
    stored settings; the logo is always the saved one. `MailFrameStore` reads and saves the frame and the logo (`frame()`, `save(MailFrame)`, `logo()`, `saveLogo(UploadedFile)`, which throws `InvalidLogoException`, `removeLogo()`; the logo is a stored file of owner `core`), and `MailComposer` builds a mail's HTML and text parts in the frame (`compose`, `html`, `text`) for the sender and the preview. The frame page
    previews and tests with a fixed sample text. Preview and test mail
    use the placeholder names as values. `mass_mail__mailing.body` holds HTML as well, migrated
    the same way. The form type `Vereinshafen\Core\Mail\MailHtmlType`
    (block prefix `mail_html`, option `placeholders`: `'{{name}}' =>
    label`, empty means no "Platzhalter" menu) is the one mail editor:
    its wrapper `<field id>_editor` carries `data-live-ignore` and the
    Stimulus controller `mail-editor`, which loads Jodit (import map
    entry `jodit`) lazily and keeps the textarea current for every
    submit and every `FormData` of the form.
  - `MailService`: `sendTemplate(string $key, MailAddress $to, array
    $values, ?string $reference): int` and `send(MailAddress $to, string
    $subject, string $textBody, ?string $reference): int`. Both write a
    row to `core__mail_message(id, recipient, subject, body, state queued |
    sending | sent | failed, error, attempts, reference, created_at,
    claimed_at, sent_at)` and queue the sending; they return the row id.
    A row is sent at most once: the handler sets it to `sending` in a
    committed step before it talks to the server. A row that stays in
    `sending` because the process died is listed with the failed ones;
    `retry(int $id)` queues a failed or stuck one again, `retryFailed():
    int` all failed ones of every owner, not the stuck ones. A row counts as
    stuck after 10 minutes. A mail the server refuses is `failed` at
    once. A mail that could not be handed over (no connection, no answer,
    a transport error before the server took the message) is tried again,
    up to three attempts in all, counted in `attempts`, and is `failed`
    after the third; a mail whose handing over ended unclear is never
    sent again by itself, because the server may have taken it (MAIL-04).
    The SMTP transport notes whether it wrote the end of the data: a
    reply of 5xx means refused, a 4xx reply or an error before the end of
    the data is tried again, an error after it is unclear (E52).
    The stored setting `mail.verify_certificate` (default on) switches
    the check of the server's certificate (MAIL-06). The stored settings
    `mail.limit_count` and `mail.limit_period` (a number of mails per
    period, empty for no limit) hold every mail of every module: what is beyond the limit
    stays `queued` and leaves in a later period (MAIL-07). The places of
    the running period are counted under the internal setting
    `mail.quota`; a mail takes none when it was not handed over
    (no connection, a 4xx reply, a missing file), a refused or unclear
    one does. `send` and
    `sendTemplate` take `attachments: list<int>`, ids of files in
    `FileStorage` that stay there as long as a row refers to them
    (MASS-06). `cancel(list<int> $ids): int` takes rows that are still
    `queued` out of the sending and reports how many; a row in `sending`
    gets no further attempt (MASS-07). The
    scheduled task `core.mail.expire` deletes once a day the `sent` rows
    sent, and the `failed` and stuck rows created, longer ago than the stored
    setting `mail.keep_sent_days` (default 90; empty or 0 deletes
    nothing) (MAIL-05). Attachments are rows of `core__mail_attachment(message_id,
    file_id)`; the caller owns the files and deletes them when it needs
    them no longer, and the mail service only removes its rows with the
    mail. The
    test mail is delivered in the request through the same outbox.
    `forget(list<int> $ids): void` deletes rows in any state,
    `forgetAddress(string $address, list<string> $keepNames = []): void`
    all rows to an address except those that name one of the given people;
    a message whose row is gone does nothing.
  - Event `MailStateChanged(id, reference, state)`, dispatched for queued
    (by a retry), sent and failed.
- Depends on: settings, background work.

### Core: background work

- Purpose: queued and scheduled work without a permanent process.
- Interface:
  - Symfony Messenger with one transport `async` on the database (table
    `core__messenger_messages`, created by a migration of the core,
    part of the backup) and a failure
    transport; modules dispatch their own message classes on the
    default bus and mark them with `#[AsMessage('async')]`. Both
    transports (`async`, `failed`) share the table, separated by
    `queue_name`. A message whose worker was killed is handled again after
    10 minutes, so a handler may run twice and must tolerate it. Messages
    of a module that does not run stay in the queue and are handled once
    it runs again (E32).
  - `ScheduledTaskInterface`: `key(): string`, `isDue(DateTimeImmutable
    $now, ?DateTimeImmutable $lastRun): bool`, `run(): void`; last runs in
    `core__task_run(key, last_run_at)`. The key starts with the module id
    and a dot; both times passed to `isDue()` are UTC.
  - Locks: background work and step runs lock through Symfony Lock on the
    database of the installation (table `core__lock`, created by a
    migration of the core), not through a file lock: a web space may
    keep its files on network storage where a file lock does not
    exclude, and a step run's step is exclusive across requests (E89).
    Phase 20 moves the lock of `vereinshafen:cron` there. The login and
    reset rate limiters lock through the same table
    (`vereinshafen.limiter_lock_factory`), and so does the login of the
    update page.
  - `vereinshafen:cron`: takes the lock of background work
    (a second call ends at once),
    runs the due tasks, then processes queued messages until the queue is
    empty. The messages get what the tasks leave of 50 seconds, at least
    one second; a task is never interrupted, so it has to stay short.
    Cron calls it every minute; in Docker a second service of the same
    image does. Nothing is lost by a restart because every message stays
    in the database until it is handled (OPS-07). The command only calls
    `CronRunner::run(int $seconds)`, which the web address for background
    work calls as well; it holds the lock `vereinshafen-cron` in the
    table `core__lock` (DoctrineDbalStore), so one run works at a time
    whether started by cron or by the web address. The slice is checked
    between messages only, so a
    handler does its work in parts of a few seconds. `set_time_limit`
    and `ignore_user_abort` are called only through a helper of the core
    that does nothing where the hoster has disabled them (E91).
- Depends on: kernel.

### Core: file storage and backup

- Purpose: uploaded files outside the web root, and one archive that
  restores an installation.
- Interface:
  - `FileStorage`: `store(string $owner, UploadedFile|string $source):
    StoredFile` (`id`, `owner`, `originalName`, `mimeType`, `size`,
    `sha256`; a string is the path of a file, which is copied),
    `get(int $id): StoredFile`, `open(int $id): stream`, which throws
    `FileUnavailableException` when the content is missing or has another
    size, and `delete(int $id)`, which is called after the commit that
    removed the references and refuses inside a transaction. Table
    `core__file(id, owner, original_name, stored_name, mime_type, size,
    sha256, created_at)`; content under `<data dir>/files/<owner>/` with
    random names; the type comes from the content, never from the client.
    The storage never serves a file itself; the owning module delivers it
    after its own rights check with `FileDownload`, always as a download.
  - `UploadFolder`: `place(UploadedFile): string` moves an upload to
    `<data dir>/upload/<random>/<cleaned original name>` and returns the
    path, `remove(string $path)` deletes that folder again; a page or
    component uses it to hand an upload to a service that takes paths,
    and removes it in a `finally`; `place()` also removes folders there
    older than one day.
  - `vereinshafen:backup:create [--output=<path>]` writes one `.tar.gz`
    with `manifest.json` (format version, application version, creation
    time, module versions, executed migration versions per owner,
    database platform), the database content and the data
    directory (files, `modules.json` and the copied modules in
    `modules/`).
    `vereinshafen:backup:restore <file>` loads it into an installation
    that is empty (tables may exist, but no administrator has been set
    up) and refuses otherwise. The database content is
    written by the application itself, table by table in a
    database-neutral form (`db/<table>.jsonl`, one row per line; column
    types from the entity mappings, dates as `Y-m-d`, timestamps as
    `Y-m-d H:i:s` in UTC, 64-bit integers as strings), so the image needs
    no dump programs and a backup also restores on the other supported
    database. Restore runs the migrations of the core and of all installed modules,
    empties the tables those migrations fill (e.g. the guard row and the
    starter categories of the finances), loads the tables in the order of their foreign keys, fills columns
    that reference their own table in a second pass and sets the id
    counters behind the highest id.
    Both commands only call `BackupWriter` and `BackupReader`, which
    work in steps (`StepRun`, below) and are used by the browser as well.
    The writer writes the tar stream itself (pax headers for long and
    non-ASCII names) and ends a gzip member after at most 8 MiB of tar
    data, so the archive is a series of gzip members that `tar -xzf`
    reads as one; `manifest.json` is its first entry. After each member
    it saves where it is, and a continued step first cuts the archive
    back to that length. The reader continues at member boundaries and
    accepts only archives the writer wrote; it refuses absolute paths,
    `..` and entries that are neither file, folder nor pax header (E88),
    a gzip member that inflates beyond `TarWriter::MEMBER_BYTES` plus
    1 MiB, a pax header over 64 KiB, and, in the check step before
    anything is written, an entry whose first path segment (after `.`
    and empty segments) is one of `BackupWriter::LEFT_OUT`. From
    format version 2 (`BackupManifest::FORMAT`, phase 44) the last
    entry is `end.json` (`BackupWriter::RECORD`, `{"entries":N}`), the
    number of all files and folders before it, `manifest.json`
    included; it is written into the last gzip member and not restored
    into the data directory. The check step refuses a version 2 archive
    whose last entry is not the record or whose number differs, with a
    message that begins "The archive is incomplete: " like every refusal
    of a cut archive (OPS-11); `BackupManifest::FORMATS` lists the
    versions a restore accepts, and a version 1 archive carries no
    record and is read as before.
  - `vereinshafen:admin:reset-password` (OPS-04).
- Depends on: kernel, module manager (order of tables).

### Core: operation without a command line

- Purpose: installation, update, background work, backup and emergencies
  on a web space with file access and a browser only (HOST-01 to
  HOST-14). Nothing here needs `proc_open`, `exec`, a PHP command line
  binary, Composer or a cron command; an installation with a command
  line keeps every command and may use these ways as well.
- Interface:
  - Layout on the web space: the release archive is unpacked as it is.
    Where the hoster lets the domain point to a subfolder, it points to
    `public/`. Where not, it points to the application folder: its
    `.htaccess` passes every request to `public/` and refuses everything
    else, and `var/`, `vendor/`, `config/`, `src/`, `core-modules/` and
    the data directory each carry an `.htaccess` that refuses access
    (HOST-10). The supported web server on shared hosting is Apache. The
    application works under both layouts without a setting. The root
    `.htaccess` passes everything with one rewrite rule into `public/`,
    whose `.htaccess` is that of symfony/apache-pack. No folder with a
    refusing `.htaccess` may share its name with the first segment of a
    public address (so never the source folder `assets/`): Apache checks
    the folder an address maps to before the rewrite (E90).
  - Installation (HOST-01): the release archive contains no `.env`.
    `public/index.php` checks, before it loads the Symfony runtime
    (which stops when neither `.env` nor `.env.local.php` exists),
    whether `.env.local.php` or `.env` exists or `DATABASE_URL` is set in
    the real environment (`FrontDoor`); if none, it hands every request to
    `Vereinshafen\Core\Install\WebInstaller`, plain PHP without the
    container (`public/index.php` and Composer guard the PHP version
    before it): it checks the extensions and the
    writable folders, asks for the database access (MariaDB or
    PostgreSQL), tries it, and writes `.env.local.php` (to a temporary
    name, then renamed) with `DATABASE_URL`, a generated `APP_SECRET`,
    `APP_URL` from the request and `APP_ENV=prod` (E86). While
    `.env.local.php` exists and `<data dir>/installed.json` does not, the
    front controller hands every request, at any address, to the schema
    run (`SchemaRun`, a `StepRun` named `setup`: the core migrations, the
    intake of the core modules, the migrations of each core module, the
    start check) before the kernel handles it, so nothing reads a table
    that is missing; when it is done it writes `installed.json` and
    redirects to `/setup`, which asks for the administrator, as in every
    installation, or restores a backup instead (HOST-14).
    `vereinshafen:update` writes `installed.json` as well, so a Docker
    installation never takes this path.
  - `StepRun`: long work split into steps that each can be repeated; a
    request works on it for a few seconds and reports, the page calls
    again until it is done, and an interrupted run continues at its step
    (HOST-05). The state is a file `<data dir>/run/<name>.json`, not the
    database, which the run may be changing, written to a temporary
    name and renamed. One step at a time: each request takes a lease of
    60 seconds in the lock table, does one step and releases the lease
    at its end; a request that is killed blocks the run until its lease
    has expired, then the next request continues it. A failed step keeps
    its data and is repeated by the next call.
    Update, backup and restore are step runs.
  - Update (HOST-04): the application records the version it was last
    updated to in `<data dir>/installed.json`. While `Version::CURRENT`
    of the uploaded files differs from it, every page answers with the
    update page, which runs what `vereinshafen:update` runs (schema step
    of the core and of every module that fits, modules taken in, assets
    of copied modules) as a `StepRun`. Only the administrator starts or
    continues it: the update page asks for the administrator's
    e-mail address and password, slowed down as AUTH-02, and
    checks them itself against the stored account, because the normal
    login cannot run on a schema that is not updated yet. Without that
    login the page shows only the notice that the installation is
    being updated, and no request, `/cron/{token}` included, does any
    work. With a
    command line `vereinshafen:update` does the same and writes the
    same file.
  - Assets: the release archive contains the compiled assets of the core
    and the core modules.
  - Module work without a second process (HOST-09): `ModuleWork` holds
    the work itself; the schema run calls it in its request, and
    `ModuleProcess::describe()` reads a manifest in the request where
    `proc_open` is missing. Phase 20 builds the rest: where `proc_open`
    is missing, everything else `ModuleProcess` starts a process for
    (reading a manifest, start check, trial start, migrations of a
    module, compiling assets) runs in a request of its own to
    `/system/modules/run/{token}`, which the module page lets the browser
    make (the update page runs its steps in its own requests, one kernel
    per step). An authorised request, or the
    restore run of the setup (HOST-14), creates the token: random, used once, valid 10 minutes. The front controller
    hands this address to `ModuleRunRequest` before the normal kernel
    boots; it reads the candidate state from `<data dir>/run/<token>.json`,
    writes a mark that it started, boots a kernel for the candidate,
    does the work in the request and stores the result in that file. A
    fatal error, exhausted memory or the time limit is stored as the
    failure by a shutdown function; a run with a mark and no result
    when the browser reports its end, or after 120 seconds, counts as
    failed, and the module is marked faulty as after a failed process
    (E87).
  - Background work (HOST-06, HOST-07): `/cron/{token}` (public) calls
    `CronRunner::run` for 25 seconds; the token is a generated stored
    secret shown on the system page for background work and compared in
    constant time; a call that finds the lock taken ends at once. The
    operator lets the hoster's cron or an outside service call the
    address every minute.
  - Backup in the browser (HOST-13): with `core.backup`, a `StepRun` of
    `BackupWriter` writes the same archive as the command into
    `<data dir>/backups/`, from where it is downloaded with the same
    right or fetched by file access; old archives are deleted there by
    hand. Restore (HOST-14): `/setup` of an empty installation offers
    the archives found in `<data dir>/restore/` and an upload, and runs
    `BackupReader` as a `StepRun`; without `proc_open` its last step
    (`assets`) compiles the restored modules' assets through a run
    request at `/system/modules/run/{token}`, which the restore page
    calls like the modules page does.
  - Emergencies by file (HOST-08), read by the front controller before
    the container: files in `<data dir>/emergency/`. `maintenance`:
    every request answers with the maintenance page while it exists.
    `safe-mode`: as `VEREINSHAFEN_SAFE_MODE=1`. `disable-module` with
    one module id per line: the modules are switched off in
    `modules.json` at the next request and the file is removed.
    No file sets the administrator password: a lost one is set anew
    through "forgotten password" (AUTH-05), by `OPS-04` on a server
    with a command line, or, where mail does not work and there is no
    command line, in the database as the operation guide describes.
- Depends on: kernel, module manager, background work, file storage and
  backup.

### Core: interface frame

- Purpose: the common look and the places modules plug into.
- Interface:
  - Response headers: `SecurityHeadersListener` (on `kernel.response`,
    main requests) sets on every page, module pages included and
    overwriting a header a module set, `X-Frame-Options: SAMEORIGIN`,
    `Content-Security-Policy` (the script policy of MOD-29, including `frame-ancestors 'self'`), `Referrer-Policy`,
    `X-Content-Type-Options: nosniff` and, over HTTPS, HSTS, from
    `SecurityHeaders::forPage(bool $secure, string $nonce, array $sources = [])` (the script policy of MOD-29, with the key of `CspNonce::get()`, one per main request, also given to templates as `csp_nonce()`); `PlainResponse` sends
    `SecurityHeaders::forPlainPage(bool $secure, ?string $nonce = null)`
    (`script-src 'none'`, or only that nonce when a plain page carries a
    script, as the update page's key step does). `X-Powered-By` is not
    sent; the import map polyfill of AssetMapper is off, so no page loads
    a script from another server.
  - Base layout `@Core/layout.html.twig` with the blocks `title`,
    `subtitle` (optional line under the title), `back` (optional back link
    above the title, UI-10), `stylesheets`, `actions`, `content`; modules extend it and use the building blocks of
    UI-SPEC.md as Twig components: `Core:Button` (variant, icon, loading,
    disabled, type, href), `Core:Card` (title, block footer),
    `Core:BackLink` (href, label: arrow and page name as `page-pretitle`),
    `Core:FormRow`
    (field, help; the help carries the id `<field id>_help`), `Core:EmptyState` (text, icon), `Core:Alert` (type,
    block content), `Core:Badge` (color, block content), `Core:FileUpload` (id, label, hint), `Core:ConfirmDialog` (id, title,
    text, confirm, action, token, optional password: the label of a password field sent with the form) `Core:Date` (value, a time in UTC;
    with `calendar` a calendar date without time zone conversion) and
    `Core:Money` (cents) and `Core:DashboardCard` (icon, headline, text,
    href, link, color, hint, hintHref), which brings its own grid column; icons are printed with
    the Twig function `icon(name, class = null)` (`Icon\IconTwigExtension`,
    safe for HTML): a core name `[a-z0-9-]+` from `assets/tabler/icons/`
    or a module's Twig path starting with `@`; any other name throws.
  - Twig function `mapped_asset(path)`: the public path of a file of the
    asset mapper (for example `images/logo.svg`, the logo of UI-06);
    an unknown path is an error.
  - In the browser: a file field with `data-max-size` (bytes) and
    `data-max-size-message` refuses a larger file before it is sent
    (E99); a link that answers with a download carries
    `data-turbo="false"` (E101); a submit button stays disabled after a
    successful answer (E100).
  - `MenuContributorInterface::items(): iterable<MenuItem>` with
    `MenuItem(labelKey, domain, route, icon, section, order, right)`; an
    entry shows only when the principal holds the right, and one with
    `right` null to everyone logged in. Phase 28 adds two optional last parameters,
    `children: list<MenuItem> = []` and `activeRoutes: list<string> =
    []` (UI-07): the children are the further pages of the module, shown
    as a submenu, each by its own right, with section and icon ignored;
    the entry shows when its own right or that of a child holds; an
    entry or child is marked on its own route and on those it lists in
    `activeRoutes`; an entry whose route ends in `_index` is also marked
    on every route of its family (the same name without `_index`), unless
    another entry or child matches the current route exactly, and the most
    specific match wins; the submenu is open while one of them is marked.
  - System settings page `/system/settings`, created in phase 16: the
    place for the switches of modules. A tagged service implementing
    `SettingsContributorInterface` (`key(): string`, `right(): string`,
    `render(): string`, `handle(Request): bool`, tag `vereinshafen.settings`)
    adds a card. The core renders the `<form>` of each
    card (multipart) with the hidden fields `_card` (the `key()`) and
    `_token` (token id `settings-<key>`), `render()` returns the fields
    without a form element, and the core checks the token and calls
    `handle()` of that card only (SEC-09); a card without its right, a
    missing or wrong token answers 403. The page itself is `login_only`. A card shows and saves only for a principal that holds its
    right, and the menu entry shows when at least one card does. The
    switch `members.self_service` is such a card with the right
    `core.modules.manage`; there is no switch for the login of members
    (IAM-01), and a stored `login.member_login` value is ignored. A module with a
    settings page of its own (mass mail) keeps it.
  - Slots: a template marks a place with `{{ slot('<name>', context) }}`;
    services implementing `SlotContributorInterface` (`slots():
    list<string>`, `render(string $slot, array $context): string`) add
    sections and actions there. A module documents its slot names and
    their context. The login card offers `core.login` (below the form,
    MOD-26, context: none) and the frame and the login card offer
    `core.notice` (above the page content, MOD-27, context: none; also
    rendered for a visitor who is not logged in). The pages that work without modules (setup,
    update, maintenance, restore) render neither slot. The core frame offers `core.account_menu` (no
    context), entries of the account menu for principals other than the
    administrator. Fields are added to a form of another module with a
    Symfony form type extension; the owning module dispatches a
    documented event when the record is saved or deleted, and the
    extension stores its own data in its own table (MOD-06). A module
    replaces the mail delivery by aliasing `Mail\MailTransportFactoryInterface`
    (`create(MailSettings): TransportInterface`) to its own class; the
    compiler pass `DefaultMailTransportPass` sets the core's
    `SmtpTransportFactory` only when no module did. The dashboard
    is made of widgets (UI-09), not slots: a tagged service implementing
    `DashboardWidgetInterface` (tag `vereinshafen.dashboard_widget`) with
    `key(): string` (`<module id>.<name>`, stable, stored in
    arrangements), `label(): string` (the translated name in the
    selection), `size(): DashboardWidgetSize` (`Card` in the upper row,
    `Box` in the lower row; a widget moves only within its row),
    `inDefaultSet(): bool`, `defaultOrder(): int` (higher first, ties by
    key) and `render(): string`, which returns nothing when the principal
    lacks the right for what it shows (UI-05); such a widget is neither
    shown nor offered. The greeting uses `displayName()` of the
    principal. A module brings any number of widgets. The table
    `core__dashboard_layout` (`principal_key`, `widget_key`, `position`,
    `hidden`, unique over the first two) holds what a principal
    arranged; `DashboardLayout` resolves the shown and offered widgets:
    rows not hidden by position, then default widgets without a row by
    their order; the first change writes rows for everything shown.
    `DashboardController` changes the arrangement of the logged-in
    principal through POST routes under `/dashboard/widgets/` (CSRF id
    `dashboard`). `DashboardLayout::forget(string $principalKey)` removes
    the rows of a deleted member, called by the login module where
    `RoleGranting::forget` is. Widgets: members `members.members` and
    `members.self_service` (MEM-14), mass mail
    `mass_mail.latest_mailings` (MASS-09), finances
    `finance.no_category`, `finance.no_receipt` and `finance.balances`
    (FIN-16, FIN-17), the box of the balances with the column of the
    last import (IMP-13); the last import itself is named on the bookings
    page (IMP-13). Outside the default set: `finance.latest_bookings`
    (FIN-19), `finance.year_figures` (FIN-20), `core.failed_mails`
    (MAIL-09), `core.waiting_mails` (MAIL-10) and
    `login.open_invitations` (IAM-15).
  - Lists (UI-03): `ListDefinition` (columns, which are searchable and
    sortable, filters, default order, row link) plus a Doctrine query
    builder are rendered by the Live Component `Core:DataList` with
    search, sorting and paging of 25 rows; `ListExporter` writes the same
    definition as an `.xlsx` file with all matching rows.
    `ListDefinition` also takes `searchFields` (searched, not shown),
    `loadRows` (loads related rows once per page) and `exportKey`;
    without it there is no export. `Column` also takes `listed`,
    `exported`, `label`, `value`, `exportValue`, `action` (a column of
    buttons) and `sortField` (DQL expression for the order and for "empty
    last", default `field`). All exports share `/system/lists/{name}/export`, which
    checks the right of the list. Rows without a value in the sorted
    column come last in both directions. `ListDefinition` also takes
    one `bulk`: a `BulkAction` (label key, right, form type, form
    options, a handler `(ListSelection, form data): BulkResult`, and the
    translation keys `changedKey` and `leftOutKey` of the two result
    messages). `Core:DataList` then renders the selection and the form,
    which posts to `POST /system/lists/{name}/bulk` (`core_list_bulk`:
    list right, CSRF id `list-bulk-<name>`, 303 to a local `return`
    path that keeps search, sort and filters, E129), and that route
    calls the handler. The ticked ids live
    in the component, never in the address; a change of search, sort,
    filters or page clears them (scope check, E127), and the Stimulus
    controller `list-select` ticks the page and enables the button
    (E128);
    `ListSelection::ids(): list<int>` gives the ticked ids or, for "all
    hits", the ids of the list's own query with the current search and
    filters (`ListQuery::ids()`); ticked ids also pass through that
    query, so the restriction a module put into it holds.
    `BulkResult(int changed, array<string, int> leftOut)` maps a reason
    label to its count and becomes the flash messages (FIN-21, FIN-22).
  - Form types: `Vereinshafen\Core\Money\EuroType` (`?int` cents) and
    `Vereinshafen\Core\Calendar\CalendarDateType` (TT.MM.JJJJ; a text field
    with the Stimulus controller `date-picker`, which opens a calendar
    (air-datepicker, E126) and leaves typed text as it is; any text field
    may use the controller).
  - `SpreadsheetWriter` wraps OpenSpout for all modules; there is no core
    PDF component yet, a module that writes a PDF calls Dompdf itself (the
    statement: `StatementPdf` in finances, fonts cache and temporary files
    under `var/dompdf/`).
    `SpreadsheetWriter::write()` writes `Euro` values as exact number cells
    with the format `#,##0.00 "€"`; `writeRows(sheet, list<SheetRow>,
    widths)` writes rows marked bold or blank and sets column widths in
    characters (columns from 1).
- Depends on: accounts and rights.

### Core module: members (`members`)

- Purpose: the members of the club.
- Interface:
  - Tables: `members__member(id, first_name, last_name, nickname, street,
    postal_code, city, country, email, status_id, rank_id)`,
    `members__period(id, member_id, joined_on, left_on NULL)` (the
    periods of one member do not overlap; at most one is open), `members__status(id, name, position)`, `members__rank(id,
    name, fee_kind reduced | normal, fee_interval yearly | monthly,
    fee_cents)`, `members__field(id, key, label, type text | number | date
    | boolean | choice, options json, position, in_list, required,
    member_editable)`,
    `members__field_value(member_id, field_id, value, number_value NULL)`
    (`number_value` is the portable `decimal` and holds the value of a
    number field, NULL otherwise; the list sorts number fields by it,
    MEM-12, E57), `members__change(id, member_id, at, principal_key,
    fields json)` (the names of the changed fields, never values; MEM-16),
    `members__email_change(member_id, new_email, token_hash,
    expires_at)` (SELF-02). `members__member` also has `email_key`, the
    address trimmed and in lower case, NULL when empty, with a unique
    index: `MemberService` refuses a second member with the same address
    (`MemberEmailTakenException`, MEM-15). Everything on a member but
    the two names may be empty. `value` is text: the text or chosen
    option, `Y-m-d`, a plain decimal with a dot, `1` for yes; no row
    means no value or "no". `required` is enforced by the member form
    only until phase 48; from then on the service enforces it for the
    values a call sets (SEC-26). It is always false for yes/no.
    `MemberService` creates, changes and deletes only with
    `members.write`; its static `constraints()` holds the rules of the
    fixed fields the member form and the own-data form take too.
    `MemberWriter` checks every value a call sets and throws
    `InputRefusedException` at the form's field names, at `periods`, at
    `custom.f<id>` or, for an unknown field, at `custom`.
  - `MemberDirectory`: `get(int $id): MemberView`, `find(MemberFilter):
    iterable<MemberView>` with `MemberFilter(statusIds, rankIds,
    includeLeft, search)`, `statuses()` and `ranks()` (id => name);
    `byEmail(string): ?MemberView`;
    `MemberView` carries the fixed fields, status
    and rank names, `periods` (`list<MembershipPeriod(joinedOn, leftOn
    NULL)>`, oldest first), `joinedOn` and `leftOn` of the latest period, `hasLeft` (the latest period has ended, which it
    has from the day after its leaving date; never without a period) and the custom values by field key in PHP types (numbers as decimal
    strings, yes/no never null).
  - Every save through `MemberService` writes a row of `members__change`
    with the principal that made it; creating the member is the first
    row. `MemberService::create` and `update` take an optional author key
    (default: the logged-in principal) until phase 46, which removes it:
    the author is the one who acts (SEC-22); `update` returns the keys of the
    changed fields (fixed keys such as `street`, `periods`, and
    `custom:<label>`), and a save without a difference writes no row. The member's page shows the log to whoever may view members.
  - Self-service, a topic of this module (SELF-01 to SELF-04): the
    stored setting `members.self_service` (the switch "edit own data",
    default off, on the system settings page) opens `/members/me` for a
    principal with the key `member:<id>`, whatever rights it holds: the
    own address, e-mail address, nickname and the custom fields with
    `member_editable`; names, status, rank with its fee and the periods
    read-only. A new e-mail address is kept in `members__email_change`
    until the link mailed to it is opened (`/members/me/email/{token}`,
    public, 24 hours), the old address gets a notice, and every change a
    member makes is mailed to `AdministratorContact`. Mail templates
    `members.email_confirm`, `members.email_changed`,
    `members.self_change`, `members.email_changed_by_other`. When someone
    other than the member changes a member's address (the administrator
    or an editor), the change holds at once and the old address, if
    there was one, gets `members.email_changed_by_other` naming the new
    address (MEM-17); a change the member confirms keeps only its own
    notice. The menu entry "my data" and a dashboard card
    show only while the switch is on. `SelfService::save` is open to the
    member for the own account while the switch is on, refuses a field
    the member may not edit and writes through `MemberWriter` with the
    member's key as author; `confirmEmail` is open to the system only;
    its static `constraints()` holds the rules the own-data form takes.
  - Events: `MemberSaved(id, changed)` (`changed`: the names of the changed fields, empty when unknown), `MemberDeleted(id)`. Deleting removes the
    row, its values, its periods, its change log, a waiting e-mail change and, through
    `MailService::forgetAddress`, every mail to the member's address
    (MEM-07). A module that keeps data about a member deletes or
    anonymises it on `MemberDeleted`, and catches up when it was not
    running then; a record the club is obliged to keep (a booking, a
    business letter) only loses its link to the member.
  - Slots: `members.member.detail` and `members.member.actions` (context
    `member`, a `MemberView`), `members.list.actions` (no context); form type
    `MemberType` is open to type extensions; its option `member_id` (null for
    a new member) tells them which member it is for, and their fields
    appear in a card of their own. The periods are the collection
    `periods` (`periods[<n>][joined_on]`, `periods[<n>][left_on]`), oldest
    first, with one blank row last that is ignored when saving.
    The member list has the filter `missing_required` (members without a
    value for a required field, never those who have left), which the banner
    of the list and the dashboard card link to (MEM-13, MEM-14);
    `MemberFilter` gets `missingRequired` for it, which leaves them out also
    with `includeLeft`, and `MemberDirectory::counts():
    MemberCounts(total, withoutEmail, missingRequired)`, all three without
    the members who have left, is the one source of the numbers of banner
    and card.
  - Rights: `members.read`, `members.write` (not area-scoped).
    `StatusService`, `RankService` and `FieldService` refuse creating,
    changing and deleting without `members.write`; `RankService::constraints()`
    holds the fee rule (not blank, not below zero) the form takes too.
- Depends on: core.

### Core module: login (`login`, requires `members`)

- Purpose: the accounts of members. Single sign-on for other
  applications and its providers come later and build on it.
- Interface:
  - Tables: `login__account(member_id unique, password_hash NULL,
    password_set_at NULL, created_at)`, `login__token(id, member_id,
    purpose invitation | reset, token_hash, expires_at, used_at NULL)`.
    Tokens are random, stored as a hash and used once.
  - No switch for the login of members: a stored `login.member_login`
    is ignored (IAM-01). Right `login.login`
    ("may log in", not area-scoped).
  - Its `AccountProviderInterface` makes a member the principal
    `member:<id>` only while the member has not left
    (`MemberView::hasLeft`), holds `login.login` through a role and, for
    a login, has a password; the login name is the e-mail address of the
    member (`MemberDirectory::byEmail`). Wrong passwords run into the
    rate limit of the core (IAM-03); a login with an unknown address is
    checked against a fixed dummy hash, so it takes as long as a known one.
  - Pages: on the member's page (slots `members.member.detail` and
    `members.member.actions`) the roles of the member with granting and
    revoking through `RoleGranting`, and "send invitation", offered when
    the member may log in and has an e-mail address, to whoever may
    grant at least one role and holds `members.read`; the route checks
    both (IAM-04, ROLE-06). Public routes
    `/login/invitation/{token}` (7 days), `/login/forgotten` (answers
    the same whether the address exists) and `/login/reset/{token}`
    (1 hour) (IAM-05); reset mails are limited per account
    (`member:<id>` / `administrator`) and per client address
    (`login_reset_client`); the same two routes serve the administrator,
    whose address is looked up first, and the link on `/login` always
    shows (AUTH-05); `/login/password` for a
    logged-in member (IAM-10). The password rule is the administrator's. `/login` itself
    stays the form of the core. Mail templates `login.invitation`,
    `login.reset`.
  - Revoking answers 404 unless the grant belongs to the member whose
    page sent it. `LoginTokens::endAllOf(int $memberId)` ends a member's
    open invitation and reset links; it runs on `MemberSaved` when
    `email` is among the changed fields. `LoginTokens::redeem` and
    `endAllOf` are open to the system only; `redeem` marks a link used
    only after the password is accepted. `MemberPasswords::set` is open
    to the member for the own account and to the system, checks the
    administrator's password rule and that the member exists;
    `setHash` is open to the system only. `LoginLinks::invite(int
    $memberId)` (whoever holds `members.read` and may grant a role, for a
    member who may log in) and `LoginLinks::sendReset(string $address,
    string $client)` (the system only) issue a link and mail it; no call
    returns a link, it leaves the login module only inside the mail.
  - On `MemberDeleted` the account, its tokens and, through
    `RoleGranting::forget`, the role grants of `member:<id>` are deleted.
    A member who has left or lost the right keeps account and password.
- Depends on: core, members.

### Core module: mass mail (`mass_mail`, requires `members`)

- Purpose: one mail to all members or a selection.
- Interface:
  - Tables: `mass_mail__mailing(id, subject, body, filter json, state
    draft | sending | stopped | done, created_at, created_by,
    finished_at NULL)`, where `finished_at` is the time of its last
    result or of its stop,
    `mass_mail__attachment(mailing_id, file_id)` (MASS-06; the files of
    one mailing have a limit for their total size),
    `mass_mail__recipient(id, mailing_id, member_id NULL, name, email,
    state queued | sent | failed | unclear | no_address | unsent,
    mail_message_id NULL)`
    with a unique key on `(mailing_id, member_id)`, which makes "exactly
    once" a property of the data (MASS-02).
  - Placeholders `{{name}}`, `{{first_name}}`, `{{nickname}}`.
  - `MailingAttachments::attach(int $mailingId, list<string> $paths):
    list<RefusedAttachment>` takes file paths (the compose page turns
    its uploads into paths with `UploadFolder`); each file is copied,
    stored under the base name of its path, and the source stays.
  - Sends through `MailService::send` with the reference
    `mass_mail:<recipient id>` and follows `MailStateChanged`. On
    `MemberDeleted` the recipient rows of that member lose name and
    address, and their mails leave the outbox; a recipient still queued
    whose mail is gone counts as failed. The scheduled task `mass_mail.align` catches up every minute
    on both and makes the recipient of a stuck mail `unclear`. Stopping a mailing that is `sending` calls
    `MailService::cancel` for its queued mails and sets their recipients
    to `unsent` (MASS-07). A mailing that is `done` or `stopped` stays
    as a record: when its mails leave the outbox by MAIL-05, the
    recipient rows keep name, address and state and only lose
    `mail_message_id`. The scheduled task `mass_mail.expire` deletes such
    a mailing with its recipients, attachments and their files once the
    stored setting `mass_mail.keep_days` (empty by default, which deletes
    nothing) has passed since `finished_at` (MASS-04). By hand it is
    deleted the same way after a confirmation (MASS-08); the attachments
    leave only together with their mailing.
  - Rights: `mass_mail.send`, and `mass_mail.configure` ("Massenmail
    einstellen", MASS-10, `MassMailModule::CONFIGURE`, not area-scoped)
    for the settings page of the period and its menu entry.
  - Inside a transaction the conditional or locking statement on the
    mailing comes first and ids are read before it: on MariaDB a plain
    select opens a snapshot, and changing a row the background work
    touched since then fails (E49).
- Depends on: core, members.

### Core module: finances (`finance`)

- Purpose: accounts, bookings, receipts and the income surplus statement.
- Interface:
  - Tables:
    - `finance__account(id, name, kind (string of 20, the key of an
      account kind: `bank`, `cash`, or one a module adds; until phase 51
      also `paypal` of the core), area_id,
      identifier NULL (what the kind says it is: an IBAN for `bank`), opening_balance_cents,
      opening_date, archived_at)`
    - `finance__category(id, name, kind income | expense, sphere NULL,
      no_receipts, position, archived_at)`; bookings whose parts all lie
      in categories with `no_receipts` do not count as without receipt
      (FIN-18); `sphere` is one of `ideal`, `asset`,
      `purpose`, `commercial` and only used when the setting
      `finance.spheres` is on.
    - `finance__booking(id, account_id NULL, kind regular | transfer |
      area_transfer, booked_on, value_on NULL, amount_cents, counterparty,
      counterparty_account, purpose, external_id NULL, intake_id NULL,
      transfer_partner_id NULL, no_receipt, created_at)`; `no_receipt`
      marks a single booking that needs no receipt (FIN-18); with a unique key on
      `(account_id, external_id)` and one on `transfer_partner_id`.
    - `finance__booking_part(id, booking_id, area_id, category_id NULL,
      amount_cents, note)`. Every booking has at least one part and the
      parts add up to `amount_cents`. A new booking gets one part with the
      area of its account (FIN-04). Parts of a `transfer` have no
      category. An `area_transfer` has no account, the amount 0 and two
      parts with opposite signs (FIN-07).
    - `finance__receipt(id, booking_id, file_id)`,
      `finance__closed_year(year, closed_at, closed_by)` (a closed year
      is never reopened), `finance__year_guard(id)` with exactly one row,
      written by its migration,
      `finance__booking_log(id, booking_id, at, principal_key, action,
      before json, after json)`,
      `finance__intake(id, account_id, source, file_name, created_at,
      created_by, closing_balance_cents NULL, closing_date NULL, file_id NULL)`.
      `before` and `after` hold only the fields that differ, with the
      names of accounts, areas and categories as text.
  - `BookingService`: `create`, `update`, `split(bookingId,
    list<PartInput>)`, `markTransfer(bookingId, ?partnerBookingId)`,
    `unmarkTransfer(bookingId)`,
    `createAreaTransfer(date, fromAreaId, toAreaId, cents, purpose)`,
    `attachReceipt(int $bookingId, string $path): Receipt` (a file path;
    the page turns its upload into a path, the stored name is the base
    name of the path, the source file stays),
    `removeReceipt(int $bookingId, int $receiptId)`,
    `markNoReceipt(int $bookingId, bool $noReceipt)` (FIN-18; refused
    with `BookingRefusal::NotRegular` for transfers and area transfers),
    `changeMany(list<int> $bookingIds, ?int $categoryId, ?int $areaId):
    BulkResult` (FIN-21, FIN-22): in one transaction and in the lock
    order below (all bookings locked in the order of their ids, the
    closed years of all their days) it sets category and area on the
    single part of every booking and logs each changed booking with the
    action `update`; a booking with several parts, a transfer or area
    transfer, a booking in a closed year or in an area without
    `finance.book` is left out and counted by its `BookingRefusal`
    (`NotRegular`, `Split`, `YearClosed`, `NotBookable`; closed years
    come from `YearLock::closedAmong`); an
    unknown category or a target area without `finance.book` refuses
    the whole call. It is the only write that changes the area of an
    unsplit booking outside `split`.
    Every write, also
    `BookingIntake::commit`, keeps this order before any other SELECT:
    guard row shared, lock on its bookings, locking check of the closed
    years of all days involved (`YearLock`); closing a year takes the
    guard row exclusively (E93, E94). Every write checks the right
    `finance.book` for the area of the account and of every part, refuses
    a booking dated in a closed year (FIN-12) and writes the log
    (FIN-13). A refusal is a `BookingRefusedException` with a
    `BookingRefusal` as its reason and changes nothing; an unknown,
    archived category or archived area that the booking does not already
    have is refused as `UnknownCategory`, `CategoryArchived` or
    `AreaArchived` (SEC-28). Field rules (`BookingService::constraints()`:
    counterparty at most 190 characters, purpose not blank; the type of a
    receipt by the form's File constraint) are refused with
    `InputRefusedException` at the form's field names.
  - `FinanceAccess` is the one place that decides by area: `readable`,
    `mayRead`, `mayBook`, `assertMayBook`, `bookableAreas` and
    `restrict(query, alias)` for lists. A booking is readable when the area
    of its account or of any of its parts is.
  - `BookingIntake` (what every import path uses): `preview(int
    $accountId, iterable<IncomingBooking>): IntakePreview` (lists `new`,
    `known`, `invalid` with a reason) and `commit(int $accountId, string
    $source, string $fileName, IntakePreview, ?StatementBalance, ?int
    $fileId = null): int` (the id of the intake it writes; it always
    writes the intake row and dispatches `BookingsImported`, also when
    nothing is new).
    `IncomingBooking(externalId, bookedOn, valueOn, amountCents,
    counterparty, counterpartyAccount, purpose, parts:
    list<IncomingPart(amountCents, categoryHint)>)`. A booking is known
    when the account already has its `externalId` or the same upload
    names it earlier (IMP-03). `commit` trusts no earlier preview: it
    classifies the given bookings again inside its transaction and
    stores only what is still new (SEC-28); an external id over 100
    characters is invalid (`IntakeReason::ExternalIdTooLong`).
  - `BalanceService::balance(int $accountId, DateTimeImmutable $on): int`
    (opening balance plus all bookings of the account up to that day); for lists
    `balances(list<int>, $on)` and `latestChecks(list<int>)`; `today()` is
    the calendar day in Germany.
  - `StatementCalculator::compute(StatementQuery(from, to, AreaSelection)):
    Statement`. It counts parts of regular bookings by `booked_on`:
    per category the sum, income, expenses, surplus, the parts without
    category as an own line with a warning (EUR-04), grouped by sphere
    when the switch is on (EUR-03). The transfers section sums the parts
    of `transfer` and `area_transfer` bookings in the selected areas; it
    is zero when both sides lie inside the selection (EUR-02). Every line
    carries the filter that lists its bookings (EUR-07).
  - Per account (EUR-09) `Statement::$accounts` is a list of
    `StatementAccount(accountId, name, kind, openingCents, incomeCents,
    expenseCents, transferCents, closingCents)` for every account of the
    selected areas opened by the end of the period, by name: opening is the
    balance of the day before the period, income and expenses the signed
    sums of the account's regular bookings, transfers the sum of its
    `transfer` bookings, closing the balance of the last day.
  - Events: `BookingsImported(intakeId)`; `BookingSaved(id)` is planned
    and not built yet.
  - Slots: none is built yet. Planned, and built when a module needs
    them: `finance.booking.detail`, `finance.account.actions` (where an
    import path places its button) and `finance.statement.actions`
    (module actions on the statement).
  - Rights: `finance.read`, `finance.book` (area-scoped),
    `finance.close`, `finance.configure`. Receipts are delivered by a
    controller of this module after `finance.read` for an area of the
    booking (FIN-09).
  - Account kinds (from phase 50, FIN-24, FIN-25):
    `Account\AccountKindInterface` (tagged service,
    `finance.account_kind`, set by autoconfiguration): `key(): string`
    (lower-case letters, digits and `_`, at most 20 characters; stored in
    `finance__account.kind` and never changed), `label(): string`,
    `identifierLabel(): string`, `identifierHelp(): string` (translation
    keys), `translationDomain(): string` (the domain of these keys),
    `checkIdentifier(string $identifier): ?string` (null, or the
    translation key of the reason the identifier is refused, in the same
    domain; called only for an identifier that is not empty, with the
    value as `AccountService` normalises and stores it),
    `importsFiles(): bool`. The finance module registers `bank`
    (the identifier is named as an IBAN and, as before, checked for its
    length only; imports files) and `cash` (no identifier check,
    no import; IMP-14), and until phase 51 `paypal`.
    `Account\AccountKinds`: `all(): list<AccountKindInterface>` by label,
    `find(string $key): ?AccountKindInterface`, constants `BANK` and
    `CASH`; two services with one key, or a key outside `[a-z0-9_]{1,20}`,
    fail the container build (`Account\AccountKindPass`).
    `Account::getKind(): string`; `AccountService::create()` and
    `update()` take the key and refuse one `AccountKinds` does not find,
    except that `update()` keeps the stored key of an account unchanged.
    The enum `AccountKind` is removed. A kind `find()` does not know (its
    module is off or gone) is shown as "Unbekannte Kontoart": the account
    stays in every list, sum and statement, is booked on and edited
    (the form names the identifier field "Kennung" and no identifier
    check runs), and `ImportService` and the import button treat it like
    a kind with `importsFiles()` false. `StatementAccount::$kind` is the key.
- Depends on: core.

### File import (part of the core module `finance`)

- Purpose: reads exported account statements into the intake. It is a
  topic of the core module `finance`, not a module of its own.
- Interface:
  - `FileFormatInterface` (tagged service): `key(): string`, `label():
    string`, `recognises(string $fileName, string $head): bool`,
    `fits(string $kind): bool`, from phase 50 with the key of the
    account kind instead of the enum `AccountKind`; the tag is
    `finance.file_format`, `parse` throws `UnreadableFileException(reason,
    parameters)` for a file it cannot read as a whole, and
    `StatementBalance(cents, on)` is the closing balance (a file of a format that does not
    fit the kind of the account is refused with a reason of its own),
    `parse(string $path): ParsedStatement` with
    `ParsedStatement(accountIdentifier NULL, bookings:
    list<IncomingBooking>, unreadable: list<UnreadableEntry(position,
    reason, parameters, domain, file)>, closing: ?StatementBalance)`. A further format is an
    extension that requires `finance` and registers such a service
    (IMP-06).
  - Shipped formats: `camt` (through genkgo/camt; reads statements,
    camt.053, and account reports, camt.052, alike; closing balance
    from the balance of type `CLBD`, none when the file states none;
    the booking date is the calendar
    date as the file states it, never converted to UTC; a file that fails
    the schema validation is read without it). Its external id is `ref:` plus
    `Ntry/AcctSvcrRef`. When that is missing, empty, `NONREF` or
    `NOTPROVIDED`, it is `h:` plus the first 32 hex characters of the
    SHA-256 of booking date (`Y-m-d`), signed amount in cents,
    counterparty account, counterparty name and purpose, the three texts
    in upper case with all whitespace runs reduced to one space, joined
    by `|`. When several entries of one booking date in a file get the
    same id, the second and later ones get the suffix `#2`, `#3` in file
    order. Until phase 51 removes it together with league/csv and
    every text that names PayPal (IMP-16), `paypal_csv` is shipped as well (German and English column names; the
    external id is the transaction code; the fee becomes a second part
    with the category hint `fee`, so the booking amount is the net
    amount; rows in another currency are reported as unreadable).
  - Flow: upload for one account, preview from `BookingIntake::preview`,
    commit. An uploaded `.zip` (the Sparkasse delivers its CAMT export
    that way) is read in memory (at most 1000 entries, 5 MB per entry and
    50 MB in all, counted while reading; folders are skipped), and
    every entry is parsed with the format that recognises it; the results are merged
    into one preview, the closing balance is that of the latest
    statement or report that states one, and a file no format recognises is listed as unreadable. A file whose `accountIdentifier` differs from the identifier
    of the account is refused (IMP-05). The uploaded file is kept in
    `FileStorage` with the intake (`finance__intake.file_id`).
  - Uses the right `finance.book`; no tables of its own. A waiting
    upload is only shown to the person who uploaded it while they may
    book in the area of its account: `ImportService::preview()`, which
    the page, the live component, commit and discard call first,
    answers an upload without that right like an unknown one (404,
    SEC-19).
- Depends on: core.

### Example module (`example`)

- Purpose: proves and documents the module interface; it is to use
  every extension point the core really collects from modules, by the
  measure of DOC-03 (MOD-07; no list is kept by hand). Today it
  uses, among others, a right, a menu entry, a page with a
  list, a mail template, a scheduled task and a form extension on the
  members module (active only when `members` is on, declared as
  optional); slots, a settings card, file storage, an import format and
  other servers follow in its own project (phases 02 and 03 there, not
  built yet).
- Interface: none others build on. It lives in the repository
  `vereinshafen/module-example` and shows the way of every
  module outside the application: its CI checks this repository out,
  copies the module into the gitignored folder `modules/` of the
  checkout, where the test helpers of the application find it, and
  runs the module's tests and the checks there; a version tag builds a
  ZIP of the module folder without tests and development files, with
  `vendor/` from `composer install --no-dev` when the module brings
  libraries (MOD-14, E58). The tests of this repository use the fixture
  modules in `tests/Fixtures/modules/`; the end-to-end tests copy a
  self-contained test module, `e2e/fixtures/modules/testnotes`, in the way
  the developer handbook describes for third-party modules (MOD-01,
  MOD-10).
- Development from a folder (MOD-28): a module's folder beside the
  checkout of the application is not copied but bind-mounted by a
  Compose override file the developer guide gives: into the tools
  container as `modules/<id>` for tests and checks, and into the
  services of a local installation as `<data dir>/modules/<id>`. A
  symbolic link does not do: its target lies outside what the
  containers see. The override runs the local installation with
  `APP_ENV=dev` on the product image (the web profiler is registered only
  when its class exists), so an edited template or class of the module is used
  at the next request. A changed folder is taken over by itself as
  everywhere (MOD-20 to MOD-24): a new version needs no click; a
  migration without a new version or changed assets arrive when the
  module page is opened or the installation restarts. The many small edits
  of a mounted folder do not start a take-over each and do not leave the
  module held while one is being edited. The override files are
  `compose.module.yaml` (tools, second `-f`) and `compose.module-dev.yaml`
  (local installation, read-only mount, `docker/php-dev.ini`), both
  taking `VEREINSHAFEN_MODULE_DIR` and `VEREINSHAFEN_MODULE_ID`; the image
  creates `<data dir>/modules` owned by `www-data`.
- Depends on: core.

### Packaging, documentation and test harness

- Purpose: how the application is delivered and checked.
- Interface:
  - One Docker image with the application and its core modules; `compose.yaml` with the services `app` (web), `cron`
    (the same image calling `vereinshafen:cron` every minute) and `db`
    (PostgreSQL); `compose.mariadb.yaml` swaps the database. A
    third-party module gets into Docker by copying its folder into
    `<data dir>/modules/`, which lies in the data volume, so every fresh
    container (after an image update, and the `cron` service as well)
    has it without an installation step and without internet access
    (MOD-10); the start runs `vereinshafen:update`, which takes it in.
    The image contains no Composer. `cron` waits for a healthy `app`, calls
    `vereinshafen:cron` at every full minute and does not run the update.
    The image is `dunglas/frankenphp` pinned to its PHP 8.5 tag with the
    extensions `pdo_pgsql`, `pdo_mysql`, `intl`, `zip`, `bcmath`, `gd`,
    `pcntl` (a stop lets the current message finish)
    and `PHP_BINARY` set to the command line PHP. Without Docker the
    same extensions, `mbstring`, `dom` and `sodium` are required;
    `pcntl` and the function `proc_open` are optional.
  - Release archive: the application with `vendor/` without development
    packages, the compiled assets, the `.htaccess` files and no cache,
    for installation without Docker; it needs neither Composer nor a
    command (HOST-02). `proc_open` and a command line are optional.
  - Dockerfile build argument `VERSION` (`X.Y.Z[-suffix]`, empty by
    default): when set, the build writes it into `Version::CURRENT` before
    the cache warmup, in the image and in the archive. The target
    `archive-export` holds only `vereinshafen-<version>.zip`.
  - `.github/workflows/release.yml`: a tag `vX.Y.Z` builds with
    `VERSION=X.Y.Z`, pushes `ghcr.io/vereinshafen/vereinshafen:X.Y.Z` (and
    `latest` unless it is a pre-release), creates the GitHub release with
    the archive and the notes of the annotated tag, and checks an
    anonymous pull; a manual run builds both and publishes nothing.
  - `compose.hosting.yaml`: the environment without a command line, a
    local rebuild of a web space for the end-to-end tests: the image
    `php:8.5-apache` with the shell functions and `set_time_limit`
    disabled, the unpacked release archive
    with the web directory on the application folder, MariaDB 11.8,
    no cron service; the Mailpit mail server comes from
    `e2e/compose.e2e.yaml`. The tests reach it only through the
    browser and through copying files into its volume, as an operator
    with file access would. The fast tests run against MariaDB 11.8 in
    the CI besides 12.3 (HOST-03).
  - `docs/` is a VitePress site with the three guides of SPEC.md.
  - `e2e/` holds the Playwright tests; they run against the Compose
    installation with a Mailpit service as mail server, once per
    supported database for OPS-08. The tests of the security keys reach
    it over HTTPS through a service with a throwaway certificate, against
    an installation whose `APP_URL` is the HTTPS address, the web space
    of the update page included (IAM-22, IAM-23): the Caddy service
    `tls` of `e2e/compose.https.yaml` at
    `https://sicher.vereinshafen.test:8443`, the Playwright projects
    `keys`, `hosting_keys` and `hosting_keys_update` in Chromium with
    its virtual authenticator, started by `run.sh` only when the
    selection holds their tests.
- Depends on: everything.

## Extension to the target vision

- Where the parts live: a subject area beyond the core modules (website,
  password manager, inventory), FinTS and every login provider is a module
  in a repository of its own, which the operator copies into
  `<data dir>/modules/`, and follows the way the example module shows
  (MOD-14, MOD-15).
- A default role for all members is an addition inside the core module
  `login`.
- Fee reminder: an extension requiring `members` and `finance`; it listens
  to `BookingsImported`, matches payments with `MemberDirectory`, keeps
  claims in its own tables, and sends through `MailService` from a
  `ScheduledTaskInterface`.
- FinTS and PayPal: modules in repositories of their own. The PayPal
  module `finance_paypal` adds the account kind `paypal`
  (`AccountKindInterface`) and the format `paypal_csv`
  (`FileFormatInterface`); its retrieval and FinTS fetch entries on a
  schedule and hand them to `BookingIntake`, the same way the file import
  does; credentials go into secret settings.
- Further file formats (MT940, bank CSV): one `FileFormatInterface` each.
- Login providers: the core module `login` owns what the providers
  share; each provider is a module of its own repository that requires
  it. OIDC: endpoints under its own
  routes on league/oauth2-server, reading principals through the account
  providers and groups through the roles of an account, a function of
  `AccessControl` that is built with the first of these modules. LDAP is served
  by GLAuth (a ready-made server, run as one more container or service)
  reading database views the module creates in its own prefix; that
  needs bcrypt hashes, which the configurable hasher of the login core
  module allows. SAML and SCIM are further provider modules.
- Inventory: a module with its own tables, areas from the core, labels as
  PDF through Dompdf (or a core PDF component then) and a scan page under its own routes.
- Password manager: a module with its own tables, shared by role and area
  through `AccessControl`, encrypted with libsodium and a key file in a
  path named by an environment variable, outside the database and the
  backup of the database content.
- Website builder: a module that answers on the host names configured for
  its websites (routes with a host condition), while the administration
  stays on `APP_URL`; blocks of other modules are slot contributions.
- Possible later: several clubs per installation would add a club id to
  `core__area` and the account tables; the official tax form is a second
  renderer over `Statement`; an allocation key is a scheduled creator of
  `area_transfer` bookings; further languages are further translation
  files. None is ruled out.

## Verified assumptions

Checked on 2026-12-19; details and how to repeat each check are in
`research/EXPERIMENTS.md` under the entry named.

- E1 A cache directory per module set makes a switch effective without a
  cache clear: confirmed in the Symfony 7.4 source; needs the fixed
  shared directory and the versions in the hash.
- E3 Doctrine Migrations run per owner with a version table of its own,
  finish after an interruption with guarded changes, and a migration that
  touches a foreign table is refused before any SQL runs: confirmed by
  experiment on PostgreSQL 19.0 and MariaDB 12.3.
- E4 Assets of modules compile when the core registers their paths; it
  registers those of the switched-on modules only and compiles again at
  every switch: confirmed in the AssetMapper source. The core also imports the route of the Live
  Components (`/_components`).
- E5 The database queue hands a message to one worker only and keeps it
  until handled: confirmed by experiment with two workers on both
  databases.
- E6 A backup in the database-neutral form restores from PostgreSQL to
  MariaDB and back with identical data and working id counters: confirmed
  by experiment.
- E7 The stack installs together on PHP 8.5 (needs `bcmath`): confirmed by
  a real Composer install.
- E8 FrankenPHP in classic mode serves a Symfony 7.4 application and the
  same image runs a console command: confirmed by experiment.
- E9 A child process started from a web request reports a broken module
  by its exit code: confirmed by experiment.
- E10 genkgo/camt reads camt.053.001.08 with entry reference and closing
  balance: confirmed by experiment with the library's test file.
- E11 Tabler is self-contained and usable at 360 px: confirmed by
  experiment with Playwright.
- E12 A console command runs while a module breaks the container:
  refuted; therefore the `vereinshafen:module:*` commands start without
  modules.
- E52 The SMTP transport tells refused, not handed over and unclear apart
  only when it notes itself whether the end of the data was written:
  confirmed by experiment with a scripted server.
- E53 The certificate check is switched off through the stream options of
  the transport, for STARTTLS and implicit TLS: confirmed by experiment.
- E54 A sending limit holds by dispatching the message again with a delay
  before the row is claimed; other messages are not blocked: confirmed by
  experiment.
- E55 Memory follows the size of one attachment, not the number of
  recipients: confirmed by experiment.
- E56 Nothing in the kernel prevents modules that are always on; the
  places that use the folder name are listed: confirmed by reading.
- E57 `decimal(21, 6)` sorts numerically on both databases: confirmed by
  experiment.
- E58 The example module's tests pass from a repository of its own when
  its CI copies it into a checkout of the application; the application
  needs a version of its own for the version statement: confirmed by
  experiment.
- E85 The fast tests pass unchanged on MariaDB 11.8: confirmed by a full
  run (550 tests) against 11.8.10.
- E86 A front controller that checks for the configuration before the
  Symfony runtime loads can run a plain installer, and the kernel then
  boots from `.env.local.php` alone: confirmed by experiment; a release
  without `.env` fails without that check.
- E87 Assets, the start check and the work of the module process run
  inside a web request without `proc_open`; a failed request is
  recorded by a shutdown function, a killed one only by its start mark:
  confirmed by experiment.
- E88 A backup of 1.6 GB is written and read in steps of seconds with
  bounded memory as a series of small gzip members that `tar` reads:
  confirmed by experiment; one large member is not resumable.
- E89 A file lock on shared hosting storage: unclear, not testable
  locally. A lock in the database excludes and frees itself after its
  time: confirmed by experiment on MariaDB 11.8.
- E90 With the domain on the application folder and one rewrite rule the
  application works without a setting and no file outside `public/` can
  be fetched: confirmed by experiment in `php:8.5-apache`.
- E91 `set_time_limit` on a host that disables it is a fatal error, and
  PHP's time limit does not count waiting: confirmed by experiment;
  three places of the code call it unguarded today.
- E92 One firewall and login form serve two account kinds through one
  user provider, and a principal that is gone is logged out at the next
  request: confirmed in the Symfony source.
- E2 (superseded) Schema comparison per prefix; still the basis of
  `SchemaContractTestCase`.
