STATUS: MANUAL_CHECK

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- Where the project stands: the fields below and at most a few lines
     more, one or two sentences each. What happened is in the git history,
     what waits for the user under "Open manual checks", what was agreed
     in DECISIONS.md. -->

- Milestone: 1
- Phase: -
- Base branch: wcc/milestone-1
- Last done: 04 and the feedback on it: all settings have one place, a page with one card per subject, which modules add to; the SMTP settings are entered there and a test mail shows whether they work, with one sentence when it was not sent; the core and modules send direct mails through Mailer, and a module keeps settings of its own through Settings.
- CI: if a push brings no run within two minutes, start it with
  `gh workflow run ci.yml --ref wcc/milestone-1` and wait for that run.
- Next: all phases of milestone 1 and the project `module-example` are built and
  accepted. The user goes through the manual checks below, one after the other, in
  a clone of its own (`~/vereinshafen-probe`), which is removed afterwards. The user has an
  installation of their own with the project name `vereinshafen` and an
  `.env`: leave it alone, use another project name and remove all of it
  afterwards.

## Open manual checks

<!-- Requirements verified as "manual" that the user still has to look at,
     one line each: "- UI-04 (03): <requirement>". The guide is in
     phases/<id>/CHECKS.md. /wcc:project walks through them at the end of the
     milestone. -->

- DOC-04 (01): the installation guide can be followed without asking
- UI-18 (F1): the application is light or dark as the device is set, changes with it, and appears without a flash, the error page included
- MOD-07 (03): a module under development is used from its own folder beside the application, and an edited template or class shows after a reload
- OPS-03 (03): a task runs in the background through the cron container and is not lost by a restart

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
