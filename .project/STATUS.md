STATUS: IN_PROGRESS

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- One or two sentences per line; details belong in the phase folder. -->

- Milestone: 1
- Phase: -
- Base branch: wcc/milestone-1
- Last done: 01 A fresh 'docker compose up' (PostgreSQL or MariaDB) leads to the setup page; the administrator is created once, logs in and out, and the browser tests run locally with 'sh e2e/run.sh'.
- Next: 02 Core
- Local setup: the developer `.env` needs `APP_URL` (it replaced `DEFAULT_URI`, see `.env.example`), otherwise the build command fails at the environment check.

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

- Q1 (phase 01, plan 01-07): Should the settings table name its key column `name` (as built) instead of `key` (as ARCHITECTURE.md says)?
  - Context: `key` is a reserved word in MariaDB and would need quoting in every query; plan 01-07 built `core_setting(name, value, secret)` with the value as JSON in a text column, which behaves the same on PostgreSQL and MariaDB. Only the `Settings` service reads the table, and no installation holds data yet.
  - Options: 1. Keep `name` and the JSON text column, and change ARCHITECTURE.md 2. Go back to `key` and quote it in every query
  - Recommendation: 1, because it avoids quoting a reserved word and changes nothing anyone sees.
  - Affects: ARCHITECTURE "Core: settings and configuration", OPS-02 indirectly

## If BLOCKED

- Reason: -
- Decision needed: -
