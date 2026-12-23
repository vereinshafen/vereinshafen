STATUS: IN_PROGRESS

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- One or two sentences per line; details belong in the phase folder. -->

- Milestone: 1
- Phase: -
- Base branch: wcc/milestone-1
- Last done: 37 Every account can set up an authenticator app on the page "Zweiter Faktor" and is asked for its code after the password, with ten one-time recovery codes for a lost device; a role can require a second factor, the board resets a member's factor on the member's page, the server command resets the administrator's, and the update page asks for the code too.
- Next: 38 Security keys and passkeys as a second factor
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
- Since phase 16 `composer install` is needed (the core module `login` in `autoload-dev`); new migrations add the login tables and the unique address key of members and run on an existing installation. The administrator's login identifier is now `admin`, so existing sessions end once.
- Since phase 17 a new core migration adds the roles a role may grant and runs on an existing installation; page tests failing with a container error come from an old `var/cache/test*`, which has to be deleted.
- Since phase 18 a new migration of `members` adds the change log, the waiting e-mail changes and the field mark "Mitglied darf ändern" and runs on an existing installation; a failing DOC_08 test after pulling comes from an old `var/cache/test*`, which has to be deleted.
- Since phase F3 a new migration of `finance` runs on an existing installation and sets "Braucht keine Belege" on the income category "Mitgliedsbeiträge".
- Since phase 21 the packages are called `vereinshafen/...`: `composer install` is needed, and an existing local installation takes the renamed core modules by itself on the next start or `vereinshafen:update`; whoever copied in the example module 1.0.0 before removes it and copies in the republished 1.0.0.
- Since phase 36 there is no switch for the login of members: on an existing installation every member whose role holds "may log in" can log in at once.
- Since phase 37 `composer install` is needed (spomky-labs/otphp, bacon/bacon-qr-code); a new core migration adds the tables of the second factor and the role switch and runs on an existing installation; the role "Vorstand" of an existing installation does not get the right "Zweiten Faktor zurücksetzen" by itself. Left over: the worktree folders `../vereinshafen-worktrees/37-03`, `37-06` and `37-08` with root-owned files.
- Since phase 20 the test cache `var/cache/test*` has to be deleted once (a stale login template answers 500); the end-to-end run starts a second hosting installation (`e2e/compose.hosting-second.yaml`) and needs no other setup.
- Since phase 22 the organisation's profile picture (`.github/branding/avatar.png`) and the link preview of both repositories (`.github/branding/social-preview.png`) wait to be uploaded by hand in GitHub's settings; `sh e2e/branding.sh` and `sh e2e/screenshots.sh` make the pictures anew.
- Since phase 24 `compose.yaml` runs the services with `init: true`: a running local installation takes it after `docker compose up -d`; replacing a module folder is taken over by itself, there is no "Übernehmen" button any more.
- Since phase 27 the test cache `var/cache/test*` has to be deleted once (an old container fails the setup page with 500, e.g. `var/cache/test-98e9776e54c0`; the files are root-owned, deletion was refused by a safety check in the run); a new core migration removes the administrator's user name on an existing installation, who then logs in with the e-mail address; `E2E_ADMIN_USER` in `.env.test.local` holds an e-mail address (the e2e scripts replace a value without "@").
- Left from phases 27 to 30: the folders `../vereinshafen-worktrees/27-01` to `27-03`, `28-01` to `28-07`, `fix-28-menu`, `fix-28-docs`, `29-03`, `29-04` and `30-01` to `30-03` hold root-owned files from the tools container and need elevated rights to delete.
- Since phase 28 `bin/console importmap:install` is needed (air-datepicker).
- Since phase 31 the fast tests of plans running in parallel worktrees share the tools database and collide; give each worktree its own `DATABASE_URL` (a fresh `<name>_test` database) and run `bin/console importmap:install` there first.
- Since phase 28 the example module's mail page is a submenu entry; the change is pushed to `main` of `vereinshafen/module-example` after the core reached `wcc/milestone-1`.
- Since phase 29 a new core migration adds the table of the dashboard arrangements and runs on an existing installation; every account first sees the default widgets; if the dashboard answers 500 after pulling, delete the test cache `var/cache/test*`. The example module's notes card is a dashboard widget (pushed to `main` of `vereinshafen/module-example`).
- Since phase 32 the image creates `<data dir>/modules` (rebuild with `docker compose up -d --build`); the dev web profiler config moved to PHP files, so delete the test cache `var/cache/test*` once if the container fails to build. A module is developed from its folder with `compose.module.yaml` / `compose.module-dev.yaml` and `VEREINSHAFEN_MODULE_DIR` / `VEREINSHAFEN_MODULE_ID` in `.env` (see `docs/dev/module-repository.md`). Left over: the worktree folders `../vereinshafen-worktrees/32-01` and `32-02` with root-owned files.
- Since phase 34 `composer install` and `bin/console importmap:install` are needed (symfony/html-sanitizer, league/html-to-markdown, the copied Jodit editor); new migrations of the core and of `mass_mail` turn stored plain mail texts into paragraphs once and run on an existing installation; a page test failing with a `MailTemplates` TypeError comes from an old `var/cache/test*`, which has to be deleted. Phase 33's third-party list must name the packages added here (symfony/html-sanitizer 7.4.27, league/html-to-markdown 5.2.7, league/uri and league/uri-interfaces 7.10.1, psr/http-factory 1.1.0, psr/http-message 2.0, Jodit 4.22.3). Left over: the worktree folders `../vereinshafen-worktrees/34-01` to `34-09` with root-owned files.
- Since phase 25 the test cache `var/cache/test*` has to be deleted once (an old container fails the module page with 500); the module page has an upload card and "Deinstallieren", no migration and no new setting.
- Since phase 11 the homepage links to guides and download are committed in `../vereinshafen.github.io` but not pushed: push them only after `gh release view v0.1.0` lists the archive. After the first tag an organisation owner may have to set the container package `vereinshafen` to public once in GitHub's settings (release.yml fails its anonymous pull check until then).
- Since phase 19 a new core migration adds the lock table `core__lock` and runs on an existing installation; `vereinshafen:update` now also writes `<data dir>/installed.json`. The end-to-end run starts a third installation (`compose.hosting.yaml`, Apache with MariaDB 11.8 from the release archive).
- Agreed with the user on 2026-12-22: the manual checks UI-04 and HOST-11 wait until phases 27 to 29 are built, so nothing is checked twice; the rest of REL-08 (README of the core on GitHub, the documentation at /docs/, the uploaded profile picture and link preview) exists only after the first release. Only the five widgets of phase 30 are agreed; the user may wish further ones after phase 29.
- The user's local installation was removed with its volumes on 2026-12-22, at the user's wish (it only served the manual checks); for the open manual checks a fresh one is set up (`docker compose up -d --build`).
- Left from phase 11: the folders `../vereinshafen-worktrees/11-01` and `11-03` hold root-owned files and need elevated rights to delete; the user decides.
- Since phase 31 the full fast test run (`bin/phpunit`, 1003 tests) takes about 12 minutes: start it in the background or with a time limit of at least 25 minutes, never with the default limit of 10 minutes of a command.
- Tooling, 2026-12-23: every git worktree uses its own test database (`vereinshafen_test_wt_<name>`), so plans built in parallel no longer disturb each other's tests. The branch `tooling/parallel-tests` (commit ef1568a, not merged, not pushed) holds a parallel full run with ParaTest (1:55 instead of 11:49, three runs green; 14 tests stay sequential; about 3 GB of cache per checkout); the user chose not to take it for now. It also holds a fix for a PHP time limit of 60 seconds that product code leaves armed in the test process. Left over: the worktree folder `../vereinshafen-worktrees/tooling-check` with root-owned files.
- Since phase 33 `composer install` is needed (twig/twig 3.32.1, openspout/openspout 5.16.2) and `npm ci` in `docs/` (vite override); a fresh worktree needs `.env` made from `.env.example` and `bin/console importmap:install` before page tests render.

