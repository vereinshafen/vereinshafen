# ROADMAP: Vereinshafen

<!-- Every layer is a milestone. The work stops after every phase, so the user
     reads the code and gives feedback; the next phase starts only when the
     user says so. In every pause the user gets the files in reading order, one
     sentence each, and how to see the result in the browser. -->

## Milestone 1: Foundation

Done: phases 01–04, F1; tag wcc-milestone-1

## Milestone 2: Users

After phases 05, F2 and 08 the example module follows with its phases 02, F1 and 03, before
the stop; until milestone 2 is on `main` it is checked against `wcc/milestone-2`.

- [x] 05 Setup and login (OPS-04, OPS-05, AUTH-01, AUTH-02, SEC-02, SEC-03, SEC-11, UI-06, UI-10, UI-24, UI-25, ROLE-09, ROLE-10)
- [x] T1 Tooling: every checkout on its own
- [x] F2 Feedback on phase 05 (UI-26)
- [x] 06 Users and passwords (IAM-01, IAM-02, IAM-03, IAM-04, IAM-06, IAM-07, IAM-08, MAIL-05, MAIL-18, SEC-10, UI-20)
- [x] F3 Feedback on phase 06 (UI-13, IAM-18, SEC-12)
- [ ] 07 Roles and rights, granted everywhere. Requirements: IAM-05, ROLE-03, ROLE-04, ROLE-05, ROLE-06, ROLE-07, ROLE-13, ROLE-15. Depends on: F3.
      Success criteria:
      1. A user with a role sees exactly the pages and menu entries of its rights, a user without one only the dashboard and the user menu.
      2. The role form lists the rights of the core and of the enabled modules, with the warning at "Einstellungen und Module verwalten".
      3. A role saved while a module is switched off has the rights of that module again once it is switched on.
      "Rollen" stands under "Einstellungen" with the priority 900 and needs `app.users`, so a user
      with that right alone sees "Einstellungen" with "Rollen" only.
      4. A refused test mail (the form "Empfänger" in the card "Mail") follows UI-13 like every other form:
      the settings page is shown again with the message above its field and the error at it (left over from F3).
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
- Milestone 4, club data: statuses with their two switches, fees, ways of paying.
- Milestone 5, members: administration, history of statuses, custom fields,
  export, access for members in place of the page "Benutzer", "Meine Daten".
- Milestone 6, finances: accounts, bookings, splitting, transfers, receipts
  with the file storage for the core and the modules, then the import of bank exports.
- Milestone 7, mass mail: the queue, then the mass mail.
- After this version: `decisions/later-requirements.md`
