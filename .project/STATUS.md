STATUS: IN_PROGRESS

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- One or two sentences per line; details belong in the phase folder. -->

- Milestone: 1
- Phase: -
- Base branch: wcc/milestone-1
- Last done: 10 Under Finanzen → Buchungen → Auswertung the income surplus statement is shown for a chosen year or own period and for the whole club or chosen areas (an event), with income and expenses by category, the surplus, a warning about bookings without category and the transfers between areas; every number opens its bookings with their receipts, and the statement downloads as PDF and as table file.
- Next: 16 Member login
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

- Q15 (feedback): Should bookings that never get a receipt stop counting as "without receipt", through a switch "needs no receipts" on a category and a mark "no receipt needed" on a single booking?
  - Context: The user found on 2026-12-20 that membership fees never have a receipt, so the dashboard card for bookings without receipt would never turn green (FIN-10, FIN-17; changes the phase 08 assumption "What counts as without receipt and without category"). The user already chose the mix of both and confirmed the details: the starter category "Mitgliedsbeiträge" gets the switch, also in existing installations; a split booking is exempt by category only when every part lies in such a category; the mark follows the rules of any booking change (change log, read-only in a closed year); attaching a receipt stays possible; the user guide follows.
  - Options: 1. Work it into REQUIREMENTS.md, SPEC.md and ARCHITECTURE.md as decided and schedule it as a phase of milestone 1 2. Schedule it for a later milestone
  - Recommendation: 1, because the user has decided every detail already and the dashboard card is misleading without it.
  - Affects: FIN-10, FIN-17, ARCHITECTURE.md finance (category and booking data)

## If BLOCKED

- Reason: -
- Decision needed: -
