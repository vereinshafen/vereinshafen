# ROADMAP: Vereinshafen

<!-- A milestone is a version: it ends with all end-to-end tests and a tag.
     A phase is a slice of it that runs and can be checked.
     /wcc:project inserts feedback phases (F1, ...) for reported bugs,
     backlog phases (B1, ...) for backlog items the user takes in, and further milestones before "Later".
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
- [x] 09 Import of account exports (IMP-01, IMP-02, IMP-03, IMP-04, IMP-05, IMP-06, IMP-07, IMP-08, IMP-12)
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
- [x] 24 Module updates without a click (MOD-20, MOD-21, MOD-22, MOD-23, MOD-24)
- [x] 25 Module upload and uninstall (HOST-12, HOST-15, MOD-25)
- [x] 11 Release and finish (REL-02, REL-09, UI-02, UI-04, HOST-11)
- [x] F4 Feedback fixes
- [x] B2 Backlog
- [x] 26 README for clubs (REL-11)
- [x] 27 Login by e-mail and a ready start (AUTH-01, OPS-02, OPS-09)
- [ ] 28 Submenus, back links and calendar in date fields. Requirements:
      UI-07, UI-08, UI-10.
      Depends on: 27.
      Success criteria:
      1. Under "Finanzen" the menu on the left opens the pages
         "Auswertung", "Jahresabschluss", "Kategorien", "Konten" and
         "Import", marks the current one, and the same holds for every
         module with more than one page.
      2. Page headers hold only actions such as "Buchung anlegen".
      3. A date field opens a calendar and takes a typed date.
      4. "Buchung bearbeiten" and every other form and detail page show
         a link back to the page they belong to above the title.
      Documentation that changes: the user guide where it describes the
      way to a page, the developer guide on menu entries of a module, and
      the screenshots of the README.
- [ ] 29 Dashboard of widgets. Requirements: UI-09, IMP-13.
      Depends on: 28.
      Success criteria:
      1. A fresh account sees the default widgets of all modules it has
         rights for.
      2. An account removes a widget, adds one that is not in a default
         set, moves another, and finds the dashboard the same way after
         logging in again; another account sees its own arrangement.
      3. A module brings several widgets, of which only those of its
         default set show by themselves.
      4. The import card is gone from the dashboard, and the bookings
         page names the last import with a link to a new one.
      Documentation that changes: the user guide on the dashboard and on
      the import, and the developer guide on dashboard widgets of a
      module (it replaces the dashboard slots).
- [ ] 30 Further dashboard widgets. Requirements: FIN-19, FIN-20, MAIL-09,
      MAIL-10, IAM-15.
      Depends on: 29.
      Success criteria:
      1. The selection of the dashboard offers "Letzte Buchungen",
         "Einnahmen und Ausgaben im Jahr", "Fehlgeschlagene Mails",
         "Wartende Mails" and "Offene Einladungen", each only to an
         account with the right for what it shows.
      2. None of them shows before an account adds it, and each shows
         real figures and leads to its list or page.
      Documentation that changes: the user guide on the dashboard.

- [ ] 31 Mass change of bookings. Requirements: FIN-21, FIN-22, FIN-23.
      Depends on: 28.
      Success criteria:
      1. In the bookings list, also when it is searched or filtered to
         the bookings without a category, rows are ticked one by one or
         all on the page, and one click takes all bookings that match
         the current search and filter instead; the bookings page of
         the statement has no ticks.
      2. The ticked bookings get a category, an area or both in one
         step, and the log of each booking shows the change.
      3. Split bookings, transfers, bookings of a closed year and
         bookings the account may not change stay as they are, and the
         message names how many were changed and how many were left out
         for which reason.
      Documentation that changes: the user guide on bookings, and the
      developer guide on lists (selection and bulk action).
- [ ] 32 Places for a module on the login page and above every page,
      and developing a module from its own folder. Requirements: MOD-26,
      MOD-27, MOD-28.
      Depends on: 28.
      Success criteria:
      1. A module puts a block below the form of the login page; without
         such a module the login page is as before.
      2. A module puts a notice above every page, the login page
         included; without such a module nothing shows.
      3. With the module's folder lying beside the application, the
         commands of the developer guide run the module's tests and
         start a local installation in which an edited template of the
         module shows after a reload, without copying the folder.
      Documentation that changes: the developer guide on modules: the
      two new slots; as what a module may rely on, how it refuses an
      action of the core by its route, replaces the mail delivery and
      writes data as the administrator from a server command; and a
      chapter on the working folder (the application, the homepage and
      every module as folders side by side, each with its own
      repository and planning) and on developing a module from its
      folder, which replaces the copying described today.

- [ ] 33 Security review before the release. Requirements: SEC-01,
      SEC-02, SEC-03, SEC-04.
      Depends on: 30, 31, 32.
      Success criteria:
      1. The developer guide holds the review: what was looked at and
         every fixed finding with its consequence; each finding is fixed
         with a test, or is an open decision for the user that names no
         details in a committed file until it is fixed.
      2. The build and the release stop on a library with a known
         vulnerability, the check also runs weekly, and the repository
         has GitHub's update proposals configured.
      3. `SECURITY.md` names GitHub's private vulnerability reporting as
         the way to report and the versions that get fixes; the
         operation guide has the page on running an installation safely.
      Documentation that changes: the operation guide (the new page),
      the developer guide (the review, the security checks of the build,
      the list of copied libraries), and `SECURITY.md` in the
      repository.

## Later

- Fee reminder
- FinTS (an extension in a repository of its own) and PayPal connection; further import formats
- The login providers (OIDC, LDAP, SAML, later SCIM) as modules in repositories of their own; roles passed as groups; a second factor; a default role for all members
- Inventory with QR labels, password manager, website builder: each a module in a repository of its own
