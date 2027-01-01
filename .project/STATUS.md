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
- Last done: F3 New passwords are entered twice; a refused form says so once above its fields; the administrator's address is changed only with app:admin:email and the administrator has no page; Einstellungen is a submenu with Allgemein and Module; the user menu groups Hell, Dunkel and Automatisch under Darstellung.
- CI: if a push brings no run within two minutes, start it with
  `gh workflow run ci.yml --ref <branch>` and wait for that run.
- Milestone 1 is built and on `main` since 2027-01-01. Nothing is released.
- Next: 07 Roles and rights, granted everywhere; then the work stops, 08 only when the user says so.
  when the user says so.

## Open manual checks

<!-- Requirements verified as "manual" that the user still has to look at,
     one line each: "- UI-04 (03): <requirement>". The guide is in
     phases/<id>/CHECKS.md. /wcc:project walks through them at the end of the
     milestone. -->

- UI-20 (F3): The user menu shows light, dark and automatic as the group "Darstellung", with icons, a tick and a tooltip
- UI-22 (F3): An entry with a submenu is one row that folds out and in

## Open decisions

<!-- Questions only the user can answer: findings that would change
     REQUIREMENTS.md, SPEC.md or ARCHITECTURE.md, and wishes not yet taken
     up. One question each, with context, options and a recommendation.
     /wcc:project asks them before it builds and takes answers any
     time. -->

- Q10 (F3, verifier): Should the refused test mail follow UI-13 like every other form?
  - Context: The test mail form on the settings page ("Empfänger") is a Symfony form, but when it is refused, MailController turns its errors into a message at the top of the page and redirects, so the field is not marked and the general message does not appear. ARCHITECTURE.md "Mail" describes exactly this, and the user guide promises the general message for every refused form.
  - Options: 1. The test mail follows UI-13: the settings page is shown again with the refused form (422), the form theme shows the message and the error at the field. 2. UI-13 and the user guide name the test mail as the one exception that reports at the top of the page.
  - Recommendation: 1, because UI-13 says every form and the user then sees the same thing everywhere.
  - Affects: UI-13, MAIL-01, DOC-05, ARCHITECTURE.md "Mail"

## If BLOCKED

- Reason: -
- Decision needed: -
