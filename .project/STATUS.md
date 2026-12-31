STATUS: IN_PROGRESS

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- Where the project stands: the fields below and at most a few lines
     more, one or two sentences each. What happened is in the git history,
     what waits for the user under "Open manual checks", what was agreed
     in DECISIONS.md. -->

- Milestone: 1
- Phase: -
- Base branch: wcc/milestone-1
- Last done: F1 The page at / is the dashboard with the menu on the left and a bar at the top (on a phone only the bar, whose button opens the menu over the page), light or dark as the device is set; a module folder with a broken composer.json is skipped, TRUSTED_PROXIES lets the application run behind an HTTPS proxy, and composer lint checks the agreed style and the 120-character lines.
- CI: if a push brings no run within two minutes, start it with
  `gh workflow run ci.yml --ref wcc/milestone-1` and wait for that run.
- Next: phase 02, started on the user's word on 2026-12-31; then stop, phase 03
  starts only when the user says so. For the pause the fixed result of the
  phase ends with `Read:` (the files in reading order, one short sentence each)
  and `Browser:` (exact commands and addresses, as really tried). The user has an
  installation of their own with the project name `vereinshafen` and an `.env`:
  leave it alone, use another project name and remove all of it afterwards

## Open manual checks

<!-- Requirements verified as "manual" that the user still has to look at,
     one line each: "- UI-04 (03): <requirement>". The guide is in
     phases/<id>/CHECKS.md. /wcc:project walks through them at the end of the
     milestone. -->

- DOC-04 (01): the installation guide can be followed without asking
- UI-18 (F1): the application is light or dark as the device is set, changes with it, and appears without a flash, the error page included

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
