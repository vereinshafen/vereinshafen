STATUS: MANUAL_CHECK

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- Where the project stands: the fields below and at most a few lines
     more, one or two sentences each. What happened is in the git history,
     what waits for the user under "Open manual checks", what was agreed
     in DECISIONS.md. -->

- Milestone: 2
- Phase: -
- Base branch: wcc/milestone-2
- Last done: F7 Modules state the core version under extra.vereinshafen.require and bring their packages in vendor/, which the core loads after its own, so the core's classes hold; a module without its packages cannot be switched on or uploaded. The delete dialog brings its sentence and buttons itself, tables reach the edge of their cards and are centred vertically, and the space below every button is the same.
- CI: if a push brings no run within two minutes, start it with
  `gh workflow run ci.yml --ref <branch>` and wait for that run.
- Milestone 1 is built and on `main` since 2027-01-01. Nothing is released.
- The user looks at the application in the demo (`scripts/demo`, ports 8080 and 8025), which the
  session that talks to the user starts after every phase.
  It is running now: a phase tries the script under another project name and other ports, in a
  temporary copy or overlay outside the repository, and removes that trial afterwards.
- Next: all phases of milestone 2 are built; F3 of module-example (new place of the core version, its
  packages, the delete dialog without its own sentence and button texts) comes before milestone 2 is closed.

## Open manual checks

<!-- Requirements verified as "manual" that the user still has to look at,
     one line each: "- UI-04 (03): <requirement>". The guide is in
     phases/<id>/CHECKS.md. /wcc:project walks through them at the end of the
     milestone. -->

- UI-20 (F3): The user menu shows light, dark and automatic as the group "Darstellung", with icons, a tick and a tooltip
- UI-22 (F3): An entry with a submenu is one row that folds out and in
- F4-demo (F4): `scripts/demo` starts the application with Mailpit and fresh demo data without `.env` and prints addresses, logins and password
- F5-menu (F5): The bar on the left is narrower, and no menu entry wraps or is cut off
- F5-roles-card (F5): The card "Rollen" on the page of a user has aligned headings and its fields in one line on wide screens
- F5-arrows (F5): Select fields show their arrow and ticked checkboxes their tick
- F5-demo-module (F5): `scripts/demo ../module-example` starts the demo with the example module switched on and its data
- F6-locked-badge (F6): "gesperrt" in the list of users is a badge beside the name, like "archiviert"
- F7-tables (F7): Tables reach the edge of their card and are centred vertically, and the space below every button is the same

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
