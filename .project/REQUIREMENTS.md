# REQUIREMENTS: Vereinshafen

One line per requirement: one checkable capability, its goal in IDEA.md, its
test level. IDs are a category prefix and a number; they never change and
are not reused.

Test levels: `unit` (checked in code), `e2e` (against the real environment
or a browser), `none` (wiring or configuration the tests around it cover),
`manual` (only what no test can judge; the user checks it).

Every layer is a milestone. Milestones 1 and 2 are planned in detail; the lines of the
others are what the user has agreed to and are planned when their layer starts.

## Milestone 1: Foundation: kernel, modules, scheduled work, direct mail

### Installation and operation (`OPS`)

- OPS-01 A fresh installation with Docker Compose, following the guide, shows the dashboard in the browser (from layer 2 on: the setup page) (goal 4) [e2e]
- OPS-02 Settings come from environment variables; a missing or wrong one stops the start with a message naming it (goal 4) [unit]
- OPS-03 Work that is due or takes long runs in the background through one scheduled command and is not lost by a restart; there is no message bus (goal 4) [unit]
- OPS-13 A daily task in the background removes all cache folders but the current one (goal 4) [unit]
- OPS-14 With the setting `TRUSTED_PROXIES` the application recognises a page opened over HTTPS behind a proxy; without it no proxy is trusted (goal 4) [none]

### Interface (`UI`)

- UI-01 All texts of the interface are German and come from translation files, also those of modules (goal 1) [unit]
- UI-02 The application shows the logo in the menu and as the symbol of the browser tab (from layer 2 on: on the login page too) (goal 1) [unit]
- UI-18 The application is light or dark as the device is set (from layer 2 on: unless the user chose one, UI-20), changes with it, and appears without a flash in the wrong variant, the error page included (goal 1) [manual]
- UI-19 A bar at the top shows the name of the application (from layer 2 on: of the club) beside the menu on the left; on a phone there is only the bar, with a button that opens the menu over the page (goal 1) [e2e]
- UI-21 The module page is used on a phone without scrolling sideways, its switches included (goal 1) [e2e]
- UI-22 An entry of the menu either opens a page or folds a submenu out and in, never both. An entry with a submenu is one button with an arrow over the whole row, also for the keyboard; its submenu is unfolded when the open page lies in it. There is one level below the top; an entry whose parent does not exist or has no submenu stands at the top level. The entry of the open page is highlighted, and the entry above it is bold. An entry holds for its route and for every route whose name starts with its name and "_", so the page of a single role keeps "Rollen" highlighted; when several match, the one with the longest name counts. This holds for modules too (goal 1) [e2e]
- UI-23 All settings have one place, the menu entry "Einstellungen", which has a submenu and no page: "Allgemein" with one card per subject, each with its own form and save button, then the roles, the areas, the modules and pages of modules; refused input keeps the page and shows the error at its field (goal 1) [unit]

### Mail (`MAIL`)

- MAIL-01 The mail server is set with the environment variables `MAIL_HOST`, `MAIL_PORT` (587), `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SENDER` and `MAIL_VERIFY_CERTIFICATE` (true), which `compose.yaml` hands to the web and the cron container, and a mail of the application arrives (goal 2) [e2e]
- MAIL-19 The command `app:mail:test <address>` sends a test mail and says whether it was sent, otherwise the technical reason (goal 2) [unit]
- MAIL-20 Without `MAIL_HOST` the application starts and sends no mails; with it `app:check-settings` names a variable that is missing or wrong and stops the start (goal 2) [unit]
- MAIL-02 The certificate of the mail server is checked by default; `MAIL_VERIFY_CERTIFICATE=false` turns the check off (goal 2) [unit]
- MAIL-03 The core and modules send a direct mail through one method: it is handed to the mail server while the page is loading, is given up after one fixed time limit, is stored nowhere, not written to the log and never repeated (goal 2) [unit]
- MAIL-04 Every sending ends as sent or failed and brings one plain sentence for the page; the technical reason goes to the log of the server and never onto a page, without the content of the mail (goal 2) [unit]

### Modules (`MOD`)

