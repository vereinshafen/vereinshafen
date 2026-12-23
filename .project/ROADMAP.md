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

- [ ] 33 Security review before the release. Requirements: SEC-01,
      SEC-02, SEC-03, SEC-04, REL-12, MEM-17, MAIL-18, MOD-29.
      Depends on: 30, 31, 32, 34.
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
      4. `THIRD-PARTY.md` lists every shipped library of others with
         version and licence, the build fails when it is out of date,
         and a release package holds it and the licence texts.
      5. The user's answers to the four findings that waited are built:
         the old address is told when someone else changes a member's
         address, the text of a mail with a login link is never shown,
         every page runs only scripts of the installation and a module
         names the other servers it loads from, and the page on running
         an installation safely says to finish the setup before the
         address is known to others.
      Documentation that changes: the operation guide (the new page),
      the developer guide (the review, the security checks of the build,
      the list of copied libraries, the command that makes
      `THIRD-PARTY.md`; the script rules for module templates and the
      entry for other servers), the user guide (changing a member's
      address, the rights to edit members and to manage mail, the mail
      list, the module page), `SECURITY.md` and `THIRD-PARTY.md` in the
      repository.

- [ ] 35 Roles ready after the setup, and deleting roles. Requirements: ROLE-09, ROLE-10.
      Depends on: 33.
      Success criteria:
      1. A fresh installation shows the roles "Vorstand", "Finanzprüfer"
         and "Mitglied" on the roles page right after the setup, with the
         rights ROLE-09 names, and no member holds one.
      2. With the switch "member login" on, a member given "Mitglied"
         can log in and sees the own data and nothing else; given
         "Finanzprüfer" as well, the member sees the finances of every
         area and changes nothing; "Finanzprüfer" alone does not let
         anyone log in, "Vorstand" alone does.
      3. An installation set up before, or restored from a backup, gets
         no role added.
      4. A role is deleted on the roles page after a confirmation that
         names how many members hold it; afterwards nobody holds it and
         no other role offers it for granting.
      Documentation that changes: the user guide (first steps after the
      setup, roles and rights), the operation guide where it describes
      what the setup creates.

- [ ] 36 The first member in the setup, and no switch for the login of
      members. Requirements: OPS-10, IAM-01, AUTH-05, ROLE-08.
      Depends on: 35.
      Success criteria:
      1. The setup has a second page "Erstes Mitglied"; filled in, that
         member logs in right after the setup with the password typed
         there and holds the roles "Mitglied" and "Vorstand"; skipped,
         the setup ends as before; leaving after the first page stores
         nothing.
      2. The switch "member login" is gone from the settings page; a
         member with a role that holds "may log in" logs in, one without
         does not, and nothing else decides it.
      3. The guides describe the administrator as the account for the
         installation and for emergencies, and say that the daily work
         is done as a member.
      Documentation that changes: the user guide (first steps, logging
      in, roles and rights, the settings page), the operation guide (the
      setup, the administrator as the emergency account), the developer
      guide where it names the switch.

- [ ] 37 A second factor at login: authenticator app, recovery codes and
      the rule per role. Requirements: IAM-12, IAM-16, IAM-17, IAM-18,
      IAM-19, IAM-21.
      Depends on: 36.
      Success criteria:
      1. An account sets up an authenticator app and is asked for a code
         at every login after the password; before the code no page of
         the application answers, Live Components included.
      2. A recovery code lets the account in once; a member whose
         factor was reset logs in with the password alone again.
      3. A member holding a role that requires a second factor and
         having none lands on the set-up after the password and
         nowhere else.
      4. The administrator's factor is removed by the server command;
         no file does it, and the update page in the browser asks the
         administrator for the code.
      Research first: the three libraries are new (SPEC.md, "Second
      factor"); the PHP extensions `xmlwriter` and `openssl` join the
      checks of the installer.
      Documentation that changes: the user guide (logging in, the page
      for the second factor, roles and rights, a lost device), the
      operation guide (requirements of the server, the administrator
      and the recovery codes, the server command; no way around the
      factor without the command line is described), `THIRD-PARTY.md`.

- [ ] 38 Security keys and passkeys as a second factor. Requirements:
      IAM-20, IAM-22.
      Depends on: 37.
      Success criteria:
      1. Over HTTPS an account registers two keys with names, logs in
         with either and removes one; over plain HTTP the keys are not
         offered and the authenticator app still works.
      2. A passkey synced between devices (signature counter 0) logs
         in.
      3. An account with a key and no authenticator app logs in, and
         the update page in the browser accepts the administrator's key.
      Research first: an experiment shows that the Playwright version
      in use offers a virtual authenticator whose keys work with the
      browser's own WebAuthn functions; if not in every browser, the
      test runs in Chromium only. The same experiment shows in which
      browsers the key dialog may open without a click for an account
      with keys only; where it may not, the button is the way.
      Documentation that changes: the user guide (security keys and
      passkeys, which browsers and devices), the operation guide (HTTPS
      and the address of the installation: a changed host name ends
      registered keys).

- [ ] 39 An automatic scanner against the running installation.
      Requirements: SEC-05.
      Depends on: 38.
      Success criteria:
      1. One command starts a fresh installation, logs the scanner in,
         lets it visit every page and attack them, and ends with a
         report; a run in which the login failed or too few pages were
         found fails.
      2. A planted finding of medium risk makes the run fail; an
         accepted one with its reason in the committed list does not.
      3. The weekly workflow runs it on PostgreSQL; the release
         workflow needs it on PostgreSQL and MariaDB.
      4. Every finding of the first run is fixed with a test, or
         accepted with a reason, or is an open decision for the user.
      Research first: nothing of the scanner was tried yet. An
      experiment shows the scripted login with the installation's
      forgery protection, the pages fed in from a walk with Playwright
      through the scanner's proxy, and how long a run takes (start with
      a limit of 120 minutes).
      Documentation that changes: the developer guide (running the
      scanner, reading the report, accepting a finding, the list of
      addresses left out), `SECURITY.md` where it says how the project
      is checked.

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
