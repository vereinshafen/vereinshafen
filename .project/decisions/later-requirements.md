# Requirements for later

Not built now, and nothing is prepared for it. A line is agreed as a wish, not as
a plan: when its time comes it is looked at again, and it may well be built simpler.

## 1 Foundation: kernel, modules, scheduled work, direct mail

- MOD-18 A module names the modules it needs under `requires` in its `composer.json`, each by its id with the versions of it that fit, and cannot be switched on and does not run while one of them is missing or there in a version that does not fit; the module page then names the module, the version asked for and the version found [unit]
- OPS-07 A command on the server writes a backup of the database and the uploaded files into one archive [unit]
- OPS-08 A backup restored into a fresh installation shows the same data and files [e2e]
- OPS-09 A backup records how many entries it holds, and a restore compares that number before it changes anything of the installation: a backup that ends early, also one cut exactly between two entries, is refused with a message that says the file is incomplete; any other file is refused as no backup [unit]
- OPS-10 The archive of a release, unpacked on a server with PHP, a web server and PostgreSQL and without Docker, following the guide, reaches the setup page [e2e]
- OPS-11 When the application cannot work (the database refuses the connection or does not answer it within 5 seconds, PHP ends with an error it cannot catch, runs out of memory or time, or cannot start), the web server of the image answers with one small static 5xx page, as long as nothing of the answer was sent yet, and the operation guide gives the same setting for nginx; what the application still answers itself (UI-17, a notice of the application that it is not available for a moment) reaches the reader unchanged; that notice looks like the static page; once the database is back the application works without a restart and whoever was logged in still is [e2e]
- HOST-03 A backup is made in the browser: a click queues it, the background work creates the same archive the server command writes (OPS-07), and the page shows that it is being created, then offers the download, or says that it failed; it is not fetchable by a web address of its own and created and downloaded only by whoever holds `app.settings` (ROLE-10) [unit]
- MAIL-09 Mail templates with placeholders can be edited; modules bring their own templates [unit]
- MAIL-10 Every mail the application sends is an HTML mail with a text part made from it, so a mail program without HTML still shows the whole content with the addresses of its links; a mail a module hands over as plain text is sent with its line breaks kept [unit]
- MAIL-11 Every mail has the same layout of the core, with the name of the installation above the content; it holds no image, and nobody changes it in the application [unit]
- MAIL-12 What an administrator or a module's template brings as formatted text is made safe when it is saved and again before it is sent: scripts, forms, content loaded from elsewhere, links other than web and mail addresses and styles outside a fixed list are removed; a value put in for a placeholder is shown as text and never read as HTML [unit]
- MAIL-13 The text of a mail template and the text of a mass mail are formatted (bold, italic, heading, list, link, alignment, colour); a module's template file is formatted text or plain text [unit]
- MAIL-14 The page of a mail template and of a mass mail shows the finished mail as it stands in the form, with example values for the placeholders [unit]
- MAIL-15 From the same two pages a test mail of what stands in the form, saved or not, with example values for the placeholders and, for a mass mail, the files already attached to the draft, is sent to an address typed in, filled in with the own address; only who may edit the page may send it; it is sent like every single mail (MAIL-03), and the page says how it went; it is no sending of the mass mail [unit]
- MAIL-16 In the browser a mail template is formatted with the buttons of the editor, a placeholder is put in with its button, the view is switched to the HTML source and back, and the test mail arrives at the test mail server formatted and with a text part [e2e]
- MAIL-17 Whoever may manage mails sees at the top of the dashboard that the mail server does not work at the moment, from the first mail that fails for that reason until the next one that is sent: it cannot be reached, refuses the connection, the login or the sender, or the mail server is not set or unusable; a mail or a recipient that is refused or postponed does not cause the notice [unit]
- MOD-19 A copied module uses the libraries it brings in its own folder; where the application has the same library, the application's version is used and nothing of the module's copy, and a module whose container cannot be built with it is faulty (MOD-10) [unit]
- MOD-20 The release workflow of the example module sets the version the module reports from the version tag; the release 1.0.0 of the example repository, published anew, is the proof [none]
- MOD-21 On the module page a switched-off module is uninstalled after a confirmation that names what is deleted: its tables, what the core keeps for it (granted rights, adapted mail templates, settings, its state) and its folder; afterwards it is no longer listed and can be installed afresh; a module another installed module needs cannot be uninstalled; existing backups stay untouched [unit]
- MOD-22 A module shows a block of its own on the login page, below the form, without changing the core [unit]
- MOD-23 A module shows a notice above every page, the login page included, without changing the core [unit]
- MOD-24 A module names in its `composer.json` the script and style files it brings, bundled ready by its author; while the module runs, the core delivers exactly these files from the folder of the module at `/modules/<module id>/<path>`, without a login, and no other file of the folder, and loads them on every page, the script with the key of the page (MOD-15); a file replaced in the folder is delivered as it lies there from the next page on [unit]
- MOD-25 In the browser a Stimulus controller from the bundled script of a module works on a page of the module: the script imports Stimulus under the fixed name `@hotwired/stimulus` and the Stimulus application of the core, exported as `app`, under `vereinshafen/stimulus`, which the import map of the core resolves and which belong to the module interface; the controller runs in the one application of the core, also on the first page after the module was switched on or replaced and without a reload by hand, each library is requested once, and the browser reports no violation of the content security policy on the page [e2e]

