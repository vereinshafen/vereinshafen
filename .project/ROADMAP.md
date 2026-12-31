# ROADMAP: Vereinshafen

<!-- Every layer is a milestone. In layer 1 the work stops after phase 01 and
     again after phases 02 and 03, then after each layer, so the user reads the code
     and gives feedback; the next phase starts only when the user says so. In
     every pause the user gets the files in reading order, one sentence each,
     and how to see the result in the browser. -->

## Milestone 1: Foundation

There is no login before layer 2. Until then the application answers on this
machine only (127.0.0.1).

- [x] 01 Skeleton and trial of the modules (MOD-13, MOD-15, OPS-01, OPS-02, REL-01, REL-02, SEC-01, SEC-06, UI-01, UI-02)
- [x] F1 Feedback on phase 01: names and folders, code style, simpler tests, (MOD-27, OPS-14, UI-18, UI-19)
- [x] 02 Module page (HOST-01, HOST-02, MOD-01, MOD-02, MOD-03, MOD-05, MOD-10, MOD-14, UI-21)
- [x] 03 What a module can add (MOD-07, MOD-08, MOD-09, MOD-11, OPS-03, OPS-13)
- [ ] 04 Direct mail, and settings of the core and the modules.
      Requirements: MAIL-01, MAIL-02, MAIL-03, MAIL-04, MOD-29. Depends on: 03.
      Success criteria:
      1. The SMTP settings are saved and a test mail arrives.
      2. With a wrong server the page says in one sentence that the mail was
         not sent.
      3. A module keeps a setting of its own and reads it again.
      Wishes of the user: `Settings` lies in `src/Settings/` and has `get(name)`
      and `set(name, value)`, text values, names starting with the id of the
      module, table `setting`; the mail settings use it too. `Mailer` lies in
      `src/Mail/`, `MailResult` in `src/Mail/Model/`. Both services are ordinary
      classes without an interface and as small as possible; the developer
      handbook describes them with a short example each.

Beside it, after 04: the project `module-example`
(`decisions/example-module.md`). The layer is finished when both are.

## Later

Rough, planned when the layer before is finished. The requirements of each are
in REQUIREMENTS.md.

- Milestone 2, users: setup page, login and passwords, areas, roles and rights,
  user administration. Closes the pages of layer 1 to all but the administrator.
- Milestone 3, interface: lists with search, sorting and paging; dashboard with
  sections; submenus, messages and forms in one form.
- Milestone 4, club data: statuses, ranks with their fee, ways of paying.
- Milestone 5, members: administration, membership periods, custom fields,
  export, access for members, "Meine Daten".
- Milestone 6, finances: accounts, bookings, splitting, transfers, receipts
  with the file storage for the core and the modules, then the import of bank exports.
- Milestone 7, mass mail: the queue, then the mass mail.
- After this version: `decisions/later-requirements.md`
