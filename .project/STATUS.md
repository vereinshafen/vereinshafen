STATUS: IN_PROGRESS

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- One or two sentences per line; details belong in the phase folder. -->

- Milestone: 1
- Phase: -
- Base branch: wcc/milestone-1
- Last done: F1 The code follows the decided conventions (folders by topic, names by kind, one code style), README and all guides are German, and the area test also holds on MariaDB.
- Next: 03 Module system and example module
- Local setup: the developer `.env` needs `APP_URL` (it replaced `DEFAULT_URI`, see `.env.example`), otherwise the build command fails at the environment check.
- Since 2026-12-19 the work runs in a checkout inside WSL2 (`/home/saij/dev/vereinshafen`), set up and proven there: build, linter, fast tests (77 tests, about 7 s wall time) and the documentation build pass.
- Before phase 09 the user must be reminded, blocking: `samples/private/` must hold a real CAMT V8 ZIP and a PayPal CSV.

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

- Q5: Should a module also be installable by hand, without Composer, and how? (wish of the user, 2026-12-19; deferred on purpose: "we have to discuss in detail how we approach this")
  - Context: Today a module is always a Composer package, installed by `vereinshafen:module:install`, which runs Composer, the schema step and the assets and records the package so a fresh Docker container installs it again (MOD-01, MOD-10). There is no way to copy a module folder into the installation or to upload an archive. A manual way needs a second way to find modules next to Composer, a rule for the dependencies of such a module, and an answer to how it survives a fresh container.
  - Options: (a) keep Composer only and document installing from a local folder or a private Git repository with `--repository`; (b) a modules folder in the data directory that the core also scans; (c) upload of a module archive in the interface, on top of (b).
  - Recommendation: discuss it in a clarification session of its own before deciding; until then phase 03 builds the Composer way as specified, and the architecture must not rule out a second source of modules.
- Q6: The user's bank exports are camt.052, not camt.053: which of the two does the import read? (found on 2026-12-19 when the user put the exports into `samples/private/`; must be answered before phase 09)
  - Context: IMP-01 and "References" in SPEC.md name camt.053 (the statement of a day, with a closing balance). The three ZIP files the bank's online banking delivered as "CAMT V8" hold files of the format `camt.052.001.08` (account report: the booked entries of a period; same entry structure under `Rpt` instead of `Stmt`, and a closing balance is not guaranteed). The duplicate check and the balance comparison of the import depend on what the file really holds.
  - Options: (a) read both formats, camt.052 and camt.053, and compare the balance only when the file has one; (b) read camt.052 only, as the bank delivers it; (c) keep camt.053 only, and the user gets such an export from the bank (often only through EBICS or banking software).
  - Recommendation: (a); the entries are built the same way, so the second format costs little, and the club's own bank then works out of the box.
- Q7 (03, installing a module from a web address): How does the operator say what is behind the address of a module that is not on Packagist, the public directory of PHP packages?
  - Context: Behind a web address can be a git repository (such as a GitHub project) or a package server of its own. Composer needs to know which, and the address alone does not show it (tried in E14). The answer becomes part of the install command and of the stored package list, so it is costly to change later. Installing from Packagist and from a local folder does not depend on it.
  - Options: 1. A web address counts as a git repository; for a package server the operator adds `--repository-type=composer`. 2. The operator always gives the type for a web address. 3. The command tries git first, then package server; a wrong address takes longer to fail and gives a less clear message. 4. Only git repositories and local folders are supported.
  - Recommendation: 1, because the usual case needs nothing extra and the rest stays unambiguous.
  - Affects: MOD-01, MOD-10, ARCHITECTURE.md "Core: kernel and module manager" (`modules.json`, server commands)

## If BLOCKED

- Reason: -
- Decision needed: -