- MOD-01 A module, uploaded or copied into the modules directory, appears on the module page without any change to the core, is switched on there and works, its scripts and styles included (goal 3) [e2e]
- MOD-02 A module is switched on and off on the module page with a switch; a request from another website changes nothing; switched off it shows no pages or menu entries (from layer 2 on: no rights) (goal 3) [unit]
- MOD-03 In Docker a module copied into the modules directory is there again, switched on as before, when a fresh container of the unchanged image starts, without any installation step (goal 3) [e2e]
- MOD-05 A module states which Vereinshafen versions it fits under `extra.vereinshafen.require` in its `composer.json`; one that does not fit or states nothing is not loaded, its switch is off and locked, and the page shows the reason; its entry in `enabled.json` stays, so it runs again with a version that fits (goal 3) [unit]
- MOD-07 A module under development is used from its own folder beside the application without copying it: its tests and checks run there, and a running local installation shows an edited template or class of the module after a reload (goal 3) [manual]
- MOD-08 A module hands the messages of refused input to its forms as translation keys that start with its id, not as finished texts; the German texts stand in its own file `translations/validators.de.yaml`, the domain Symfony uses for them: the page shows the German text, and the developer handbook names this as the practice for modules (goal 3) [unit]
- MOD-09 A module is an ordinary Symfony bundle and brings what a bundle can bring: pages, menu entries, server commands, scheduled tasks, translations, tables of its own, templates and event listeners (from layer 2 on: rights) (goal 3) [unit]
- MOD-10 The command `app:module:disable <id>` switches a module off without loading the modules, so an application that a broken module keeps from running works again (goal 3) [unit]
- MOD-11 A module adds to the pages of the core and of other modules through events and page slots (goal 3) [unit]
- MOD-13 Switching a module on or updating it runs its pending migrations, once also when several requests come at the same time (goal 3) [unit]
- MOD-14 A new version of a module that is switched on, uploaded or copied, is in use from the next request on, its migrations included, without any further step (goal 3) [e2e]
- MOD-15 One content security policy, the same for every page and module, allows scripts of the installation only, and images of the installation and those embedded as `data:`, which the styles of Tabler use; no page of the core violates it (goal 3) [unit]
- MOD-27 A folder in the modules directory whose `composer.json` is missing, unreadable or incomplete is left out and does not stop the application (goal 3) [unit]
- MOD-29 A module reads and writes settings of its own, kept in the database: text values under names that start with its id; a template reads one with the Twig function `setting(name)` (goal 3) [unit]
- MOD-30 A module adds a card to the settings page with a form of its own, without a controller, route or template; the core checks the input, has it saved and says so (goal 3) [unit]
- MOD-31 A module adds a page of its own under "Einstellungen" in the menu (goal 3) [unit]
- MOD-32 The classes of a module are services without any configuration, all but those in `Entity` and `Model`, also in folders of a subject; entries of a `config/services.yaml` of the module win (goal 3) [unit]
- MOD-33 A script of the core checks the folder of a module with the linter of the core and runs its tests; the module needs no configuration for it; the script works on a copy of the folder, in which it installs the packages of the module without those for development (goal 3) [none]
- MOD-34 The migrations of the core and the modules run in the order of their timestamps, so a table of a module may carry a foreign key to a table of the core, also on an empty database (goal 3) [unit]
- MOD-35 A module offers the choice of an area with one field type and the name of its right: the areas that are not archived and in which the user holds the right, with the label "Bereich", "Bitte wählen" at first, also when there is only one area, and the message "Bitte wähle einen Bereich." (goal 3) [unit]
- MOD-36 One component shows the dialog before something is deleted, in the core and in modules: a page gives title, question and address; the sentence "Das lässt sich nicht rückgängig machen.", the buttons "Abbrechen" and "Löschen" and the token are part of it (goal 3) [unit]
- MOD-19 A module uses the packages it brings in its own folder `vendor/`; where the core has the same class, that of the core is used (goal 3) [unit]
- MOD-37 A module that names packages under `require` and comes without its folder `vendor/` cannot be switched on, and the page says "Dem Modul fehlen seine Pakete (Ordner „vendor“)." (goal 3) [unit]
- MOD-38 A change in the folder `vendor/` of a module is noticed by its `vendor/composer/installed.json` alone; folders called `vendor` elsewhere in the module are watched like all others (goal 3) [unit]

### Upload of modules (`HOST`)

- HOST-01 The administrator uploads a module as a ZIP on the module page, which says so while no module is installed; a new module arrives switched off, and the upload of one that is already there replaces its folder in one step (goal 3) [unit]
- HOST-02 An uploaded archive that is no usable module (no ZIP, more than one module folder, no usable `composer.json`, a file path that leaves the folder, larger than the server accepts) or a module that does not fit the installed Vereinshafen version, names none or lacks its packages (MOD-37) is refused with a message that says why, and nothing on the server changes (goal 3) [unit]

