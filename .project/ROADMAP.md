# ROADMAP: Vereinshafen

<!-- A milestone is a version: it ends with all end-to-end tests and a tag.
     A phase is a slice of it that runs and can be checked.
     /wcc:project inserts feedback phases (F1, ...) for reported bugs,
     backlog phases (B1, ...) for backlog items the user takes in, and further milestones before "Later".
     A finished phase shrinks to one line. -->

## Milestone 1: first version (core, members, finances with statement, member login, shared hosting)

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
- [x] 15 Dashboard, and hints on missing required values (UI-05, MEM-13, MEM-14, MASS-09)
- [x] 07 Finances (FIN-01, FIN-02, FIN-03, FIN-04, FIN-05, FIN-06, FIN-07, FIN-11, FIN-14, FIN-16)
- [x] F2 Feedback fixes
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
- [ ] 16 Member login. Requirements: IAM-01, IAM-03, IAM-04, IAM-05,
      IAM-06, IAM-07, IAM-08, IAM-09, IAM-10, MEM-15, ROLE-06. Depends on: 15.
      Success criteria:
      1. On a member's page a role is granted, and "send invitation" mails
         a link with which the member sets a password and logs in.
      2. A member without further rights sees a greeting and the own menu
         entries only; a member with a finance role works with the finances.
      3. A member who has left, or lost the login right, cannot log in.
      4. "Forgotten password" mails a link that sets a new password.
      5. A second member with an e-mail address already used is refused.
      Changes documented behaviour: the user guide on members (equal
      e-mail address) and on roles (no grant page so far).
- [ ] 17 Administration through roles. Requirements: ROLE-07, ROLE-08.
      Depends on: 16.
      Success criteria:
      1. A member of the board with the fitting roles maintains roles and
         areas, the mail settings, the modules and the two switches.
      2. A holder of a granting role limited to one event grants only the
         roles selected there, and only for that event.
      3. The administrator still reaches everything.
- [ ] 18 Self-service. Requirements: SELF-01, SELF-02, SELF-03, SELF-04,
      MEM-16. Depends on: 16.
      Success criteria:
      1. With "edit own data" on, a member changes the own address and a
         custom field marked for it, and sees rank and fee read-only.
      2. A new e-mail address holds only after the click on the mailed link.
      3. The administrator gets a mail about the change and finds it in the
         log on the member's page.
- [ ] 19 Shared hosting: archive and installation in the browser.
      Requirements: HOST-01, HOST-02, HOST-03, HOST-10. Depends on: 10, 18.
      Success criteria:
      1. The release archive, unpacked into an environment without a
         command line, opens an installation page in the browser.
      2. The page asks for the database access, sets everything up and
         creates the administrator, on MariaDB 11.8.
      3. It works where the web directory cannot be changed, and files
         outside the public folder cannot be fetched.
- [ ] 20 Shared hosting: update, background work and emergencies.
      Requirements: HOST-04, HOST-05, HOST-06, HOST-07, HOST-08, HOST-09,
      HOST-13, HOST-14.
      Depends on: 19.
      Success criteria:
      1. After uploading the files of a new version, the update runs in
         the browser, and an interrupted update continues.
      2. A mass mail is sent by calls of a web address alone.
      3. A file puts the installation into maintenance, switches a module
         off and lets the administrator password be set anew.
      4. A copied module is switched on in the interface and works.
      5. A backup is made and downloaded in the browser, and a fresh
         installation is restored from it in the browser.
- [ ] 11 Backup, release and finish. Requirements: OPS-05, OPS-06, REL-02,
      UI-02, UI-04, HOST-11. Depends on: 10, 06, 17, 18, 20.
      Success criteria:
      1. A backup restored into a fresh installation shows the same data.
      2. A version tag produces the Docker image and the release archive.
      3. Every page works on a phone.
      4. The guide for the check on the user's Hetzner Webhosting exists
         (installation, a mail, an update).

## Later

- Fee reminder
- FinTS (an extension in a repository of its own) and PayPal connection; further import formats
- The login providers (OIDC, LDAP, SAML, later SCIM) as modules in repositories of their own; roles passed as groups; a second factor; a default role for all members
- Inventory with QR labels, password manager, website builder: each a module in a repository of its own
- Uploading a module as an archive in the interface
