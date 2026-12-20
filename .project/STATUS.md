STATUS: IN_PROGRESS

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- One or two sentences per line; details belong in the phase folder. -->

- Milestone: 1
- Phase: -
- Base branch: wcc/milestone-1
- Last done: 14 The example module lives in its own public repository, where its tests run against the unchanged application and a version tag produces a ZIP to install; a module that states versions Vereinshafen does not fit, or none, cannot be switched on and the module page says why.
- Next: 07 Finances
- Local setup: the developer `.env` needs `APP_URL` (it replaced `DEFAULT_URI`, see `.env.example`), otherwise the build command fails at the environment check.
- Since phase 03 the tables are called `core__...`: a local development installation from before starts empty and has to be set up again; the old tables stay unused in its database.
- Since phase 04 the tools image needs a rebuild (`docker compose -f compose.tools.yaml build`, extension `pcntl`) and `composer install`; page tests failing with "Too few arguments" come from an old `var/cache/test*`, which has to be deleted.
- Since 2026-12-19 the work runs in a checkout inside WSL2 (`/home/saij/dev/vereinshafen`), set up and proven there: build, linter, fast tests and the documentation build pass.
- Since phase 05 `composer install` is needed (OpenSpout, symfony/intl).
- Since phase 06 `composer install` is needed (the module `mass_mail` in `autoload-dev`).
- Since phase 12 the migrations of the members module are rewritten: a local installation from before starts with an empty database and is set up again; `composer install` (or `composer dump-autoload`) is needed, because the modules moved to `core-modules/` and `example-module/`.
- Since phase 13 the tools image needs a rebuild (`docker compose -f compose.tools.yaml build`, PHP upload limits in `docker/php.ini`), `composer install`, and `var/cache/test*` has to be deleted; the new migrations run on an existing local installation without setting it up again.
- Since phase 14 `composer install` is needed; a module copied into a local installation needs `requires-core` in its `composer.json`, otherwise the next update switches it off.
- Before phase 09 the user must be reminded, blocking: `samples/private/` must hold a real CAMT V8 ZIP and a PayPal CSV. Both lie there since 2026-12-19: three ZIP files with camt.052.001.08 and a PayPal activity download with German column names (UTF-8 with BOM, comma separated); the condition is met as long as they stay there.

## Open manual checks

<!-- Requirements verified as "manual" that the user still has to look at,
     one line each: "- UI-04 (03): <requirement>". The guide is in
     phases/<id>/CHECKS.md. /wcc:project walks through them at the end of the
     milestone. -->

- F1-03 (F1): The code follows the conventions the user decided
- F1-04 (F1): The documentation reads as good German

## Open decisions

<!-- Questions only the user can answer: findings that would change
     REQUIREMENTS.md, SPEC.md or ARCHITECTURE.md, and wishes not yet taken
     up. One question each, with context, options and a recommendation.
     /wcc:project asks them before it builds and takes answers any
     time. -->

- Q14 (feedback): Shall the new dashboard card of the members module also show the members without an e-mail address?
  - Context: The user decided on 2026-12-20 that members lacking a value for a required custom field are shown in three places: a hint on the dashboard, a banner above the member list and a mark at each member concerned; banner and dashboard hint lead to the member list filtered to these members. The user expected an existing dashboard box for members without an e-mail address, but there is none: no module contributes to `core.dashboard` yet, so the hint needs a new card.
  - Options: 1. One card with both hints 2. The card shows only missing values of required fields
  - Recommendation: 1, because the user expected to find the members without an e-mail address there.
  - Affects: MEM-11, a new requirement for the hints and the phase that builds them; the wording is not decided. A message right after saving the field was proposed and is neither wanted nor ruled out.

## If BLOCKED

- Reason: -
- Decision needed: -
