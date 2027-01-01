# ROADMAP: Vereinshafen

<!-- Every layer is a milestone. The work stops after every phase, so the user
     reads the code and gives feedback; the next phase starts only when the
     user says so. In every pause the user gets the files in reading order, one
     sentence each, and how to see the result in the browser. -->

## Milestone 1: Foundation

Done: phases 01–04, F1; tag wcc-milestone-1

## Milestone 2: Users

After phases 05 and 08 the example module follows with its phases 02 and 03, before
the stop; until milestone 2 is on `main` it is checked against `wcc/milestone-2`.

- [ ] 05 Setup and login: everything is closed without a login, the pages name their right from now on, which only the administrator has so far. Requirements: OPS-04, OPS-05, AUTH-01, AUTH-02, SEC-02, SEC-03, SEC-11, UI-06, UI-10, UI-24, UI-25, ROLE-09, ROLE-10. Depends on: 04.
      Success criteria:
      1. A fresh installation leads to the setup; afterwards the setup page is closed and the administrator is logged in with the address and password chosen there.
      2. Without a login every page but the login leads to the login page; a page of a module that names nobody stays closed even for the administrator.
      3. The settings and the module page open for the administrator only, because nobody else has `app.settings` yet; a user without it sees neither them nor their menu entries.
      4. The bar shows the name of the club, changed in the card "Verein", and the user menu with "Abmelden".
      5. A password of 9 characters is refused at the setup and by the server command, one of 10 is taken; a page without the right says so in one plain sentence.
- [ ] 06 Users and passwords: the administrator manages users, who set their passwords themselves. Requirements: IAM-01, IAM-02, IAM-03, IAM-04, IAM-06, IAM-07, IAM-08, MAIL-05, MAIL-18, SEC-10, UI-20. Depends on: 05.
      Success criteria:
      1. An invited user sets a password with the link of the mail and then logs in with it; the same link does not work a second time.
      2. The link starts with `APP_URL`, also when the page was requested under another host name.
      3. "Passwort ändern" in the user menu refuses a wrong current password.
      4. Locking a user ends its open session with the next click.
      5. Light or dark is the same again after logging in on another browser.
      The documentation plan adds `APP_URL` to `.env.example`, the settings and the
      installation guide, in the style of the entries there.
- [ ] 07 Roles and rights, granted everywhere. Requirements: IAM-05, ROLE-03, ROLE-04, ROLE-05, ROLE-06, ROLE-07, ROLE-13, ROLE-15. Depends on: 06.
      Success criteria:
      1. A user with a role sees exactly the pages and menu entries of its rights, a user without one only the dashboard and the user menu.
      2. The role form lists the rights of the core and of the enabled modules, with the warning at "Einstellungen und Module verwalten".
      3. A role saved while a module is switched off has the rights of that module again once it is switched on.
- [ ] 08 Areas: a role holds everywhere or in one area. Requirements: ROLE-01, ROLE-02, ROLE-08, ROLE-14. Depends on: 07.
      Success criteria:
      1. A user with a role in one area sees in a list only the entries of that area and is refused an entry of another one by its address.
      2. An archived area is gone from the choices of a form, its entries stay in the lists.
      3. A right without area has no effect through a role granted for one area.
      Criteria 1 and 2 are seen in the browser with phase 03 of the example module; the
      core has no entries in areas yet and proves them with its test module.

## Later

Rough, planned when the layer before is finished. The requirements of each are
in REQUIREMENTS.md.

- Milestone 3, interface: lists with search, sorting and paging; dashboard with
  sections; messages and forms in one form.
- Milestone 4, club data: statuses, ranks with their fee, ways of paying.
- Milestone 5, members: administration, membership periods, custom fields,
  export, access for members, "Meine Daten".
- Milestone 6, finances: accounts, bookings, splitting, transfers, receipts
  with the file storage for the core and the modules, then the import of bank exports.
- Milestone 7, mass mail: the queue, then the mass mail.
- After this version: `decisions/later-requirements.md`
