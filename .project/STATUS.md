STATUS: IN_PROGRESS

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- One or two sentences per line; details belong in the phase folder. -->

- Milestone: 1
- Phase: -
- Base branch: wcc/milestone-1
- Last done: 26 The README now tells clubs what Vereinshafen is, shows the screenshots and leads to the Docker and webspace setup in the operation guide; developers find setup and checks in the developer guide.
- Next: 27 Login by e-mail and a ready start
- Phase B2 closed without its end-to-end selection (MOD_05, HOST_14): port 8080 was held by the running local installation; they run with all end-to-end tests at the end of milestone 1, which needs the local installation stopped first.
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
- Since phase 24 `compose.yaml` runs the services with `init: true`: a running local installation takes it after `docker compose up -d`; replacing a module folder is taken over by itself, there is no "Übernehmen" button any more.
- Since phase 25 the test cache `var/cache/test*` has to be deleted once (an old container fails the module page with 500); the module page has an upload card and "Deinstallieren", no migration and no new setting.
- Since phase 11 the homepage links to guides and download are committed in `../vereinshafen.github.io` but not pushed: push them only after `gh release view v0.1.0` lists the archive. After the first tag an organisation owner may have to set the container package `vereinshafen` to public once in GitHub's settings (release.yml fails its anonymous pull check until then).
- Since phase 19 a new core migration adds the lock table `core__lock` and runs on an existing installation; `vereinshafen:update` now also writes `<data dir>/installed.json`. The end-to-end run starts a third installation (`compose.hosting.yaml`, Apache with MariaDB 11.8 from the release archive).
- Agreed with the user on 2026-12-22: the manual checks UI-04 and HOST-11 wait until phases 27 to 29 are built, so nothing is checked twice; the rest of REL-08 (README of the core on GitHub, the documentation at /docs/, the uploaded profile picture and link preview) exists only after the first release. Only the five widgets of phase 30 are agreed; the user may wish further ones after phase 29.
- The local installation of the user is stopped (`docker compose stop`) so the end-to-end run can use port 8080; its volumes hold the user's real imports for IMP-08 and EUR-08: never run `down -v` on it.
- Left from phase 11: the folders `../vereinshafen-worktrees/11-01` and `11-03` hold root-owned files and need elevated rights to delete; the user decides.

- Agreed with the user on 2026-12-22, the order before the release of milestone 1: (1) phases 27 to 32 are built here as planned; (2) the wcc plugin is extended so the planning can lie in one repository and a phase builds in a subfolder (work on the plugin, outside this project, the user's); (3) everything moves into the folder `vereinshafen-org`, a private repository of the user with the central planning, the core's folder keeping the name `vereinshafen` (Docker names the volumes of the user's local installation after it) and never while a phase runs; (4) the demo module (public repository `vereinshafen/module-demo`, like the example module; its description says it is for a demo installation only) is planned and built there, and what it finds missing in the module interface comes back as changes; (5) the release.
## Open manual checks

<!-- Requirements verified as "manual" that the user still has to look at,
     one line each: "- UI-04 (03): <requirement>". The guide is in
     phases/<id>/CHECKS.md. /wcc:project walks through them at the end of the
     milestone. -->

- REL-08 (22): Logo and banner look right in the application, on the homepage, in the documentation and on GitHub
- UI-04 (11): The interface looks modern and consistent and reacts without reloading whole pages
- HOST-11 (11): On the user's Hetzner Webhosting the installation, a mail and an update work
- REL-11 (26): The README speaks to clubs, shows how to get started and leads developers to the developer guide

## Open decisions

<!-- Questions only the user can answer: findings that would change
     REQUIREMENTS.md, SPEC.md or ARCHITECTURE.md, and wishes not yet taken
     up. One question each, with context, options and a recommendation.
     /wcc:project asks them before it builds and takes answers any
     time. -->

- Q22 How is the user's demo club reset every night? It does not change phase 32 unless option 2 is chosen. Options: (1) a script on the user's server throws the demo installation away at night, starts it fresh and lets the demo module fill it (no change to the core, dates always fresh, about a minute offline); (2) the demo module restores a saved state itself (no script, hardly any downtime, but the core needs a restore over existing data that also clears uploaded files, and the dates age). Recommendation: 1.
  - In clarification: decisions/demo-reset.md

## If BLOCKED

- Reason: -
- Decision needed: -
