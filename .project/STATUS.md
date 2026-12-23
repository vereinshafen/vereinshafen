STATUS: IN_PROGRESS

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- One or two sentences per line; details belong in the phase folder. -->

- Milestone: 1
- Phase: -
- Base branch: wcc/milestone-1
- Last done: 37 Every account can set up an authenticator app on the page "Zweiter Faktor" and is asked for its code after the password, with ten one-time recovery codes for a lost device; a role can require a second factor, the board resets a member's factor on the member's page, the server command resets the administrator's, and the update page asks for the code too.
- Next: 38 Security keys and passkeys as a second factor
- Stopped by the user on 2026-12-23 after phase 37: phase 38 is not started until the user says so; they are improving the wcc plugin in another session first.
- A checkout that is new or behind needs: `.env` made from `.env.example` (with `APP_URL`), `docker compose -f compose.tools.yaml build`, `composer install`, `bin/console importmap:install` and `npm ci` in `docs/`. A page test that fails with a 500 or a container error after pulling comes from an old `var/cache/test*`, which is deleted.
- No version is released and no installation exists that would have to be kept: the user's local one was removed on 2026-12-22, and a fresh one is set up for the manual checks (`docker compose up -d --build`).
- Since 2026-12-23 the tools containers and the Playwright container work as the owner of the checkout (`docker/tools-entrypoint.sh`), so nothing they write belongs to root and a phase removes its worktree folders itself; the old leftover folders are deleted.
- The full fast test run takes about 12 minutes: start it in the background or with a time limit of at least 25 minutes. Every git worktree has its own test database. The branch `tooling/parallel-tests` (commit ef1568a, not merged, not pushed) holds a parallel run the user chose not to take for now.
- Coordinating the milestone: after every phase the CI run of `wcc/milestone-1` on GitHub is read before the next step (phases reported green while CI was red); no full local test run starts while a phase runs in this checkout; while a phase runs, planning commits go onto its branch and STATUS.md is not edited. A security finding that is not fixed yet is never written with details into a committed file (the repository is public).
- Before the release, in this order (DECISIONS.md, 2026-12-22 and 2026-12-23): phases 38 and 39; with the user the move into the local folder `vereinshafen-dev` and the example module's planning documents; the demo module `vereinshafen/module-demo`; the manual checks; the full end-to-end run; the release.
- Waiting for the release: the homepage commit in `../vereinshafen.github.io` is pushed only after `gh release view v0.1.0` lists the archive; an organisation owner may have to set the container package `vereinshafen` to public once; the profile picture and link preview (`.github/branding/`) are uploaded by hand in GitHub's settings, and the rest of REL-08 can only be checked then; code scanning (CodeQL) is switched on with `gh api -X PATCH repos/vereinshafen/vereinshafen/code-scanning/default-setup` (`state: configured`, `languages: actions, javascript-typescript`) once the code is on `main`, and its first run is checked.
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

- none

## If BLOCKED

- Reason: none
- Decision needed: none
