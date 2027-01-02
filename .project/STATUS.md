STATUS: IN_PROGRESS

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- Where the project stands: the fields below and at most a few lines
     more, one or two sentences each. What happened is in the git history,
     what waits for the user under "Open manual checks", what was agreed
     in DECISIONS.md. -->

- Milestone: 2
- Phase: -
- Base branch: wcc/milestone-2
- Last done: F4 The menu keeps the entry of a page below it highlighted (the page of a role keeps "Rollen"), the role form shows the rights in groups with "Verwaltung" at the end, the mail server is set only with the MAIL_* variables and tried with app:mail:test, and scripts/demo starts the application with Mailpit without .env.
- CI: if a push brings no run within two minutes, start it with
  `gh workflow run ci.yml --ref <branch>` and wait for that run.
- Milestone 1 is built and on `main` since 2027-01-01. Nothing is released.
- The user looks at the application in the demo (`scripts/demo`, ports 8080 and 8025), which the
  session that talks to the user starts after every phase.
  It is running now: a phase tries the script under another project name and other ports, in a
  temporary copy or overlay outside the repository, and removes that trial afterwards.
- Next: 08 Areas; then the work stops. Phase 03 of module-example only when the user says so.

## Open manual checks

<!-- Requirements verified as "manual" that the user still has to look at,
     one line each: "- UI-04 (03): <requirement>". The guide is in
     phases/<id>/CHECKS.md. /wcc:project walks through them at the end of the
     milestone. -->

- UI-20 (F3): The user menu shows light, dark and automatic as the group "Darstellung", with icons, a tick and a tooltip
- UI-22 (F3): An entry with a submenu is one row that folds out and in
- F4-demo (F4): `scripts/demo` starts the application with Mailpit and fresh demo data without `.env` and prints addresses, logins and password

## Open decisions

<!-- Questions only the user can answer: findings that would change
     REQUIREMENTS.md, SPEC.md or ARCHITECTURE.md, and wishes not yet taken
     up. One question each, with context, options and a recommendation.
     /wcc:project asks them before it builds and takes answers any
     time. -->

- Q11 (08, research): May a table of a module carry a foreign key to a table of the core, such as `area`?
  - Context: Doctrine Migrations sorts pending migrations by the full class name, not by the timestamp, so the
    migrations of a module whose namespace sorts before `Vereinshafen\Migrations` run before the core's on an empty
    database, and a foreign key to `area` fails (research of phase 08, tried). Phase 08 builds its test module
    without such a key, which holds under both options; the developer handbook leaves the rule out until this is decided.
  - Options: 1. A small comparator of our own orders migrations by timestamp across core and modules (tried, works); a
    module migration that references a core table carries a later timestamp. 2. No foreign keys from module tables
    to core tables; a module keeps `area_id` as a plain integer column.
  - Recommendation: 2, because areas are never deleted, so the key would guard little, and option 1 replaces
    Doctrine's own order with a class of ours.
  - Affects: ARCHITECTURE.md "Migrations", "Extension points"; the fixed module shape

## If BLOCKED

- Reason: -
- Decision needed: -
