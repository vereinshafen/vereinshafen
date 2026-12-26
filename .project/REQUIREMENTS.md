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
- OPS-02 The first start asks once for the name of the club and the administrator account, which is an e-mail address and a password and no user name; afterwards the setup page is closed (goal 1) [e2e]
- OPS-03 Settings come from environment variables; a missing or wrong one stops the start with a message naming it (goal 4) [unit]
- OPS-04 A command on the server resets the administrator password (goal 1) [unit]
- OPS-05 A command on the server writes a backup of the database and the uploaded files into one archive (goal 1) [unit]
- OPS-06 A backup restored into a fresh installation shows the same data and files (goal 1) [e2e]
- OPS-07 Work that takes long (sending mail) runs in a background worker and is not lost by a restart (goal 1) [unit]
- OPS-08 The installation works with MariaDB in place of PostgreSQL (goal 4) [e2e]
- OPS-09 After the setup one area "Verein" and one bank account "Bankkonto" in it exist, the account with an opening balance of 0 € on 1 January of the current year; both are changed afterwards like any other (goal 1) [unit]
- OPS-10 The setup asks for the first member on a second page, after the club and the administrator: first name, last name, an e-mail address that is not the administrator's, and a password under the administrator's rule; the page can be skipped, and nothing is stored before the last page is sent or skipped. Filled in, that member exists after the setup, holds the roles "Mitglied" and "Vorstand" everywhere and logs in at once, without a mail being sent (goal 1) [unit]
- OPS-11 A backup records how many entries it holds, and a restore compares that number in its check step, before anything is written: an archive with this record that ends early, also one cut exactly between two entries, is refused with a message that says the file is incomplete; a backup written before this record existed is still restored, and a cut between two entries is not detected in it (goal 1) [unit]

### Login (`AUTH`)

- AUTH-01 The administrator logs in with the e-mail address and a password, like every other account, and logs out; the administrator has no user name (goal 1) [e2e]
- AUTH-02 Repeated wrong passwords are slowed down (goal 1) [unit]
- AUTH-03 Every page except login, setup, the web address that triggers background work, the update page, the maintenance notice and pages a module declares public (among them the pages for a forgotten password and for mailed links: invitation, new password, confirming an address) refuses access without a login (goal 1) [unit]
- AUTH-04 The administrator changes the own password (goal 1) [unit]
- AUTH-05 "Forgotten password" on the login page mails the administrator a link valid one hour to the administrator's e-mail address, with which the administrator sets a new password; the page does not reveal whether the address exists (goal 1) [unit]

### Areas, roles and rights (`ROLE`)

- ROLE-01 The administrator, or whoever holds the right for it (ROLE-08), creates, renames and archives areas (goal 1) [unit]
- ROLE-02 Rights registered by a module appear when a role is edited (goal 2) [unit]
- ROLE-03 The administrator, or whoever holds the right for it (ROLE-08), creates roles that bundle rights (goal 1) [unit]
- ROLE-04 A role is granted to an account everywhere or limited to one area, several roles per account (goal 1) [unit]
- ROLE-05 An action is refused when the account lacks the right for the area concerned (goal 1) [unit]
- ROLE-06 Roles are granted to and revoked from a member on the member's page, everywhere or for one area; an area is asked only when the role holds a right that knows areas, and the page says so when a member cannot log in for lack of an e-mail address (goal 1) [unit]
- ROLE-07 A role with the right "grant roles" names the roles its holders may grant, or all roles; a holder grants and revokes only these, and who holds it for one area only for that area (goal 1) [unit]
- ROLE-08 Every system task has a right a role can carry: maintaining roles and areas, managing mail, switching modules and their switches; a page only the administrator reached so far takes the right of the task or module it belongs to; the administrator holds every right and alone keeps the own password, the server commands and the start of an update in the browser (HOST-04) (goal 1) [unit]
- ROLE-09 After the setup three roles exist: "Mitglied" with the right to log in only, "Finanzprüfer", which is granted in addition to "Mitglied", carries no right to log in itself and holds only the right to see the finances of every area, and "Vorstand" with every right there is at that moment, logging in and granting all roles included; nobody holds them except the first member of OPS-10, who holds "Mitglied" and "Vorstand"; they are changed and deleted afterwards like any other, and a right a module brings later is not added to them (goal 1) [unit]
- ROLE-10 Whoever may maintain roles deletes a role after a confirmation that names how many members hold it; its grants end with it, it leaves the lists of roles other roles may grant, and a member left without the right to log in is treated as IAM-06 says (goal 1) [unit]

### Member login (`IAM`)

- IAM-01 The login core module is always present; whether a member can log in depends only on a role with the right "may log in" (IAM-03); there is no switch "member login", and one stored by an earlier version is ignored (goal 2) [unit]
- IAM-03 A member logs in with the e-mail address of the member record and a password, only while holding a role with the right "may log in" and not having left; wrong passwords are slowed down as for the administrator (goal 1) [unit]
- IAM-04 "Send invitation" on the member's page mails a link, valid 7 days, with which the member sets the password; it is offered to and accepted from whoever may grant at least one role and may see members, only for a member who may log in and has an e-mail address (goal 1) [unit]
- IAM-05 "Forgotten password" on the login page mails a member who may log in a link valid one hour and does not reveal whether the address exists (goal 1) [unit]
- IAM-06 From the day after leaving, or without the login right, a member cannot log in and open sessions end; joining again or getting the right back makes the account work again with the old password (goal 1) [unit]
- IAM-07 The administrator is no member and not in the member list; an e-mail address that is the administrator's leads to the administrator account, and a member with that address gets no account (goal 1) [unit]
- IAM-08 A logged-in member sees only what the roles allow: without further rights a start page with a greeting and the menu entries for the own data, changing the password and logging out (goal 1) [unit]
- IAM-09 In the browser a member is given a role, invited, sets the password from the mail and logs in (goal 1) [e2e]
- IAM-10 A logged-in member changes the own password (goal 1) [unit]
- IAM-14 Deleting a member deletes the account and the role grants of that member (goal 1) [unit]
- IAM-15 A dashboard widget outside the default set lists the members who were sent an invitation that is still valid and have set no password yet, each leading to the member, to whoever may send invitations (goal 1) [unit]
- IAM-12 Every account that logs in with a password, the administrator included, can set up a second factor on a page of its own: an authenticator app, shown as a QR code and as text and confirmed with a first code; setting up, adding and removing a factor asks for the password again, and the account gets a mail when one is added or removed (goal 1) [unit]
- IAM-16 With a second factor set up the login asks for it after the password, and until it is passed the account reaches no page and no data; a code works once, wrong codes are slowed down like wrong passwords, and a password set through "forgotten password" or an invitation does not replace the factor (goal 1) [unit]
- IAM-17 Setting up the first factor begins with ten recovery codes, made at that moment and not earlier and shown once before the factor itself is set up; each works once in place of the factor, the page says how many are left, and making new ones ends the old ones (goal 1) [unit]
- IAM-18 A role says whether a second factor is required for its holders; a member who holds such a role and has none is led to setting one up right after the password and reaches nothing else before, and cannot remove the last factor while the role is held; the roles the setup creates do not require one (goal 1) [unit]
- IAM-19 Whoever holds the right "reset second factor", which a role can carry, removes all factors and recovery codes of a member on the member's page, and the member gets a mail; for the administrator a command on the server does it; no file and no other way without the command line does, there the recovery codes are the way back (goal 1) [unit]
- IAM-20 A security key or passkey (WebAuthn) is a second factor too: an account registers several, each with a name, and removes them; a key alone is enough, without the authenticator app; keys are offered only where the installation is reached over HTTPS (goal 1) [unit]
- IAM-21 In the browser a member sets up the authenticator app, logs out and logs in with password and code, and a recovery code works once (goal 1) [e2e]
- IAM-22 In the browser an account registers a security key and logs in with it (goal 1) [e2e]
- IAM-23 In the browser the update page (HOST-04) asks the administrator for whichever factor is set up, and a security key is accepted there (goal 1) [e2e]

