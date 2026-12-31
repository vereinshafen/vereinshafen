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
    Layout/        menu and page slots
    Mail/          direct mail and its settings
    Schedule/      the scheduled command
    Settings/      stored settings of the core and the modules
    Storage/       stored files of the core and the modules
  templates/       one folder per folder of src/
  tests/           same folders as src/; e2e/ for the browser
  translations/    messages.de.yaml
  compose.yaml, Dockerfile
```

Later layers add one folder each beside these: `User/`, `Dashboard/`,
`Club/`, `Member/`, `Finance/`, `MassMail/`. A folder holds about 12 files at
most; beyond that it is divided by subject.

## Components

### Kernel

- Purpose: starts the core together with the modules that are switched on
- Reads `modules/enabled.json` and the `composer.json` of these modules,
  registers their classes, bundles, routes and migrations.
- `getCacheDir()` ends in a hash made of the list and of path, size and time of
  the module files. A changed module therefore gets a new cache directory,
  which Symfony builds with the next request.
- A new cache directory holds no mark that its migrations have run. The first
  request takes a lock, runs the pending migrations of the core and the
  modules and sets the mark. An update of the application itself
  takes the same way; there is no second one.
- The scheduled command removes old cache directories.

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
| `FileStorage` | keep files of the module |

It grows with the layers: rights (2), list and dashboard section (3), events
of members (5).

### Module

- A module is one folder with a `composer.json` of the type
  `vereinshafen-module`. Its `require` names the versions of
  `vereinshafen/vereinshafen` it fits, its `extra.vereinshafen.bundle` the
  bundle class. The id is the package name without `vereinshafen/module-`
  (or, for other vendors, the name of the folder).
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
- MariaDB: no column type, index or function of PostgreSQL alone is used.

## Verified assumptions

- none yet; the module trial in phase 01 comes first
