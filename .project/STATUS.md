STATUS: IN_PROGRESS

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- One or two sentences per line; details belong in the phase folder. -->

- Milestone: 1
- Phase: -
- Base branch: wcc/milestone-1
- Last done: 02 The administrator manages areas and roles under 'System', changes the own password and can reset it with a server command; repeated wrong logins are slowed down, and lists search, sort and page.
- Next: 03 Module system and example module
- Local setup: the developer `.env` needs `APP_URL` (it replaced `DEFAULT_URI`, see `.env.example`), otherwise the build command fails at the environment check.
- Since 2026-12-19 the work runs in a checkout inside WSL2 (`/home/saij/dev/vereinshafen`), set up and proven there: build, linter, fast tests (77 tests, about 7 s wall time) and the documentation build pass. Phase 03 first records the conventions and documentation rework queued in FEEDBACK.md.
- Before phase 09 the user must be reminded, blocking: `samples/private/` must hold a real CAMT V8 ZIP and a PayPal CSV.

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
