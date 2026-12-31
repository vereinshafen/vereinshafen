# ROADMAP: Vereinshafen

<!-- Every layer is a milestone. After each the work stops and the user reads
     the code. -->

## Milestone 1: Foundation

There is no login before layer 2. Until then the application answers on this
machine only (127.0.0.1).

- [ ] 01 Skeleton and trial of the modules: the application starts in Docker,
      and a small test module shows whether an update by copying works, before
      anything is built on it.
      Requirements: MOD-13, MOD-14, MOD-15, OPS-01, OPS-02, REL-01,
      REL-02, SEC-01, SEC-06, UI-01, UI-02.
      Success criteria:
      1. `docker compose up` on a fresh checkout shows the start page with the
         logo in the browser.
      2. A changed module copied over the old one is in use with the next
         request, its new table included.
      3. The trial has measured or tried: copying while requests come in, a
         folder copied only in part, several requests at once, the scheduled
         command beside the web server, removing old cache directories, and
         what looking at the files costs per request. The result is in
         ARCHITECTURE.md.
      4. Scripts and styles of a module are delivered in the normal mode (prod)
         without a command, also after an update of the module; the simplest
         way that works is in ARCHITECTURE.md.
      5. ARCHITECTURE.md says, as tried, how web server and scheduled command
         work together in two containers: the cache directory, who removes old
         ones, the lock for the migrations that holds for both and would work
         with MariaDB, and the new cache after an update of the application.
         The CI on GitHub is green.
      The user gets the result of the trial before phase 02 starts, also when
      everything worked.
- [ ] 02 Module page: see, upload, switch on and off.
      Requirements: HOST-01, HOST-02, MOD-01, MOD-02, MOD-03, MOD-05,
      MOD-10. Depends on: 01.
      Success criteria:
      1. A module uploaded as a ZIP appears on the page, is switched on with
         one click and works.
      2. A file that is no usable module is refused with a sentence that says
         why.
      3. With a broken module that stops the application, one server command
         brings it back.
- [ ] 03 What a module can add: menu, page slots, scheduled tasks and
      settings.
      Requirements: MOD-07, MOD-08, MOD-09, MOD-11, OPS-03. Depends on: 02.
      Success criteria:
      1. A module adds a menu entry and a block on the start page.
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
