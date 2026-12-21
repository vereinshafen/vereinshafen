STATUS: IN_PROGRESS

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- One or two sentences per line; details belong in the phase folder. -->

- Milestone: 1
- Phase: -
- Base branch: wcc/milestone-1
- Last done: 22 The application shows the chosen logo on the login page, in the menu and as the tab icon, and so do the homepage and the documentation; the READMEs of the application and the example module and the organisation's profile open with the banner, badges and screenshots that sh e2e/screenshots.sh makes anew, and the profile picture and link preview lie ready in .github/branding/ for upload.
- Next: 23 Homepage in light and dark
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
- Since phase 21 the packages are called `vereinshafen/...`: `composer install` is needed, and an existing local installation takes the renamed core modules by itself on the next start or `vereinshafen:update`; whoever copied in the example module 1.0.0 before removes it and copies in the republished 1.0.0.
- Since phase 20 the test cache `var/cache/test*` has to be deleted once (a stale login template answers 500); the end-to-end run starts a second hosting installation (`e2e/compose.hosting-second.yaml`) and needs no other setup.
- Since phase 22 the organisation's profile picture (`.github/branding/avatar.png`) and the link preview of both repositories (`.github/branding/social-preview.png`) wait to be uploaded by hand in GitHub's settings; `sh e2e/branding.sh` and `sh e2e/screenshots.sh` make the pictures anew.
- Since phase 19 a new core migration adds the lock table `core__lock` and runs on an existing installation; `vereinshafen:update` now also writes `<data dir>/installed.json`. The end-to-end run starts a third installation (`compose.hosting.yaml`, Apache with MariaDB 11.8 from the release archive).

## Open manual checks

<!-- Requirements verified as "manual" that the user still has to look at,
     one line each: "- UI-04 (03): <requirement>". The guide is in
     phases/<id>/CHECKS.md. /wcc:project walks through them at the end of the
     milestone. -->

- F1-03 (F1): The code follows the conventions the user decided
- F1-04 (F1): The documentation reads as good German
- REL-04 (21): The homepage says in German what Vereinshafen is and for whom and leads to the guides, the download and GitHub
- IMP-08 (09): The real exports of all accounts of the club are imported without errors
- REL-10 (23): The homepage is light or dark as the device is set, a switch changes it and is remembered, and logo and text stay readable in both
- EUR-08 (10): The PDF of the statement is readable and suited to hand to an auditor
- REL-08 (22): Logo and banner look right in the application, on the homepage, in the documentation and on GitHub

## Open decisions

<!-- Questions only the user can answer: findings that would change
     REQUIREMENTS.md, SPEC.md or ARCHITECTURE.md, and wishes not yet taken
     up. One question each, with context, options and a recommendation.
     /wcc:project asks them before it builds and takes answers any
     time. -->

- Q20 (feedback): When does Vereinshafen check and take over the replaced folder of a running module?
  - In clarification: decisions/module-folder-takeover.md
  - Context: Today the module page shows "Der Ordner wurde geändert." and waits for a click on "Übernehmen", which runs the start check, the migrations and the assets; the next update or start does the same. Until then the new code already runs with the old tables. The user doubts the click is a good idea, because in WordPress a replaced plugin simply works.
  - Options: 1. The module page takes a changed folder over by itself when it is opened; a failure switches the module off and marks it faulty. 2. The click stays as it is. 3. Check on every request (costs time on every request, because all module files are compared).
  - Recommendation: 1, because nobody has to know about the click; the price is that a page view during a copy checks a half-copied folder.
  - Affects: MOD-09, MOD-11, ARCHITECTURE "Core: kernel and module manager", docs/operation/modules.md

## If BLOCKED

- Reason: -
- Decision needed: -