### Mail (`MAIL`)

- MAIL-01 The administrator, or whoever holds the right for it (ROLE-08), enters the SMTP settings and a test mail arrives (goal 1) [e2e]
- MAIL-02 Mail templates with placeholders can be edited; modules bring their own templates (goal 2) [unit]
- MAIL-03 Mails are sent in the background; failed ones are listed with the reason and can be sent again (goal 1) [unit]
- MAIL-04 When the mail server cannot be reached or the transport fails before the server took the mail, sending is tried up to three times before the mail counts as failed; a mail whose handing over ended unclear is not sent again by itself (goal 1) [unit]
- MAIL-05 Sent mails, and failed ones counted from their creation, are deleted automatically after a period set in the mail settings, 90 days by default; an empty period or 0 keeps them (goal 1) [unit]
- MAIL-06 The certificate of the mail server is checked by default; a switch in the mail settings turns the check off (goal 1) [unit]
- MAIL-07 The mail settings limit how many mails are sent per period; mails beyond the limit wait and are sent later (goal 1) [unit]
- MAIL-08 A mail the mail server refuses counts as failed at once and is not tried again by itself (goal 1) [unit]
- MAIL-09 A dashboard widget outside the default set shows the number of failed mails and leads to their list, to whoever may see the mail list (goal 1) [unit]
- MAIL-10 A dashboard widget outside the default set shows how many mails wait to be sent, to whoever may see the mail list (goal 1) [unit]
- MAIL-11 Every mail the application sends is an HTML mail with a text part made from it, so a mail program without HTML still shows the whole content with the addresses of its links; a mail a module hands over as plain text is sent with its line breaks kept (goal 1) [unit]
- MAIL-12 The mail settings hold a frame that surrounds every mail: an uploaded logo and a formatted head and foot the administrator writes (club name, address, contact); without a logo and without texts a mail shows the name of the installation above the content (goal 1) [unit]
- MAIL-13 What an administrator or a module's template brings as formatted text is made safe when it is saved and again before it is sent: scripts, forms, content loaded from elsewhere, links other than web and mail addresses and styles outside a fixed list are removed; a value put in for a placeholder is shown as text and never read as HTML (goal 1) [unit]
- MAIL-14 The text of a mail template, the head and foot of the frame and the text of a mass mail are formatted (bold, italic, heading, list, link, alignment, colour); a module's template file is formatted text or, as before, plain text, and templates and mass mails written before this change keep their wording and line breaks (goal 2) [unit]
- MAIL-15 The page of a mail template, of the frame and of a mass mail shows the finished mail in its frame as it stands in the form, with example values for the placeholders (goal 1) [unit]
- MAIL-16 From the same three pages a test mail of what stands in the form, saved or not, with example values for the placeholders and, for a mass mail, the files already attached to the draft, is sent to an address typed in, filled in with the own address; only who may edit the page may send it, it counts towards the mail limit, is marked as a test in the mail list and is no sending of the mass mail (goal 1) [unit]
- MAIL-17 In the browser a mail template is formatted with the buttons of the editor, a placeholder is put in with its button, the view is switched to the HTML source and back, and the test mail arrives at the test mail server formatted, in the frame and with a text part (goal 1) [e2e]
- MAIL-18 A mail that carries a login link (invitation, password reset, confirmation of an address; a module marks its own when it hands the mail over) never shows its text on the mail pages, whoever looks; the outgoing mail server stays with the right to manage mail, and the user guide says that this right equals the administrator (goal 1) [unit]

### Modules and extensions (`MOD`)

