# ROADMAP: Vereinshafen

<!-- A milestone is a version: it ends with all end-to-end tests and a tag.
     A phase is a slice of it that runs and can be checked.
     /wcc:project inserts feedback phases (F1, ...) for reported bugs,
     backlog phases (B1, ...) for backlog items the user takes in, and further milestones before "Later".
     A finished phase shrinks to one line. -->

## Milestone 1: first version (core, members, finances with statement)

- [x] 01 Walking skeleton (OPS-01, OPS-02, OPS-03, OPS-08, AUTH-01, AUTH-03, UI-01, REL-01)
- [x] 02 Core (AUTH-02, AUTH-04, OPS-04, ROLE-01, ROLE-02, ROLE-03, ROLE-04, ROLE-05, UI-03)
- [x] F1 Feedback fixes
- [x] 03 Module system and example module (MOD-01, MOD-02, MOD-03, MOD-04, MOD-05, MOD-06, MOD-08, MOD-09, MOD-10, MOD-11, MOD-12)
- [x] 04 Mail and background work (MAIL-01, MAIL-02, MAIL-03, OPS-07)
- [x] 05 Members (MEM-01, MEM-02, MEM-03, MEM-04, MEM-05, MEM-06, MEM-07, MEM-08)
- [x] 06 Mass mail and the complete example module (MASS-01, MASS-02, MASS-03, MASS-04, MASS-05, MOD-07)
- [x] B1 Backlog
- [ ] 12 Core modules and members rework. Requirements: MOD-13, MOD-17,
      MOD-18, MEM-09, MEM-10, MEM-11, MEM-12. Depends on: 05, 06.
      Reworks what phases 03, 05 and 06 built: the folder `modules/` of the
      application becomes `core-modules/`; MEM-01 and MEM-07 changed
      (membership periods instead of the two dates; the list of what
      deleting a member deletes); MOD-11 names core modules. The
      migrations of the members module may be rewritten, because no
      installation holds data. The operation guide says that exports and
      backups keep a deleted member until they are deleted themselves.
      Success criteria:
      1. A fresh installation shows members and mass mail in the menu
         without any step; the module page lists neither, and no command
         switches them off.
      2. A member who left joins again: both periods are shown and the
         member counts as current.
      3. Saving a second member with the same name or e-mail address shows
         a hint and saves.
      4. A required custom field stops the member form until it is filled.
      5. The member list sorts a custom number field as 9 before 10.
- [ ] 13 Mail and mass mail rework. Requirements: MAIL-04, MAIL-05,
      MAIL-06, MAIL-07, MAIL-08, MASS-06, MASS-07, MASS-08. Depends on: 12.
      Reworks what phases 04 and 06 built: MASS-04 changed (a sent mass
      mail stays as a record, with a period of its own that is off by
      default). The migrations of the
      core's mail tables and of the mass mail module may be rewritten,
      because no installation holds data. The phase also builds the
      `FileStorage` of the core (table `core__file`), which the
      attachments need and which the receipts of phase 08 then use.
      Success criteria:
      1. A mail to a server that cannot be reached is tried three times and
         then listed as failed; a refused mail is listed as failed at
         once.
      2. A sent or failed mail older than the period set in the mail
         settings is gone; the mass mail it belonged to is still there
         with every recipient and state, and can be deleted by hand
         after a confirmation.
      3. The mail settings show the switch for the certificate check, on
         by default.
      4. With a limit set, no more mails than the limit leave per period
         and the rest follows later.
      5. A mass mail with an attachment arrives with it; a mass mail
         stopped while it is sent leaves the remaining recipients unsent.
- [ ] 14 Example module in a repository of its own. Requirements: MOD-14,
      MOD-15, MOD-19. Depends on: 12, 13.
      Reworks what phases 03 and 06 built: MOD-07 changed (the example
      module leaves this repository). The application gets a version of
      its own (`0.1.0-dev` until the release sets it) and checks what a
      module states; the end-to-end tests copy a small self-contained
      test module in place of the example module and need no network;
      the developer handbook gets a chapter on a module in a repository
      of its own (tests, local development, release, version statement)
      and points to the example repository. The phase creates the public
      repository `webcodingcat/vereinshafen-example-module` (AGPL-3.0-or-later)
      with the login of `gh` and pushes the module with its tests, its CI
      and its release workflow there; the user approved exactly this on
      2026-12-20.
      Success criteria:
      1. This repository holds no example module, and all its tests pass.
      2. The CI of the example repository is green: it loads the module
         into the unchanged application and runs the module's tests.
      3. A module that states a version the application does not fit, or
         none, cannot be switched on and the module page says why.
      4. A version tag in the example repository produces a ZIP that,
         unpacked into the modules directory, appears on the module page.
- [ ] 07 Finances: accounts, bookings, categories. Requirements: FIN-01,
      FIN-02, FIN-03, FIN-04, FIN-05, FIN-06, FIN-07, FIN-11, FIN-14.
      Depends on: 14. Finances are built as the core module `finance` in
      `core-modules/`; MOD-13, MOD-17 and MOD-18 hold for it without a
      step of its own.
      Success criteria:
      1. Accounts of all three kinds exist with area and opening balance.
      2. A booking is entered, split across two areas and categorised.
      3. A transfer between two accounts changes both balances and no
         income or expense.
- [ ] 08 Finances: receipts, year closing, change log. Requirements: FIN-08,
      FIN-09, FIN-10, FIN-12, FIN-13, FIN-15. Depends on: 07.
      Success criteria:
      1. A receipt is attached to a booking and opened again.
      2. The list of bookings without receipt shrinks accordingly.
      3. After closing a year its bookings cannot be changed, and the
         change log shows what was changed before.
- [ ] 09 Import of account exports. Requirements: IMP-01, IMP-02, IMP-03, IMP-04, IMP-05, IMP-06, IMP-07, IMP-08, IMP-12.
      Depends on: 07.
      Success criteria:
      1. A bank export and a PayPal export are previewed and imported.
      2. Importing the same file again adds nothing.
      3. The computed balance matches the closing balance of the file, where the file states one.
      Before the phase starts, `samples/private/` must hold a real CAMT
      V8 ZIP (camt.052 or camt.053) of a bank account and a PayPal activity download (CSV); if
      one is missing, the phase is not started and the run is set to
      `BLOCKED` with that reason, so the user is asked for them.
- [ ] 10 Income surplus statement. Requirements: EUR-01, EUR-02, EUR-03, EUR-04, EUR-05, EUR-06, EUR-07, EUR-08.
      Depends on: 08, 09.
      Success criteria:
      1. The statement is shown for the club as a whole and per event.
      2. A click on a number leads to its bookings and receipts.
      3. PDF and table file can be downloaded.
- [ ] 11 Backup, release and finish. Requirements: OPS-05, OPS-06, REL-02,
      UI-02, UI-04. Depends on: 10, 06.
      Success criteria:
      1. A backup restored into a fresh installation shows the same data.
      2. A version tag produces the Docker image and the release archive.
      3. Every page works on a phone.

## Later

- Self-service for members; fee reminder
- FinTS (an extension in a repository of its own) and PayPal connection; further import formats
- Login as a core module; its providers (OIDC, LDAP, SAML, later SCIM) as modules in repositories of their own
- Inventory with QR labels, password manager, website builder: each a module in a repository of its own
- Operation on shared hosting without a command line
