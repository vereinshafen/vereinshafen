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
- Last done: 01 docker compose up shows the German start page with the logo;
  modules copied into modules/ are in use with the next request, their
  migrations run once behind a lock, and their scripts and styles are served
  without a command. The trial results are in ARCHITECTURE.md.
- CI: if a push brings no run within two minutes, start it with
  `gh workflow run ci.yml --ref wcc/milestone-1` and wait for that run.
- Next: phase F1 (feedback on phase 01), then stop; phase 02 starts only when
  the user says so, and the work stops again after it

## Open manual checks

<!-- Requirements verified as "manual" that the user still has to look at,
     one line each: "- UI-04 (03): <requirement>". The guide is in
     phases/<id>/CHECKS.md. /wcc:project walks through them at the end of the
     milestone. -->

- DOC-04 (01): the installation guide can be followed without asking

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