### Security (`SEC`)

- SEC-01 The session cookie is not readable by scripts, is not sent with changing requests from other sites and goes over HTTPS only where the page is opened over HTTPS, with the settings Symfony has for it (goal 1) [none]
- SEC-06 The build fails when a library the application ships has a known vulnerability; the same check runs every week without a change, and GitHub proposes updates (goal 1) [none]

### Repository and CI (`REL`)

- REL-01 Every push runs the linter and the fast tests on the host's CI (goal 4) [none]
- REL-02 Application, example module, Docker image and Composer packages carry the organisation `vereinshafen` (`vereinshafen/vereinshafen`, `vereinshafen/module-example`, `ghcr.io/vereinshafen/vereinshafen`, packages `vereinshafen/module-<id>`) in code, documentation and the repository of the example module (goal 4) [none]

### Documentation (`DOC`)

They hold at the close of every phase of every milestone, measured against what is
built so far, and belong to no single phase.

- DOC-01 Every server command is described in the operation guide (goal 1) [unit]
- DOC-02 Every setting, that is every variable set in `.env` and every field of the settings page, is described in the operation guide (goal 1) [unit]
- DOC-03 Every file the documentation links to exists (goal 1) [unit]
- DOC-04 The guides can be followed without asking: installation and the way from the exports of the bank to the bookings (goal 1) [manual]
- DOC-05 Users and roles, the access of members and the own data are described in the user guide (goal 1) [unit]
- DOC-06 The developer handbook names every extension point (goal 1) [unit]
- DOC-07 The developer handbook describes how a module in a repository of its own is built, tested, released and installed, and that the module interface may still change before 1.0 (goal 1) [none]

## Milestone 2: Users: login, areas and rights

The rights of the core: `app.users` "Benutzer und Rollen verwalten", `app.areas`
"Bereiche verwalten", `app.settings` "Einstellungen und Module verwalten"; none of
them knows an area. "Administrator" means the one fixed account of IAM-07.

### Installation and operation (`OPS`)

- OPS-04 The first start asks once for the name of the club and for the e-mail address and the password of the administrator, who is shown as "Administrator" everywhere; while there is no user the login page leads there, afterwards the setup page is closed (goal 4) [unit]
- OPS-05 A command on the server sets a new password for the administrator (goal 4) [unit]

### Login (`AUTH`)

- AUTH-01 A user logs in with the e-mail address and a password, and logs out (goal 2) [unit]
- AUTH-02 Repeated wrong passwords are slowed down (goal 2) [unit]

### Security (`SEC`)

- SEC-02 Every page, of the core or of a module, says who may open it: everybody, every logged-in user, or whoever holds a named right; a page that says nothing stays closed (goal 1) [unit]
- SEC-03 A session that was not used for two hours has ended (goal 1) [unit]
- SEC-11 A new password has at least 10 characters and no other rule, the same at the setup, "Neues Passwort", "Passwort ändern" and the server command; the field says the minimum length as a hint, and one that is too short is refused with "Das Passwort muss mindestens 10 Zeichen haben." (goal 1) [unit]
- SEC-12 A new password is entered twice at the setup, "Neues Passwort" and "Passwort ändern"; two different ones are refused with "Die beiden Passwörter stimmen nicht überein." The server command asks once (goal 1) [unit]
- SEC-10 The page that sets a new password without asking for the current one opens only with a valid link from a mail; the link does not log in and stops working once the password or the e-mail address has changed (goal 1) [unit]

### Interface (`UI`)