## 2 Users: login, areas and rights

- OPS-12 The setup asks for the first member on a second page, after the club and the administrator: first name, last name, an e-mail address that is not the administrator's, and a password under the administrator's rule; the page can be skipped, and nothing is stored before the last page is sent or skipped. Filled in, that member exists after the setup, holds the role "Vorstand" everywhere and logs in at once, without a mail being sent [unit]
- ROLE-11 A role with the right "grant roles" names the roles its holders may grant, or all roles; a holder grants and revokes only these, and who holds it for one area only for that area [unit]
- ROLE-12 The list of roles shows for every role how many members hold it, each member counted once however many areas the grants name [unit]
- IAM-09 Every user that logs in with a password, the administrator included, can set up a second factor on a page of its own: an authenticator app, shown as a QR code and as text and confirmed with a first code; setting up, adding and removing a factor asks for the password again, and the user gets a mail when one is added or removed [unit]
- IAM-10 A section of the dashboard lists the members who were sent an invitation that is still valid and have set no password yet, each leading to the member, to whoever may send invitations [unit]
- IAM-11 With a second factor set up the login asks for it after the password, and until it is passed the user reaches no page and no data; a code works once, wrong codes are slowed down like wrong passwords, and a password set through "forgotten password" or an invitation does not replace the factor [unit]
- IAM-12 Setting up the first factor begins with ten recovery codes, made at that moment and not earlier and shown once before the factor itself is set up; each works once in place of the factor, the page says how many are left, and making new ones ends the old ones [unit]
- IAM-13 A role says whether a second factor is required for its holders; a member who holds such a role and has none is led to setting one up right after the password and reaches nothing else before, and cannot remove the last factor while the role is held; the roles the setup creates do not require one [unit]
- IAM-14 Whoever holds the right "reset second factor", which a role can carry, removes all factors and recovery codes of a member on the member's page, and the member gets a mail; for the administrator a command on the server does it; no file and no other way without the command line does, there the recovery codes are the way back [unit]
- IAM-15 A security key or passkey (WebAuthn) is a second factor too: a user registers several, each with a name, and removes them; a key alone is enough, without the authenticator app; keys are offered only where the installation is reached over HTTPS [unit]
- IAM-16 In the browser a member sets up the authenticator app, logs out and logs in with password and code, and a recovery code works once [e2e]
- IAM-17 In the browser a user registers a security key and logs in with it [e2e]
- UI-14 Every right has one line that says what it allows, which the core or the module brings with the right and the role form shows with its name [unit]
- LOG-01 The core has one change log that the core and every installed module write to through one service: an entry holds the time, who acted (a user, the administrator included, or the system), the part of the core or the module it comes from, the kind of action, what it concerns with a name to show, and as the writer chooses the changed fields alone or the old and new values; no entry is changed or removed through the service [unit]
- LOG-02 "System > Protokoll" shows all entries, newest first, searched and filtered by where an entry comes from, by who acted and by a period; the page is for the administrator and for whoever holds the right "Protokoll ansehen", which carries the mark of full control because the log shows values of every area [unit]
- LOG-03 The core writes an entry for every change to roles and their rights, for granting and revoking a role, for the system settings, for mail templates, for uploading, switching on and off and uninstalling a module, for downloading a backup, and for resetting a second factor [unit]
- LOG-04 No entry of the log is ever changed, also not when the member it names is deleted; whoever holds `app.settings` sets in the settings after how many days entries are deleted, 365 by default, and the daily run then deletes the whole entries, whoever wrote them; what has to be kept longer is kept by its part of the core or its module itself, as the finances do (FIN-14) [unit]
- LOG-05 Members, finances, mass mail and the users write to the common log: the members (a member; only the changed fields, never values), the finances (account, closing and reopening a year, import; a change to a booking stays in their own log, FIN-14), the mass mail (sent, stopped, deleted) and the users, whose entries come from the core (password of the administrator reset by the server command), and the page of a member shows the entries about that member from it [unit]
- LOG-06 Wherever the application names who did something (the common log, a closed year, a mass mail), a member shows with the name whatever the status, and a deleted member in the log with the name the entry holds and elsewhere as a neutral text ("gelöschtes Mitglied"), never as an internal key [unit]
- LOG-07 The log is a service of its own, and each part of the core and each module decides whether it writes to it; it is for what can matter in a later dispute. The mass mail writes one entry per recipient when it is certain what became of the mail, with its number, the address and the state (sent, failed, not sent), without the text; the mail interface and the queue write none by themselves, so an invitation or "forgotten password" leaves none [unit]

