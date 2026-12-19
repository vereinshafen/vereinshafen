STATUS: IN_PROGRESS

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- One or two sentences per line; details belong in the phase folder. -->

- Milestone: 1
- Phase: 02 Core: areas, roles and rights (in progress)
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

- Q2 (feedback): By which rule are the folders under `src/` and `templates/` ordered?
  - Context: today mixed; `src/Setup/`, `src/Security/`, `src/Settings/` are by topic, while `src/Controller/` holds the dashboard and login controllers, and `LoginController` renders `templates/security/login.html.twig`. The user finds this confusing and wants one rule for code and templates.
  - Options: 1. By topic (`src/Login/LoginController.php`, `templates/login/`), no `src/Controller/` 2. By kind as in the Symfony documentation (`src/Controller/`, `src/Form/`, `src/Entity/`), templates per controller
  - Recommendation: 1, because phases 01 and 02 mostly build that way already.
  - In clarification: decisions/code-conventions.md
- Q3 (feedback): How are built-in PHP functions, classes and constants written?
  - Context: the `@Symfony` rule set puts a backslash in front (`\is_string`, `\LogicException`, `\JSON_THROW_ON_ERROR`); the user does not want that.
  - Options: 1. Classes imported with `use`, functions and constants plain 2. Everything imported with `use`, `use function`, `use const` 3. Keep the backslashes
  - Recommendation: 1.
  - In clarification: decisions/code-conventions.md
- Q4 (feedback): Which rule set is the base of the code style?
  - Context: today PHP-CS-Fixer with `@Symfony`. Settled by the user already: one space on each side of the concatenation dot (`'a' . $b`).
  - Options: 1. PER Coding Style (no Yoda comparisons, fewer Symfony habits) 2. `@Symfony` with the concatenation and backslash adjustments
  - Recommendation: 1.
  - In clarification: decisions/code-conventions.md

## If BLOCKED

- Reason: -
- Decision needed: -
