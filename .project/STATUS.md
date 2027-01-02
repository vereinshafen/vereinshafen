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
- Last done: F5 The pages of a user, a role and an area lead back to their list; the card "Rollen" and the role form read as the user asked, select arrows and ticks show, deleting a user or role still referred to shows a message, module migrations may refer to core tables, and scripts/demo ../module-example starts the demo with that module switched on.
- CI: if a push brings no run within two minutes, start it with
  `gh workflow run ci.yml --ref <branch>` and wait for that run.
- Milestone 1 is built and on `main` since 2027-01-01. Nothing is released.
- The user looks at the application in the demo (`scripts/demo`, ports 8080 and 8025), which the
  session that talks to the user starts after every phase.
  It is running now: a phase tries the script under another project name and other ports, in a
  temporary copy or overlay outside the repository, and removes that trial afterwards.
- Next: F6, then F2 of module-example, both released on 2027-01-02 once Q12 is answered; then the demo,
  the report with all open manual checks, and a stop until the user says "passt". Closing milestone 2
  is described in DECISIONS.md.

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

## Open decisions

<!-- Questions only the user can answer: findings that would change
     REQUIREMENTS.md, SPEC.md or ARCHITECTURE.md, and wishes not yet taken
     up. One question each, with context, options and a recommendation.
     /wcc:project asks them before it builds and takes answers any
     time. -->

- Q12 (F6, change): Which hint stands under the switch "Archiviert"?
  - Context: The user gave "Der Bereich steht nicht mehr zur Auswahl. Was zu ihm gehört, bleibt erhalten." The hint
    stands there also while the switch is off, and then reads as if the area were archived already.
  - Options: 1. "Ein archivierter Bereich steht nicht mehr zur Auswahl. Was zu ihm gehört, bleibt erhalten." (like the
    hint at "Gesperrt"). 2. The sentence as given.
  - Recommendation: 1.

## If BLOCKED

- Reason: -
- Decision needed: -
