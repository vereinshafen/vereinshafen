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
- [x] 12 Core modules and members rework (MOD-13, MOD-17, MOD-18, MEM-09, MEM-10, MEM-11, MEM-12)
- [x] 13 Mail and mass mail rework (MAIL-04, MAIL-05, MAIL-06, MAIL-07, MAIL-08, MASS-06, MASS-07, MASS-08)
- [x] 14 Example module in a repository of its own (MOD-14, MOD-15, MOD-19)
- [ ] 15 Dashboard, and hints on missing required values. Requirements:
      UI-05, MEM-13, MEM-14, MASS-09. Depends on: 12, 13.
      Builds the dashboard of the agreed mockup as far as members and
      mass mail fill it; the finance parts follow in phases 07, 08 and
      09. Adds to what phase 12 built: a field that becomes required
      leaves existing members as they are, and they are pointed out.
      Success criteria:
      1. The dashboard greets the user and shows the members card with
         the numbers of members, active members, members without an
         e-mail address and members lacking a required value.
      2. After a custom field is made required, the member list shows a
         banner with the number of members without a value and a mark at
         each of them; the banner and the hint on the dashboard open the
         list filtered to them.
      3. The dashboard lists the latest mass mails with their state.
      4. An account without the right for members sees neither the
         members card nor the mass mails.
- [ ] 07 Finances: accounts, bookings, categories. Requirements: FIN-01,
      FIN-02, FIN-03, FIN-04, FIN-05, FIN-06, FIN-07, FIN-11, FIN-14,
      FIN-16. Depends on: 14, 15. Finances are built as the core module `finance` in
      `core-modules/`; MOD-13, MOD-17 and MOD-18 hold for it without a
      step of its own.
      Success criteria:
      1. Accounts of all three kinds exist with area and opening balance.
      2. A booking is entered, split across two areas and categorised.
      3. A transfer between two accounts changes both balances and no
         income or expense.
      4. The dashboard shows the balances of all accounts and their sum.
- [ ] 08 Finances: receipts, year closing, change log. Requirements: FIN-08,
      FIN-09, FIN-10, FIN-12, FIN-13, FIN-15, FIN-17. Depends on: 07.
      Success criteria:
      1. A receipt is attached to a booking and opened again.
      2. The list of bookings without receipt shrinks accordingly, and so
         does the number on its dashboard card.
      3. After closing a year its bookings cannot be changed, and the
         change log shows what was changed before.
- [ ] 09 Import of account exports. Requirements: IMP-01, IMP-02, IMP-03, IMP-04, IMP-05, IMP-06, IMP-07, IMP-08, IMP-12, IMP-13.
      Depends on: 07.
      Success criteria:
      1. A bank export and a PayPal export are previewed and imported.
      2. Importing the same file again adds nothing.
      3. The computed balance matches the closing balance of the file, where the file states one.
      4. The dashboard names the last import with its account and the
         number of new bookings.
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
