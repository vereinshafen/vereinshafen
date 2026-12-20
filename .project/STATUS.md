STATUS: IN_PROGRESS

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- One or two sentences per line; details belong in the phase folder. -->

- Milestone: 1
- Phase: -
- Base branch: wcc/milestone-1
- Last done: 06 A mail goes to all members or a selection by status and rank, with a preview, personal placeholders, drafts and a confirmation; each member gets it once, and the page of the mail shows the state of every recipient. Deleting a member deletes every mail to them. The example module shows every extension point.
- Next: 12 Core modules and members rework
- Local setup: the developer `.env` needs `APP_URL` (it replaced `DEFAULT_URI`, see `.env.example`), otherwise the build command fails at the environment check.
- Since phase 03 the tables are called `core__...`: a local development installation from before starts empty and has to be set up again; the old tables stay unused in its database.
- Since phase 04 the tools image needs a rebuild (`docker compose -f compose.tools.yaml build`, extension `pcntl`) and `composer install`; page tests failing with "Too few arguments" come from an old `var/cache/test*`, which has to be deleted.
- Since 2026-12-19 the work runs in a checkout inside WSL2 (`/home/saij/dev/vereinshafen`), set up and proven there: build, linter, fast tests and the documentation build pass.
- Since phase 05 `composer install` is needed (OpenSpout, symfony/intl).
- Since phase 06 `composer install` is needed (the module `mass_mail` in `autoload-dev`).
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

- Q12 (change): When should the example module move into a repository of its own?
  - Context: You decided that the example module leaves this repository. The tests of the first version load it (among them success criterion 11, "the example module is loaded without any change to the core"), a new GitHub repository is needed, and a module in its own repository should state which Vereinshafen version it fits, which is not built yet. Until you decide, it stays here and is not delivered in the image.
  - Options: 1. after the first version, as a step of its own 2. now, in the rework before the finances
  - Recommendation: 1, because the first version needs it for its tests and loses nothing by keeping it.
  - Affects: MOD-07, MOD-14, MOD-15, IDEA.md success criterion 11

## If BLOCKED

- Reason: -
- Decision needed: -
