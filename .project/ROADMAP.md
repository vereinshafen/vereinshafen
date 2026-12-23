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
- [x] 09 Import of account exports (IMP-01, IMP-02, IMP-03, IMP-04, IMP-05, IMP-06, IMP-07, IMP-08, IMP-12)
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

- [ ] 38 Security keys and passkeys as a second factor. Requirements:
      IAM-20, IAM-22, IAM-23.
      Depends on: 37.
      Success criteria:
      1. Over HTTPS an account registers two keys with names, logs in
         with either and removes one; over plain HTTP the keys are not
         offered and the authenticator app still works.
      2. A passkey synced between devices (signature counter 0) logs
         in.
      3. An account with a key and no authenticator app logs in, and
         the update page in the browser accepts the administrator's key.
      4. The rules of the authenticator app hold for keys: adding and
         removing a key asks for the password again and sends the mail
         (IAM-12); an account whose first factor is a key sees its ten
         recovery codes before the key is registered, and one of them
         logs it in (IAM-17); the last factor, a key, cannot be removed
         while a role requires one (IAM-18).
      Research first: the end-to-end tests reach the installation as
      `http://vereinshafen.test:8080`, which no browser treats as
      secure. The tests of the keys reach it over HTTPS, through a
      service with a throwaway certificate in the Compose projects of
      the key tests, the web space of the update page included, against
      an installation whose `APP_URL` is the HTTPS address; every other
      test stays on the address it has. The researcher names that
      service, and an experiment shows that the browser of the tests
      accepts its certificate. Then: an experiment shows that the Playwright version
      in use offers a virtual authenticator whose keys work with the
      browser's own WebAuthn functions; if not in every browser, the
      test runs in Chromium only. The same experiment shows in which
      browsers the key dialog may open without a click for an account
      with keys only; where it may not, the button is the way.
      Documentation that changes: the user guide (security keys and
      passkeys, which browsers and devices), the operation guide (HTTPS
      and the address of the installation: a changed host name ends
      registered keys).

- [ ] 41 Balances per account on the statement, a right of its own for
      the mass mail settings, no import into a cash box. Requirements:
      EUR-09, MASS-10, IMP-14.
      Depends on: 38.
      Success criteria:
      1. For a period the statement lists every account of the selected
         areas with opening balance, income, expenses, transfers and
         closing balance; opening balance plus income minus expenses
         plus and minus transfers gives the closing balance, which is
         the balance the account shows for that day; the PDF and the
         table file carry the same lines.
      2. An account whose role carries only the right to send mass
         mails does not see the settings of the period and is refused
         on their page; with the right "Massenmail einstellen", which
         the role form offers, it changes the period.
      3. An import into a cash box is refused with a message and saves
         nothing.
      Documentation that changes: the user guide (the statement, the
      list of rights, the settings of mass mails).

- [ ] 39 An automatic scanner against the running installation, and
      an analysis that follows input through the code. Requirements:
      SEC-05, SEC-06, SEC-07, SEC-08, SEC-09.
      Depends on: 41.
      Success criteria:
      1. One command starts a fresh installation, logs the scanner in
         as the administrator and as a member, lets it visit every page
         each of them reaches and attack them, and ends with a
         report; a run in which the login failed or fewer pages were
         found than the minimum committed with the scan plan fails.
      2. A planted finding of medium risk makes the run fail; an
         accepted one with its reason in the committed list does not.
      3. The weekly workflow runs it on PostgreSQL; the release
         workflow needs it on PostgreSQL and MariaDB.
      4. Every finding of the first run, of the scanner and of the
         analysis, is fixed with a test, or accepted with a reason, or
         is an open decision for the user.
      5. The build fails on a planted flow of request input into a
         database query written by hand, and the CodeQL workflow, which
         runs on `wcc/milestone-*`, on `main` and every week, fails on
         a planted finding in a workflow or a script; both pass without
         the planted part.
      Research first: nothing of the scanner was tried yet. The
      researcher also says how a CodeQL run fails on a finding (it
      reports alerts and does not fail by itself). An
      experiment shows the scripted login with the installation's
      forgery protection, the pages fed in from a walk with Playwright
      through the scanner's proxy, and how long a run takes (start with
      a limit of 120 minutes). For the analysis the researcher compares
      Psalm's taint analysis and Semgrep for PHP 8.5 and Symfony 7.4
      (how well they know the framework's sources and sinks, how many
      false findings, the licence of the rules, running beside PHPStan);
      nothing is chosen yet.
      Documentation that changes: the developer guide (running the
      scanner, reading the report, accepting a finding, the list of
      addresses left out), `SECURITY.md` where it says how the project
      is checked.

- [ ] 40 Messages of refused input as translation keys, the practice
      for modules. Requirements: MOD-30.
      Depends on: 39.
      Success criteria:
      1. A form of a module that passes such a key in the module's own
         translation domain shows the German text of the module's
         translation file on the page, and the application's check for
         missing German texts passes for that page without an
         exception.
      2. The developer handbook says under "Befehle, Übersetzungen,
         Texte" that a module hands the messages of refused input to
         the forms this way, with a short example of its own; the
         sentence that recommends finished texts is gone, and no other
         place of the handbook says otherwise.
      Research first: nothing shows yet that a key passed as the
      message of a refused input is translated at all: no domain is set
      for the validation, there is no translation file for its default
      domain, and the form row prints the message as it is. Find out
      what the page shows for a key of the core (the upload form of the
      module page passes `module.upload.missing`) and for a key in the
      domain of a module of the tests. What is missing for both is
      added in this phase (an addition, nothing existing changes), and
      a key of the core that reaches the page untranslated is fixed
      with a test; if it is not possible without changing what modules
      already use, it is an open decision.
      Other project: the example module follows in its own repository
      (UI-03 there, not scheduled yet); until then the handbook shows
      the practice with its own example and does not point to files of
      the example module for it.
      Documentation that changes: the developer handbook
      (`docs/dev/modules.md`; there also the table "Wo im Beispielmodul",
      which gets a row for every example the example module has added
      by then, and in `docs/dev/index.md` the list under
      "Modul-Schnittstelle", which leaves out settings cards, file
      storage, import formats and other servers).

Before the release of milestone 1, not a phase of this roadmap: the demo
club. It is a module of its own (public repository
`vereinshafen/module-demo`) with planning documents and a roadmap of its
own in its repository: it fills an installation with example data, has
fixed logins, blocks harmful actions, sends no mail and is reset every
night. It is created and built after phase 33, once the repositories sit
side by side in the local folder `vereinshafen-dev`. Phase 32 built what
the application itself needed for it; what the module still finds missing
in the module interface comes back here as a change.

## Later

- Fee reminder
- FinTS (an extension in a repository of its own) and PayPal connection; further import formats
- The login providers (OIDC, LDAP, SAML, later SCIM) as modules in repositories of their own; roles passed as groups; a default role for all members
- Inventory with QR labels, password manager, website builder: each a module in a repository of its own