- MOD-01 A module outside the core, copied into the modules directory, is found and usable without any change to the core (goal 3) [e2e]
- MOD-02 The administrator switches a module or extension on and off in the interface; switched off it shows no pages, menu entries or rights (goal 2) [unit]
- MOD-03 An extension names the modules it needs and cannot be switched on without them (goal 3) [unit]
- MOD-04 A module brings menu entries, pages, rights, mail templates, server commands, translations and its own data (goal 3) [none]
- MOD-05 A module that fails the start check when switched on is shown as faulty and the rest keeps working; a module that crashes the application is switched off by a server command (goal 3) [unit]
- MOD-06 An extension adds fields, actions or sections to the pages of a module (goal 3) [unit]
- MOD-07 An example module in a repository of its own uses every extension point the core really collects from modules from outside, by the measure of DOC-03; a test in its repository fails for one it does not use (goal 3) [unit]
- MOD-08 A module creates and changes only its own tables; a change to tables of the core or of another module is refused (goal 3) [unit]
- MOD-09 Installing or updating a module runs its pending migrations; each checks what already exists, so an interrupted run can be repeated (goal 3) [unit]
- MOD-10 In Docker a module copied into the modules directory is there again, switched on as before, when a fresh container of the unchanged image starts, without any installation step (goal 4) [e2e]
- MOD-11 A module folder copied into the modules directory is found when the module page is opened, without a command, a restart, Composer or internet access, and is switched on there like any other module; a copy with the name of a core module is reported and the core module is used (goal 3) [unit]
- MOD-12 A copied module uses the libraries it brings in its own folder; where the application has the same library the application's version is used, and a module that does not work with it is shown as faulty by the start check (goal 3) [unit]
- MOD-13 Every core module is switched on in a fresh installation and after an update that brings it, without any step of the administrator (goal 2) [unit]
- MOD-17 A core module cannot be switched off, neither in the interface nor by a server command (goal 2) [unit]
- MOD-18 The module page and the list of the server command show only modules that can be switched, no core module (goal 2) [unit]
- MOD-14 A module in a repository of its own is tested there against the unchanged application; the example module shows it, and its repository's CI is the proof (goal 3) [none]
- MOD-19 A version tag in the repository of a module produces the archive an operator unpacks into the modules directory; the release workflow of the example repository is the proof (goal 3) [none]
- MOD-15 A module states which Vereinshafen versions it fits; one that does not fit or states nothing cannot be switched on and shows the reason (goal 3) [unit]
- MOD-20 A different version of a running module, recognised on any request of the application by the version its code reports, no longer runs from that request on, and the application takes it over by itself at once (start check, migrations, assets) while everything else keeps running without a notice; no click is needed (goal 3) [unit]
- MOD-21 A module whose take-over failed, for example because it was still being copied, is tried again by itself as soon as its folder has changed, and runs after a successful attempt without any step of the administrator (goal 3) [unit]
- MOD-22 When taking a module over fails, the module does not run and is shown as faulty with the message, everything else keeps working, and the administrator gets one mail per version that names the module and the message (goal 3) [unit]
- MOD-23 A changed or returned folder of a running module whose version did not change is taken over by itself, by the same rules, when the module page is opened or an update runs; the module page has no button "Übernehmen" (goal 3) [unit]
- MOD-24 The release workflow of the example module sets the version the module reports from the version tag; the release 1.0.0 of the example repository, published anew, is the proof (goal 3) [none]
- MOD-25 On the module page a switched-off module is uninstalled after a confirmation that names what is deleted: its tables, what the core keeps for it (granted rights, adapted mail templates, settings, its state) and its folder; afterwards it is no longer listed and can be installed afresh; a core module and a module another installed module needs cannot be uninstalled; existing backups stay untouched (goal 3) [unit]
- MOD-26 A module shows a block of its own on the login page, below the form, without changing the core (goal 3) [unit]
- MOD-27 A module shows a notice above every page, the login page included, without changing the core (goal 3) [unit]
- MOD-28 A module under development is used from its own folder beside the application without copying it: its tests and checks run there, and a running local installation shows an edited template or class of the module after a reload (goal 3) [manual]
- MOD-29 Every page tells the browser to run only scripts of the installation: a script written into a template runs only with the key of the page (`csp_nonce()`), event attributes (`on...=`) never; a module names in its `composer.json` the other servers its pages load scripts, styles, images, fonts, data or frames from, these are allowed on every page while it is switched on, the module page shows them before and after switching on, and a module with an unusable entry is faulty with that reason (goal 2) [unit]
- MOD-30 A module hands the messages of refused input to its forms as translation keys in its own translation domain, not as finished texts: the page shows the German text of the module's translation file, and the developer handbook names this as the practice for modules (goal 3) [unit]

### Interface (`UI`)

- UI-01 All texts of the interface are German and come from translation files, also those of modules (goal 1) [unit]
- UI-02 Every page can be used at phone width without scrolling sideways (goal 1) [e2e]
- UI-03 Lists share search, sorting and paging (goal 1) [unit]
- UI-04 The interface looks modern and consistent and reacts without reloading whole pages (goal 1) [manual]
- UI-06 The application shows the logo on the login page and in the menu and as the symbol of the browser tab (goal 1) [unit]
- UI-05 The dashboard greets the user by name and shows what the modules contribute: a row of cards, each with a headline, one line of text and a link, and below it larger boxes; a card or box appears only for an account that holds the right for what it shows, and without any of them the dashboard says that nothing is pending (goal 1) [unit]
- UI-07 The pages of a module beside its main page are reached through a submenu under the entry of the module in the menu on the left, which is open and marks the current page while one of them is shown; the page header holds only actions on what the page shows, no links to other pages of the module (goal 1) [unit]
- UI-08 Every date field offers a calendar to pick the day from and still takes a date typed as TT.MM.JJJJ (goal 1) [e2e]
- UI-09 The dashboard is made of widgets: a module brings any number of them and says which belong to its default set; an account that arranged nothing sees the default sets of all modules, and every account arranges its own dashboard by adding a widget from all those its rights allow, removing one and changing the order; the arrangement is remembered for that account, and the default widgets of a module installed later appear at the end (goal 1) [unit]
- UI-10 Every form page and every detail page shows above its title a link back to the page it belongs to, named after that page; "Abbrechen" at the bottom of a form stays (goal 1) [unit]

### Members (`MEM`)

- MEM-01 The administrator, or whoever holds the right to edit members, creates and edits a member with name, address, e-mail and nickname (goal 1) [unit]
- MEM-02 Statuses are freely definable (goal 1) [unit]
- MEM-03 Ranks are freely definable, each with its kind of fee: reduced or normal, yearly or monthly, amount (goal 1) [unit]
- MEM-04 Custom fields of the types text, number, date, yes/no and choice appear in the member form and list (goal 1) [unit]
- MEM-05 The member list is searched and filtered by status and rank (goal 1) [unit]
- MEM-06 The member list is exported as a table file (goal 1) [unit]
- MEM-07 A member who left stays on record with the membership periods; deleting a member removes the personal data of that person: the record, the custom values, the membership periods and every mail to them, and their entries as recipients of mass mails no longer name them (goal 1) [unit]
- MEM-08 In the browser a member with a custom field is created and found again in the list (goal 1) [e2e]
- MEM-09 A member has membership periods, each with the date joined and the date left; joining again adds a period, the earlier ones stay visible, and a member counts as left when the latest period has ended, and a member without a period has not left (goal 1) [unit]
- MEM-10 Saving a member whose name another member already has shows a hint and still saves (goal 1) [unit]
- MEM-11 A custom field can be set as required; the member form then does not save without a value for it (goal 1) [unit]
- MEM-12 The member list is sorted by a custom number field in the order of the numbers (goal 1) [unit]
- MEM-13 Members who have not left and lack a value for a required custom field are pointed out in the member list: a banner above the list names how many they are and leads to the list filtered to them, and each of them carries a mark in the list (goal 1) [unit]
- MEM-14 The dashboard shows a members card with the number of members who have not left, how many of them have no e-mail address and how many lack a value for a required custom field; the card leads to the member list, the hint on missing values to the list filtered to these members (goal 1) [unit]
- MEM-15 No two members have the same e-mail address, compared without regard to case; saving a second one is refused, an empty one stays allowed (goal 1) [unit]
- MEM-16 Every change to a member is logged with time, who made it and which fields, without values; the log is shown on the member's page to whoever may view members and is deleted with the member (goal 1) [unit]
- MEM-17 When someone other than the member, the administrator included, changes the e-mail address of a member, with or without an account, the change holds at once and the old address gets a notice that names the new one; the role form shows the full-control warning at the right to edit members, and the user guide says that this right lets its holder reach the account of every member it may edit (goal 1) [unit]