- Agreed with the user on 2026-12-22, the order before the release of milestone 1: (1) the remaining phases are built here (after 33 these are 35 to 39: roles of the setup, the first member, the second factor, the scanner); (2) together with the user, in conversation and never while a phase runs, everything moves into the local folder `vereinshafen-dev` (no repository; the core, the homepage and every module side by side, each with its own repository and planning), and the example module gets planning documents for what it is; (3) the demo module (public repository `vereinshafen/module-demo`, like the example module; its description says it is for a demo installation only) is created there with its own planning and built, developed from its folder as MOD-28 describes, and what it finds missing in the module interface comes back here as changes; (4) the release. On 2026-12-23 the user switched on private vulnerability reporting and Dependabot alerts for `vereinshafen/vereinshafen`; Dependabot security updates, secret scanning and its push protection were switched on in addition, at the user's word to correct what does not fit.
- Phase 36, checked on 2026-12-23: the CI run of its closing commit on `wcc/milestone-1` is green on all jobs, and the phase ran the full end-to-end run (24 tests) because the shared setup helper changed. Left over: the worktree folders `../vereinshafen-worktrees/36-*` with root-owned files; all such folders are deleted together with the user at the move into `vereinshafen-dev`. Also left from the parallel test experiment: old test databases in the tools database container and, in the main checkout, the root-owned `var/cache/parallel-*`, `var/share/parallel-*` and `var/data-test-parallel-*` (about 3 GB).
- Coordinating the milestone: after every phase the CI run of `wcc/milestone-1` on GitHub is read before the next step (twice a phase reported green while CI was red); no full local test run starts while a phase runs in this checkout; while a phase runs, planning commits go onto its branch `wcc/phase-<id>` and STATUS.md is not edited. A security finding that is not fixed yet is never written with details into a committed file (the repository is public).
- Offered to the user and not decided (2026-12-23), neither goals nor non-goals: showing the original text beside an adapted mail template, or marking templates whose original a module changed; removing the unused `_p<n>` part of `tests/Support/TestDatabase.php` or cleaning up old test databases automatically; requiring both a code and a security key at every login (not planned); removing the server command that resets the administrator's second factor (it stays). The user says so if one of them is wanted.
- GitHub code scanning (CodeQL, default setup) is wanted by the user (2026-12-23) but switched off again: it analyses the default branch `main`, which holds only planning documents and mockups before the release, so its run failed and the language `actions` was refused. After the release has brought the code and the workflows to `main`, switch it on with both languages (`gh api -X PATCH repos/vereinshafen/vereinshafen/code-scanning/default-setup` with `state: configured` and `languages: actions, javascript-typescript`) and check that its first run is green.
## Open manual checks