- UI-06 The menu shows an entry only to whoever may open its page, and an entry with a submenu only to whoever sees at least one entry under it (goal 1) [unit]
- UI-10 The dashboard greets the user with the e-mail address, the administrator as "Administrator" (members by name from layer 5 on, MEM-18) (goal 1) [unit]
- UI-25 Whoever opens a page without the right for it reads on the error page "Für diese Seite fehlt dir das Recht." (goal 1) [unit]
- UI-20 A user chooses in the user menu under "Darstellung" between "Hell", "Dunkel" and "Automatisch" (as the device is set); the current choice carries a tick and is remembered for the user (goal 1) [unit]
- UI-13 A refused form says so once, above its fields, and shows each error at its field: "Das hat nicht geklappt. Bitte prüfe die markierten Felder.", or the message itself when it belongs to no field. This comes from one place for every form, those of modules included, and on a page with several forms only the refused one shows it (goal 1) [unit]
- UI-26 The entries of the menu and the cards of the settings page stand in the order of their priorities, the largest first; a module that names none stands between "Dashboard" and "Einstellungen" and below the cards of the core, and one that names a priority stands where that number puts it (goal 1) [unit]
- UI-08 Every page below a list (a single user, role or area) shows above its title a link with an arrow to that list, named after it; it always leads to the list, not to the page opened last. Pages that stand in the menu have none. Title and link come from the component `Core:PageTitle`, which every page with a title uses (goal 1) [unit]
- UI-27 Deleting a user or a role that an entry of a module still refers to is refused with a message, not with an error (goal 1) [unit]
- UI-28 A page in the menu has the title of its menu entry; the page under "Allgemein" is called "Allgemein" (goal 1) [unit]
- UI-29 Every table lies directly in its card, reaches its edge and is centred vertically; a form below it stands in a part of the card of its own (goal 1) [manual]
- UI-30 The space below the button is the same in every form of the core and of modules (goal 1) [manual]
- UI-24 The card "Verein" of the settings page changes the name of the club, which the bar at the top shows (goal 1) [unit]

### Users (`IAM`)

- IAM-01 On the page of a user an invitation is sent: a mail with a link, valid 7 days, with which the user sets the password (goal 2) [unit]
- IAM-02 "Forgotten password" on the login page mails a user that is not locked a link, valid one hour, with which the user sets a new password; the text on the page does not reveal whether the address exists (goal 2) [unit]
- IAM-03 Whoever holds `app.users` locks and unlocks a user; a locked user cannot log in, and its open sessions end; every other user may log in, no right is needed for it (goal 2) [unit]
- IAM-04 An e-mail address exists only once among the users, without regard to case; a second one is refused (goal 2) [unit]
- IAM-05 A user sees only what the roles allow; without any right that is the dashboard with a greeting, changing the own password, light or dark and logging out (goal 2) [unit]
- IAM-06 A user changes the own password in the user menu and enters the current one for it (goal 2) [unit]
- IAM-07 The administrator is the user the setup creates: it always holds every right, cannot be locked or deleted, and has no page; in the list it stands without a link, and its address is refused to everybody, itself included (goal 2) [unit]
- IAM-18 The command `app:admin:email` changes the e-mail address of the administrator and refuses one that is invalid, too long or taken; there is no other way (goal 2) [unit]
- IAM-08 A user has an e-mail address and no name, and is shown by it; the user administration lists the users and creates, changes and deletes them for whoever holds `app.users`; an address with more than 255 characters is refused at the field, and after a refused change the page still shows the stored address (goal 2) [unit]

### Mail (`MAIL`)

- MAIL-05 The confirmation of "forgotten password" always shows the same text, which also says what to do when nothing arrives within some minutes (try again or ask the club); a user gets up to 5 links within 15 minutes, so a mail that failed locks nobody out (goal 2) [unit]
- MAIL-18 Every link in a mail starts with the address of the setting `APP_URL`, by default `http://127.0.0.1:8080`, never with the address of the request; this holds in the background work too (goal 2) [unit]

### Roles and rights (`ROLE`)

- ROLE-03 Whoever holds `app.users` grants and revokes roles on the page of a user, several per user (goal 2) [unit]
- ROLE-04 Rights registered by a module appear when a role is edited (goal 2) [unit]
- ROLE-05 Whoever holds `app.users` creates and changes roles that bundle rights (goal 2) [unit]
- ROLE-06 After the setup the role "Vorstand" exists with every right there is at that time, `app.settings` included; it is changed and deleted like any other, and a right that comes later is ticked by hand. The finances (layer 6) add "Finanzprüfer" with the right to see the finances (goal 2) [unit]
- ROLE-07 Whoever holds `app.users` deletes a role after a confirmation that names how many users hold it; its grants end with it (goal 2) [unit]
- ROLE-09 Every page that is not for everybody or every user needs exactly one right (goal 2) [unit]
- ROLE-10 The settings page with all its cards and the module page need the right `app.settings` (goal 2) [unit]
- ROLE-13 A right of a module that is switched off is not offered and has no effect, and stays in the roles that carry it, also when such a role is saved meanwhile (goal 2) [unit]
- ROLE-15 The role form says at the right `app.settings` that whoever may upload modules can do anything on the server, and at `app.users` that whoever holds it can give itself every other right, `app.settings` included (goal 2) [unit]
- ROLE-16 The role form shows the rights in groups, each a field of checkboxes under the heading its `RightProviderInterface` names; the groups stand in the order of their priorities. `app.users` and `app.settings` stand together under "Verwaltung" at the end, the rights of a module under its name (goal 2) [unit]

