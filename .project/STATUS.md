STATUS: BLOCKED

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- One or two sentences per line; details belong in the phase folder. -->

- Milestone: 1
- Phase: 19 Shared hosting
- Base branch: wcc/milestone-1
- Last done: 18 With "Eigene Daten bearbeiten" switched on, a logged-in member opens "Meine Daten", changes the own address, nickname and the custom fields marked "Mitglied darf ändern", and sees names, status, rank with its fee and the periods read-only; a new e-mail address holds only after the click on the mailed link. Every change of a member is logged on the member's page under "Änderungen", and the administrator gets a mail about the changes a member makes.
- Next: 19 Shared hosting
- Local setup: the developer `.env` needs `APP_URL` (it replaced `DEFAULT_URI`, see `.env.example`), otherwise the build command fails at the environment check.
- Since phase 03 the tables are called `core__...`: a local development installation from before starts empty and has to be set up again; the old tables stay unused in its database.
- Since phase 04 the tools image needs a rebuild (`docker compose -f compose.tools.yaml build`, extension `pcntl`) and `composer install`; page tests failing with "Too few arguments" come from an old `var/cache/test*`, which has to be deleted.
- Since 2026-12-19 the work runs in a checkout inside WSL2 (`/home/saij/dev/vereinshafen`), set up and proven there: build, linter, fast tests and the documentation build pass.
- Since phase 05 `composer install` is needed (OpenSpout, symfony/intl).
- Since phase 06 `composer install` is needed (the module `mass_mail` in `autoload-dev`).
- Since phase 12 the migrations of the members module are rewritten: a local installation from before starts with an empty database and is set up again; `composer install` (or `composer dump-autoload`) is needed, because the modules moved to `core-modules/` and `example-module/`.
- Since phase 13 the tools image needs a rebuild (`docker compose -f compose.tools.yaml build`, PHP upload limits in `docker/php.ini`), `composer install`, and `var/cache/test*` has to be deleted; the new migrations run on an existing local installation without setting it up again.
- Since phase 14 `composer install` is needed; a module copied into a local installation needs `requires-core` in its `composer.json`, otherwise the next update switches it off.
- Since phase 07 `composer install` is needed (the module `finance` in `autoload-dev`).
- Since phase 09 `composer install` is needed (genkgo/camt, league/csv) and the new migration of `finance` runs on an existing installation. The real exports for the manual check IMP-08 lie in `samples/private/` (never committed).
- Since phase 10 `composer install` is needed (dompdf/dompdf).
- Since phase 16 `composer install` is needed (the core module `login` in `autoload-dev`); new migrations add the login tables and the unique address key of members and run on an existing installation. The administrator's login identifier is now `admin`, so existing sessions end once. Member login stays off until switched on under System > Einstellungen.
- Since phase 17 a new core migration adds the roles a role may grant and runs on an existing installation; page tests failing with a container error come from an old `var/cache/test*`, which has to be deleted.
- Since phase 18 a new migration of `members` adds the change log, the waiting e-mail changes and the field mark "Mitglied darf ändern" and runs on an existing installation; a failing DOC_08 test after pulling comes from an old `var/cache/test*`, which has to be deleted.
- Since phase F3 a new migration of `finance` runs on an existing installation and sets "Braucht keine Belege" on the income category "Mitgliedsbeiträge".

## Open manual checks

<!-- Requirements verified as "manual" that the user still has to look at,
     one line each: "- UI-04 (03): <requirement>". The guide is in
     phases/<id>/CHECKS.md. /wcc:project walks through them at the end of the
     milestone. -->

- F1-03 (F1): The code follows the conventions the user decided
- F1-04 (F1): The documentation reads as good German
- IMP-08 (09): The real exports of all accounts of the club are imported without errors
- EUR-08 (10): The PDF of the statement is readable and suited to hand to an auditor

## Open decisions

<!-- Questions only the user can answer: findings that would change
     REQUIREMENTS.md, SPEC.md or ARCHITECTURE.md, and wishes not yet taken
     up. One question each, with context, options and a recommendation.
     /wcc:project asks them before it builds and takes answers any
     time. -->

- Q16 (phase 19, plan 19-06): May the HOST-10 end-to-end test accept Apache's answer 400 for an address that climbs above the web folder, or should that probe stay inside the web folder?
  - Context: In the rebuilt hosting environment the probe `/assets/%2e%2e/%2e%2e/composer.json` (e2e/tests/hosting.spec.ts) gets 400 from Apache itself, before any `.htaccess` applies, and no file content; the test expects 403 or 404, all other probes pass. Changing the test was refused by the permission check as a possible weakening of a test, so it needs your word.
  - Options: 1. Change the probe to `/assets/%2e%2e/composer.json`, which stays inside the web folder and still reaches `/composer.json`. 2. Keep the probe and also accept 400 when the answer holds no file content. 3. Keep the test as it is (the phase stays blocked; Apache's 400 cannot be changed by the application).
  - Recommendation: 2, because the requirement is that no file is delivered, and 400 without content proves exactly that while the climbing probe stays covered.
  - Affects: HOST-10, plan 19-06 and the documentation plan 19-07 of phase 19

- none

## If BLOCKED

- Reason: -
- Decision needed: -
