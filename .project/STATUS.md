STATUS: BLOCKED

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- One or two sentences per line; details belong in the phase folder. -->

- Milestone: 1
- Phase: 21 (plans 21-01 to 21-03 merged on branch wcc/phase-21; 21-04, 21-05 and 21-06 wait)
- Base branch: wcc/milestone-1
- Last done: 20 On a web space without a command line the administrator logs in on the update page to run an update step by step (it continues after an interruption, everyone else sees a notice); background work runs by calls of a web address; files in the emergency folder switch on maintenance or safe mode or switch a module off; modules switch on in the browser without starting processes; a backup is made by command or in the browser and restored by command or on the setup page of a fresh installation; the administrator can reset a forgotten password by mail.
- Next: 21 Organisation and homepage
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
- Since phase 20 the test cache `var/cache/test*` has to be deleted once (a stale login template answers 500); the end-to-end run starts a second hosting installation (`e2e/compose.hosting-second.yaml`) and needs no other setup.
- Since phase 19 a new core migration adds the lock table `core__lock` and runs on an existing installation; `vereinshafen:update` now also writes `<data dir>/installed.json`. The end-to-end run starts a third installation (`compose.hosting.yaml`, Apache with MariaDB 11.8 from the release archive).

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

- Q17 (phase 21, plan 21-04): How is the homepage kept until the release, since the first branch pushed into the empty Pages repository very likely becomes its default branch and goes public?
  - Context: `vereinshafen/vereinshafen.github.io` is empty; E116 found that its first pushed branch most likely becomes the default branch and is published at once, while SPEC says the homepage lies in a milestone branch of that repository and nothing is public before the release.
  - Options: 1. Commit the homepage only in the local checkout `../vereinshafen.github.io` on branch `wcc/milestone-1` and push nothing; at the release merge into `main`, push `main` first and check the Pages settings. 2. Make the Pages repository private now, push the branch, and make it public at the release (a settings change on GitHub). 3. Push now and accept that the site goes public early.
  - Recommendation: 1, because it needs no settings change and keeps the site dark for sure.
  - Affects: REL-04, SPEC "Release"
- Q18 (phase 21, plan 21-05): May the run clone the example module repository and push the renamed names to it, and when is v1.0.1 released?
  - Context: `vereinshafen/module-example` still names `webcodingcat` (composer.json, README, CI `APP_REPOSITORY`) and its release v1.0.0 carries the old package name; changing it needs a clone outside this repository, and SPEC approves only `../vereinshafen.github.io` as such a folder.
  - Options: 1. Clone into the session scratchpad, push the change to its `main`, run its CI against `wcc/milestone-1`, and release v1.0.1 after phase 21 is merged. 2. As 1, but clone into a lasting folder `../module-example`. 3. As 1 or 2, but without a release; v1.0.1 comes with phase 11.
  - Recommendation: 1, because it leaves no extra folder and satisfies the green CI of success criterion 1.
  - Affects: REL-05, SPEC "Repository"

## If BLOCKED

- Reason: Phase 21: plan 21-04 (homepage) waits for Q17, plan 21-05 (example module repository) waits for Q18, and the documentation plan 21-06 waits for 21-05.
- Decision needed: answers to Q17 and Q18 under "Open decisions".