### Areas (`AREA`)

- ROLE-01 The setup creates the area "Verein", an area like any other. Whoever holds `app.areas` creates and renames areas on the page "Bereiche", archives them with the switch "Archiviert", under which stands "Ein archivierter Bereich steht nicht mehr zur Auswahl. Was zu ihm gehört, bleibt erhalten.", and takes that back; the list marks archived ones, a name is required and exists only once, and there is no deleting (goal 2) [unit]
- ROLE-02 Each grant of a role holds everywhere or in one area; a right that knows no area holds only through a role granted everywhere, and the role form says so at each such right, in a line of its own below a hint it has already: "Wirkt nur mit dem Bereich „Überall“." Above the rights stands once: "Die Rolle vergibst du auf der Seite eines Benutzers, für alle Bereiche („Überall“) oder nur für einen." The three rights of the core know no area (goal 2) [unit]
- ROLE-08 A page checks the right, and for a record its area, once, when it is entered; a record of another area is refused with 403 by its address. A menu entry or a list with a right that knows areas is open to whoever holds the right in any area, and the list shows only what lies in those areas (goal 2) [unit]
- ROLE-14 Lists show entries of archived areas too; a form offers only areas that are not archived (goal 2) [unit]
- ROLE-17 The card "Rollen" on the page of a user has one line per grant under the headings "Rolle" and "Bereich": role, "Überall" or the name of the area (an archived one with the badge "archiviert"), and "Entfernen". Below it "Rolle" (nothing chosen at first) and "Bereich" ("Überall" at first, or an area that is not archived) are chosen and added with "Hinzufügen"; while there is no role, only a hint with a link stands there. A user may hold the same role in several areas; the very same grant a second time, everywhere included, is refused with "Diese Rolle ist für diesen Bereich schon vergeben." in the box above the form, with no field marked, since the combination is wrong; a missing role is reported at the field "Rolle". Archiving an area leaves its grants as they are (goal 2) [unit]

## Later

First the layers 3 to 7 of this version, each a milestone of its own, as agreed
with the user. Then, under "After this version", what comes after them.

### Layer 3: Interface: pages, lists, dashboard

#### Interface (`UI`)

- UI-03 Every page can be used at phone width without scrolling sideways (goal 1) [e2e]
- UI-04 Lists share search, sorting and paging (goal 1) [unit]
- UI-05 The interface looks modern and consistent; pages load in the ordinary way (goal 1) [manual]
- UI-07 The dashboard is made of sections of full width, one below the other; the core and every module bring any number of them, and a user sees every section it holds the right for (goal 1) [unit]
- UI-09 A user hides and shows sections and moves them up and down with buttons, and that is remembered for the user (goal 1) [unit]
- UI-11 A date field is the date field of the browser (goal 1) [e2e]
- UI-12 Every message after an action stands at the top of the page (goal 1) [e2e]

#### System log (`OPS`)

The system log holds what the application logs while it runs. It is not the log of who changed
what (LOG-01 to LOG-07, "Protokoll"); the two names stay apart in the interface and the guides.
Where a text says "Protokoll des Servers" or "Protokoll der Anwendung" today and means the log
output, it says "System-Log" from this layer on.

- OPS-15 The page "System-Log" under "Einstellungen", for whoever holds `app.settings` only, since messages can hold e-mail addresses, lists time, level (warning or error) and message, the newest first; the technical details of an entry fold out. It is the first use of the shared lists with paging, search and filter (UI-04) (goal 4) [unit]
- OPS-16 The entries come from one log file per day, not from the database; the web and the cron container write to it, also what modules and scheduled tasks log, and the output of the container stays beside it. Monolog itself deletes the files after 14 days (goal 4) [unit]
- OPS-17 A request for a page that does not exist leaves no entry in the system log (goal 4) [unit]

#### Modules (`MOD`)

- MOD-16 A section gives its title, its content and the right it needs, and knows nothing of where or how the dashboard shows it (goal 3) [unit]

### Layer 4: Club data: statuses, fees and ways of paying

#### Members (`MEM`)

