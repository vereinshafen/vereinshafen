# ROADMAP: Vereinshafen

<!-- Every layer is a milestone. In layer 1 the work stops after phase 01 and
     again after phase 02, then after each layer, so the user reads the code
     and gives feedback; the next phase starts only when the user says so. In
     every pause the user gets the files in reading order, one sentence each,
     and how to see the result in the browser. -->

## Milestone 1: Foundation

There is no login before layer 2. Until then the application answers on this
machine only (127.0.0.1).

- [x] 01 Skeleton and trial of the modules (MOD-13, MOD-15, OPS-01, OPS-02, REL-01, REL-02, SEC-01, SEC-06, UI-01, UI-02)
- [ ] F1 Feedback on phase 01: names and folders, code style, simpler tests,
      light and dark, a bar at the top.
      Requirements: MOD-27, OPS-14, UI-18, UI-19. Depends on: 01.
      Success criteria:
      1. The page at / is the dashboard with the menu on the left and the bar
         at the top; on a phone only the bar, whose button opens the menu.
      2. The application is light or dark as the device is set.
      3. A folder in `modules/` with a broken `composer.json` does not stop the
         application.
      4. `composer lint` checks the agreed style and names a line longer than
         120 characters.
      After it the work stops, so the user can look at the result.
- [ ] 02 Module page: see, upload, switch on and off.
      Requirements: HOST-01, HOST-02, MOD-01, MOD-02, MOD-03, MOD-05,
      MOD-10, MOD-14, MOD-28. Depends on: F1.
      Success criteria:
      1. A module uploaded as a ZIP appears on the page, is switched on with
         one click and works.
      2. A file that is no usable module is refused with a sentence that says
         why.
      3. With a broken module that stops the application, one server command
         brings it back.
- [ ] 03 What a module can add: menu, page slots, scheduled tasks and
      settings.
      Requirements: MOD-07, MOD-08, MOD-09, MOD-11, OPS-03, OPS-13. Depends on: 02.
      Success criteria:
      1. A module adds a menu entry and a block on the dashboard.
      2. A task of a module runs in the background, also after a restart.
      3. An edited template of a module in its own folder shows after a reload.
- [ ] 04 Direct mail with its settings.
      Requirements: MAIL-01, MAIL-02, MAIL-03, MAIL-04. Depends on: 03.
      Success criteria:
      1. The SMTP settings are saved and a test mail arrives.
      2. With a wrong server the page says in one sentence that the mail was
         not sent.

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
