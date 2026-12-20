# REQUIREMENTS: Vereinshafen

One line per requirement: one checkable capability, its goal in IDEA.md, its
test level. IDs are a category prefix and a number; they never change and
are not reused.

Test levels: `unit` (checked in code), `e2e` (against the real environment
or a browser), `none` (wiring or configuration the tests around it cover),
`manual` (only what no test can judge; the user checks it).

## Milestone 1

### Installation and operation (`OPS`)

- OPS-01 A fresh installation with Docker Compose, following the guide, reaches the setup page (goal 4) [e2e]
- OPS-02 The first start asks once for the administrator account; afterwards the setup page is closed (goal 1) [e2e]
- OPS-03 Settings come from environment variables; a missing or wrong one stops the start with a message naming it (goal 4) [unit]
- OPS-04 A command on the server resets the administrator password (goal 1) [unit]
- OPS-05 A command on the server writes a backup of the database and the uploaded files into one archive (goal 1) [unit]
- OPS-06 A backup restored into a fresh installation shows the same data and files (goal 1) [e2e]
- OPS-07 Work that takes long (sending mail) runs in a background worker and is not lost by a restart (goal 1) [unit]
- OPS-08 The installation works with MariaDB in place of PostgreSQL (goal 4) [e2e]

### Login (`AUTH`)

- AUTH-01 The administrator logs in with a password and logs out (goal 1) [e2e]
- AUTH-02 Repeated wrong passwords are slowed down (goal 1) [unit]
- AUTH-03 Every page except login, setup and pages a module declares public refuses access without a login (goal 1) [unit]
- AUTH-04 The administrator changes the own password (goal 1) [unit]

### Areas, roles and rights (`ROLE`)

- ROLE-01 The administrator creates, renames and archives areas (goal 1) [unit]
- ROLE-02 Rights registered by a module appear when a role is edited (goal 2) [unit]
- ROLE-03 The administrator creates roles that bundle rights (goal 1) [unit]
- ROLE-04 A role is granted to an account everywhere or limited to one area, several roles per account (goal 1) [unit]
- ROLE-05 An action is refused when the account lacks the right for the area concerned (goal 1) [unit]

### Mail (`MAIL`)

- MAIL-01 The administrator enters the SMTP settings and a test mail arrives (goal 1) [e2e]
- MAIL-02 Mail templates with placeholders can be edited; modules bring their own templates (goal 2) [unit]
- MAIL-03 Mails are sent in the background; failed ones are listed with the reason and can be sent again (goal 1) [unit]

### Modules and extensions (`MOD`)

- MOD-01 A module outside the core, copied into the modules directory, is found and usable without any change to the core (goal 3) [e2e]
- MOD-02 The administrator switches a module or extension on and off in the interface; switched off it shows no pages, menu entries or rights (goal 2) [unit]
- MOD-03 An extension names the modules it needs and cannot be switched on without them (goal 3) [unit]
- MOD-04 A module brings menu entries, pages, rights, mail templates, server commands, translations and its own data (goal 3) [none]
- MOD-05 A module that fails the start check when switched on is shown as faulty and the rest keeps working; a module that crashes the application is switched off by a server command (goal 3) [unit]
- MOD-06 An extension adds fields, actions or sections to the pages of a module (goal 3) [unit]
- MOD-07 The repository contains an example module that uses every extension point (goal 3) [none]
- MOD-08 A module creates and changes only its own tables; a change to tables of the core or of another module is refused (goal 3) [unit]
- MOD-09 Installing or updating a module runs its pending migrations; each checks what already exists, so an interrupted run can be repeated (goal 3) [unit]
- MOD-10 In Docker a module copied into the modules directory is there again, switched on as before, when a fresh container of the unchanged image starts, without any installation step (goal 4) [e2e]
- MOD-11 A module folder copied into the modules directory is found when the module page is opened, without a command, a restart, Composer or internet access, and is switched on there like any other module; a copy with the name of a delivered module is reported and the delivered one is used (goal 3) [unit]
- MOD-12 A copied module uses the libraries it brings in its own folder; where the application has the same library the application's version is used, and a module that does not work with it is shown as faulty by the start check (goal 3) [unit]

### Interface (`UI`)

- UI-01 All texts of the interface are German and come from translation files, also those of modules (goal 1) [unit]
- UI-02 Every page can be used at phone width without scrolling sideways (goal 1) [e2e]
- UI-03 Lists share search, sorting and paging (goal 1) [unit]
- UI-04 The interface looks modern and consistent and reacts without reloading whole pages (goal 1) [manual]

### Members (`MEM`)

