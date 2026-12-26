# IDEA: Vereinshafen

Items marked **(proposal)** came from Claude in the planning talk; the user
confirmed them as assumptions on 2026-12-19.

## Idea

Vereinshafen – "Klar Schiff im Verein".

A web-based management software for clubs (German "Verein"): open source,
self-hosted, built from a small core, a fixed base of core modules
(members, mass mail, finances, login), further modules for each subject
area and extensions that extend a module or connect modules. Anyone can
write their own modules and extensions and plug them in.

## Problem

The club was founded in April 2026 and has no common tool yet: members
and finances are not managed in one place, and the first income surplus
statement, with a settlement per event, is due for 2026. Each separate tool
(today Teampass as password manager, connected by LDAP) has to be
maintained on its own; Bitwarden/Vaultwarden was tried and not liked.
(Wording by Claude, assumption.)

## Goals

1. One self-hosted installation covers the administration of a club instead
   of several separately maintained tools.
2. Members, mass mail, finances and login are the fixed base of every
   installation: without them it is not a club administration. Every
   further subject area is a module the operator installs and switches
   on, so beyond the base a club only runs what it needs.
3. Third parties can write modules and extensions and load them without
   changing the core.
4. Runs on bare metal, in a Docker container, or on shared hosting
   without a command line.

## Scope of the first version

- Core, members, finances with the income surplus statement (EÜR). These
  are what the user's club needs now. Added on 2026-12-20: the login of
  members without its providers, the self-service without the fee
  reminder, and operation on shared hosting without a command line.
- The core is complete as described in the target vision: administrator
  login, command line, mail with SMTP and templates, areas, roles and
  rights registered by modules, module and extension loading.
- One club per installation.
- Added on 2026-12-22: the user will host one public demo club with
  fixed logins, where interested people look at how the system works.
  It is a module in a public repository of its own, which says at once
  that it is meant for a demo installation, brings the data and blocks
  harmful actions, and is at the same time a test of the module
  interface. The application itself gets only the places such a
  module needs and nothing of the demo.
- The area of the account is the default of a booking; a booking can be
  split across several areas and categories (e.g. the club account pays
  for an event, or a PayPal amount and its fee).
- The administrator closes a year; its bookings are read-only afterwards
  and corrections are new bookings. Every change to a booking is logged.
- An account can be a cash box: bookings and opening balance are entered
  by hand only.
- An event's share of the club's overhead is booked by hand as a transfer
  between areas; there is no automatic allocation key.
- The statement is a plain list of income and expenses per category, not
  the official tax form.
- Bookings are entered by hand or come from the file import of statements
  exported from online banking.
- PayPal is no part of the application itself: the account kind and the
  import of the export file PayPal offers come from a module in a
  repository of its own (`module-finance-paypal`), released with the
  first version. A module can add an account kind beside bank account and
  cash box.
- Every booking carries a category; the statement shows sums per category.
  Categories are freely definable and come with a starter list. A
  switch, off by default, adds the four tax spheres of a non-profit club
  (ideeller Bereich, Vermögensverwaltung, Zweckbetrieb, wirtschaftlicher
  Geschäftsbetrieb): each category then belongs to one sphere and the
  statement reports the spheres separately. The user's club is not
  non-profit and leaves it off.
- The import recognises bookings it has already read; uploading an export
  twice creates no duplicates.
- The statement is shown on screen and exported as PDF and as a table
  file.
- Besides the administrator, members log in: a member who holds a role
  with the right "may log in" logs in with the e-mail address and a
  password, set through an invitation the administrator sends; there is
  no switch for the login of members. The administrator is a separate
  account for the installation and for emergencies and no member; the
  daily work is done by members with roles, and the setup asks for the
  first of them. Roles are granted on the member's page; a
  member with roles works in the modules, and every administrative task
  has a right, so members of the board can do it. No single sign-on for
  other applications yet. The decisions are in
  `decisions/member-login.md`.
- Self-service: with the switch "edit own data" on, a logged-in member
  maintains the own contact data and the custom fields released for it;
  every change to a member is logged without values.
- The e-mail address of a member is unique among the members.
- Shared hosting without a command line: installation and update in the
  browser from a complete release archive, background work by calls of a
  web address, emergencies (maintenance mode, switching off a module) by
  file access only, never the administrator password; on MariaDB, because the
  hosters offer nothing else. It is tested in a local rebuild of such a
  web space and checked once by hand on the user's Hetzner Webhosting.
