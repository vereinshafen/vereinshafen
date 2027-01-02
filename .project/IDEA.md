# IDEA: Vereinshafen

## Idea

Vereinshafen ("Klar Schiff im Verein") is web software for the administration
of a club (German "Verein"): open source, self-hosted, one club per
installation, with a German interface that is built translatable. The core
holds what every club needs; every further subject is a module that is
installed and switched on.

## Problem

A club keeps its members, its money and its mail in separate places. The
person who runs the software for it wants one installation for all of it, and
wants to read and understand its code without an explanation. Software that
grows by special cases loses exactly that, so simple code is a goal here and
not a side effect.

## Goals

1. One self-hosted installation covers the administration of a club.
2. Members, mass mail, finances and login are part of the core; every further
   subject is a module that is installed and switched on.
3. Others can write modules without changing the core.
4. It runs in Docker with PostgreSQL.
5. The code is simple enough to be understood by reading it.

## Scope of the first version

Built in seven layers. Each layer knows only those below it and is a milestone
of its own; after each the work stops and the user reads the code.

1. Foundation: kernel, module system, scheduled work, direct mail, base layout.
   The example module is built with it and grows with every layer.
2. Users: login, areas, roles and rights; a role can be limited to one area
3. Interface: lists, and a dashboard made of sections each user arranges
4. Club data: fees (name and amount per year), ways of paying, and statuses that say who counts as a
   member and who may log in
5. Members: administration with the history of statuses and the access of each, custom fields, "Meine Daten" for the members
6. Finances: accounts, bookings with receipts, import of bank exports
7. Mass mail: a queue and mails to all or selected members

The module system is of special weight. A module is uploaded as a ZIP or
copied into the modules directory and switched on once; an update is in use
from the next request on, without a further step. It starts simple and may be
rebuilt in a later version while the modules keep running.

## Target vision (final scope)

- Modules in repositories of their own, by the project and by others. The
  first after this version: PayPal, and the income surplus statement (EÜR)
  with the settlement per area, for example per event. Later also finding a
  date: members vote on proposed dates.
  Also later a module for tasks with a Kanban board.
- Backup and restore, uninstalling modules, modules that need other modules
- A second factor for the login
- HTML mails with editable templates
- A common change log
- Closing a business year
- A first public release with Docker image, documentation site and homepage

## Non-goals

- No sandbox for modules: what the administrator installs is trusted. A broken
  module can stop the application until a server command switches it off.
- No shared hosting
- No second database in this version
- No import of old data
- No income surplus statement (EÜR) in this version
- No backup function in this version

## Possible later (neither goal nor ruled out)

- MariaDB. It stays possible by leaving out what only PostgreSQL has;
  nothing is built or tested for it.
- Dues: showing which member has paid, or collecting dues. This version only
  shows the fee and the way of paying; a module can add it.
- Turbo. Forms keep to the standard of Symfony, so it could be added.

## Constraints

- As simple as possible, with the ordinary means of Symfony and Doctrine. No
  mechanism of our own where they have one.
- No special rule for a single case and nothing in advance. A rare case is
  named to the user instead of being built in.
- A new requirement needs the user's yes.
- PHP with Symfony, Doctrine, Twig, Stimulus and Tabler, run in Docker with
  PostgreSQL; the versions are chosen in the SPEC.
- Pages load in the ordinary way: no Turbo, no Live Components.
- Bank exports are read as camt.052 and camt.053, also as a ZIP.
- Bookings are kept 10 years, business letters 6 years (German tax law).
- Data of a real club, credentials and real account exports never go into a
  repository, the planning documents included.

## Repository and publication

- Repository: public on GitHub under AGPL-3.0, `vereinshafen/vereinshafen`;
  the example module in `vereinshafen/module-example`
- Publication: none for this version, no release and no published Docker
  image. The first release comes later.

## Documentation

- End users: a user guide for whoever works with the application and an
  operation guide for whoever runs it, both in German
- Developers: a developer handbook for authors of modules, naming every
  extension point, in German; code and comments are English

## Success criterion

A real club works with it: its members are entered, the real exports of its
bank accounts are imported without errors, and a mass mail has reached its
members. Until then the database may be created anew at any time; from then on
an update keeps the data.

## In clarification

- none

## Open for the SPEC

- Current versions of the stack
- Whether an update by copying works cleanly while requests come in; tried in
  Docker before anything is built on it. If not, copying needs a server
  command and the user is told.
- The tool that builds the documentation
