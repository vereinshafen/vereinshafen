# Member login and self-service: decisions of the user

Changed 2026-12-23: the switch "member login" is removed; only the right
"may log in" decides whether a member logs in. The administrator stays a
separate account, and the setup asks for the first member.
Where this file says a second factor comes later: superseded 2026-12-23,
it is built in milestone 1 (DECISIONS.md).

Date: 2026-12-20. Discussed with the user in German; the quotes are the
user's own words or the label of the option the user picked (the options
were offered in German, the first one marked "Empfohlen").

Scope: login for members (IAM-01 without the providers of IAM-02) and
self-service (SELF-01 without DUE-01), both moved into milestone 1 by the
user on 2026-12-20. HOST-01 was not part of this discussion.

Three kinds of statement are kept apart below:

- **Decided**: the user chose it; the quote is given.
- **Follows**: a consequence of a decision that was told to the user and
  not contradicted.
- **Assumed**: not asked; the simplest reading, to be confirmed or
  changed when the requirements are written.

## What existed when this was discussed

- One account, the administrator (`core__admin`: user name, required
  e-mail address, password hash), logging in with the user name or the
  e-mail address.
- Roles, rights and grants per area are built and checked on every action;
  there is no page to grant a role, because no second account kind exists
  ("Roles are granted without a page until a second account kind exists").
- A member needs only the two names; the e-mail address may be empty, and
  an address another member already has gave a hint only (MEM-10).
- A second factor was postponed to "comes with the login module".

## Question 1: who may log in, and how a member gets access

### 1.1 Logging in is a right, carried by a role (decided)

- Decision: with "member login" switched on, a member may log in only
  when holding a role that contains the right "may log in". There is no
  login for every member by default.
- User: "Ich würde sagen ein Mix aus B und C. Es gibt eine Rolle mit dem
  Recht, aber ich kann das Recht (oder allgemein Rechte) auch einzelnen
  Mitgliedern geben".
- This settles the point IDEA.md lists as "Idea of the user, not fixed
  yet: whether a person may log in is a right".
- Rejected: every member who has not left and has an e-mail address may
  log in (option A, recommended by the coordinating session); the
  administrator invites members one by one without any right (option C as
  offered).
- Consequence told to the user: self-service exists only for members who
  hold such a role; for all others the administrator keeps maintaining the
  data.

### 1.2 Rights reach a member through roles only (decided)

- Decision: no rights are attached to a single member directly. The
  member's page gets the place where roles are granted to that member; for
  a single case the administrator creates a small role (for example
  "Login") and grants it.
- User: "Nur über Rollen (Empfohlen)", after being told that a right
  today always belongs to a role and that a role with one right gives the
  same result.
- Rejected: rights ticked per member besides roles (a second place where
  rights live; more to build).
- Reason: nothing in the existing model of roles and grants changes; only
  the page for granting is added.

### 1.3 Members with roles work in the modules (follows)

- A role granted to a member carries all its rights, everywhere or
  limited to one area as the role model already allows; the treasurer with
  a finance role works with the finances. Menu entries and dashboard cards
  appear by right.
- Announced to the user as "Das halte ich als entschieden fest, sofern du
  nicht widersprichst"; not contradicted. It is the stated purpose of the
  user's own "Es gibt eine Rolle mit dem Recht ... (oder allgemein
  Rechte)".
- The first draft of this file assumed that only the administrator
  grants roles. The user rejected that; see 1.13 to 1.16.

### 1.4 No way to give the login to all members at once (decided: later)

- Decision: roles are granted member by member in this version.
- User: "Später (Empfohlen)".
- Parked for later: a default role every member who has not left holds
  automatically, and with it invitations to all at once.

### 1.5 Access by an invitation the administrator sends (decided)

- Decision: on the member's page the administrator presses "send
  invitation"; the member gets a link by mail and sets the password
  themself.
- User: "Einladung per Knopf (Empfohlen)".
- Rejected: the invitation goes out automatically when the right is
  granted (a role granted by mistake would send a mail at once); no
  invitation at all, first password through "forgotten password".
- Assumed: the button is offered only when the member holds the login
  right, has not left and has an e-mail address; the link is valid for
  7 days and can be sent again; the password rule is the administrator's
  (at least 12 characters); a logged-in member can change the own
  password.