- MEM-01 The administrator creates and edits a member with name, address, e-mail, nickname, joined and left (goal 1) [unit]
- MEM-02 Statuses are freely definable (goal 1) [unit]
- MEM-03 Ranks are freely definable, each with its kind of fee: reduced or normal, yearly or monthly, amount (goal 1) [unit]
- MEM-04 Custom fields of the types text, number, date, yes/no and choice appear in the member form and list (goal 1) [unit]
- MEM-05 The member list is searched and filtered by status and rank (goal 1) [unit]
- MEM-06 The member list is exported as a table file (goal 1) [unit]
- MEM-07 A member who left stays on record with the date; deleting a member removes the personal data, every mail to them included (goal 1) [unit]
- MEM-08 In the browser a member with a custom field is created and found again in the list (goal 1) [e2e]

### Mass mail (`MASS`)

- MASS-01 A mail is written to all members or to a selection by status and rank, with a preview of the recipients (goal 1) [unit]
- MASS-02 Every recipient gets the mail exactly once; members without an address are listed instead (goal 1) [unit]
- MASS-03 The text can address each member personally with name or nickname (goal 1) [unit]
- MASS-04 Sent mass mails are kept with recipients and delivery state (goal 1) [unit]
- MASS-05 In the browser a mass mail is sent and arrives once per member at the test mail server (goal 1) [e2e]

### Finances (`FIN`)

- FIN-01 Accounts are created as bank account, PayPal account or cash box, each with an area, an opening balance and its date (goal 1) [unit]
- FIN-02 A booking is entered by hand with date, amount, other party and purpose (goal 1) [unit]
- FIN-03 Categories are freely definable as income or expense and come with a starter list (goal 1) [unit]
- FIN-04 A booking takes the area of its account by default (goal 1) [unit]
- FIN-05 A booking is split across several areas and categories; the parts must add up to its amount (goal 1) [unit]
- FIN-06 A booking is marked as a transfer between own accounts and paired with its other side; it is neither income nor expense (goal 1) [unit]
- FIN-07 Money is moved between areas without a bank movement, for the overhead share of an event (goal 1) [unit]
- FIN-08 Files (PDF, image) are attached to a booking as receipts and can be opened again (goal 1) [unit]
- FIN-09 Receipts are only delivered to a logged-in account with the finance right (goal 1) [unit]
- FIN-10 Lists show the bookings without a receipt and without a category (goal 1) [unit]
- FIN-11 For every account the computed balance is shown and compared with the closing balance of an import that states one (goal 1) [unit]
- FIN-12 The administrator closes a year; its bookings are read-only afterwards and corrections are new bookings (goal 1) [unit]
- FIN-13 Every change to a booking is logged with time, account and old and new values (goal 1) [unit]
- FIN-14 A switch, off by default, assigns every category to one of the four tax spheres (goal 1) [unit]
- FIN-15 In the browser an account is created and a booking is entered, split and given a receipt (goal 1) [e2e]

### Import of account exports (`IMP`)

- IMP-01 An export in the bank's XML format, as a statement (camt.053) or as an account report (camt.052), is read into bookings of an account, with its closing balance where the file states one (goal 1) [unit]
- IMP-02 The activity download of PayPal (CSV) is read; the fee becomes its own part of the booking (goal 1) [unit]
- IMP-03 Bookings read before are recognised and not imported twice (goal 1) [unit]
- IMP-04 Before anything is saved a preview shows new, already known and unreadable entries (goal 1) [unit]
- IMP-05 A file that belongs to another account is refused with a message (goal 1) [unit]
- IMP-06 An extension adds a further file format without changing the finance module (goal 3) [unit]
- IMP-07 In the browser a file is uploaded, previewed and imported (goal 1) [e2e]
- IMP-08 The real exports of all accounts of the user's club are imported without errors (goal 1) [manual]
- IMP-12 A ZIP archive from the bank with several statement files is read as one import (goal 1) [unit]

### Income surplus statement (`EUR`)

- EUR-01 The statement for a period and a selection of areas shows the sums per category, income, expenses and surplus (goal 1) [unit]
- EUR-02 The statement over several areas equals the sum of the statements of each; transfers between areas appear in a separate section of a single area (goal 1) [unit]
- EUR-03 With the tax spheres switched on the statement is grouped by sphere (goal 1) [unit]
- EUR-04 Bookings without a category are shown as such and the statement warns about them (goal 1) [unit]
- EUR-05 The statement is exported as PDF (goal 1) [unit]
- EUR-06 The statement is exported as a table file (goal 1) [unit]
- EUR-07 In the browser a number of the statement leads to its bookings and from a booking to its receipt (goal 1) [e2e]
- EUR-08 The PDF is readable and suited to hand to an auditor (goal 1) [manual]

### Build and release (`REL`)

- REL-01 Every push runs the linter and the fast tests on the host's CI (goal 3) [none]
- REL-02 A version tag builds the Docker image and the release archive (goal 4) [none]

### Documentation (`DOC`)

They hold at the close of every phase, measured against what is built so
far, and belong to no single phase.