- MEM-01 Statuses are freely definable, each with two switches, "Zählt als Mitglied" and "Darf sich anmelden". A changed switch holds at once for everybody with that status, for the length of membership also in the past, and switching off "Darf sich anmelden" ends their open sessions; a note at the form says so (goal 2) [unit]
- MEM-02 Fees ("Beitrag") are freely definable, each with a name and an amount per year, 0 € allowed; every member has exactly one (goal 2) [unit]
- MEM-03 The ways of paying are a fixed list: yearly, half-yearly, quarterly, monthly (goal 2) [unit]

### Layer 5: Members

#### Members (`MEM`)

- MEM-04 Every member has one of the ways of paying, yearly for a new one; it is shown at the member and on the own data (goal 2) [unit]
- MEM-05 Whoever holds the right to edit members creates and edits a member with name, address, e-mail address and nickname (goal 2) [unit]
- MEM-06 Custom fields of the types text, number, date, yes/no and choice appear in the member form and list (goal 2) [unit]
- MEM-07 The member list is searched and filtered by status and fee (goal 2) [unit]
- MEM-08 The member list is exported as a table file (goal 2) [unit]
- MEM-09 In the browser a member with a custom field is created and found again in the list (goal 2) [e2e]
- MEM-10 Every member has a history of statuses, each with the day it begins ("von"); "bis" is the beginning of the next one and only shown, so there are no gaps. The current status is the one with the latest "von". It is changed only by hand by whoever may edit members, never automatically; the date is today by default. The length of membership is the sum of the times whose status counts as a member (goal 2) [unit]
- MEM-25 A status with an earlier date takes its place in the history: the one before ends there, and the current one stays. A date can be corrected and an entry deleted, the one before then goes on; the last remaining entry cannot be deleted. A date in the future and a second entry of the member on the same day are refused at the field (goal 2) [unit]
- MEM-11 A custom field can be set as required; the member form then does not save without a value for it, whatever the status of the member (goal 2) [unit]
- MEM-12 No two members have the same e-mail address, compared without regard to case; saving a second one is refused, an empty one stays allowed (goal 2) [unit]
- MEM-13 A member stays on record whatever the status; deleting a member removes the record with its custom values, its history of statuses and its user (goal 2) [unit]
- MEM-14 A section of the dashboard shows the number of members whose status counts as a member and leads to the member list (goal 2) [unit]
- MEM-15 A tick "Zugang anlegen und Einladung senden" in the member form creates a user with the e-mail address of the member and sends the invitation; on the page of a member without a user a button does the same; both are for whoever holds `app.users` too. A member has at most one user, and apart from the administrator every user belongs to a member (goal 2) [unit]
- MEM-24 Inviting, locking by hand, granting roles and removing the access stand on the page of the member and need `app.users` besides the right for the page; without it that part is not shown. The member list shows who has access; the menu entry "Benutzer" and its pages are gone (goal 2) [unit]
- MEM-16 The e-mail address is changed at the member, and the user of the member takes it over (goal 2) [unit]
- MEM-17 A user may log in only while the status of its member allows it and it is not locked by hand; changing to a status that does not allow it ends the open sessions too. A lock by hand stays whatever the status and is lifted only with `app.users` (goal 2) [unit]
- DOC-09 The user guide says that whoever manages access needs both the right to edit members and `app.users`, and that the account of the administrator is for technical work and emergencies, mostly with the address of the club: an administrator who is a member has an account of the own with the own address (goal 2) [unit]
- MEM-18 The greeting of the dashboard shows the name of the member the user belongs to, and stays "Administrator" for the administrator; the members add this themselves, the dashboard does not know them (goal 2) [unit]

#### Modules (`MOD`)

- MOD-17 A module asks the members which member the logged-in user belongs to and gets that member, or none for the administrator (goal 3) [unit]

#### Own data (`SELF`)

- SELF-01 The user of a member sees the own data on "Meine Daten": name, address, e-mail address, nickname, status, fee with its amount, way of paying, history of statuses and the custom fields members see (SELF-03); with the right "Eigene Daten bearbeiten" the member changes address, e-mail address, nickname and the custom fields released for it (goal 2) [unit]
- SELF-02 A new e-mail address a member enters holds only after a click on a link mailed to it, valid 24 hours; the old address gets a notice; an address another member has is refused (goal 2) [unit]
- SELF-03 A custom field says what the member does with it on the own data: does not see it, sees it, or may change it; a new field is seen, so a club hides an internal field itself (goal 2) [unit]