### 1.6 The e-mail address is the login name (decided)

- Decision: a member logs in with the e-mail address of the member
  record; there is no user name for members.
- User: "E-Mail-Adresse (Empfohlen)".
- Rejected: user name or e-mail address as for the administrator (one
  more field to forget, more to build).
- Follows: a member without an e-mail address cannot log in; the
  administrator is told so where the role or the invitation is given.

### 1.7 The e-mail address is unique among all members (decided)

- Decision: no two members may have the same e-mail address; saving is
  refused. An empty address stays allowed.
- User, first: "Ich denke die E-Mail sollte dann eindeutig sein. Der
  Administrator sollte beim Anlegen darauf hingewiesen werden, dass er
  eine eigene E-Mail braucht." Then, asked for whom: "Für alle
  Mitglieder", with the consequences named in the option (it replaces the
  hint-only decision of the same day; a couple sharing one address can no
  longer be entered that way, also not for mass mails).
- Rejected: unique only for members who may log in (recommended);
  one login for a shared address with a choice of the member afterwards;
  a user name only for members with a shared address.
- **Changes existing documents**: MEM-10 and the decision "An equal name
  or e-mail address of members gives a hint only" (2026-12-20) keep the
  hint for an equal name only; for the e-mail address they are replaced.
  The decision "Members sharing an address each get their own mail" loses
  its case.
- Assumed: addresses are compared trimmed and ignoring case, as for the
  administrator. Milestone 1 is not released, so no installation holds
  duplicate addresses that would need a clean-up; if that is wrong, what
  happens to existing duplicates is an open decision.

### 1.8 The administrator stays a separate account (decided)

- Decision: the administrator is not a member and does not appear in the
  member list; the administrator's e-mail address stays required. The
  person behind it can also be entered as a member. If that member has
  the administrator's address, the address leads to the administrator
  account and the member gets no account of its own.
- User raised it: "Wobei wir sowieso klären müssen, inwieweit der
  Administrator Account überhaupt als Mitglieder-Account zählt und ob er
  eine E-Mail braucht"; then chose "Bleibt getrennt (Empfohlen)".
- Rejected: two accounts for one person with one address (user name leads
  to the administrator, e-mail address to the member); linking the
  administrator to a member record (contradicts IDEA.md: local login in
  the core, independent of the login core module).

### 1.9 Forgotten password by mail (decided)

- Decision: the login page offers "forgotten password"; whoever may log
  in gets a link valid for one hour; the page does not reveal whether the
  address exists. The command on the server stays for the administrator.
- User: "Ja, per Link (Empfohlen)".
- Rejected: reset only by a new invitation from the administrator.
- Assumed: the link is for members only; the administrator keeps the
  password page and the server command (and, after HOST-01, its way by
  file access). Requires working mail settings.

### 1.10 Leaving blocks the account, deleting deletes it (decided)

- Decision: from the day after the leaving date the member cannot log in
  and the roles have no effect; after joining again the old account works
  again. Deleting the member deletes the account.
- User: "Austritt sperrt, Löschen löscht (Empfohlen)".
- Rejected: members who left keep logging in without roles; leaving
  deletes the account.
- Assumed: open sessions of a blocked or deleted member end with the next
  request; the role grants of a deleted member are deleted too; a member
  who loses the login right is blocked the same way and keeps the
  password for the case the right returns.

### 1.11 No second factor in this version (decided: later)

- Decision: members log in with e-mail address and password, with the
  existing throttling of wrong passwords.
- User: "Später (Empfohlen)".
- Parked for later: a second factor (authenticator app), voluntary or
  required for holders of further rights, together with the login
  providers.

### 1.12 What a member without further rights sees (decided)

- Decision: a start page with a greeting and a card "my data"; the menu
  holds only "my data", "change password" and "log out". Member list,
  finances and system appear only when a role brings the right, and then
  exactly those entries and cards.