- Typical use: about once a month
  the administrator imports the account exports, assigns categories,
  attaches receipts and marks transfers; at the end of the year the
  statement is produced.
- Custom fields of members are text, number, date, yes/no or a choice from
  a list; whether a field is required is set at the field.
- A member can leave and join again: the membership is a history of
  periods, each with the date joined and the date left.
- Deleting a member deletes the personal data of that person, except what
  the club is obliged to keep: bookings are always kept (tax law, 10
  years for booking records, 6 years for business letters). Whatever is
  deleted automatically has a setting for its period.
- The interface also works on a phone.
- The interface is German, built translatable, also for modules.
- A booking can be marked as a transfer between the club's own accounts,
  also between areas; transfers are neither income nor expense.
- Receipts (PDF, photo) can be attached to bookings; a list shows bookings
  without a receipt; from a number in the statement one reaches its
  bookings and from a booking its receipt.
- Backup and restore.
- A small example module outside the core, loaded without changing the
  core. The module interface is documented but declared provisional. The
  example module lives in a repository of its own and shows the way
  every module outside the application is tested, released and
  installed; a module states which Vereinshafen versions it fits.
- A module gets into an installation by copying its folder into the
  modules directory; nothing is installed with Composer, and such a
  module brings the libraries it needs in its own folder. The core
  modules are part of the software, always switched on and not
  switchable, and win over a copy of the same name.
- Mass mail, to all members or to a selection by status and rank, with
  attachments; a confirmed mass mail can be stopped.
- No import of existing data: members are entered by hand; the finances
  are filled completely from the online banking exports, because the
  accounts are still young.
- Not in the first version: fee reminder, FinTS, the retrieval through
  the PayPal interface (version 2 of the PayPal module), the
  login providers (OIDC, SAML, LDAP, SCIM) with roles passed as groups,
  and all later modules.

## Target vision (final scope)

The architecture is designed for this target vision; only the first version
is built for now.

### Layers

- **Core**: the common ground every module needs.
- **Core modules**: members, mass mail, finances (with the file import of
  account statements) and login. They are built like modules, with the
  same module interface third parties use, but are always switched on:
  the administrator has no switch for them and takes no step to activate
  them, neither in a fresh installation nor after an update that brings a
  new one.
- **Modules**: self-contained subject areas, installed by the operator
  and switched on individually. Website, password manager and inventory
  are such modules, each in a repository of its own; they are not
  delivered with the application. A module the application may deliver
  later as optional arrives switched off.
- **Extensions**: extend one module or connect several modules; an
  extension requires the modules it extends. FinTS (extends finances) and
  the login providers OIDC, SAML, LDAP and SCIM (extend login) are
  extensions in repositories of their own.
- Principle: modules depend on the core and may depend on core modules,
  which are always present, but not on each other. Connections between
  two modules that are not core modules run through extensions.

### Core

- One general administrator, set during installation, with a local login
  that stays in the core, independent of the login core module.
- Command line for administration, among other things resetting the
  administrator password (whoever is on the server has the data anyway).
- Mail: SMTP and templates, because every module sends mail later; a
  limit for the mails sent per period, and sent mails are deleted after
  an adjustable period.