### Self-service (`SELF`)

- SELF-01 While "edit own data" is on, a switch set with the right for modules and switches, a logged-in member changes the own address, e-mail address, nickname and the custom fields marked "member may change"; name, status, rank with its fee and membership periods are shown read-only, other custom fields are not shown (goal 1) [unit]
- SELF-02 A new e-mail address a member enters holds only after a click on a link mailed to it, valid 24 hours; the old address gets a notice; an address another member has is refused (goal 1) [unit]
- SELF-03 A change a member makes to the own data mails the administrator who changed which fields, without values (goal 1) [unit]
- SELF-04 In the browser a member changes the own address and the administrator finds the change in the log of the member (goal 1) [e2e]

### Mass mail (`MASS`)

- MASS-01 A mail is written to all members or to a selection by status and rank, with a preview of the recipients (goal 1) [unit]
- MASS-02 No recipient gets the mail twice, and every recipient gets it unless the mass mail is stopped (MASS-07) or the mail fails, which the record shows (MASS-04); members without an address are listed instead (goal 1) [unit]
- MASS-03 The text can address each member personally with name or nickname (goal 1) [unit]
- MASS-04 A sent mass mail stays as a record with subject, text, attachments, counts and every recipient with name, address and delivery state, also after its single mails have left by MAIL-05; a period of its own in the settings, never by default, deletes mass mails automatically (goal 1) [unit]
- MASS-05 In the browser a mass mail is sent and arrives once per member at the test mail server (goal 1) [e2e]
- MASS-06 Files are attached to a mass mail and every recipient gets them (goal 1) [unit]
- MASS-07 A confirmed mass mail can be stopped; the mails not sent yet stay unsent and are shown as such (goal 1) [unit]
- MASS-08 A sent or stopped mass mail can be deleted by hand after a confirmation, with its recipients and attachments (goal 1) [unit]
- MASS-09 The dashboard shows the latest mass mails, each with subject, date, number of recipients and whether it was sent or how many mails failed, and leads to writing a new one (goal 1) [unit]
- MASS-10 The period after which sent mass mails are deleted is set only by whoever holds the right "Massenmail einstellen", which a role can carry; the right to send alone does not open that settings page (goal 1) [unit]

### Finances (`FIN`)

- FIN-01 Accounts are created as bank account or cash box, or as a kind a module adds, each with an area, an opening balance and its date (goal 1) [unit]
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
- FIN-12 The administrator, or whoever holds the right to close a year, closes a year; its bookings are read-only afterwards and corrections are new bookings (goal 1) [unit]
- FIN-13 Every change to a booking is logged with time, account and old and new values (goal 1) [unit]
- FIN-14 A switch, off by default, assigns every category to one of the four tax spheres (goal 1) [unit]
- FIN-15 In the browser an account is created and a booking is entered, split and given a receipt (goal 1) [e2e]
- FIN-16 The dashboard shows the balances of all accounts of the areas the account may read, with kind and area, and their sum; each account leads to its bookings (goal 1) [unit]
- FIN-17 The dashboard shows one card with the number of bookings without a category and one with the number of bookings without a receipt, each leading to its list (goal 1) [unit]
- FIN-18 A category can be set to need no receipts and a single booking can be marked as needing no receipt; such bookings do not count as without a receipt in the lists, on the dashboard card and on the closing page (goal 1) [unit]
- FIN-19 A dashboard widget outside the default set shows the five newest bookings with date, name and amount, each leading to its booking, to whoever may view bookings (goal 1) [unit]
- FIN-20 A dashboard widget outside the default set shows the income, the expenses and the surplus of the current year over the areas the account may read and leads to the statement, to whoever may view the statement (goal 1) [unit]
- FIN-21 In the bookings list, with any of its searches and filters (such as bookings without a category), several bookings are selected (single rows, all rows of the page, or all bookings that match the current search and filter, across pages) and given one category, one area or both in one step; each booking's change is logged like a single change; the bookings page of the statement has no selection (goal 1) [unit]
- FIN-22 The mass change leaves out every booking a single change would refuse or that has no single category and area to set (split into several parts, a transfer, in a closed year, in an area the account may not change) and then says how many bookings were changed and how many were left out for which reason; a target area the account may not book in refuses the whole step and changes nothing (goal 1) [unit]
- FIN-23 In the browser several bookings without a category are ticked in the list and get a category in one step (goal 1) [e2e]
- FIN-24 A module adds an account kind with its name, the name and the help text of the identifier field, a check of the identifier and whether accounts of the kind take a file import; while the module is switched on, the account form offers the kind and the accounts list and the dashboard name it (goal 3) [unit]
- FIN-25 An account whose kind no running module provides stays in the lists with its bookings and its balance under the name "Unbekannte Kontoart", is booked on by hand and edited like any account and keeps its kind, and takes no file import (goal 3) [unit]

### Import of account exports (`IMP`)

- IMP-01 An export in the bank's XML format, as a statement (camt.053) or as an account report (camt.052), is read into bookings of an account, with its closing balance where the file states one (goal 1) [unit]
- IMP-03 Bookings read before are recognised and not imported twice (goal 1) [unit]
- IMP-04 Before anything is saved a preview shows new, already known and unreadable entries (goal 1) [unit]
- IMP-05 A file that belongs to another account is refused with a message (goal 1) [unit]
- IMP-06 An extension adds a further file format without changing the finance module (goal 3) [unit]
- IMP-07 In the browser a file is uploaded, previewed and imported (goal 1) [e2e]
- IMP-08 The real exports of all bank accounts of the user's club are imported without errors; those of its PayPal accounts are checked with the PayPal module (goal 1) [manual]
- IMP-12 A ZIP archive from the bank with several statement files is read as one import (goal 1) [unit]
- IMP-13 The bookings page shows the date of the last import, its account and the number of new bookings, leading to a new import; the dashboard has no card for it, and the balances on the dashboard name the date of the last import of each account (goal 1) [unit]
- IMP-14 An import into a cash box is refused with a message; its bookings are entered by hand only (goal 1) [unit]
- IMP-15 An import format says by the key of the account kind which accounts it fits, kinds of modules included; a file whose format does not fit the kind of the account, and an import into an account of a kind that takes none, are refused with a message (goal 3) [unit]
- IMP-16 Without a module that adds it, the application offers no PayPal account kind and reads no PayPal file, and no page, message or help text of it names PayPal (goal 3) [unit]