## 3 Interface: pages, lists, dashboard

- UI-15 The message of a successful action stands beside the button that caused it, and the page does not move; when the action leads to another page, or its place on the page is gone (a deleted row), the message stands at the top and the page goes there; a message seen once does not come back with "Zurück" and "Vorwärts" of the browser [e2e]
- UI-16 Messages reach a screen reader and are seen on a phone, where a message beside a button leaves the button its full size [manual]
- UI-17 An unexpected error ends only what was just done, and the application stays usable: when an action fails (a form, a button), the reader stays on the page, gets an error message and keeps what was typed (without JavaScript the page is loaded anew with the message, and the input is gone); when a page cannot be opened, the message stands in the frame of the application with its menu. The message says that something went wrong and that it is not certain whether the input was saved, and shows an error number, which stands with the error in the log of the server, and nothing else technical; it stands at the top [e2e]

## 5 Members

- MEM-19 Saving a member whose name another member already has shows a hint and still saves [unit]
- MEM-20 The member list is sorted by a custom number field in the order of the numbers [unit]
- MEM-21 Members whose status counts as a member and who lack a value for a required custom field are pointed out in the member list: a banner above the list names how many they are and leads to the list filtered to them, and each of them carries a mark in the list [unit]
- MEM-22 Every change to a member is written to the common log (LOG-05) with time, who made it and which fields, without values; the entries are shown on the member's page to whoever may view members, and stay in the common log unchanged when the member is deleted (LOG-04) [unit]
- MEM-23 When someone other than the member, the administrator included, changes the e-mail address of a member, with or without a user, the change holds at once and the old address gets a notice that names the new one; the role form shows the full-control warning at the right to edit members, and the user guide says that this right lets its holder reach the user of every member it may edit [unit]
- SELF-04 A change a member makes to the own data mails the administrator who changed which fields, without values [unit]

## 6 Finances: bookings, import

