STATUS: BLOCKED

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- Where the project stands: the fields below and at most a few lines
     more, one or two sentences each. What happened is in the git history,
     what waits for the user under "Open manual checks", what was agreed
     in DECISIONS.md. -->

- Milestone: 1
- Phase: 45 (on branch wcc/phase-45, not merged: plans 45-01, 45-02 and 45-04 are done and checked; 45-03 waits for Q32)
- Base branch: wcc/milestone-1
- Last done: 49 Called directly, the services of the finances and the mass mail refuse a caller without the right for the area concerned (closing a year asks for its own right) and refuse what the forms refuse, also a wrong receipt type, a mass mail without subject at the moment it is sent and an import booking that is no longer new; the check of the build now also finds a writing method of a core module that does not ask who acts.
- Next: 45 Services for modules in the developer handbook
- Fast tests: 3:58 with `paratest -p 8` (1639 tests, phase 45; serial 16:41 at phase T1)
- Before the release, in this order (DECISIONS.md, 2026-12-22): with the user the move into the local folder `vereinshafen-dev` and the example module's planning documents; the demo module `vereinshafen/module-demo`; the manual checks; the full end-to-end run; the release.
- End-to-end: all 28 green at the close of phase T1 (041a4ea).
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

## Open decisions

<!-- Questions only the user can answer: findings that would change
     REQUIREMENTS.md, SPEC.md or ARCHITECTURE.md, and wishes not yet taken
     up. One question each, with context, options and a recommendation.
     /wcc:project asks them before it builds and takes answers any
     time. -->

- Q32 (45): Should a module's server command be able to attach a receipt to a booking, or an attachment to a mass mail, from a file on the server?
  - Context: Today the finance service and the mass mail service take receipts and attachments only as files uploaded through a form. A module's command can only fake an upload, which also moves the source file away. Phase 45 describes these services for module authors (DOC-10 names receipts).
  - Options: 1. Let both methods also accept a file path, as the file storage already does, a small extension that breaks no caller, and describe it. 2. Describe the methods as they are and say that receipts and attachments come only from a page. 3. Describe the faked upload as the way for commands.
  - Recommendation: 1, because the demo module is to fill an installation through these services and receipts are a subject the handbook must cover.
  - Affects: DOC-10, ARCHITECTURE.md "Overview" (published services)

## If BLOCKED

- Reason: plan 45-03 (receipts and mail attachments from a file path) waits for Q32; everything else of phase 45 is built, green and verified on wcc/phase-45 (59fbdf7).
- Decision needed: the answer to Q32; with option 1 plan 45-03 is built and the phase closes, with option 2 plan 45-03 is dropped and the phase closes as it is.