### Income surplus statement (`EUR`)

- EUR-01 The statement for a period and a selection of areas shows the sums per category, income, expenses and surplus (goal 1) [unit]
- EUR-02 The statement over several areas equals the sum of the statements of each; transfers between areas appear in a separate section of a single area (goal 1) [unit]
- EUR-03 With the tax spheres switched on the statement is grouped by sphere (goal 1) [unit]
- EUR-04 Bookings without a category are shown as such and the statement warns about them (goal 1) [unit]
- EUR-05 The statement is exported as PDF (goal 1) [unit]
- EUR-06 The statement is exported as a table file (goal 1) [unit]
- EUR-07 In the browser a number of the statement leads to its bookings and from a booking to its receipt (goal 1) [e2e]
- EUR-08 The PDF is readable and suited to hand to an auditor (goal 1) [manual]
- EUR-09 The statement shows for every account of the selected areas the opening balance at the start of the period, the income, the expenses, the transfers and the closing balance at its end (for an account opened within the period, its opening balance at its opening date), on the page and in both exports; the closing balance equals the balance the account shows for that day (goal 1) [unit]

### Security (`SEC`)

- SEC-01 Before the first release the whole application is reviewed as an attacker would look at it: login, password reset and sessions, rights per area, the uploads of receipts, modules and backups, setup and restore, the public addresses (background work, update), forms against forged requests, and the headers of the responses; every finding is written down with its consequence (goal 1) [manual]
- SEC-02 Every vulnerability the review finds is closed and has a test that fails without the fix; a finding that needs a decision of the user is an open decision and not closed silently, and its details are not published before it is fixed (goal 1) [unit]
- SEC-03 The build and the release fail when a library installed with Composer, npm (the tools of the end-to-end tests, which are not shipped, excepted) or the import map has a known vulnerability; the same check runs every week without a change, and GitHub proposes updates for Composer, npm and the workflows; libraries copied into the repository are listed with their versions for a check by hand before each release (goal 1) [none]
- SEC-04 The repository says how a vulnerability is reported confidentially and which versions get fixes, and the operation guide has a page on running an installation safely (updates, HTTPS, backups, the administrator password) (goal 1) [manual]
- SEC-05 A page that names no right answers no logged-in account, whether it belongs to the core, a core module or an installed module; a page that needs only the login (the account's own data, or a page that checks the right of what it shows) says so at the page itself (goal 1) [unit]
- SEC-06 A Live Component that names no right answers no logged-in account, and one that names a right shows itself only to an account that holds it, in its own requests and inside a page; a component that checks the right of what it shows itself says so at the component (goal 1) [unit]
- SEC-07 Of all pages the running application knows, a visitor without login reaches only those declared public, and the public pages of the core and the core modules are exactly the ones named with their reason at one place; an account without any right but the one to log in reaches, besides the public ones, only the pages marked as needing the login alone (goal 1) [unit]
- SEC-08 An account that holds a finance right in one area gets no record of another area: not through a page of an area-scoped right that has the record in its address, where a page unknown to the check is reported, and not through the transfer partner, the account of an import, the split of a booking, the export and mass change of lists, and the granting and revoking of roles (goal 1) [unit]
- SEC-09 A settings card saves only with the valid token of its form; the core checks it before the card receives the input (goal 1) [unit]
- SEC-10 A stored file is delivered only to the module that names itself as its owner; the file of another owner is refused (goal 1) [unit]
- SEC-11 No address of the application or of a module skips the login because of how it begins: the exception for the developer toolbar exists only in the development environment (goal 1) [unit]
- SEC-12 A session that was not used for two hours has ended (goal 1) [unit]
- SEC-13 The link of an invitation and of a password reset stops working when its time has passed (goal 1) [unit]
- SEC-14 The session cookie is not readable by scripts, is not sent with requests from other sites that change something, and is sent only over HTTPS whenever the address of the installation (`APP_URL`) is an HTTPS address, also behind a front that is not named as a trusted proxy (goal 1) [unit]
- SEC-15 In the core and the core modules the text handed to the database as a query, or as part of one, consists only of text that is fixed in the code, and values reach it as parameters; a place that needs a name from the schema or a column of a list is named with its reason at that place, and queries with a variable glued in, planted for the proof in each kind of query call (raw queries, both query builders, sorting, the query language of the object mapper), are reported by the checks of the build (goal 1) [unit]
- SEC-16 The templates of the core and the core modules put out unescaped HTML only through the functions and at the places of one short list that gives the reason for each; an unescaped output, a function that declares its output safe and a block with escaping switched off, each planted for the proof outside the list, also inside an embedded template, are reported by the checks of the build (goal 1) [unit]
- SEC-17 Accounts come only from the core and the core modules: the administrator's account is always asked first and cannot be answered by anyone else, and a module from outside that brings accounts of its own is refused when it is switched on, with a message that says why (goal 1) [unit]
- SEC-18 Every setting the product reads from the environment outside the container goes through the one list in the product that the start check and the documentation test (DOC-02) read; a read of an environment variable past that list, planted for the proof in the core and in a core module, is reported by the checks of the build (goal 1) [unit]
- SEC-19 The preview of an uploaded bank statement that is not yet committed is shown, on its page and in the page's live updates, only to who may book in the area of its account at that moment: someone who uploaded it and has lost that right since is refused like anyone else (goal 1) [unit]
- SEC-20 Whoever writes through a service of the core or a core module acts as a login account, as the system, or as nobody, and nobody is refused: a request acts as the account that is logged in, during the login as the account that has passed its password; the system acts in server commands, in background work (scheduled tasks and queued messages, started by the command or by the call of its web address), in what the application does by itself (the setup and the restore of a backup, taking over a replaced module, the emergency files, the steps of an update without a command line), and in the steps the product offers without a login (redeeming an invitation or a password reset, asking for a reset, confirming an e-mail address), for what that step does and nothing else, also when a browser session of an account exists (goal 1) [unit]
- SEC-21 A module from outside acts as the system only in its server commands, its scheduled tasks and its queued messages, and in what it does when the core tells it of a step of the system (the setup is done, a member was deleted); in any other request, whatever a module calls acts as the account that is logged in, or as nobody, and the core hands a module no way to open the system by itself (goal 3) [unit]
- SEC-22 What the system wrote is logged and shown with the author "System", in the log of members as in the log of bookings, the first member of the setup included; the author is always the one who acts and no caller chooses it; a confirmed change of an e-mail address is logged as the member who asked for it (goal 1) [unit]
- SEC-23 The services of the core that write (areas, roles and their granting, the settings of the core through their stores, mail settings, frame and templates, resending mails, switching, uploading and uninstalling modules, backup, the second factor, the dashboard, the administrator's password) refuse a call whose actor lacks the right the action needs, or is not the account concerned where the action belongs to one account, whoever calls: a page, a Live Component or a module; what only cleans up after another action (forgetting the grants, the second factor or the dashboard of a deleted account) is open to the system only (goal 1) [unit]
- SEC-24 Every rule about what these services of the core may store holds in the service itself: a direct call with input the form would refuse (a missing or too long value, a wrong format, a password that is too short, a second setup) is refused, with the message the form shows (goal 1) [unit]
- SEC-25 The services of the members and of the login that write (members, status, rank, custom fields, the own data of a member, passwords of members, invitations) refuse a call whose actor lacks the right, and one that concerns the own account for any other account; setting the password of another member, and issuing the link of a password reset, is open to the system only, and that link leaves the login module only inside the mail (goal 1) [unit]
- SEC-26 Every rule about what these services of the members and the login may store holds in the service itself, for the values a call sets: required and typed values, lengths, the format of an e-mail address, the fields a member may change, the length of a password, that the member exists and may log in; a member whose record lacks a required value the member may not edit still saves the own data (goal 1) [unit]
- SEC-27 The services of the finances and of the mass mail that write (accounts, categories, tax spheres, bookings, closing a year, import, mass mails, their attachments and settings) refuse a call whose actor lacks the right for the area concerned; closing a year asks for its own right (goal 1) [unit]
- SEC-28 Every rule about what these services of the finances and the mass mail may store holds in the service itself: the type of a receipt, lengths, an archived area or category, an unknown category, what the import stores without trusting an earlier preview, and subject, text, placeholders and selection of a mass mail at the moment it is sent (goal 1) [unit]
- SEC-29 A public method of a service of the core or a core module that reaches a write to the database, or one of the few writing helpers named at one place as unchecked with their reason (the key-value settings, the file storage, the logs), without asking who acts is reported by the checks of the build, unless it carries its reason at the method; one planted for the proof in the core and one in a core module are found (goal 1) [unit]

### Shared hosting without a command line (`HOST`)

The environment without a command line is a local rebuild of a web space:
Apache with PHP, MariaDB 11.8, no shell, no Composer, no cron command, the
web directory not changeable.

- HOST-01 In the environment without a command line the installation in the browser asks for the database access, sets everything up and creates the administrator (goal 4) [e2e]
- HOST-02 The release archive holds everything the application needs; unpacked on the web space it runs without Composer or any command; HOST-01 is the proof (goal 4) [none]
- HOST-03 The application runs on MariaDB 11.8 LTS as on 12.3; the environment without a command line uses 11.8, so HOST-01 is the proof, and the fast tests run against it in the CI (goal 4) [none]
- HOST-04 In that environment an update is done in the browser after the new files are uploaded: only the administrator starts it, by logging in on the update page, and until it is finished everyone else sees a notice that the installation is being updated (goal 4) [e2e]
- HOST-05 An update interrupted in a step continues at that step when it is called again (goal 4) [unit]
- HOST-06 In that environment a queued mail is sent by calls of a web address alone (goal 4) [e2e]
- HOST-07 The web address for background work needs a secret token, works only a short time per call, and two calls never work at once (goal 4) [unit]
- HOST-08 Emergencies need file access only: a file switches the maintenance mode on and a file switches a module off; no file lets the administrator password be set (goal 4) [unit]
- HOST-09 A module copied into the modules directory is switched on in the interface and works, its assets included, without a command (goal 4) [unit]
- HOST-10 The installation works on a web space whose web directory cannot point to a subfolder, and no file outside the public folder can be fetched there (goal 4) [e2e]
- HOST-13 A backup is made in the browser: the same archive the server command writes (OPS-05), created in steps that continue after an interruption, not fetchable by a web address of its own and downloaded only with the right for backups, which a role can carry (goal 4) [unit]
- HOST-14 In the environment without a command line the installation in the browser restores a backup into a fresh installation, from an archive put there by file access or uploaded, and shows the same data and files (goal 4) [e2e]
- HOST-12 Whoever holds the right "Module und Schalter verwalten" uploads a module as a ZIP archive on the module page; a new module arrives switched off, and an upload of a module that is already there replaces its folder in one step, after which a running one is taken over like a copied one (goal 4) [unit]
- HOST-15 An uploaded archive that is no usable module (no ZIP, more than one module folder, no usable `composer.json`, a file path that leaves the folder, the id or package of a core module, larger than the server accepts) is refused with a message that says why, and nothing on the server changes (goal 4) [unit]
- HOST-11 On the user's Hetzner Webhosting the installation, a mail and an update work (goal 4) [manual]

### Build and release (`REL`)

- REL-01 Every push runs the linter and the fast tests on the host's CI (goal 3) [none]
- REL-02 A version tag builds the Docker image and the release archive (goal 4) [none]
- REL-03 A version tag publishes the documentation of that version at https://vereinshafen.github.io/docs/ and leaves the homepage untouched; the release is the proof (goal 4) [none]
- REL-10 The homepage is light or dark as the visitor's device is set, and a switch on the page changes it and is remembered on that device; logo and text stay readable in both (goal 4) [manual]
- REL-04 The homepage at https://vereinshafen.github.io, kept in the Pages repository apart from the application, says in German what Vereinshafen is and for whom and leads to the guides, the download of the newest release and GitHub (goal 4) [manual]
- REL-05 Application, example module, Docker image and Composer packages carry the organisation `vereinshafen` (`vereinshafen/vereinshafen`, `vereinshafen/module-example`, `ghcr.io/vereinshafen/vereinshafen`, packages `vereinshafen/module-<id>`), in code, documentation and the example module's repository; the example module's CI and the release are the proof (goal 4) [none]
- REL-06 The READMEs of the application and of the example module open with the banner and carry badges for the checks of the CI, the licence and the newest version, and screenshots of the application; a command makes the screenshots anew from the end-to-end installation (goal 3) [none]
- REL-07 Homepage, documentation and the organisation's profile page show the logo; the picture for the organisation's profile and the preview picture for shared links lie ready as files for the user to upload (goal 3) [none]
- REL-08 Logo and banner, an anchor under a roof in the harbour blue of the interface as the user chose it, look right in the application, on the homepage, in the documentation and on GitHub (goal 1) [manual]
- REL-09 Once the first release exists, the homepage leads to the guides at `/docs/` and to the download of the newest release and no longer says that no version can be downloaded; the release is the proof (goal 4) [none]
- REL-11 The README of the application addresses someone who wants to use Vereinshafen or set it up for their club: it says what Vereinshafen is and for whom, shows the screenshots, says in short how to get it running (the download, with Docker or on webspace) and leads to the operation guide; for developers it keeps one short paragraph that leads to the developer guide, which holds the setup and the check commands (goal 4) [manual]
- REL-12 The repository holds a list of every library of others the application ships (installed with Composer, loaded through the import map, copied into the repository), each with version and licence; it is made from the package lists by a command, the build fails when it is out of date or names a licence outside the allowed ones, and the release packages contain the list and the licence texts (goal 1) [none]

### Documentation (`DOC`)

They hold at the close of every phase, measured against what is built so
far, and belong to no single phase.

- DOC-01 Every server command is described in the operation guide (goal 4) [unit]
- DOC-02 Every setting is described in the operation guide (goal 4) [unit]
- DOC-03 Every extension point the core and the core modules really collect from modules is named in the developer handbook: every interface whose services they tag by themselves, every method of the module manifest that delivers something, and what the core reads or records per module (public pages, sources on other servers, style sheets, script controllers, stored files by their owner); the test takes the interfaces from the running application, not from a list kept by hand, and names only the places where it asks per module; an interface the core gathers only from itself and core modules (account providers, SEC-17; the providers of rights) carries no such tag and is none for modules from outside (goal 3) [unit]
- DOC-04 The documentation builds without warnings and every link in it resolves (goal 3) [unit]
- DOC-05 The guides can be followed without asking: installation, backup and restore, and the way from the exports to the statement (goal 1) [manual]
- DOC-06 The developer handbook describes how a module in a repository of its own is tested, released and installed and how it states the versions it fits, from phase 24 on how a replaced module is taken over, and from phase 25 on how a module is uploaded and uninstalled (goal 3) [unit]
- DOC-07 Every way of operating without a command line that is built (installation, update, background work, backup and restore, emergencies) is described in the operation guide (goal 4) [unit]
- DOC-08 Roles and their granting, the login of members and the own data of a member are described in the user guide as far as they are built (goal 1) [unit]
- DOC-09 From phase 42 on, for every extension point measured by DOC-03 the developer handbook says what the core secures by itself and what is left to the author of the module (goal 3) [unit]
- DOC-10 From phase 45 on, the developer handbook describes the services of the core and the core modules a module writes data with, each with its public methods and what it checks by itself: areas, roles and their granting, members with status, rank and custom fields, bank and cash accounts, categories, bookings with splits, transfers and receipts, closing a year, mass mails, reading an account export from a file without an upload, the mail settings, and letting the background work run once from a command; the test reads the chapter on these services, takes the public methods of each described class from the code and fails for a described class or method the application does not have, for a public method of a described class the chapter does not name, and for a subject of this list the chapter leaves out (goal 3) [unit]
- DOC-11 From phase 45 on, the developer handbook describes the services for login accounts and passwords (running the setup, which creates the administrator; setting the password of the administrator; setting the password of a member) with the warning to use them from a server command only and never behind a form or an address of the module, and says who acts when a module calls a service: the account logged in during a request, the system in the module's server commands, scheduled tasks and queued messages and on an event of a step of the system (SEC-20, SEC-21), so that a page checks the right before it queues work; its example of a module's command uses a service without a login account or a password (goal 3) [unit]

## Later

What the target vision in IDEA.md will need, not built yet. No test level
until a milestone takes it in.

- DUE-01 Fee reminder: claims from the rank, matching of payments, reminder mail. Conditions: a reminder or invoice is a business letter and is kept 6 years, so it is deleted neither with the member nor by the period for sent mails (MAIL-05); deleting a member removes the link between a booking and the member, never the booking
- IMP-09 FinTS/HBCI retrieval from the bank, as an extension of finances in a repository of its own
- IMP-11 Further file formats (MT940, bank CSV)
- IAM-11 Roles are passed to connected software as groups
- IAM-13 A default role every member holds, and invitations to all members at once
- IAM-02 Login providers as modules in repositories of their own, installed by the operator: OIDC, read-only LDAP, SAML, SCIM
- INV-01 Inventory with QR labels, single and bulk items, as a module in a repository of its own
- PWD-01 Password manager with OTP, shared by role and area, access log, as a module in a repository of its own
- WEB-01 Website builder with several websites, addresses and legal pages, as a module in a repository of its own
- MOD-16 A module the application delivers as optional arrives switched off, also with an update, and is listed on the module page

## Out of scope

| What | Why |
|------|-----|
| Accounts for non-members | Non-goal: only members and the administrator log in |
| Per-user encryption of password entries | Non-goal: a forgotten password must not be a problem |
| Writable LDAP | Non-goal |
| Sandbox for modules | Non-goal: installed modules are trusted |
| PayPal in the application itself: the account kind, the import of the activity file (IMP-02, built in phase 09 and removed in phase 51) and the retrieval through the PayPal interface (IMP-10) | Decided on 2026-12-26: all of PayPal lives in the module `module-finance-paypal` in a repository of its own |
| Official tax form (Anlage EÜR) | Possible later; milestone 1 has the plain statement |
| Several clubs in one installation | Possible later |

## Coverage

| Requirement | Phase | Done |
|-------------|-------|------|
| OPS-01 | 01 | x |
| OPS-02 | 27 | x |
| OPS-03 | 01 | x |
| OPS-08 | 01 | x |
| AUTH-01 | 27 | x |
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
| MOD-13 | 12 | x |
| MOD-17 | 12 | x |
| MOD-18 | 12 | x |
| MOD-14 | 14 | x |
| MOD-19 | 14 | x |
| MOD-15 | 14 | x |
| MOD-20 | 24 | x |
| MOD-21 | 24 | x |
| MOD-22 | 24 | x |
| MOD-23 | 24 | x |
| MOD-24 | 24 | x |
| MOD-25 | 25 | x |
| MAIL-01 | 04 | x |
| MAIL-02 | 04 | x |
| MAIL-03 | 04 | x |
| MAIL-04 | 13 | x |
| MAIL-05 | 13 | x |
| MAIL-06 | 13 | x |
| MAIL-07 | 13 | x |
| MAIL-08 | 13 | x |
| OPS-07 | 04 | x |
| MEM-01 | 05 | x |
| MEM-02 | 05 | x |
| MEM-03 | 05 | x |
| MEM-04 | 05 | x |
| MEM-05 | 05 | x |
| MEM-06 | 05 | x |
| MEM-07 | 05 | x |
| MEM-08 | 05 | x |
| MEM-09 | 12 | x |
| MEM-10 | 12 | x |
| MEM-11 | 12 | x |
| MEM-12 | 12 | x |
| MEM-13 | 15 | x |
| MEM-14 | 15 | x |
| MASS-01 | 06 | x |
| MASS-02 | 06 | x |
| MASS-03 | 06 | x |
| MASS-04 | 06 | x |
| MASS-05 | 06 | x |
| MASS-06 | 13 | x |
| MASS-07 | 13 | x |
| MASS-08 | 13 | x |
| MASS-09 | 15 | x |
| FIN-01 | 07 | x |
| FIN-02 | 07 | x |
| FIN-03 | 07 | x |
| FIN-04 | 07 | x |
| FIN-05 | 07 | x |
| FIN-06 | 07 | x |
| FIN-07 | 07 | x |
| FIN-11 | 07 | x |
| FIN-14 | 07 | x |
| FIN-08 | 08 | x |
| FIN-09 | 08 | x |
| FIN-10 | 08 | x |
| FIN-12 | 08 | x |
| FIN-13 | 08 | x |
| FIN-15 | 08 | x |
| FIN-16 | 07 | x |
| FIN-17 | 08 | x |
| FIN-18 | F3 | x |
| IMP-01 | 09 | x |
| IMP-03 | 09 | x |
| IMP-04 | 09 | x |
| IMP-05 | 09 | x |
| IMP-06 | 09 | x |
| IMP-07 | 09 | x |
| IMP-08 | 09 | x |
| IMP-12 | 09 | x |
| IMP-13 | 29 | x |
| EUR-01 | 10 | x |
| EUR-02 | 10 | x |
| EUR-03 | 10 | x |
| EUR-04 | 10 | x |
| EUR-05 | 10 | x |
| EUR-06 | 10 | x |
| EUR-07 | 10 | x |
| EUR-08 | 10 | x |
| IAM-01 | 36 | x |
| IAM-03 | 16 | x |
| IAM-04 | 16 | x |
| IAM-05 | 16 | x |
| IAM-06 | 16 | x |
| IAM-07 | 16 | x |
| IAM-08 | 16 | x |
| IAM-09 | 16 | x |
| IAM-10 | 16 | x |
| IAM-14 | 16 | x |
| MEM-15 | 16 | x |
| ROLE-06 | 16 | x |
| ROLE-07 | 17 | x |
| ROLE-08 | 36 | x |
| ROLE-09 | 35 | x |
| ROLE-10 | 35 | x |
| SELF-01 | 18 | x |
| SELF-02 | 18 | x |
| SELF-03 | 18 | x |
| SELF-04 | 18 | x |
| MEM-16 | 18 | x |
| MEM-17 | 33 | x |
| HOST-01 | 19 | x |
| HOST-02 | 19 | x |
| HOST-03 | 19 | x |
| HOST-10 | 19 | x |
| HOST-04 | 20 | x |
| AUTH-05 | 36 | x |
| HOST-05 | 20 | x |
| HOST-06 | 20 | x |
| HOST-07 | 20 | x |
| HOST-08 | 20 | x |
| HOST-09 | 20 | x |
| HOST-13 | 20 | x |
| HOST-14 | 20 | x |
| HOST-12 | 25 | x |
| HOST-15 | 25 | x |
| OPS-05 | 20 | x |
| OPS-06 | 20 | x |
| REL-02 | 11 | x |
| REL-03 | 21 | x |
| REL-04 | 21 | x |
| REL-05 | 21 | x |
| REL-06 | 22 | x |
| REL-07 | 22 | x |
| REL-08 | 22 | x |
| REL-09 | 11 | x |
| REL-10 | 23 | x |
| REL-11 | 26 | x |
| OPS-09 | 27 | x |
| OPS-10 | 36 | x |
| OPS-11 | 44 | x |
| UI-07 | 28 | x |
| UI-08 | 28 | x |
| UI-09 | 29 | x |
| UI-10 | 28 | x |
| FIN-19 | 30 | x |
| FIN-20 | 30 | x |
| FIN-21 | 31 | x |
| FIN-22 | 31 | x |
| FIN-23 | 31 | x |
| MOD-26 | 32 | x |
| MOD-27 | 32 | x |
| MOD-28 | 32 | x |
| MOD-29 | 33 | x |
| SEC-01 | 33 | x |
| SEC-02 | 33 | x |
| SEC-03 | 33 | x |
| SEC-04 | 33 | x |
| MAIL-09 | 30 | x |
| MAIL-10 | 30 | x |
| REL-12 | 33 | x |
| MAIL-11 | 34 | x |
| MAIL-12 | 34 | x |
| MAIL-13 | 34 | x |
| MAIL-14 | 34 | x |
| MAIL-15 | 34 | x |
| MAIL-16 | 34 | x |
| MAIL-17 | 34 | x |
| MAIL-18 | 33 | x |
| IAM-15 | 30 | x |
| IAM-12 | 37 | x |
| IAM-16 | 37 | x |
| IAM-17 | 37 | x |
| IAM-18 | 37 | x |
| IAM-19 | 37 | x |
| IAM-20 | 38 | x |
| IAM-21 | 37 | x |
| IAM-22 | 38 | x |
| UI-06 | 22 | x |
| UI-02 | 11 | x |
| UI-04 | 11 | x |
| HOST-11 | 11 | x |
| UI-05 | 15 | x |
| MOD-30 | 40 | x |
| IAM-23 | 38 | x |
| EUR-09 | 41 | x |
| MASS-10 | 41 | x |
| IMP-14 | 41 | x |
| FIN-24 | 50 | x |
| FIN-25 | 50 | x |
| IMP-15 | 50 | x |
| IMP-16 | 51 | x |
| SEC-05 | 42 | x |
| SEC-06 | 42 | x |
| SEC-07 | 42 | x |
| SEC-08 | 43 | x |
| SEC-09 | 42 | x |
| SEC-10 | 42 | x |
| SEC-11 | 42 | x |
| SEC-12 | 43 | x |
| SEC-13 | 43 | x |
| SEC-14 | 43 | x |
| SEC-15 | 43 | x |
| SEC-16 | 43 | x |
| SEC-17 | 42 | x |
| SEC-18 | 43 | x |
| SEC-19 | 44 | x |
| SEC-20 | 46 | x |
| SEC-21 | 46 | x |
| SEC-22 | 46 | x |
| SEC-23 | 47 | x |
| SEC-24 | 47 | x |
| SEC-25 | 48 | x |
| SEC-26 | 48 | x |
| SEC-27 | 49 | x |
| SEC-28 | 49 | x |
| SEC-29 | 49 | x |