- Roles and rights: every module registers its own rights (e.g. "read
  finances", "book finances"); a role bundles rights; a person can have
  several roles; a role can be granted limited to one area.
- Areas: a plain list of names (e.g. club, event 1, event 2). Each module
  decides what an area means. Finances, inventory, roles and the password
  manager use them.
- Loading and managing modules and extensions.
- Several ways to run it, side by side: an operator with a server of their
  own or Docker works with commands; an operator on shared hosting has no
  command line at all. For the second one, installation and update of the
  core run in the browser, a module is copied into the modules directory
  or uploaded as an archive in the interface, as WordPress does, and is
  then switched on in the interface,
  background work is triggered by a web call, and emergencies (switching
  on the maintenance mode, switching off a module that crashes) have a
  way that needs only file access. No file sets the administrator
  password or removes the administrator's second factor: a lost password
  goes through "forgotten password", and the second factor is reset by a
  command on the server, otherwise the recovery codes are the way back.
  All of this is part of the first version.

Example roles: board (everything, everywhere); auditor (finances read-only,
everywhere); event team (inventory and general things, own event only);
event team finances (finance rights, own event only, for selected people in
addition to "event team").

### Members (first module)

- Per member: name, address, e-mail, nickname, membership periods (joined,
  left), status, rank, custom fields.
- The rank is freely definable and sets the kind of fee: reduced or normal,
  yearly or monthly.
- Extension self-service: members log in and maintain their own data;
  switch "edit own data".
- Mass mail (core module): write to all members at once from the backend, using
  the mail of the core.

### Finances

- Income surplus statement (German EÜR) is mandatory.
- Several accounts: today 3 bank accounts and several PayPal accounts (club
  plus 2 events).
- Every account belongs to an area; a booking takes the area of its
  account by default and can be split across areas.
- The statement can be computed over any selection of areas. Today the
  events legally belong to the club (one statement), but separate
  evaluation must be possible. If an event is split off, only the selection
  changes, not the data.
- All import paths deliver bookings into the same list; the statement only
  computes on that list.
- Import paths: file import of statements exported from online banking
  (first, works with every bank, always present with finances); FinTS/HBCI
  to the Sparkasse (optional, an extension in a repository of its own);
  PayPal (optional, the module `module-finance-paypal` in a repository of
  its own: file import first, retrieval later).
- Extension fee reminder (connects members, finances, mail): automatic
  reminder mail when the membership fee was not paid. **(proposal)** The
  rank creates an open claim per member, monthly or yearly; incoming
  bookings are matched to the member by the payment reference, otherwise by
  hand; what is still open after a deadline gets a mail.

### Login (IAM / single sign-on)

- Core module: always present; a member logs in as soon as a role
  allows it. It later makes the software the identity provider for other
  applications.
- The IAM providers are not part of it: OIDC, SAML, LDAP and SCIM are each
  a module in a repository of its own that the operator installs; own
  providers can be added the same way.
- OIDC first. LDAP read-only (bind and search users); an application that
  needs LDAP already exists. SCIM later.
- Whether a person may log in is a right, carried by a role (for example
  the board may, ordinary members may not); rights reach a member through
  roles only.
- Roles are passed to the connected software as groups.
- A second factor at login is part of the first version and built into
  the application, not a module: every account that logs in, the
  administrator included, may set one up, and a role can make it
  required for its holders (for example "Vorstand"). The factors are
  one-time codes from an authenticator app (OTP) and WebAuthn, which
  covers passkeys and hardware keys such as a YubiKey.
- Whether a member has an account depends only on a role with the right
  "may log in"; the switch "edit own data" only governs the data page of
  the self-service. Editing off: pure single sign-on.

### Inventory

- Items of the club are stored with different people.
- Print labels with a QR code; a scan leads to the detail page, which shows
  among other things storage place and count.
- Per entry either single item (each copy with own label and place) or bulk
  item (one label, counts per place); both can be mixed.
- Extensible, because every club keeps its inventory differently.

### Password manager

- Own module instead of external software; replaces Teampass.
- Credentials for the online accounts of the club; OTP is mandatory.
- An entry is shared with a role in an area (e.g. PayPal for "event team
  finances" in event 1).
- Only finished, audited crypto libraries. Encryption on the server; the
  key lies next to the database, not in it.
- **(proposal)** Every access to an entry is logged.

### Website builder

- Put together a small website of several pages; several websites per
  installation (today: club, event 1, event 2).
- The address of each website is freely configurable: own domain, subdomain
  or a sub-page of another website.
- Legal pages (imprint, privacy) per website: own or taken from another
  website. Topics: imprint, privacy (GDPR), statutes.
- Planned use: club website as main site, subdomains for the events, small
  info pages about the events under the club website.
- **(proposal)** Each website belongs to an area, so roles apply; each
  website can have its own look; pages consist of blocks and other modules
  contribute blocks (e.g. a membership application form that lands in the
  member module); fixed page types for imprint, privacy and statutes,
  always linked in the footer.

### Order

1. Core, 2. Members, 3. Finances, 4. Login, 5. Inventory
**(proposal for the position)**, 6. Password manager, 7. Website builder.

- The login of members and the self-service are part of the first
  version; the login providers follow as the fourth step.
- Inventory comes after login because it lives on many people
  scanning and looking things up.
- The password manager is not urgent; Teampass keeps running.
- The website builder is the biggest part and comes last.
- Operation on shared hosting without a command line is part of the
  first version.

## Non-goals

- No per-user encryption of password entries with the user's own password:
  too strict, a forgotten password must not be a problem.
- No self-developed cryptography.
- LDAP is not writable.
- No sandbox for modules: what the administrator installs is trusted
  completely.
- No accounts for people who are not members; only members and the
  administrator log in.

## Possible later (neither goal nor ruled out)

- SCIM as a further IAM provider.
- Mapping the statement to the lines of the official tax form (Anlage
  EÜR).
- An automatic allocation key for the overhead share of events.
- Several clubs in one installation.
- Further modules beyond the seven parts: the user expects more ideas
  later; the software is meant to keep growing.
- Translations of the interface into other languages.

## Constraints

- Self-hosting on bare metal, in Docker or on shared hosting without a
  command line.
- The user's club: founded April 2026, business year is the calendar year;
  the statutes require a settlement of income and expenses per event and
  let events carry a share of the club's overhead. All members have an
  e-mail address. The club will run the software with Docker.
- Stack from PHP and JavaScript, where the user is at home; not Python.
- Repositories in the GitHub organisation `vereinshafen`, created for
  the project because many modules are expected.

## Repository and publication

- Repositories: public on GitHub in the organisation `vereinshafen`
  under AGPL-3.0: the core as `vereinshafen/vereinshafen`, every module
  outside the core in a repository `module-<name>` (first the example
  module, `vereinshafen/module-example`), and a repository for GitHub
  Pages.
- Publication: every version as a Docker image in a public registry and
  as a release archive for installation without Docker; the complete
  documentation and a homepage on GitHub Pages of the organisation,
  for the first version a plain start page.
- Added on 2026-12-22: on the development machine all Vereinshafen
  repositories lie side by side in one local folder `vereinshafen-dev`,
  each with its own planning, so new modules are created from one
  place; the developer documentation says how this is meant, and a
  module is developed from its own folder without copying it.

## Documentation

- End users: administrators of other clubs get an installation and
  operation guide; board and treasurer get a user guide.
- Developers: outside contributors and authors of third-party modules and
  extensions get a developer handbook for the module and extension
  interface.

## Success criterion

The first version is done when all of this succeeds in a local Docker
installation on the user's machine, with test members and the club's real
account exports (details and reasons: `decisions/success-criterion.md`):

1. Installation with Docker succeeds following the installation guide alone.
2. Test members are created, each with an e-mail address.
3. The real exports of all accounts (3 bank accounts, and with the PayPal
   module installed the PayPal accounts of club and 2 events) are imported for the first business year, April
   2026 to 2026-12-31.
4. For every account: opening balance plus income minus expenses, plus
   and minus the transfers from and to other own accounts, equals the
   closing balance of the statement. Transfers are neither income nor
   expense.
5. The EÜR can be produced for the club as a whole and per event; the
   statement over all areas is the sum of the statements per area. A
   transfer between two areas does not count over both; in the statement
   of a single area it appears in a separate transfers section, outside
   income and expenses.
6. Every booking has a category; the statement shows the sums per category.
7. Receipts can be attached; bookings without receipt are listed; the way
   from a statement number to its bookings and receipts works, shown on a
   sample.
8. A person with auditing experience, chosen by the user, finds the numbers
   and the receipt sample correct.
9. A mass mail arrives exactly once at every test member.
10. A backup restored into a fresh installation yields the same data.
11. The example module, taken from its own repository, is loaded without
    any change to the core.
12. The user guide describes the way from the exports to the statement; the
    operation guide describes installation, backup and restore.
13. On the user's Hetzner Webhosting, without a command line, the
    installation in the browser, a mail and an update succeed.

Not part of "done": the installation on the club's server with the real
members (the user's own step afterwards), the installation without Docker
(the archive is still published), and roles and rights in real use (proven
by automated tests only).

## In clarification

None.

## Open for the SPEC

- Programming language, framework, database.
- How modules and extensions are plugged in technically and how
  dependencies are handled (e.g. fee reminder needs members and finances).
- File import formats (e.g. CSV, MT940, CAMT).
- Label print format and printer.
- How several domains and subdomains reach the installation (reverse
  proxy, certificates).
