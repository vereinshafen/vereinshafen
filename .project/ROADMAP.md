# ROADMAP: Vereinshafen

<!-- A milestone is a version: it ends with all end-to-end tests and a tag.
     A phase is a slice of it that runs and can be checked.
     /wcc:project inserts feedback phases (F1, ...) for reported bugs,
     backlog phases (B1, ...) for backlog items the user takes in, and further milestones before "Later".
     A finished phase shrinks to one line. -->

## Milestone 1: first version (core, members, finances with statement)

- [ ] 01 Walking skeleton: installation, setup and login, including the
      test harness against the real environment (Docker, PostgreSQL and MariaDB,
      a real browser) and the CI.
      Requirements: OPS-01, OPS-02, OPS-03, OPS-08, AUTH-01, AUTH-03, UI-01,
      REL-01.
      Success criteria:
      1. `docker compose up` on a fresh machine leads to the setup page.
      2. The administrator account is created once and logs in and out.
      3. The browser tests run locally against the started installation.
- [ ] 02 Core: areas, roles and rights. Requirements: AUTH-02, AUTH-04,
      OPS-04, ROLE-01, ROLE-02, ROLE-03, ROLE-04, ROLE-05, UI-03. Depends on: 01.
      Success criteria:
      1. The administrator manages areas and roles in the interface.
      2. A command on the server resets the administrator password.
      3. Tests show that an account without the right for an area is refused.
- [ ] 03 Module system and example module. Requirements: MOD-01, MOD-02, MOD-03, MOD-04, MOD-05, MOD-06, MOD-08, MOD-09, MOD-10.
      Depends on: 02.
      Success criteria:
      1. The example module is installed, appears in the module list and
         can be switched on and off.
      2. Switched on, its page, menu entry and right are there; switched
         off, they are gone.
      3. A deliberately broken module is shown as faulty and everything
         else keeps working.
      The example module uses the extension points that exist at this
      point; phase 06 completes it.
- [ ] 04 Mail and background work. Requirements: MAIL-01, MAIL-02, MAIL-03, OPS-07.
      Depends on: 03.
      Success criteria:
      1. A test mail arrives after entering the SMTP settings.
      2. A template is edited and used by the next mail.
      3. A failed mail is listed and can be sent again.
- [ ] 05 Members. Requirements: MEM-01, MEM-02, MEM-03, MEM-04, MEM-05, MEM-06, MEM-07, MEM-08. Depends on: 03.
      Success criteria:
      1. Members are created with status, rank and custom fields.
      2. The list is searched, filtered and exported.
- [ ] 06 Mass mail and the complete example module. Requirements: MASS-01, MASS-02, MASS-03, MASS-04, MASS-05, MOD-07. Depends on: 04, 05.
      Success criteria:
      1. A mail to a selection shows its recipients before sending.
      2. Every test member receives it exactly once, personally addressed.
      3. The sent mail is kept with its delivery state.
      4. The example module shows every extension point, including a mail
         template, a scheduled task and a field in the member form.
- [ ] 07 Finances: accounts, bookings, categories. Requirements: FIN-01,
      FIN-02, FIN-03, FIN-04, FIN-05, FIN-06, FIN-07, FIN-11, FIN-14.
      Depends on: 03.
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
      3. The computed balance matches the closing balance of the file.
      Before the phase starts, `samples/private/` must hold a real CAMT
      V8 ZIP of a bank account and a PayPal activity download (CSV); if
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
- FinTS and PayPal connection; further import formats
- Login module (OIDC, LDAP, later SCIM)
- Inventory with QR labels
- Password manager
- Website builder