- FIN-15 Whoever holds the right to close a year closes it; its bookings are read-only afterwards and corrections are new bookings [unit]
- FIN-16 The dashboard shows one card with the number of bookings without a category and one with the number of bookings without a receipt, each leading to its list [unit]
- FIN-17 A category can be set to need no receipts and a single booking can be marked as needing no receipt; such bookings do not count as without a receipt in the lists, on the dashboard card and on the closing page [unit]
- FIN-18 A section of the dashboard shows the five newest bookings with date, name and amount, each leading to its booking, to whoever may view bookings [unit]
- FIN-19 In the bookings list, with any of its searches and filters (such as bookings without a category), several bookings are selected (single rows, all rows of the page, or all bookings that match the current search and filter, across pages) and given one category, one area or both in one step; each booking's change is logged like a single change; the bookings page of the statement has no selection [unit]
- FIN-20 The mass change leaves out every booking a single change would refuse or that has no single category and area to set (split into several parts, a transfer, in a closed year, in an area the user may not change) and then says how many bookings were changed and how many were left out for which reason; a target area the user may not book in refuses the whole step and changes nothing [unit]
- FIN-21 In the browser several bookings without a category are ticked in the list and get a category in one step [e2e]
- IMP-08 The bookings page shows the date of the last import, its account and the number of new bookings, leading to a new import, and the balances on the dashboard name the date of the last import of each account [unit]

## A module of its own: PayPal

Built after this version, in a repository of its own. What it needs of the core is added
to the module interface together with it; whether it needs an account kind of its own or
only a file format is decided then.
- FIN-22 A module adds an account kind with its name, the name and the help text of the identifier field, a check of the identifier and whether accounts of the kind take a file import; while the module is switched on, the account form offers the kind and the accounts list and the dashboard name it [unit]
- FIN-23 An account whose kind no running module provides stays in the lists with its bookings and its balance and takes no new ones [unit]
- IMP-09 A module adds a further file format without changing the core [unit]
- IMP-10 An import format says by the key of the account kind which accounts it fits, kinds of modules included; a file whose format does not fit the kind of the account, and an import into an account of a kind that takes none, are refused with a message [unit]
- MOD-26 A module shows a section of its own on the import page of the finances, below the card with the upload form, without changing the core; without a contribution the page stays as it is [unit]

## A module of its own: income surplus statement (EÜR)

Built after this version, in a repository of its own. It only reads the bookings; the
interface for that is added to the module interface together with it. It brings
a settlement per area, for example per event, and the library for its PDF.
- EUR-01 The statement for a period and a selection of areas shows the sums per category, income, expenses and surplus [unit]
- EUR-02 The statement over several areas equals the sum of the statements of each; transfers between areas appear in a separate section of a single area [unit]
- EUR-03 With the tax spheres switched on the statement is grouped by sphere [unit]
- EUR-04 Bookings without a category are shown as such and the statement warns about them [unit]
- EUR-05 The statement is exported as PDF [unit]
- EUR-06 The statement is exported as a table file [unit]
- EUR-07 A number of the statement leads to its bookings and from a booking to its receipt [unit]
- EUR-08 The PDF is readable and suited to hand to an auditor [manual]
- EUR-09 The statement shows for every account of the selected areas the opening balance at the start of the period, the income, the expenses, the transfers and the closing balance at its end (for an account opened within the period, its opening balance at its opening date), on the page and in both exports; the closing balance equals the balance the account shows for that day [unit]
- EUR-10 The page of the year closing leads for every year, closed or open, to the statement of that year on the page and to its two exports (EUR-05, EUR-06), only for whoever may view the statement [unit]
- FIN-24 A switch, off by default, assigns every category to one of the four tax spheres; it is a card of the system settings page [unit]
- FIN-25 A section of the dashboard shows the income, the expenses and the surplus of the current year over the areas the user may read and leads to the statement, to whoever may view the statement [unit]

## A module of its own: finding a date

