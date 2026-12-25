STATUS: MANUAL_CHECK

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- Where the project stands: the fields below and at most a few lines
     more, one or two sentences each. What happened is in the git history,
     what waits for the user under "Open manual checks", what was agreed
     in DECISIONS.md. -->

- Milestone: 1
- Phase: -
- Base branch: wcc/milestone-1
- Last done: 43 Records of another area stay out of reach, a session ends after two idle hours and its cookie is marked for HTTPS whenever the address is HTTPS; the linter now fails on query text with a glued-in variable, on unescaped template output outside its list and on environment reads past the list of settings; image and archive build again, a camt file with a DOCTYPE and a cut backup archive are refused, and the update page redirects only within the installation.
- Next: all phases of milestone 1 are built
- Fast tests: 14:00 (unit suite, 1288 tests, phase 43)
- Before the release, in this order (DECISIONS.md, 2026-12-22): with the user the move into the local folder `vereinshafen-dev` and the example module's planning documents; the demo module `vereinshafen/module-demo`; the manual checks; the full end-to-end run; the release.
- End-to-end: all 28 green at the close of phase 43 (acfb9a3); the open decision Q31 waits for the user.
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

- Q31 (43, 43-10): Should a backup record how many entries it holds, so that a restore also refuses an archive cut exactly between two entries?
  - Context: A backup file cut off at the end (an interrupted download or copy) was taken as complete and its restore emptied tables (E195). Phase 43 refuses every cut inside an entry; a cut exactly between two entries is still taken.
  - Options: 1. Record the number of entries in the backup's manifest and compare it before the restore (changes the backup format; older backups without it stay readable). 2. Keep the format and list the remaining risk in docs/dev/security-review.md.
  - Recommendation: 1, because a restore that silently loses data is worse than a small format addition.
  - Affects: the backup format (ARCHITECTURE.md, backup), the restore

## If BLOCKED

- Reason: none
- Decision needed: none
