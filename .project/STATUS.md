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
- After phase 02, before the next phase starts (asked by the user on 2026-12-19): the work moves into a checkout inside WSL2, where the user has set up `gh` and `claude` (container runs are slow on the bind-mounted Windows folder; no measurement first). The folder is copied (`rsync` from `/mnt/c/...`), not necessarily committed first; `vendor/`, `node_modules/` and `var/` are left out and installed anew, and the file modes are checked afterwards (files copied from the Windows drive all arrive as executable, which git would show as changes). Then the conventions and documentation rework queued in FEEDBACK.md.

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