Built after this version, in a repository of its own. It needs the members (milestone 5),
and the queue (milestone 7) only for the mail with the result. Open: who is invited, and
whether people without a login can vote through a link.
- POLL-01 Whoever holds the right for it creates a poll with a title, a description and several proposed dates [unit]
- POLL-02 A participant answers each proposed date with "Ja", "Zur Not" or "Nein" and can change the answers while the poll is running [unit]
- POLL-03 An overview shows all answers and which date fits best [unit]
- POLL-04 Whoever created the poll sets the date and thereby ends the poll; the result stands in the poll [unit]
- POLL-05 A switch of each poll, off at first, sends the result by mail [unit]
- POLL-06 The dashboard shows a user the running polls that the user has not answered yet [unit]

## A module of its own: tasks

An idea only, without requirements so far: tasks with a Kanban board, in a repository of its own.

## 7 Mass mail: queue and mass mail

- MASS-08 A confirmed mass mail can be stopped; the mails not sent yet stay unsent and are shown as such [unit]
- MASS-09 The dashboard shows the latest mass mails, each with subject, date, number of recipients and whether it was sent or how many mails failed, and leads to writing a new one [unit]
- MASS-10 Sent mass mails are deleted automatically only after a period of their own, empty by default, which only whoever holds the right "Serienmail einstellen", which a role can carry, sets; the right to send alone does not show its card on the system settings page [unit]
- MASS-11 On the page of a sent (not stopped) mass mail with failed recipients, whoever may send mass mails sends it again to all of these at once, after a confirmation: each to the address the member has now, which the record then shows; a member without an address shows as such, a deleted one is left out, and the others get nothing [unit]

## The first release

The first version is not a release yet. These hold before one is published.
- SEC-07 Before the first release the whole application is reviewed as an attacker would look at it: login, password reset and sessions, rights per area, the uploads of receipts and modules, the setup, the public addresses, forms against forged requests, and the headers of the responses; every finding is written down with its consequence [manual]
- SEC-08 Every vulnerability the review finds is closed and has a test that fails without the fix; a finding that needs a decision of the user is an open decision and not closed silently, and its details are not published before it is fixed [unit]
- SEC-09 The repository says how a vulnerability is reported confidentially and which versions get fixes, and the operation guide has a page on running an installation safely (updates, HTTPS, the administrator password) [manual]
- REL-03 A version tag builds the Docker image and publishes it [none]
- REL-04 The READMEs of the application and of the example module open with the banner and carry badges for the checks of the CI, the licence and the newest version, and screenshots of the application [none]
- REL-05 The README of the application addresses someone who wants to use Vereinshafen or set it up for their club: it says what Vereinshafen is and for whom, shows the screenshots, says in short how to get it running with Docker and leads to the operation guide; for developers it keeps one short paragraph that leads to the developer guide, which holds the setup and the check commands [manual]
- REL-06 The image contains the licence texts of the libraries it ships; where a library comes without one, as JavaScript and CSS do, the text lies beside it in the repository [none]

## Homepage

- REL-07 A version tag publishes the documentation of that version at https://vereinshafen.github.io/docs/ and leaves the homepage untouched; the release is the proof [none]
- REL-08 The homepage at https://vereinshafen.github.io, kept in the Pages repository apart from the application, says in German what Vereinshafen is and for whom and leads to the guides, the download of the newest release and GitHub [manual]
- REL-09 Homepage, documentation and the organisation's profile page show the logo; the picture for the organisation's profile and the preview picture for shared links lie ready as files for the user to upload [none]
- REL-10 Logo and banner, an anchor under a roof in the harbour blue of the interface as the user chose it, look right in the application, on the homepage, in the documentation and on GitHub [manual]
- REL-11 Once the first release exists, the homepage leads to the guides at `/docs/` and to the download of the newest release and no longer says that no version can be downloaded; the release is the proof [none]
- REL-12 The homepage is light or dark as the visitor's device is set, and a switch on the page changes it and is remembered on that device; logo and text stay readable in both [manual]

## Release and documentation (beside the layers)

- REL-13 A version tag attaches to the release an archive for a server without Docker that holds the application as the image of that tag holds it, taken from the same build; the release workflow is the proof [none]
- DOC-08 What the administrator does in the browser instead of with a command (making a backup, uninstalling a module) is described in the operation guide [unit]
