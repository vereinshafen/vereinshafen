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
- [x] 08 Finances (FIN-08, FIN-09, FIN-10, FIN-12, FIN-13, FIN-15, FIN-17)
- [x] 09 Import of account exports (IMP-01, IMP-02, IMP-03, IMP-04, IMP-05, IMP-06, IMP-07, IMP-08, IMP-12, IMP-13)
- [x] 10 Income surplus statement (EUR-01, EUR-02, EUR-03, EUR-04, EUR-05, EUR-06, EUR-07, EUR-08)
- [x] F3 Feedback fixes (FIN-18)
- [x] 16 Member login (IAM-01, IAM-03, IAM-04, IAM-05, IAM-06, IAM-07, IAM-08, IAM-09, IAM-10, IAM-14, MEM-15, ROLE-06)
- [x] 17 Administration through roles (ROLE-07, ROLE-08)
- [x] 18 Self-service (SELF-01, SELF-02, SELF-03, SELF-04, MEM-16)
- [x] 19 Shared hosting (HOST-01, HOST-02, HOST-03, HOST-10)
- [x] 20 Shared hosting (HOST-04, HOST-05, HOST-06, HOST-07, HOST-08, HOST-09, HOST-13, HOST-14, OPS-05, OPS-06, AUTH-05)
- [x] 21 Organisation and homepage (REL-03, REL-04, REL-05)
- [x] 22 Logo, banner and READMEs (REL-06, REL-07, REL-08, UI-06)
- [x] 23 Homepage in light and dark (REL-10)
- [ ] 24 Module updates without a click. Requirements: MOD-20, MOD-21,
      MOD-22, MOD-23, MOD-24.
      Depends on: 14, 20.
      Success criteria:
      1. A running module replaced by a newer version stops at once and
         runs again in the new version after the next request, without
         anybody opening the module page.
      2. A module replaced while its copy is still running fails once,
         is shown as faulty, and runs by itself after the copy is done.
      3. A take-over that fails leaves the module not running and faulty,
         and the administrator has a mail about it.
      4. The release 1.0.0 of the example repository is published anew
         by a workflow that sets the module's version from the tag.
      Documentation that changes: the operator guide on modules (replacing
      a module, the module page) and the developer guide on the module
      format and the module repository.
- [ ] 25 Module upload and uninstall. Requirements: HOST-12, HOST-15,
      MOD-25.
      Depends on: 24.
      Success criteria:
      1. The ZIP of the example module's release, uploaded on the module
         page, appears switched off and can be switched on.
      2. Uploading a changed version of a running module replaces it, and
         it runs in the new version without a further step.
      3. An archive that is no module is refused and changes nothing.
      4. An uninstalled module has no tables and no folder left and can
         be uploaded and switched on again, starting empty.
      Documentation that changes: the operator guide on modules (adding,
      replacing and removing a module) and the user guide where it names
      the module page.
- [ ] 11 Release and finish. Requirements: REL-02, REL-09, UI-02, UI-04,
      HOST-11.
      Depends on: 10, 06, 17, 18, 20, 21, 22, 23, 24, 25.
      Success criteria:
      1. A version tag produces the Docker image and the release archive.
      2. Every page works on a phone.
      3. The guide for the check on the user's Hetzner Webhosting exists
         (installation, a mail, an update).

## Later

- Fee reminder
- FinTS (an extension in a repository of its own) and PayPal connection; further import formats
- The login providers (OIDC, LDAP, SAML, later SCIM) as modules in repositories of their own; roles passed as groups; a second factor; a default role for all members
- Inventory with QR labels, password manager, website builder: each a module in a repository of its own