<!-- Requirements verified as "manual" that the user still has to look at,
     one line each: "- UI-04 (03): <requirement>". The guide is in
     phases/<id>/CHECKS.md. /wcc:project walks through them at the end of the
     milestone. -->

- REL-08 (22): Logo and banner look right in the application, on the homepage, in the documentation and on GitHub
- UI-04 (11): The interface looks modern and consistent and reacts without reloading whole pages
- HOST-11 (11): On the user's Hetzner Webhosting the installation, a mail and an update work
- REL-11 (26): The README speaks to clubs, shows how to get started and leads developers to the developer guide
- MOD-28 (32): A module under development is used from its own folder beside the application: its tests run there and a local installation shows an edited template or class after a reload
- SEC-01 (33): Before the first release the whole application is reviewed as an attacker would, every finding written down with its consequence
- SEC-04 (33): The repository says how to report a vulnerability and which versions get fixes; the operation guide has a page on running an installation safely

## Open decisions

<!-- Questions only the user can answer: findings that would change
     REQUIREMENTS.md, SPEC.md or ARCHITECTURE.md, and wishes not yet taken
     up. One question each, with context, options and a recommendation.
     /wcc:project asks them before it builds and takes answers any
     time. -->

- none

## If BLOCKED

- Reason: none
- Decision needed: none
