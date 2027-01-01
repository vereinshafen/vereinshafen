STATUS: DONE

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- Where the project stands: the fields below and at most a few lines
     more, one or two sentences each. What happened is in the git history,
     what waits for the user under "Open manual checks", what was agreed
     in DECISIONS.md. -->

- Milestone: 1
- Phase: -
- Base branch: wcc/milestone-2
- Last done: 04 and the feedback on it: all settings have one place, a page with one card per subject, which modules add to; the SMTP settings are entered there and a test mail shows whether they work, with one sentence when it was not sent; the core and modules send direct mails through Mailer, and a module keeps settings of its own through Settings.
- CI: if a push brings no run within two minutes, start it with
  `gh workflow run ci.yml --ref <branch>` and wait for that run.
- Milestone 1 is built and on `main` since 2027-01-01. Nothing is released.
- Next: the user answers the draft of milestone 2 in
  `decisions/milestone-2-draft.md`; then the documents are written, nothing is
  built before.

## Open manual checks

<!-- Requirements verified as "manual" that the user still has to look at,
     one line each: "- UI-04 (03): <requirement>". The guide is in
     phases/<id>/CHECKS.md. /wcc:project walks through them at the end of the
     milestone. -->

- none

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
