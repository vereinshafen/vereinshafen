# ROADMAP: Vereinshafen

<!-- A milestone is a version: it ends with all end-to-end tests and a tag.
     A phase is a slice of it that runs and can be checked.
     /wcc:project inserts feedback phases (F1, ...) for reported bugs,
     backlog phases (B1, ...) for backlog items the user takes in, tooling phases (T1, ...) for work on the development environment, need phases (N1, ...) for what another project needs from this one, and further milestones before "Later".
     A finished phase shrinks to one line. -->

## Milestone 1: first version (core, members, finances with statement, member login, shared hosting)

- [x] 01 Walking skeleton (OPS-01, OPS-03, OPS-08, AUTH-03, UI-01, REL-01)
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
- [x] 08 Finances (FIN-08, FIN-09, FIN-10, FIN-12, FIN-13, FIN-15, FIN-17)
- [x] 09 Import of account exports (IMP-01, IMP-03, IMP-04, IMP-05, IMP-06, IMP-07, IMP-08, IMP-12)
- [x] 10 Income surplus statement (EUR-01, EUR-02, EUR-03, EUR-04, EUR-05, EUR-06, EUR-07, EUR-08)
- [x] F3 Feedback fixes (FIN-18)
- [x] 16 Member login (IAM-03, IAM-04, IAM-05, IAM-06, IAM-07, IAM-08, IAM-09, IAM-10, IAM-14, MEM-15, ROLE-06)
- [x] 17 Administration through roles (ROLE-07)
- [x] 18 Self-service (SELF-01, SELF-02, SELF-03, SELF-04, MEM-16)
- [x] 19 Shared hosting (HOST-01, HOST-02, HOST-03, HOST-10)
- [x] 20 Shared hosting (HOST-04, HOST-05, HOST-06, HOST-07, HOST-08, HOST-09, HOST-13, HOST-14, OPS-05, OPS-06)
- [x] 21 Organisation and homepage (REL-03, REL-04, REL-05)
- [x] 22 Logo, banner and READMEs (REL-06, REL-07, REL-08, UI-06)
- [x] 23 Homepage in light and dark (REL-10)
- [x] 24 Module updates without a click (MOD-20, MOD-21, MOD-22, MOD-23, MOD-24)
- [x] 25 Module upload and uninstall (HOST-12, HOST-15, MOD-25)
- [x] 11 Release and finish (REL-02, REL-09, UI-02, UI-04, HOST-11)
- [x] F4 Feedback fixes
- [x] B2 Backlog
- [x] 26 README for clubs (REL-11)
- [x] 27 Login by e-mail and a ready start (AUTH-01, OPS-02, OPS-09)
- [x] 28 Submenus, back links and calendar in date fields (UI-07, UI-08, UI-10)
- [x] 29 Dashboard of widgets (UI-09, IMP-13)
- [x] 30 Further dashboard widgets (FIN-19, FIN-20, MAIL-09, MAIL-10, IAM-15)

- [x] 31 Mass change of bookings (FIN-21, FIN-22, FIN-23)
- [x] 32 Places for a module on the login page and above every page, (MOD-26, MOD-27, MOD-28)

- [x] 34 Formatted mails with a frame, a preview and test mails (MAIL-11, MAIL-12, MAIL-13, MAIL-14, MAIL-15, MAIL-16, MAIL-17)

- [x] 33 Security review before the release (SEC-01, SEC-02, SEC-03, SEC-04, REL-12, MEM-17, MAIL-18, MOD-29)

- [x] F5 Feedback fixes
- [x] 35 Roles ready after the setup, and deleting roles (ROLE-09, ROLE-10)

- [x] F6 Feedback fixes
- [x] 36 The first member in the setup, and no switch for the login of (OPS-10, IAM-01, AUTH-05, ROLE-08)

- [x] 37 A second factor at login (IAM-12, IAM-16, IAM-17, IAM-18, IAM-19, IAM-21)

- [x] 38 Security keys and passkeys as a second factor (IAM-20, IAM-22, IAM-23)

- [x] 41 Balances per account on the statement, a right of its own for (EUR-09, MASS-10, IMP-14)

- [x] 40 Messages of refused input as translation keys, the practice (MOD-30)
- [x] B3 Backlog
- [x] 42 Security the core enforces, also for a careless module (SEC-05, SEC-06, SEC-07, SEC-09, SEC-10, SEC-11, SEC-17)
- [x] 43 Areas, sessions and the checks of the build against injected code (SEC-08, SEC-12, SEC-13, SEC-14, SEC-15, SEC-16, SEC-18)
- [x] 44 A cut backup is refused whole, and the preview of an upload follows the booking right (OPS-11, SEC-19)
- [x] T1 Tooling
- [x] 46 Who acts (SEC-20, SEC-21, SEC-22)
- [x] 47 The services of the core check rights and input themselves (SEC-23, SEC-24)
- [x] 48 The services of members and login check rights and input themselves (SEC-25, SEC-26)
- [x] 49 The services of finances and mass mail check rights and input themselves (SEC-27, SEC-28, SEC-29)
- [x] 45 Services for modules in the developer handbook (DOC-10, DOC-11)
- [ ] 50 Account kinds from modules.
      Requirements: FIN-24, FIN-25, IMP-15. Depends on: 45.
      Affects: docs/dev/modules.md (a section on account kinds, the
      table "Wo im Beispielmodul", `fits()` of an import format),
      docs/dev/index.md (the finance module), docs/user/index.md (an
      account of an unknown kind).
      Success criteria:
      1. A module that brings an account kind makes it appear in the
         account form; an account of it is listed with the name of the
         kind and its own name for the identifier field.
      2. With that module switched off, the account and its bookings stay
         visible as "Unbekannte Kontoart", and the import is refused for
         it.
      3. An import format of a module that fits the kind of a module is
         accepted for such an account and refused for others.
      4. Bank account, cash box and, until phase 51, PayPal account work
         as before, on the same stored data.
- [ ] 51 PayPal leaves the core.
      Requirements: IMP-16. Depends on: 50.
      Affects: docs/user/index.md (accounts, import), docs/dev/index.md,
      docs/dev/modules.md, docs/dev/security-review.md, README.md: none
      of them names PayPal as a part of the application any more; the user
      guide and README.md point to the PayPal module.
      Success criteria:
      1. A fresh installation offers bank account and cash box only, and
         the import names camt files only.
      2. A PayPal activity file is refused as an unknown format.
      3. An account stored with the kind `paypal` is shown as
         "Unbekannte Kontoart" until the PayPal module is switched on.
      4. The application no longer ships the CSV library.

## Later

- Fee reminder
- FinTS (an extension in a repository of its own); further import formats. The retrieval through the PayPal interface belongs to the module `module-finance-paypal`
- The login providers (OIDC, LDAP, SAML, later SCIM) as modules in repositories of their own; roles passed as groups; a default role for all members
- Inventory with QR labels, password manager, website builder: each a module in a repository of its own
