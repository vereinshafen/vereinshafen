STATUS: BLOCKED

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- One or two sentences per line; details belong in the phase folder. -->

- Milestone: 1
- Phase: 06 (branch wcc/phase-06, everything but plan 06-12 is done, not merged yet)
- Base branch: wcc/milestone-1
- Last done: 05 Members are created, edited and deleted with status, rank, address and custom fields; the list is searched, filtered, sorted and exported as an Excel file. Statuses, ranks and custom fields have their own pages; the module is switched on on the module page.
- Next: 06 Mass mail and the complete example module
- Local setup: the developer `.env` needs `APP_URL` (it replaced `DEFAULT_URI`, see `.env.example`), otherwise the build command fails at the environment check.
- Since phase 03 the tables are called `core__...`: a local development installation from before starts empty and has to be set up again; the old tables stay unused in its database.
- Since phase 04 the tools image needs a rebuild (`docker compose -f compose.tools.yaml build`, extension `pcntl`) and `composer install`; page tests failing with "Too few arguments" come from an old `var/cache/test*`, which has to be deleted.
- Since 2026-12-19 the work runs in a checkout inside WSL2 (`/home/saij/dev/vereinshafen`), set up and proven there: build, linter, fast tests and the documentation build pass.
- Since phase 05 `composer install` is needed (OpenSpout, symfony/intl).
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

- Q9 (03, close): Should two sentences in the idea and in the list of later wishes be adapted to your decision that the module page finds new modules itself?
  - Context: IDEA.md still says that in the first version a command takes a copied module in, and the later wish HOST-01 still lists "modules taken in without a command". The first version already does it without a command, as you decided on 2026-12-20 (MOD-11).
  - Options: 1. correct both sentences 2. correct only IDEA.md and leave HOST-01 until it is planned 3. leave both
  - Recommendation: 1, because IDEA.md is the only source for goals and should not contradict what is built.
  - Affects: IDEA.md, HOST-01, MOD-11
- Q10 (05, planning): Should the member list also be sortable by your own number fields?
  - Context: Both databases sort stored numbers like words, so 10 would come before 9. Correct sorting needs one more column in the table of custom values, which the approved layout does not have. Until you decide, number fields are shown in the list but cannot be sorted; all other kinds can.
  - Options: 1. add the column, number fields sort correctly 2. leave it, number fields stay unsorted
  - Recommendation: 1, because it is cheap as long as no club has entered data; later the column has to be filled for all existing values.
  - Affects: ARCHITECTURE.md "Module: members", MEM-04, UI-03
- Q11 (06, planning): Should deleting a member also delete the mass mails to that person from the list under "System > Mail"?
  - Context: You want deleting a member to remove their personal data. The list under "System > Mail" keeps every sent mail with address and text; this was assumed in phase 04 and not asked. With mass mail, address and greeting of a deleted member would stay there for good, and a mail still waiting would still be sent. The mass mail itself already shows only "Gelöschtes Mitglied".
  - Options: 1. delete the mass mails to this person there too, a waiting one is no longer sent 2. keep them and say so in the user guide 3. delete all sent mails automatically after a fixed time, for example 12 months; until then the data stays
  - Recommendation: 1, because only then the personal data is really gone.
  - Affects: MEM-07, MAIL-03, ARCHITECTURE.md "Core: mail", "Extension: mass mail"

## If BLOCKED

- Reason: Phase 06 is built, tested and documented on the branch `wcc/phase-06` except plan 06-12, which waits for Q11.
- Decision needed: Q11, whether deleting a member also deletes the mass mails to that person under "System > Mail". Option 1 builds plan 06-12; option 2 drops it, the user guide already describes that; option 3 needs plan 06-12 planned anew. Then the phase is closed and merged.
