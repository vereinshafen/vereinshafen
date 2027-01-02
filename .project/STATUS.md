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
- Last done: 07 Whoever holds "Benutzer und Rollen verwalten" creates, changes and deletes roles under Einstellungen > Rollen and grants them on the page of a user; each user sees exactly the pages and menu entries of their roles, and the setup creates "Vorstand" with every right. A refused test mail stays on the settings page with the error at its field.
- CI: if a push brings no run within two minutes, start it with
  `gh workflow run ci.yml --ref <branch>` and wait for that run.
- Milestone 1 is built and on `main` since 2027-01-01. Nothing is released.
- The user looks at the application in the demo (`scripts/demo`, ports 8080 and 8025), which the
  session that talks to the user starts after every phase.
- Until F4 is closed the ports 8080 and 8025 belong to the old trial installation (containers
  `vereinshafen-*-1` and `mailtest`). A phase leaves it alone; the session that talks to the user
  deletes it when it starts the demo for the first time.
- Next: F4; then the work stops, 08 only when the user says so.

## Open manual checks

<!-- Requirements verified as "manual" that the user still has to look at,
     one line each: "- UI-04 (03): <requirement>". The guide is in
     phases/<id>/CHECKS.md. /wcc:project walks through them at the end of the
     milestone. -->

- UI-20 (F3): The user menu shows light, dark and automatic as the group "Darstellung", with icons, a tick and a tooltip
- UI-22 (F3): An entry with a submenu is one row that folds out and in
- F4-demo (F4): `scripts/demo` starts the application with Mailpit without `.env` and keeps its data until `--fresh`
- F4-docs (F4): The user guide names "Rollen" under "Einstellungen", and the developer handbook's sentence on `settings` is corrected

## Open decisions

<!-- Questions only the user can answer: findings that would change
     REQUIREMENTS.md, SPEC.md or ARCHITECTURE.md, and wishes not yet taken
     up. One question each, with context, options and a recommendation.
     /wcc:project asks them before it builds and takes answers any
     time. -->

- none

## If BLOCKED

- Reason: -
- Decision needed: -