- User: "Nur das Eigene (Empfohlen)".
- Rejected: no start page, straight to the data page.
- Assumed: with "edit own data" switched off there is no "my data" page
  and card (IDEA.md: the switch governs the data page; "Login on, editing
  off: pure single sign-on"); such a member sees the greeting, the
  password page and whatever roles bring. Whether the page should then be
  shown read-only instead was not asked.

### 1.13 Administrative tasks get rights (decided)

- Decision: everything only the administrator can do today gets rights
  that a role can carry, so that members of the board do administrative
  work: granting roles (with sending invitations), maintaining roles and
  areas, managing mail (server settings, templates, outbox, sending
  failed mails again), switching modules on and off and the two switches
  "member login" and "edit own data". The administrator stays a fixed
  account that holds every right.
- User, on the assumption "only the administrator grants roles": "Nein.
  Im Endeffekt ist der Administrator ein festes Konto, was grundsätzlich
  alle Rechte hat. Aber auch einzelnen Vorstandsmitgliedern muss es
  möglich sein, Administrative Aufgaben zu erledigen. Daher braucht es
  für sowas auch entsprechende Rechte". Asked which tasks, the user
  ticked all four offered groups and added: "Eigentlich für grundsätzlich
  alles, was auch der Administrator machen kann".
- Rejected: the recommendation to leave modules and the two switches with
  the administrator (a module is foreign code; the switches concern all
  members).
- Stays with the administrator alone, as stated in the question and not
  contradicted: the administrator's own password and the commands on the
  server.
- Assumed: one right per group of system pages (granting roles; roles
  and areas; mail; modules and switches), registered by the core. Which
  right covers the remaining administrator-only pages (the settings page
  of mass mail, sending failed mass mails again, later backup and update
  pages) is for the requirements. Whoever manages mail sees every mail
  sent, which the user was told.

### 1.14 A role names the roles it may grant (decided)

- Decision: a role that contains the right "grant roles" carries a
  selection of the roles its holders may grant, or the tick "all roles".
  The board gets "all roles"; an event organisation gets, for example,
  only "event team".
- User: "Könnten wir es so bauen, dass bei dem Recht "Rolle vergeben"
  eine Auswahl an möglichen Rollen ausgewählt werden kann (bzw. der Haken
  "Alle Rollen")? Damit könnte man es entsprechend eingrenzen und die
  Event-Orga darf Rollen selber verteilen - aber nur die, für die sie
  freigeschalten ist." Before that, on a limit at all: "Normalerweise
  gibt man dem Vorstand nur dieses Recht (also Rollen zu vergeben). Der
  Vorstand darf ja sowieso alles im Verein, da er ja "Chef" ist."
- Rejected: no limit (the right would equal "may do everything");
  granting only roles whose rights one holds oneself; everything except
  one's own roles.
- Assumed: "all roles" includes roles created later and the granting
  role itself; revoking follows the same selection as granting; a person
  holding several granting roles may grant the union of their selections;
  sending an invitation is allowed to whoever may grant at least one
  role.

### 1.15 Granting holds where the granting role is held (decided)

- Decision: who holds the granting role limited to one area grants the
  selected roles for that area only; who holds it everywhere grants
  everywhere or for an area of their choice. The organiser of event 1
  makes people the event team of event 1, not of event 2.
- User: "Ja, das klingt sinnig" (on "Nur im eigenen Bereich").
- Rejected: whoever may grant a role grants it for any area.
- Follows: the right "grant roles" is a right that knows areas.

### 1.16 An area is asked only when the role needs one (decided)

- Decision: when a role is granted, an area is chosen only if the role
  contains at least one right that knows areas; a role of rights without
  areas (for example viewing members, sending mass mail) is granted
  without that choice and holds everywhere.
- User, after the explanation that such rights always hold completely:
  "Dann sollten wir das so bauen, dass bei der Rollenvergabe nur dann ein
  Bereich genannt werden sollte, wenn ein Recht das benötigt."
- Assumed: for a role with both kinds of rights the area is offered
  ("everywhere" or one area), and its rights without areas hold
  completely also when it is granted for one area, as the access check
  does today; the page says so. Existing grants need no change, because
  no grant page existed.

## Question 2: the member's own data ("edit own data" switched on)

### 2.1 Contact data and released custom fields (decided)

- Decision: a member changes address, e-mail address, nickname and the
  custom fields the administrator marks "member may change". Read-only:
  first and last name, status, rank, membership periods. A custom field
  without that mark is not shown to the member at all.
- User: "Kontaktdaten + freigegebene Felder (Empfohlen)".
- Rejected: the same plus first and last name; a setting per field,
  fixed fields included (invisible, visible, changeable).
- Assumed: a required custom field stays required on the member's own
  page; the mark at a custom field is off by default.

### 2.2 A new e-mail address holds only after confirmation (decided)

- Decision: a link goes to the new address; only after the click it
  holds for login and mass mails. The old address gets a short notice of
  the change. An address another member already has is refused at once.
- User: "Erst nach Bestätigung (Empfohlen)".
- Rejected: the new address holds on saving; the e-mail address is
  changed by the administrator only.
- Assumed: the uniqueness is checked again at the click; the link is
  valid for 24 hours; an address changed by the administrator or a holder
  of the member right holds at once, as today.

### 2.3 A log of changes at the member (decided)

- Decision: every change to a member is recorded, whoever made it (the
  member, the administrator, a holder of a role): when, who, which
  fields. Old and new values are not recorded. The log is shown on the
  member's page to everyone who may view members and is deleted with the
  member.
- User: "Eine Mischung aus A und C. Ein Log, wer welche Daten eines
  Mitgliedes geändert hat ist denke ich wichtig"; then "Alle Änderungen,
  nur Feldnamen (Empfohlen)".
- Rejected: the log with old and new values (earlier addresses would stay
  stored); a log of the member's own changes only; no log.
- Assumed: creating the member is the first entry; the log starts when
  the feature is built, earlier changes are not reconstructed; the member
  does not see the log on "my data"; granting and revoking roles is not
  part of this log (not asked).

### 2.4 A mail to the administrator when a member changes own data (decided)

- Decision: a change a member makes to the own data sends a short mail
  to the administrator's address: who, which fields, no values. Changes
  by the administrator or by role holders are in the log only.
- User: "Wenn ein Mitglied sich selbst ändert (Empfohlen)".
- Rejected: a mail for every change not made by the administrator; no
  mail.
- Parked for later: telling the board instead of the administrator (a
  right or role that receives these mails).

### 2.5 The member sees the rank with its fee (decided)

- Decision: "my data" shows the rank with kind, interval and amount of
  the fee.
- User: "Beitragsrang mit Betrag".
- Not chosen, parked for later: a list of the mails the software sent to
  the member.

### 2.6 No leaving or deleting by the member (decided)

- Decision: leaving and deletion stay with the administrator; "my data"
  carries a sentence saying whom to turn to.
- User: "Nein, nicht in dieser Version (Empfohlen)".
- Rejected: a button that sends the wish to leave to the administrator;
  the member enters the own leaving date.

## Fixed before and unchanged

- Only members log in besides the administrator; an account is always a
  member.
- Member accounts and the switch "member login" belong to the login core
  module, the data page and the switch "edit own data" to the
  self-service extension; the administrator's local login stays in the
  core.
- OIDC, SAML, LDAP and SCIM are not built now.

## Later (parked, not in this version)

- A default role for every member, and invitations to all at once.
- Rights for what stays with the administrator alone (own password,
  server commands) are not planned.
- A second factor.
- The list of mails sent to a member on "my data".
- Telling the board, not only the administrator, about changes.
- Leaving or requesting to leave by the member.
- Changing the own name; visibility settings per field.

## Technical (for whoever writes the requirements)

- The role grant page and an `AccountProviderInterface` implementation
  for `member:<id>` were deferred to "the first further account kind";
  that is now.
- A unique e-mail address among members needs a rule in the member
  service, not only in the form, and a decision on the database level
  (unique index over a normalised column, NULL allowed).
- The change log is personal data of the member and belongs to what
  `MemberDeleted` removes.
- The system pages are bound to `ROLE_ADMIN` today (areas, roles,
  modules, mail, mail settings and templates, settings of mass mail);
  1.13 replaces that by rights of the core, which registers none so far.
- 1.14 needs new data at the role (the roles it may grant, or all); 1.15
  makes the right to grant area-scoped; 1.16 needs the grant page to know
  whether a role holds an area-scoped right (`Right` carries that flag).
- The administrator's address must be resolved before the member
  accounts at login (1.8).
