STATUS: BLOCKED

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- Where the project stands: the fields below and at most a few lines
     more, one or two sentences each. What happened is in the git history,
     what waits for the user under "Open manual checks", what was agreed
     in DECISIONS.md. -->

- Milestone: 1
- Phase: B3
- Base branch: wcc/milestone-1
- Last done: 40 A module can pass the messages of refused input as keys of its own translation domain and the form shows the German text of its file; the developer handbook describes this practice with an example, and the statement page no longer scrolls sideways on phones.
- Next: phases B3 (cleanup of unused product code), 42 (security the core enforces) and 43 (areas, sessions, checks of the build) are planned and start only when the user says so
- Fast tests: 16:07 (unit suite, phase 40)
- Before the release, in this order (DECISIONS.md, 2026-12-22): with the user the move into the local folder `vereinshafen-dev` and the example module's planning documents; the demo module `vereinshafen/module-demo`; the manual checks; the full end-to-end run; the release.
- Waiting for the release: the homepage commit in `../vereinshafen.github.io` is pushed only after `gh release view v0.1.0` lists the archive; an organisation owner may have to set the container package `vereinshafen` to public once; the profile picture and link preview (`.github/branding/`) are uploaded by hand in GitHub's settings, and the rest of REL-08 can only be checked then.
- Offered to the user and not decided (2026-12-23), neither goals nor non-goals: showing the original text beside an adapted mail template, or marking templates whose original a module changed; removing the unused `_p<n>` part of `tests/Support/TestDatabase.php` or cleaning up old test databases automatically; requiring both a code and a security key at every login; removing the server command that resets the administrator's second factor.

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

- Q28 (B3, plan B3-10): Should the installer's own check for a PHP version below 8.4 go, since it can only be reached through a setting only the tests use?
  - Context: Under PHP 8.3 the start page `public/index.php` already shows "PHP 8.4 oder neuer ist nötig" and Composer stops before the installer runs (E177); no outside way lets a test reach the installer's check.
  - Options: 1. Remove the check and its test case; the start page and Composer keep guarding the version. 2. As 1, and a slow extra check runs the start page under PHP 8.3 and expects that message. 3. Keep the test-only setting.
  - Recommendation: 1, because the check can never take effect for a club and the start page already says what is wrong.
  - Affects: HOST-01, the items of phase B3
- Q29 (B3, plan B3-12): May the application keep one replaceable place, the folder of the modules delivered with it, so the module tests can plant a broken or a missing core module?
  - Context: Today a test kernel replaces the folder `core-modules`, and the module take-over gets two settings only the test script passes (`Kernel::deliveredDir()`, `ModuleTakeOver`).
  - Options: 1. Keep that one place; the take-over's two settings become required and the product passes the real kernel and folder itself. 2. Drop the test cases with a broken or missing core module and the tests of pages and uninstalling with a delivered module. 3. Run those tests against a copy of the whole application folder (slow: a copy and a cache per test class).
  - Recommendation: 1, because the checks stay and only one small, named place remains.
  - Affects: MOD requirements on core modules, ARCHITECTURE.md "Modules"
- Q30 (B3, plans B3-14 and B3-15): Should every setting read before the application starts (the data folder, the safe mode) go through one list in the product, so the documentation test can see them?
  - Context: These two environment variables cannot be recorded while the product runs (E170); the documentation test of the settings (DOC-02) would otherwise need a list kept by hand.
  - Options: 1. One list (a PHP enum) the product reads through; a new read past it would go unnoticed. 2. The same, and phase 43 adds a build rule that reports a read past the list. 3. No list; the documentation test checks only the variables of the container, and these two stay unchecked.
  - Recommendation: 2, because then nothing new slips past the documentation.
  - Affects: DOC-02, phase 43, ARCHITECTURE.md "Environment"

## If BLOCKED

- Reason: phase B3 is built up to the plans that need the user's answers: B3-10 waits for Q28, B3-12 for Q29, B3-14 and B3-15 for Q30, and the documentation plan B3-16 follows them. The 11 other plans are merged on `wcc/phase-b3`; unit suite (1218 tests) and linter green at 2c93021.
- Decision needed: answers to Q28, Q29 and Q30 under "Open decisions"; then the run turns the `[!]` plans back and continues on `wcc/phase-b3`.