### Layer 6: Finances: bookings, import

#### Installation and operation (`OPS`)

- OPS-06 After the setup a bank account "Bankkonto" exists in the area "Verein", with an opening balance of 0 € on 1 January of the current year; it is changed like any other (goal 4) [unit]

#### Security (`SEC`)

- SEC-05 Nobody sees or changes finance data of an area without the right for that area, the preview of an import included (goal 1) [unit]

#### Finances (`FIN`)

- FIN-01 Accounts are created as bank account or cash box, each with an area, an opening balance and its date, a bank account with its IBAN too (goal 2) [unit]
- FIN-02 A booking is entered by hand with date, amount, other party and purpose (goal 2) [unit]
- FIN-03 Categories are freely definable as income or expense and come with a starter list (goal 2) [unit]
- FIN-04 A booking takes the area of its account by default (goal 2) [unit]
- FIN-05 A booking is split across several areas and categories; the parts must add up to its amount (goal 2) [unit]
- FIN-06 A booking is marked as a transfer between own accounts and paired with its other side; it is neither income nor expense (goal 2) [unit]
- FIN-07 Money is moved between areas without a bank movement, for the overhead share of an event (goal 2) [unit]
- FIN-08 Files (PDF, image) are attached to a booking as receipts and can be opened again (goal 2) [unit]
- FIN-09 Receipts are only delivered to a logged-in user with the finance right (goal 2) [unit]
- FIN-10 Lists show the bookings without a receipt and without a category (goal 2) [unit]
- FIN-11 For every account the computed balance is shown and compared with the closing balance of an import that states one (goal 2) [unit]
- FIN-12 In the browser an account is created and a booking is entered, split and given a receipt (goal 2) [e2e]
- FIN-13 A section of the dashboard shows the balances of all accounts of the areas the user may read, with kind and area, and their sum; each account leads to its bookings (goal 2) [unit]
- FIN-14 Every change to a booking is kept with time, user, old and new values and is shown at the booking (goal 2) [unit]

#### Import (`IMP`)

- IMP-01 An export in the bank's XML format, as a statement (camt.053) or as an account report (camt.052), is read into bookings of an account, with its closing balance where the file states one (goal 2) [unit]
- IMP-02 Bookings read before are recognised and not imported twice (goal 2) [unit]
- IMP-03 Before anything is saved a preview shows new, already known and unreadable entries (goal 2) [unit]
- IMP-04 A file that belongs to another account is refused with a message (goal 2) [unit]
- IMP-05 In the browser a file is uploaded, previewed and imported (goal 2) [e2e]
- IMP-06 The real exports of all bank accounts of a club are imported without errors; the files stay out of the repository (goal 2) [manual]
- IMP-07 A ZIP archive from the bank with several statement files is read as one import (goal 2) [unit]

### Layer 7: Mass mail: queue and mass mail

#### Mass mail (`MASS`)

- MASS-01 A mail is written to all members, that is everybody whose status counts as a member, or to a selection by status and fee, which reaches others too, with a preview of the recipients (goal 2) [unit]
- MASS-02 The text can address each member personally with name or nickname (goal 2) [unit]
- MASS-03 In the browser a mass mail is sent and arrives once per member at the test mail server (goal 2) [e2e]
- MASS-04 Files are attached to a mass mail and every recipient gets them (goal 2) [unit]
- MASS-05 Every recipient gets the mail once; members without an address are listed instead (goal 2) [unit]
- MASS-06 A mass mail stays as a record with subject, text, attachments and every recipient with name, address and state: waiting, sent or failed (goal 2) [unit]
- MASS-07 A mass mail is deleted after a confirmation, with its recipients, its attachments and its mails still waiting in the queue (goal 2) [unit]

#### Mail (`MAIL`)

- MAIL-06 A place of its own on the settings page limits how many mails of the queue are sent per period; the others wait (goal 2) [unit]
- MAIL-07 Mails to many wait in a queue beside the direct mail; the scheduled command sends them through it. Modules may use the queue too, and whoever put a mail in learns whether it was sent or has failed (goal 2) [unit]
- MAIL-08 A mail of the queue that failed is tried again an hour later; after the fifth attempt it has failed for good and leaves the queue (goal 2) [unit]

### After this version

What the target vision in IDEA.md will need. Not built now, and nothing is
prepared for it. The lines are in `decisions/later-requirements.md`, with IDs
that continue the numbers here.

