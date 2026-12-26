STATUS: IN_PROGRESS

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- Where the project stands: the fields below and at most a few lines
     more, one or two sentences each. What happened is in the git history,
     what waits for the user under "Open manual checks", what was agreed
     in DECISIONS.md. -->

- Milestone: 1
- Phase: -
- Base branch: wcc/milestone-1
- Last done: 45 The developer handbook describes, per subject, the services a module writes data with, their methods and what they check, and warns to use the setup and password services from a server command only; receipts and mass mail attachments are now handed to the services as file paths, so a module's command can attach generated or downloaded files.
- Next: 50 Account kinds from modules, then 51 PayPal leaves the core (planned on 2026-12-26 after the milestone was complete; the manual checks and the release wait for them)
- Fast tests: 3:50 with `paratest -p 8` (1643 tests, phase 45; serial 16:41 at phase T1)
- Before the release, in this order (DECISIONS.md, 2026-12-22): with the user the move into the local folder `vereinshafen-dev` and the example module's planning documents; the demo module `vereinshafen/module-demo`; the manual checks; the full end-to-end run; the release.
- End-to-end: all 28 green at the close of phase 45 (fd2a439).
- Waiting for the release: the homepage commit in `../vereinshafen.github.io` is pushed only after `gh release view v0.1.0` lists the archive; an organisation owner may have to set the container package `vereinshafen` to public once; the profile picture and link preview (`.github/branding/`) are uploaded by hand in GitHub's settings, and the rest of REL-08 can only be checked then.
- Offered to the user and not decided (2026-12-23), neither goals nor non-goals: showing the original text beside an adapted mail template, or marking templates whose original a module changed; removing the 83 test databases earlier worktrees left on the shared tools server (977 MB; a removed worktree drops its own since 2026-12-25); requiring both a code and a security key at every login; removing the server command that resets the administrator's second factor.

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
- DOC-05 (45): The guides can be followed without asking: installation, backup and restore, and the way from the exports to the statement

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