- DOC-01 Every server command is described in the operation guide (goal 4) [unit]
- DOC-02 Every setting is described in the operation guide (goal 4) [unit]
- DOC-03 Every extension point of the module interface is described in the developer handbook (goal 3) [unit]
- DOC-04 The documentation builds without warnings and every link in it resolves (goal 3) [unit]
- DOC-05 The guides can be followed without asking: installation, backup and restore, and the way from the exports to the statement (goal 1) [manual]

## Later

What the target vision in IDEA.md will need, not built yet. No test level
until a milestone takes it in.

- SELF-01 Members log in and maintain their own data (self-service extension)
- DUE-01 Fee reminder: claims from the rank, matching of payments, reminder mail
- IMP-09 FinTS/HBCI retrieval from the bank
- IMP-10 Retrieval through the PayPal interface
- IMP-11 Further file formats (MT940, bank CSV)
- IAM-01 Login module: OIDC provider, read-only LDAP, roles as groups; SCIM later
- INV-01 Inventory with QR labels, single and bulk items
- PWD-01 Password manager with OTP, shared by role and area, access log
- WEB-01 Website builder with several websites, addresses and legal pages
- HOST-01 Operation on shared hosting without a command line: installation and update of the core in the browser, modules taken in without a command and uploaded as an archive in the interface, background work by web call, emergency ways with file access only

## Out of scope

| What | Why |
|------|-----|
| Accounts for non-members | Non-goal: only members and the administrator log in |
| Per-user encryption of password entries | Non-goal: a forgotten password must not be a problem |
| Writable LDAP | Non-goal |
| Sandbox for modules | Non-goal: installed modules are trusted |
| Official tax form (Anlage EÜR) | Possible later; milestone 1 has the plain statement |
| Several clubs in one installation | Possible later |

## Coverage

| Requirement | Phase | Done |
|-------------|-------|------|
| OPS-01 | 01 | x |
| OPS-02 | 01 | x |
| OPS-03 | 01 | x |
| OPS-08 | 01 | x |
| AUTH-01 | 01 | x |
| AUTH-03 | 01 | x |
| UI-01 | 01 | x |
| REL-01 | 01 | x |
| AUTH-02 | 02 | x |
| AUTH-04 | 02 | x |
| OPS-04 | 02 | x |
| ROLE-01 | 02 | x |
| ROLE-02 | 02 | x |
| ROLE-03 | 02 | x |
| ROLE-04 | 02 | x |
| ROLE-05 | 02 | x |
| UI-03 | 02 | x |
| MOD-01 | 03 | x |
| MOD-02 | 03 | x |
| MOD-03 | 03 | x |
| MOD-04 | 03 | x |
| MOD-05 | 03 | x |
| MOD-06 | 03 | x |
| MOD-07 | 06 | x |
| MOD-08 | 03 | x |
| MOD-09 | 03 | x |
| MOD-10 | 03 | x |
| MOD-11 | 03 | x |
| MOD-12 | 03 | x |
| MAIL-01 | 04 | x |
| MAIL-02 | 04 | x |
| MAIL-03 | 04 | x |
| OPS-07 | 04 | x |
| MEM-01 | 05 | x |
| MEM-02 | 05 | x |
| MEM-03 | 05 | x |
| MEM-04 | 05 | x |
| MEM-05 | 05 | x |
| MEM-06 | 05 | x |
| MEM-07 | 05 | x |
| MEM-08 | 05 | x |
| MASS-01 | 06 | x |
| MASS-02 | 06 | x |
| MASS-03 | 06 | x |
| MASS-04 | 06 | x |
| MASS-05 | 06 | x |
| FIN-01 | 07 | |
| FIN-02 | 07 | |
| FIN-03 | 07 | |
| FIN-04 | 07 | |
| FIN-05 | 07 | |
| FIN-06 | 07 | |
| FIN-07 | 07 | |
| FIN-11 | 07 | |
| FIN-14 | 07 | |
| FIN-08 | 08 | |
| FIN-09 | 08 | |
| FIN-10 | 08 | |
| FIN-12 | 08 | |
| FIN-13 | 08 | |
| FIN-15 | 08 | |
| IMP-01 | 09 | |
| IMP-02 | 09 | |
| IMP-03 | 09 | |
| IMP-04 | 09 | |
| IMP-05 | 09 | |
| IMP-06 | 09 | |
| IMP-07 | 09 | |
| IMP-08 | 09 | |
| IMP-12 | 09 | |
| EUR-01 | 10 | |
| EUR-02 | 10 | |
| EUR-03 | 10 | |
| EUR-04 | 10 | |
| EUR-05 | 10 | |
| EUR-06 | 10 | |
| EUR-07 | 10 | |
| EUR-08 | 10 | |
| OPS-05 | 11 | |
| OPS-06 | 11 | |
| REL-02 | 11 | |
| UI-02 | 11 | |
| UI-04 | 11 | |
