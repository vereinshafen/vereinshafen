# Nightly reset of the public demo club (Q22)

Decided by the user on 2026-12-22.

## Decision

The demo club the user hosts is reset every night by a script on the user's
server. The script is kept in the repository of the demo module
(`vereinshafen/module-demo`), not in the application.

Every night the script

1. throws the demo installation away, including the database and the data
   volume (`docker compose down -v`),
2. starts it fresh (`docker compose up -d --wait`),
3. copies the demo module into the installation again (the module folder
   `/app/var/data/modules/` lies in the data volume and is gone with it),
4. switches the module on (`vereinshafen:module:enable demo`),
5. runs a command of the module that creates the invented club: the
   administrator, the fixed logins and the sample data.

A cron job on the host starts the script.

## What follows

- This project is not changed. Phase 32 stays at the two slots (MOD-26,
  MOD-27); no requirement is added to the core.
- The sample data is created relative to the day of the reset, so sample
  bookings are always around "today".
- Everything visitors changed or uploaded is gone after the reset, and all
  visitors are logged out.
- The demo is offline for about a minute each night.
- A failed reset shows at once (the installation does not come up or the
  script exits non-zero); there is no half-reset state that keeps running.
- The demo module needs a command that fills an empty installation, and its
  repository carries the reset script and the instructions for the cron job.

## Why

- User: chose "Weg 1: Skript" after the three options and their consequences
  were laid out.
- It needs nothing from the core, so the plan up to the release is untouched.
- The alternatives would build a function into the application that
  overwrites or deletes all data of an installation, which only this one
  demo needs and which every club would then carry.
- Starting from nothing cannot leave remains of the previous day.

## Rejected alternatives

### The demo module restores a saved baseline backup itself

A nightly scheduled task of the module (`ScheduledTaskInterface`) restores a
baseline archive. No host script and hardly any downtime, but:

- `BackupReader` refuses an installation that has an administrator
  ("a backup is restored only into an empty installation"). The core would
  need an official restore over existing data that also clears uploaded
  files: a further requirement in phase 32, before the release, and a
  function able to overwrite real data in every installation.
- The sample dates age until the baseline is renewed.
- Sessions survive a restore, so visitors stay logged in on replaced data.
- The task record table `core__task_run` is restored too and would need
  care.
- A scheduled task runs under the cron lock (about 110 s); a restore that
  does not finish in time leaves a half-reset demo.

### The demo module empties and refills the data itself

No host script and fresh dates, but the core has no "empty everything"
service; it would be a further requirement in phase 32, with the same time
limit and the same risk of a half-reset state as the restore.

## Cost of change

Low for this project: the reset lives entirely in the demo module's
repository. Moving to one of the rejected alternatives later means a new
core requirement (restore over existing data, or emptying an installation)
and a change of the demo module, but no migration of data.
