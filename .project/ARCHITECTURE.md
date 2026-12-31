# ARCHITECTURE: Vereinshafen

## Overview

An ordinary Symfony application. The code is divided by subject, not by
technical kind: whoever looks for the mail settings finds controller, form
and template names under "Mail". Modules are ordinary Symfony bundles in the
folder `modules/` and use nothing of the core but the namespace
`Vereinshafen\ModuleApi`.

## Folders

```
vereinshafen/
  assets/          styles, scripts, logo
  bin/             console; switch-off-module (works without Symfony)
  config/          configuration of Symfony
  docs/            anwender/, betrieb/, entwickler/
  migrations/      tables of the core
  modules/         installed modules, one folder each; not in git
    enabled.json   the ids of the modules that are switched on
  public/          index.php
  src/
    Kernel.php     loads the core and the modules that are switched on
    ModuleApi/     everything a module may use, nothing else
    Module/        module page, upload, reading of a module's composer.json
    Layout/        start page, menu and page slots
    Mail/          direct mail and its settings
    Schedule/      the scheduled command
    Settings/      stored settings of the core and the modules
  templates/       one folder per subject, as in src/
  tests/           one folder per subject, as in src/; e2e/ for the browser
  translations/    messages.de.yaml
  compose.yaml, Dockerfile
```

Later layers add one folder each beside these: `User/` (2), `Dashboard/` (3),
`Club/` (4), `Member/` (5), `Finance/` and `Storage/` (6), `MassMail/` (7).

### Inside a folder of src/

Outside by subject, inside the usual folders of Symfony, the same in every
subject:

```
src/Finance/
  Controller/      BookingController.php
  Entity/          Booking.php
  Form/            BookingType.php
  Repository/      BookingRepository.php
  Import/          BookingImporter.php, CamtReader.php
  Balance.php
```

- `Controller`, `Entity`, `Form` and `Repository` are used in every subject,
  also when only one file lies in them. A folder comes into being with its
  first file.
- What fits none of them lies directly in the folder of the subject. Several
  such files that belong together get a folder named after their task, such as
  `Finance/Import`.
- A controller takes the request, checks the right and shows the page. It holds
  no logic of the subject.
- The rules for input stand at the entity.
- A repository exists only for queries of our own.
- A further class exists only where more happens than saving. It is named after
  its task (`BookingImporter`), never Service or Manager.
- `templates/` and `tests/` have the same folders of subjects.
- A module is built like one subject: `src/Controller`, `src/Entity` and so on.
- `ModuleApi/` is no subject; it holds only the interfaces and value objects
  below.

A folder holds about 12 files at most.

## Components

### Kernel

- Purpose: starts the core together with the modules that are switched on
- Reads `modules/enabled.json` and the `composer.json` of these modules,
  registers their classes, bundles, routes and migrations.
- `getCacheDir()` ends in a hash made of the list and of path, size and time of
  the module files. A changed module therefore gets a new cache directory,
  which Symfony builds with the next request.
- An update of the application itself gets a new cache directory too, also when
  its version number is still the same.
- Before a request is answered on a new cache directory, the pending
  migrations of the core and the modules have run, once, behind a lock.

Phase 01 tries the following in Docker and writes the simplest answer that
works in place of this list:

- How the web server and the scheduled command, in two containers, share the
  work: one cache directory for both or one each
- Who removes old cache directories, without taking one that is in use
- The lock for the migrations: it holds for both containers and is also
  possible with MariaDB, so no lock of PostgreSQL alone
- A new cache after an update of the application itself
- How the scripts and styles of a module are delivered in the normal mode
  (prod) without a command, also after an update of the module

### ModuleApi

Interfaces and value objects a module may use. A class of the module that
implements one of the interfaces is found by itself (autoconfiguration of
Symfony).

| Type | What for |
|------|----------|
| `MenuProvider`, `MenuItem` | entries in the menu |
| `PageSlot` | content on a page of the core or of another module |
| `ScheduledTask` | work that runs in the background every n minutes |
| `Mailer`, `MailResult` | send a direct mail |
| `Settings` | read and write settings of the module |

It grows with the layers: rights (2), list and dashboard section (3), events
of members (5), files (6).

### Module

- A module is one folder with a `composer.json` of the type
  `vereinshafen-module`. Its `require` names the versions of
  `vereinshafen/vereinshafen` it fits, its `extra.vereinshafen.bundle` the
  bundle class, its `extra.vereinshafen.id` the id: small letters, digits and
  hyphens. The id is always stated, for every vendor alike, and never derived
  from the name of the package or the folder.
- Upload: the ZIP is unpacked beside the target, checked, and takes the place
  of the folder by renaming.
- `bin/switch-off-module <id>` removes the id from `enabled.json` with plain
  PHP, so it works when a module keeps Symfony from starting.

### Schedule

- One command, `app:run-scheduled`, started every minute by a second container
  of the same image. The table `scheduled_task` holds when each task last ran.
- Symfony Scheduler is not used: it needs the message bus, which is ruled out.

### Mail

- `Mailer::send(to, subject, text)` returns a `MailResult`: sent or failed,
  with one sentence for the page. The SMTP settings are stored in the
  database, the password readable for whoever reads the database.

### Layout

- `templates/base.html.twig` with menu, messages and slots. Every page of the
  core and of a module extends it.
- One content security policy for all pages, set at one place.

## Extension to the target vision

- Modules by others, PayPal, EÜR: a new interface in `ModuleApi`, added with
  the module that needs it.
- Backup, uninstalling, dependencies between modules: new classes in their own
  folder; nothing stored has to change.
- Second factor: a setting of the firewall of Symfony and a table.
- HTML mails: inside `Mailer::send`, the callers stay.
- Change log, closing a year: a table and a service each.
- First release, documentation site, homepage: workflows on GitHub and a tool
  that builds a site from `docs/`; the application does not change.
- MariaDB: no column type, index or function of PostgreSQL alone is used.

## Verified assumptions

- none yet; the module trial in phase 01 comes first