## Out of scope

| What | Why |
|------|-----|
| Sandbox for modules, guards against a module | non-goal: what the administrator installs is trusted |
| Taking over a new module version step by step, a container per module | the next request builds a new cache; simple enough to be read |
| Dashboard as a grid with dragging | the dashboard has sections in an order each user sets |
| Page of the waiting mails | deleting a mass mail takes its waiting mails along |
| Second check of rights and input inside services | they are checked in one place |
| Notification about entries of the system log, settings for it | the page shows them; 14 days are fixed |
| Forms of a module inside a page slot | special case; a slot shows content and links |
| Check that refuses another database | the operation guide names PostgreSQL |
| Tracking or collecting dues | decided on 2026-12-31, possible later |

## Coverage

| Requirement | Phase | Done |
|-------------|-------|------|
| MOD-13 | 01 | x |
| MOD-14 | 02 | x |
| MOD-15 | 01 | x |
| OPS-01 | 01 | x |
| OPS-02 | 01 | x |
| REL-01 | 01 | x |
| REL-02 | 01 | x |
| SEC-01 | 01 | x |
| SEC-06 | 01 | x |
| UI-01 | 01 | x |
| UI-02 | 01 | x |
| HOST-01 | 02 | x |
| HOST-02 | 02 | x |
| MOD-01 | 02 | x |
| MOD-02 | 02 | x |
| MOD-03 | 02 | x |
| MOD-10 | 02 | x |
| MOD-07 | 03 | x |
| MOD-08 | 03 | x |
| MOD-09 | 03 | x |
| MOD-11 | 03 | x |
| OPS-03 | 03 | x |
| MAIL-01 | F4 | x |
| MAIL-02 | F4 | x |
| MAIL-03 | 04 | x |
| MAIL-04 | 04 | x |
| MOD-29 | 04 | x |
| MOD-30 | 04 | x |
| MOD-31 | 04 | x |
| MOD-32 | 04 | x |
| MOD-33 | 04 | x |
| UI-22 | F4 | x |
| UI-23 | 04 | x |
| MOD-27 | F1 | x |
| OPS-14 | F1 | x |
| UI-18 | F1 | x |
| UI-19 | F1 | x |
| UI-21 | 02 | x |
| OPS-13 | 03 | x |
| OPS-04 | 05 | x |
| OPS-05 | 05 | x |
| AUTH-01 | 05 | x |
| AUTH-02 | 05 | x |
| SEC-02 | 05 | x |
| SEC-03 | 05 | x |
| SEC-11 | 05 | x |
| UI-25 | 05 | x |
| UI-06 | 05 | x |
| UI-10 | 05 | x |
| UI-24 | 05 | x |
| UI-26 | F2 | x |
| UI-13 | F3 | x |
| IAM-18 | F3 | x |
| SEC-12 | F3 | x |
| ROLE-09 | 05 | x |
| ROLE-10 | 05 | x |
| IAM-01 | 06 | x |
| IAM-02 | 06 | x |
| IAM-03 | 06 | x |
| IAM-04 | 06 | x |
| IAM-06 | 06 | x |
| IAM-07 | 06 | x |
| IAM-08 | 06 | x |
| MAIL-05 | 06 | x |
| MAIL-18 | 06 | x |
| SEC-10 | 06 | x |
| UI-20 | 06 | x |
| IAM-05 | 07 | x |
| ROLE-03 | 07 | x |
| ROLE-04 | 07 | x |
| ROLE-05 | 07 | x |
| ROLE-06 | 07 | x |
| ROLE-07 | 07 | x |
| ROLE-13 | 07 | x |
| ROLE-15 | F4 | x |
| ROLE-16 | F4 | x |
| MAIL-19 | F4 | x |
| MAIL-20 | F4 | x |
| ROLE-01 | F6 | x |
| ROLE-02 | F5 | x |
| ROLE-08 | 08 | x |
| ROLE-14 | 08 | x |
| ROLE-17 | F6 | x |
| MOD-35 | F6 | x |
| MOD-36 | F7 | x |
| MOD-05 | F7 | x |
| MOD-19 | F7 | x |
| MOD-37 | F7 | x |
| MOD-38 | F7 | x |
| UI-29 | F7 | x |
| UI-30 | F7 | x |
| UI-28 | F6 | x |
| UI-08 | F5 | x |
| UI-27 | F5 | x |
| MOD-34 | F5 | x |
