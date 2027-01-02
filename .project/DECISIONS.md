# DECISIONS

Every decision Claude takes without asking, and every assumption, is recorded
here, as long as it holds. What a phase chose at a
low cost of change stays in its phase folder (`CONTEXT.md`) and goes
with it; `wcc tidy` removes such entries of built phases from here.

An entry is a heading of the second level with the date and a short title,
followed by these lines:

```
- Type: decision | assumption | change | approval
- Phase: idea | spec | phase <id> | change | feedback | upgrade
- What: <one sentence>
- Why: <one sentence>
- Cost of change: low | medium | high
- Replaces: <date> <title of the earlier entry>   (only if it replaces one)
```

The cost is high when a later change needs a migration or breaks something
others already use: data schema, file and save formats, public URLs and
interfaces, authentication. Claude never takes such decisions alone. They are
taken with the approval of the spec or by an answer from the user.

An entry that revokes or changes an earlier one states in full what holds
now, names the earlier entry under `Replaces:`, and the earlier entry is
deleted, so this file holds only what is valid.

Keep entries short and their titles telling: phases find the entries
they need by their titles and do not read this file in full. Details belong
in ARCHITECTURE.md or the plan.

<!-- Entries follow below this line, newest first: a new entry goes
     directly under this comment. -->

## 2027-01-02 Milestone 2 is closed, core first, then the example module

- Type: approval
- Phase: feedback
- What: All manual checks fit. The core goes to `main` first; then the example module names `main` of the core in `scripts/ci` and `require-dev`, renews its lock file and goes to `main`. No release, no version tag, no image, no version number; milestone 3 waits for its prompt.
- Why: The user said "passt" after three small corrections.
- Cost of change: low
- Replaces: 2027-01-02 F7 and F3 of the example module are released for building, closing milestone 2 is not

## 2027-01-02 The look of tables and the space below buttons are checked by looking

- Type: decision
- Phase: feedback
- What: UI-29 and UI-30 have the level `manual`; no test reads the markup for them. Form fields keep the margin of Symfony's theme, only `button_row` is our own.
- Why: The test forced a change of every field that nobody needs; the user looks at the pages anyway.
- Cost of change: low

## 2027-01-02 Modules bring their packages in `vendor/`, the core's version holds

- Type: decision
- Phase: change
- What: The core loads `vendor/autoload.php` of a module at the last place. The core version stands in `extra.vereinshafen.require` and no longer in `require`; the old place is not read. `require` holds only packages the module brings, `require-dev` the core, `phpunit/phpunit`, `symfony/browser-kit` and `symfony/css-selector` for the IDE. Nothing is built for prefixed packages.
- Why: A module needs libraries of its own, and the IDE needs the classes of the core.
- Cost of change: high (every module states it)

## 2027-01-02 The ZIP of a module is built from `git archive` in an empty folder

- Type: decision
- Phase: change
- What: The handbook describes this one way: `git archive` into an empty folder, `composer install --no-dev` there, pack it. `.gitattributes` says what stays out. Composer is also named as a call of the image `composer:2.11`.
- Why: The folder of the module keeps its dev packages, and nothing uncommitted gets in.
- Cost of change: low

## 2027-01-02 A record that belongs to no area is reached only through a grant everywhere

- Type: decision
- Phase: phase 08
- What: A subject of a right check that is neither an area nor a `BelongsToAreaInterface` counts as outside every area, so only roles granted everywhere hold for it.
- Why: Closed by default is the safe side when a module forgets to name the area of a record.
- Cost of change: medium (modules rely on it)

## 2027-01-02 A grant is removed at its own address below the user

- Type: decision
- Phase: phase 08
- What: `users_grants_delete` (POST /users/{id}/grants/{grant}/delete) removes a grant; a grant is added with the form `role_grant` posted to the page of the user.
- Why: Follows the shape of the other pages of the core, one form per card.
- Cost of change: medium (an address)

## 2027-01-02 A right names whether it knows areas with a fourth optional parameter

- Type: decision
- Phase: phase 08
- What: `Right` gets `perArea` as its fourth parameter, default false, so rights written with two or three arguments keep working.
- Why: Extends the module interface without breaking it.
- Cost of change: medium (module interface)

## 2027-01-02 The areas are a subject of their own, `Area`

- Type: approval
- Phase: change
- What: `Area` holds the entity, page, form, menu entry, right and `BelongsToAreaInterface`; `UserAreas` lies in `Access`, which knows `Area`, not the other way round (Q10).
- Why: An area says where something belongs; notes, accounts and bookings use it without asking for a right.
- Cost of change: medium (modules name the namespace)

## 2027-01-02 Roles are granted line by line

- Type: change
- Phase: change
- What: The page of a user shows one line per grant with "Entfernen" and a line to add role and area; the form with the ticks (`UserRolesType`) goes.
- Why: The same role can be held in several areas, which ticks cannot show.
- Cost of change: low

## 2027-01-02 An area is archived, never deleted

- Type: approval
- Phase: change
- What: A switch "Archiviert" in its form, which can be taken back; its grants and entries stay.
- Why: The user wants nothing lost that belongs to an area.
- Cost of change: low

## 2027-01-02 F6 and the feedback phase of the example module are released for building

- Type: approval
- Phase: change
- What: F6 in the core; once it is pushed and its CI green, F2 of the example module; then the demo starts and the work stops. Only after the "passt" of the user is milestone 2 closed: the manual checks are entered as done; the core goes first (all tests, `wcc/milestone-2` into `main`, push, CI of `main`), then the example module with `core_version` back on `main`. No release, no image, no version number. Milestone 3 begins only with the prompt of the user for it.
- Why: The user has read and tried F5 and phase 03; both fit.
- Cost of change: low

## 2027-01-02 Choosing an area and asking before deleting come from the core

- Type: approval
- Phase: change
- What: The field type `AreaChoiceType` and the component `Core:DeleteDialog`. No area is ever chosen beforehand, also when there is only one.
- Why: Every module needs both, and the markup of the dialog stood three times in the code.
- Cost of change: high (modules use them)

## 2027-01-02 Tests undo their changes of the database by a package, if it fits

- Type: decision
- Phase: change
- What: `dama/doctrine-test-bundle` is tried with a few tests first, with the migrations at the first request and with `scripts/check-module`. If it fits, all emptying of tables by hand goes; if not, everything stays as it is and the user is told why.
- Why: `LoggedIn` knows a test module, and every module had to empty its own tables.
- Cost of change: low

## 2027-01-02 F5 and phase 03 of the example module are released for building, closing milestone 2 is not

- Type: approval
- Phase: change
- What: F5; once it is pushed and its CI green, phase 03 of the example module; then the demo starts with the module and the work stops. Milestone 2 is closed only on the word of the user.
- Why: The user has read and tried phase 08.
- Cost of change: low

## 2027-01-02 A table of a module may refer to a table of the core

- Type: approval
- Phase: change
- What: A comparator of our own sorts the migrations of core and modules by timestamp, then by full class name (Q11). For every relation it is decided what happens when its target is deleted.
- Why: The ordinary relation of Doctrine needs the foreign key, or `doctrine:schema:validate` fails.
- Cost of change: high (module authors rely on it)

## 2027-01-02 The pages that delete a user or a role tell of a reference that prevents it

- Type: decision
- Phase: change
- What: They catch the violated foreign key and show a message (UI-27).
- Why: Follows from the rule on relations: a module, also one switched off, can prevent the deletion.
- Cost of change: low

## 2027-01-02 The link back comes with the component for the title

- Type: change
- Phase: change
- What: `Core:PageTitle` instead of `Core:BackLink` of layer 3; UI-08 moves to milestone 2 and concerns the pages below a list.
- Why: The user wants it now and the markup in one place.
- Cost of change: medium (modules use it)

## 2027-01-02 The demo takes a module along

- Type: change
- Phase: change
- What: `scripts/demo <folder of the module>` starts the demo with the module switched on before the setup runs, so "Vorstand" gets its rights; `scripts/demo-data.php` of the module, if there is one, is stored after the data of the core. Without a folder only the core starts. Only the script names logins and password. After every phase the demo starts with the example module.
- Why: The user wants to see areas with real entries; the core knows nothing of the example module.
- Cost of change: low

## 2027-01-02 The demo begins with fresh demo data at every start

- Type: change
- Phase: change
- What: `scripts/demo` needs no `.env`, runs with Mailpit under a compose project of its own, empties the demo at every start and then stores invented demo data: club "Musterverein"; areas "Verein", "Jugend", "Sommerfest" and an archived one; the role "Vorstand" with every right and a second one with few rights; the administrator, a user with "Vorstand" everywhere, one with the second role only in "Jugend", one without a role and a locked one. Addresses end in `@example.org`, all have one password that fits our rule; the script prints addresses, logins and password. `--fresh` goes. The data are no part of the product: no command in `src/`, nothing in the image, no bundle; suggested is a PHP script in `scripts/` handed to `php` in the running container that stores the entities through Doctrine, a simpler way is welcome. The linter covers it, tests of its own it has none. Every phase that brings something new to look at adds to the data.
- Why: The user looks at every phase and does not want to type data in first.
- Cost of change: low

## 2027-01-02 Roles and rights are a subject of their own, `Access`

- Type: change
- Phase: change
- What: `User` says who somebody is, `Access` what somebody may do. The classes keep their names; no class under an old name stays. `UserRights` stays in `User`.
- Why: The user reads the code by subject.
- Cost of change: medium (modules name the new namespace)

## 2027-01-02 An entry of the menu holds for the routes below it

- Type: change
- Phase: change
- What: Route names decide: an entry holds for its route and those that start with its name and `_`, the longest match counts. The routes of users, roles and modules are named after it, their addresses stay.
- Why: On the page of a single role the menu was folded in and nothing highlighted.
- Cost of change: medium (module authors rely on it)

## 2027-01-02 The mail server is set in `.env` only

- Type: change
- Phase: change
- What: Six variables `MAIL_*`; the card, its form and the test mail button go, `app:mail:test <address>` takes their place. Nothing is carried over from the database, since no installation exists.
- Why: One place for the settings of the server, and no password in the database.
- Cost of change: medium

## 2027-01-02 Rights stand in groups in the role form

- Type: change
- Phase: change
- What: `RightProviderInterface` names the heading of its group too, in the core and in modules alike; the same heading means the same group.
- Why: One long list gets hard to read with every layer and module.
- Cost of change: medium (module authors rely on it)

## 2027-01-02 The form theme copies no block of Symfony

- Type: change
- Phase: change
- What: It only extends blocks with `parent()`. Where that does not work, the user is told why instead of copying a block again.
- Why: A copy has to be compared after every update of Symfony.
- Cost of change: low

## 2027-01-02 The system log is not the change log

- Type: approval
- Phase: change
- What: Layer 3 shows warnings and errors of the application on a page "System-Log", read from files. Who changed what stays the common log of LOG-01 to LOG-07.
- Why: The user wants the two kept apart by name.
- Cost of change: low

## 2027-01-01 Data and access of a member need two rights

- Type: approval
- Phase: change
- What: The data of a member, the status included, need the right to edit members; inviting, locking, roles and removing the access need `app.users` besides it. Whoever edits members thus also decides by the status who may log in.
- Why: The user wants it so; whoever manages access gets both rights.
- Cost of change: medium

## 2027-01-01 The rank is called fee

- Type: approval
- Phase: change
- What: "Beitrag", in English "fee": a name and an amount per year, 0 € included, such as Vollmitglied, Ermäßigt, Extern. Every member has exactly one; the way of paying stays. Required custom fields hold for every member, without an exception for a status.
- Why: The user's name for it; an external person gets a fee of 0 € instead of a special rule.
- Cost of change: medium

## 2027-01-01 The account of the administrator is for technical work and emergencies

- Type: approval
- Phase: change
- What: It mostly has the address of the club. An administrator who is a member has an account of the own with another address.
- Why: An e-mail address exists only once among the users.
- Cost of change: low

## 2027-01-01 A menu entry with a submenu is a MenuItem with a submenu name

- Type: decision
- Phase: phase F3
- What: `MenuItem` gets a fifth optional parameter `?string $submenu` and its `route` becomes nullable, so `new MenuItem(label, route, right, parent)` of a module stays valid.
- Why: The smallest change to the existing extension point that lets an entry fold out instead of opening a page.
- Cost of change: medium

## 2027-01-01 `app:admin:email` takes the address as an argument

- Type: decision
- Phase: phase F3
- What: `app:admin:email <address>` takes the new address as a required argument instead of asking for it, and answers in German.
- Why: An address is no secret, so the simplest form of a command fits.
- Cost of change: medium

## 2027-01-01 A menu entry opens a page or has a submenu, never both

- Type: change
- Phase: change
- What: "Einstellungen" has a submenu and no page; the page with the cards is "Allgemein" under it, with roles, areas and modules beside it. An entry with a submenu has no right and shows when an entry under it does.
- Why: The user's wish after trying the menu: one row does one thing.
- Cost of change: medium (module authors rely on it)

## 2027-01-01 The administrator has no page, its address is changed on the server

- Type: change
- Phase: change
- What: `app:admin:email` is the only way; `/users/{id}` of the administrator is refused to everybody.
- Why: The user's wish: no exception in the pages for one account.
- Cost of change: low

## 2027-01-01 One form theme tells of a refused form

- Type: change
- Phase: change
- What: The message stands above the fields of the form, for every form alike; controllers set none.
- Why: Every controller repeated it, and modules had to know it.
- Cost of change: medium

## 2027-01-01 "Passwort vergessen" stays as it is

- Type: approval
- Phase: change
- What: The mail is sent during the request, although the answer may take longer for an address that exists.
- Why: The user accepts it.
- Cost of change: low

## 2027-01-01 The status decides who is a member and who may log in

- Type: approval
- Phase: change
- What: Every status has the switches "Zählt als Mitglied" and "Darf sich anmelden" (Aktiv and Passiv both, Extern only the second, Ausgetreten none). A member has exactly one, changed by hand only, by whoever may edit members; a single person can also be locked by hand, which the status does not touch. A changed switch holds at once, also for the past. Mass mails are chosen by status and need no switch; "all members" are those whose status counts as a member.
- Why: The user's decision for layers 4 and 5; nothing of it is built before.
- Cost of change: high

## 2027-01-01 The history of statuses takes the place of membership periods

- Type: approval
- Phase: change
- What: Each status is kept with "von" only; "bis" is the beginning of the next one and only shown, the latest "von" is the current one. Entries can be put in between, corrected and deleted, except the last remaining one; the length of membership is the sum of the times whose status counts as a member.
- Why: One history instead of two that can contradict each other, and without stored ends there can be no gaps.
- Cost of change: high

## 2027-01-01 Apart from the administrator every user belongs to a member

- Type: approval
- Phase: change
- What: A member has at most one user. Whoever is no member, such as an external auditor, is entered with a status like "Extern". From layer 5 on the menu entry "Benutzer" and its list are gone, and access and roles stand on the page of the member. A member may have no e-mail address and then cannot log in.
- Why: The user wants one place for a person; until layer 5 users stand alone.
- Cost of change: high

## 2027-01-01 No installation has to keep its data yet

- Type: approval
- Phase: change
- What: `Installations: none` stays; phase 06 may change the migration that creates the table of the users. The second migration of module-example stays as the example.
- Why: The user sets up anew for testing; there is no installation that matters.
- Cost of change: low

## 2027-01-01 Migrations keep the deprecated schema API for now

- Type: approval
- Phase: change
- What: Migrations change columns with `Table::modifyColumn`. They move to its successor (`Schema::edit()`, `Table::edit()`) as soon as Doctrine Migrations supports that directly, at the latest before DBAL 5. No helper of our own.
- Why: The successor makes a copy that a migration of Doctrine Migrations 3.10 cannot hand back, and SQL by hand would tie the project to PostgreSQL.
- Cost of change: low

## 2027-01-01 Tests hash passwords at the lowest cost

- Type: change
- Phase: change
- What: `when@test` in `config/packages/security.yaml` sets the lowest cost, as the template of Symfony does; production is untouched.
- Why: Almost every test of a page creates a user with a hashed password, and the suite had doubled in time.
- Cost of change: low

## 2027-01-01 Priorities far apart set the order of menu and settings cards

- Type: change
- Phase: feedback on phase 05
- What: `#[AsTaggedItem(priority: …)]` with the numbers in UI-SPEC.md; a module without one has 0 and stands between Dashboard and Einstellungen.
- Why: Modules can put themselves between two entries of the core.
- Cost of change: medium (module authors rely on the numbers)

## 2027-01-01 Names and places of the user's feedback on phase 05

- Type: change
- Phase: feedback on phase 05
- What: The setup is a subject of its own; `ClubName` is gone, `Settings::get()` is the Twig function `setting`; `Right` holds only what is used; texts of rights lie at their subject; `NewPassword` is a compound constraint.
- Why: The user reads the code: no class that only hands on, nothing in advance, everything at its subject.
- Cost of change: medium

## 2027-01-01 Every checkout has compose names of its own

- Type: change
- Phase: feedback on phase 05
- What: `scripts/php` and `scripts/e2e` form the project name from the folder of the checkout; it is never that of a running application, and cleaning up touches the own checkout only.
- Why: Checkouts shared one test database and broke each other's tests.
- Cost of change: low

## 2027-01-01 A password has at least 10 characters and no other rule

- Type: approval
- Phase: change
- What: The same rule for every place a password is set, in the code once; the field names the minimum length.
- Why: The user's addition when approving the plan of milestone 2.
- Cost of change: low

## 2027-01-01 Draft of milestone 2 approved

- Type: approval
- Phase: change
- What: The user approved pages, rights, areas, tables and the phases 05 to 08 with the changes in the entries below, and the listener for pages that name nobody, the card "Verein" and the changes to ROLE-06, ROLE-09, IAM-07, UI-06 and UI-10; SEC-04 is gone, its times are in IAM-01 and IAM-02.
- Why: Answered on 2027-01-01; nothing is built before the user says so.
- Cost of change: low

## 2027-01-01 Members belong to no area

- Type: approval
- Phase: change
- What: Whoever holds the right for members sees all members, others none; a right for members knows no area and holds only through a role granted everywhere.
- Why: The user's decision for layer 5; milestone 2 is not touched by it.
- Cost of change: high

## 2027-01-01 A right opens the settings and the modules, no page is for the administrator alone

- Type: approval
- Phase: change
- What: `app.settings` "Einstellungen und Module verwalten", without area, opens the settings page with all cards and the module page; a page names `PUBLIC_ACCESS`, `ROLE_USER` or a right, never `ROLE_ADMIN`; "Vorstand" gets it at the setup, and the role form warns that whoever uploads modules can do anything on the server.
- Why: A club's IT person works with an account of their own, not with that of the administrator.
- Cost of change: high

## 2027-01-01 One right for users and roles

- Type: approval
- Phase: change
- What: `app.users` covers both, locking included.
- Why: Each alone is enough to give oneself every right, so two would only look safer.
- Cost of change: high

## 2027-01-01 A page names its right with IsGranted and is closed without it

- Type: approval
- Phase: change
- What: Symfony's `#[IsGranted]` on every controller, and one small listener of our own that refuses a controller without it.
- Why: `access_control` cannot close such a page and still let modules have public ones; the user agreed to the listener.
- Cost of change: high

## 2027-01-01 The link of a mail opens one page and does not log in

- Type: approval
- Phase: change
- What: `/password/new` is public and checks the link itself with Symfony's `LoginLinkHandler`, used as a service without `login_link` in the firewall; "Passwort ändern" asks for the current password with `UserPassword`.
- Why: The user wants the page without that question to open only with a valid link; logging in by link would need a mark in the session for it.
- Cost of change: medium

## 2027-01-01 APP_URL is the address of every link in a mail

- Type: approval
- Phase: change
- What: A setting with the default `http://127.0.0.1:8080`, without a path; never the address of the request.
- Why: The user's change: one setting covers the background work too, and a forged host name reaches no mail. Replaces the proposed `TRUSTED_HOSTS`.
- Cost of change: medium

## 2027-01-01 Rights of a switched-off module stay in the roles

- Type: approval
- Phase: change
- What: Saving a role keeps the rights that are not registered at the moment.
- Why: The user's change; switching a module off and on must lose nothing.
- Cost of change: low

## 2027-01-01 Lists and forms ask for areas with two methods

- Type: approval
- Phase: change
- What: `UserAreas::all()` for lists, `active()` for choices.
- Why: The user's change: entries of an archived area stay visible, new ones are not made there.
- Cost of change: medium

## 2027-01-01 Dependabot alerts and security updates are switched on

- Type: approval
- Phase: change
- What: In the repository vereinshafen/vereinshafen on GitHub.
- Why: They were off; the user allowed it.
- Cost of change: low

## 2027-01-01 The work stops after every phase

- Type: change
- Phase: change
- What: After every phase the work stops, and the next one starts only on the user's word; in every pause the user gets the files in reading order with one sentence each and how to see the result in the browser.
- Why: The user wants to read the code of each phase before more is built on it.
- Cost of change: low
- Replaces: 2026-12-31 The work stops after F1, after phase 02 and after each layer

## 2027-01-01 Dependabot keeps Symfony at 7.4 and groups the updates of Composer

- Type: change
- Phase: change
- What: No new major version is proposed for `symfony/*`; all other version updates of Composer come in one pull request a week.
- Why: The project stays on Symfony 7.4 LTS, and single packages of 8.2 do not fit it.
- Cost of change: low

## 2027-01-01 The password of the database is called DATABASE_PASSWORD

- Type: change
- Phase: feedback on the manual checks of milestone 1
- What: `.env` names it `DATABASE_PASSWORD`, without a transition for `POSTGRES_PASSWORD`; the database container still gets it under that name, because its image expects it. `.env.example` is German and says first what a value is for.
- Why: The user found the template too dense and too close to the technology behind it.
- Cost of change: medium (every `.env` has to be changed)

## 2026-12-31 Recurring markup of Tabler becomes a Twig component

- Type: change
- Phase: feedback
- What: symfony/ux-twig-component, with `Core:Card` as the only component so far, a template without a PHP class; a further one only when the same markup is there several times.
- Why: The same card stood four times in two templates, and modules need it too.
- Cost of change: medium

## 2026-12-31 An upload that does not fit the core version is refused

- Type: change
- Phase: feedback
- What: The upload is refused with the reason and the version that is there stays; a copied module that does not fit is listed, not loaded, and keeps its entry in `enabled.json`.
- Why: An upload must not replace a running version by one that cannot run.
- Cost of change: low

## 2026-12-31 Forms with input are Symfony forms, actions without input plain forms

- Type: change
- Phase: feedback
- What: Forms with input fields use symfony/form and symfony/validator; an action without input is a plain post form with `csrf_token('submit')`. Both use Symfony's stateless same-origin token.
- Why: A form class for a single button is more than it needs, and without the token any website could post to the application.
- Cost of change: medium

## 2026-12-31 The core version is a constant in the kernel

- Type: decision
- Phase: phase 02
- What: The core version is `Kernel::VEREINSHAFEN_VERSION` (now `0.1.0`), checked against a module's constraint with composer/semver, which moves to `require`.
- Why: Composer's root version is `dev-main` in a checkout and unusable in the image.
- Cost of change: medium

## 2027-01-01 The core checks a module

- Type: change
- Phase: feedback on module-example
- What: `scripts/check-module <folder>` in the core runs linter and tests of a module; the module holds neither the commands nor a configuration. The commands of the linter stand once, in `scripts/lint`.
- Why: Every module would have copied the commands, and they would have drifted apart.
- Cost of change: medium

## 2027-01-01 The core loads the classes of a module itself

- Type: change
- Phase: feedback on the draft of module-example
- What: The kernel loads `src/` of every enabled module as services, without `Entity` and `Model`; a `config/services.yaml` of the module is loaded afterwards and wins. The bundle class is empty. The modules folder is the default of the kernel's constructor.
- Why: Every module repeated the same configuration, and without it its classes were missing without a message. With the default, the tests of a module start with Symfony's `KernelTestCase` as it is.
- Cost of change: high (every module relies on it)

## 2027-01-01 All settings have one place

- Type: change
- Phase: feedback on phase 04
- What: The page `/settings` shows one card per subject (`SettingsCardInterface`), the module page lies at `/settings/modules` with `/upload`, `/{id}/enable` and `/{id}/disable` below it, the test mail is sent to `/settings/mail/test`; no redirect from the addresses before. A module with many settings has a page of its own with a menu entry under the fixed entry `settings`.
- Why: The user's wish: one place for settings, and the same way for the core and modules.
- Cost of change: high (module authors rely on the interface and the route name)

## 2026-12-31 A proxy is trusted through the setting TRUSTED_PROXIES

- Type: change
- Phase: feedback
- What: `compose.yaml` hands it on as `SYMFONY_TRUSTED_PROXIES`; empty by default, then no proxy is trusted. `private_ranges` fits a proxy on the same server.
- Why: The user's answer to Q4: a setting, not a fixed value.
- Cost of change: medium

## 2026-12-31 Old cache folders are removed by a daily task

- Type: change
- Phase: feedback
- What: From phase 03 on; the kernel removes none. One failed request because of it is accepted.
- Why: The kernel stays small.
- Cost of change: low

## 2026-12-31 A module is switched off by a Symfony command

- Type: change
- Phase: feedback
- What: `app:module:disable <id>`; `bin/console` starts the kernel without modules for it. No script of our own beside `bin/console`.
- Why: One way, the usual means of Symfony.
- Cost of change: medium

## 2026-12-31 A folder with a broken composer.json is skipped

- Type: change
- Phase: feedback
- What: It never stops the application and is left out of the module page, like a folder whose id is taken; only the upload of a ZIP names the reason.
- Why: The user dropped the list of skipped folders again: the page stays simple.
- Cost of change: low

## 2026-12-31 Names, folders and code style fixed by the user

- Type: change
- Phase: feedback
- What: Fixed folders of a subject, Dashboard for the page at /, `scripts/`, `e2e/`, names of migrations and tests, and the code style; the rules are in ARCHITECTURE.md and CLAUDE.md.
- Why: The user reads the code.
- Cost of change: medium

## 2026-12-31 Light and dark, and a bar at the top

- Type: change
- Phase: feedback
- What: The variant follows the device; a switch remembered per user comes with layer 2. The bar carries the name and later the user menu.
- Why: New requirements, both wanted by the user.
- Cost of change: low

## 2026-12-31 The layout inside a folder of src/ is fixed

- Type: decision
- Phase: spec
- What: Outside by subject, inside Controller, Entity, Form and Repository as in every Symfony project; the rules are in ARCHITECTURE.md. Modules are built like one subject.
- Why: The user reads the code and wants every folder to look the same.
- Cost of change: medium

## 2026-12-31 A module states its id in composer.json

- Type: decision
- Phase: spec
- What: `extra.vereinshafen.id`, for every vendor alike, never derived from a package or folder name.
- Why: One way instead of two, asked for by the user.
- Cost of change: high

## 2026-12-31 The file storage comes with layer 6

- Type: decision
- Phase: spec
- What: Storage and FileStorage are built when the receipts need them.
- Why: Nothing in advance, asked for by the user.
- Cost of change: low

## 2026-12-31 The user sees the result of the trial before phase 02

- Type: decision
- Phase: spec
- What: After phase 01 the work stops, also when everything worked.
- Why: The user's wish; the module system rests on it.
- Cost of change: low

## 2026-12-31 Commits carry the anonymous GitHub address

- Type: decision
- Phase: spec
- What: The checkout is set to the noreply address of the account; no other address goes into the public history.
- Why: The user's wish.
- Cost of change: low

## 2026-12-31 Plan of layer 1 approved

- Type: approval
- Phase: spec
- What: The user approved the plan of layer 1 with these changes, and creating and pushing the public repositories `vereinshafen/vereinshafen` and `vereinshafen/module-example`.
- Why: Said on 2026-12-31.
- Cost of change: low

## 2026-12-31 Stack: PHP 8.5, Symfony 7.4 LTS, Doctrine ORM 3.8, PostgreSQL 19

- Type: decision
- Phase: spec
- What: Rejected: PHP 8.6 (weeks old), Symfony 8.2 (support ends in July 2027), FrankenPHP worker mode (keeps old code in memory).
- Why: Versions looked up at Packagist, npm, Docker Hub and endoflife.date on 2026-12-31.
- Cost of change: medium

## 2026-12-31 Modules are uploaded or copied, an update needs no further step

- Type: decision
- Phase: idea
- What: A module is switched on once; its update is in use from the next request on. The core and all modules share one container and one cache.
- Why: Simple to begin with, as in WordPress; accepted price: a broken module can stop the application until a server command switches it off.
- Cost of change: medium

## 2026-12-31 Roles can be limited to an area

- Type: decision
- Phase: idea
- What: A role is granted everywhere or for one area.
- Why: Very important for the user.
- Cost of change: high

## 2026-12-31 The dashboard is a list of sections each user arranges

- Type: decision
- Phase: idea
- What: It starts small; only the core knows the layout, so it can be rebuilt without changing modules.
- Why: The user wants a small start and keeps the own arrangement.
- Cost of change: low

## 2026-12-31 Direct mail and queue are two things

- Type: decision
- Phase: idea
- What: A direct mail is sent at once and stored nowhere; mails to many wait in a queue that holds only what is still to be done. Sent means accepted by our own mail server.
- Why: The user's decision for simple code.
- Cost of change: medium

## 2026-12-31 All mails are plain text

- Type: decision
- Phase: idea
- What: Also those of modules. The texts are Twig text templates in the code; a mass mail is written with placeholders and without an editor.
- Why: HTML mails come later as a whole.
- Cost of change: low

## 2026-12-31 No Turbo and no Live Components

- Type: decision
- Phase: idea
- What: Pages load in the ordinary way; Stimulus only where HTML alone is not enough. Forms redirect after saving and answer 422 when refused.
- Why: Simpler; Turbo could still be added.
- Cost of change: medium

## 2026-12-31 PostgreSQL only, MariaDB stays possible

- Type: decision
- Phase: idea
- What: Nothing is built or tested for MariaDB; what only PostgreSQL has is left out, in modules too.
- Why: The user may want to connect it later.
- Cost of change: high

## 2026-12-31 The first version is done when a real club works with it

- Type: decision
- Phase: idea
- What: Done means members entered, real bank exports imported and a mass mail delivered in a real club; until then the database may be created anew, from then on updates keep the data.
- Why: The user chose real use over a trial with test data.
- Cost of change: medium

## 2026-12-31 No tracking or collecting of dues in this version

- Type: decision
- Phase: idea
- What: The fee and the way of paying are only shown; who has paid is seen in the bookings alone.
- Why: The user keeps the first version small; a module can add it later.
- Cost of change: low

## 2026-12-31 The guides and the developer handbook are in German

- Type: decision
- Phase: idea
- What: User guide, operation guide and developer handbook are German; code, comments and planning documents are English.
- Why: The user chose German for the handbook, matching the interface and the other guides.
- Cost of change: medium

## 2026-12-31 The start checks its settings with a command

- Type: decision
- Phase: phase 01
- What: The image runs `app:check-settings` before FrankenPHP starts; it names a missing or empty `APP_SECRET` and a `DATABASE_URL` that does not answer `SELECT 1`, from a list of settings kept in the command.
- Why: Symfony resolves environment variables only when they are first used and has no ordinary check of wrong values.
- Cost of change: medium (the command name is public; a new setting has to be added to its list)

## 2026-12-31 A module is updated by copying, also under load

- Type: approval
- Phase: phase 01
- What: Uploading and copying a module stay as they are, without a folder per version or a server command; that about one or two requests fail while a module is replaced under load is accepted (Q1).
- Why: The trial (E13) showed the failures last under a second and heal themselves; the user chose this.
- Cost of change: medium
- Replaces: 2026-12-31 If copying does not work cleanly, it needs a server command

## 2026-12-31 Where a module keeps its migrations, scripts and styles

- Type: approval
- Phase: phase 01
- What: `modules/enabled.json` is a JSON array of module ids; a module's `migrations/` folder uses the namespace `<its psr-4 prefix>Migrations`, its `assets/` folder is served as `modules/<id>`, its Stimulus controllers lie in `assets/controllers/<id>/`, and the kernel registers all of it without configuration in the module; this is part of the fixed module shape (Q2).
- Why: The simplest layout the trial (E2, E5) showed to work; the user approved it.
- Cost of change: high (module authors rely on it)

## 2026-12-31 The shipped scripts are checked weekly and updated by hand

- Type: approval
- Phase: phase 01
- What: Tabler and Stimulus in the importmap get no proposed updates; the weekly CI run fails on a known vulnerability in them (`importmap:audit`), and a developer updates them with `importmap:update` (Q3).
- Why: Dependabot does not cover the importmap, two packages are concerned, and SEC-06's failing build holds; the user chose this.
- Cost of change: low

## 2026-12-31 Api holds the interfaces modules implement, and modules may use every service

- Type: change
- Phase: feedback on phase 03
- What: `<subject>/Api/` holds only the interfaces a module implements and the core calls; data objects lie in `Model/`. A module may use every service of the core, which lies at its subject without an interface of its own; the handbook describes the usual ones and says that others may rather change between versions.
- Why: The user's wish after reading phase 03: one folder with one meaning, and no interfaces only for modules.
- Cost of change: high (module authors rely on it)
- Replaces: 2026-12-31 What modules may use lies in the Api folder of its subject

## 2026-12-31 Data and file access can be told apart

- Type: change
- Phase: before phase 03
- What: `Model/` is a fixed folder for plain data objects that are not in the database; a class that reads or writes a file says so in its name (`EnabledModulesFile`).
- Why: The user reads the code.
- Cost of change: low

## 2026-12-31 Commands of a module start with its id

- Type: change
- Phase: before phase 03
- What: Commands of the core start with `app:`, commands of a module with its id (`example:import`); nothing checks it.
- Why: The user's wish; no two modules collide.
- Cost of change: low

## 2026-12-31 A scheduled task runs at the times of a cron expression

- Type: approval
- Phase: phase 03
- What: `ScheduledTaskInterface` has `cronExpression()` and `run()`, evaluated by dragonmantank/cron-expression in German time; a task is due when one of its times was reached since its last run, and at once when it never ran (Q7).
- Why: The user chose the usual notation over minutes or a fixed choice, and a package over a solution of our own.
- Cost of change: high

## 2026-12-31 A failed scheduled task waits for its next time

- Type: approval
- Phase: phase 03
- What: The table `scheduled_task` keeps the last run per task class name, also of a run that ended with an error, which is logged; an invalid cron expression is logged like such an error and stops no other task; only a task that was cut off is not recorded and runs again the next minute.
- Why: The user's change: a task that keeps failing must not run every minute.
- Cost of change: medium

## 2026-12-31 A page slot gets finished HTML

- Type: approval
- Phase: phase 03
- What: `PageSlotInterface` gives the name of the slot and the HTML the module rendered itself; when a page needs to hand something over, such as the member shown, the interface is extended then (Q6).
- Why: The smallest shape that shows data of the module.
- Cost of change: high

## 2026-12-31 Messages of refused input lie in the domain validators

- Type: approval
- Phase: phase 03
- What: A module writes them into its own `translations/validators.de.yaml`, the keys starting with its id (Q5).
- Why: Symfony's ordinary way.
- Cost of change: medium

## 2026-12-31 Settings come with the mail settings in phase 04

- Type: approval
- Phase: phase 03
- What: `Settings` with `get(name)` and `set(name, value)`, text values, names starting with the module id, table `setting`; new requirement MOD-29 (Q8).
- Why: The mail settings are the first to need them.
- Cost of change: high

## 2026-12-31 A module's tests run in its own repository

- Type: approval
- Phase: phase 03
- What: The core offers no base class for tests of modules; `module-example` and its CI show how it is done (Q9).
- Why: No further public interface.
- Cost of change: low

## 2026-12-31 The cron container gives a running task one minute to finish

- Type: assumption
- Phase: phase 03
- What: compose.yaml gets the container `cron` with `stop_grace_period: 1m`; a longer task is cut off on a stop and runs again later.
- Why: E26 showed it lets a running task finish; the operation guide says so.
- Cost of change: medium

## 2026-12-31 The methods of a page slot are slot() and html()

- Type: decision
- Phase: phase 03
- What: `PageSlotInterface` has `slot(): string` for the name of the slot and `html(): string` for the finished HTML; the shape is the user's answer to Q6, only the names are chosen here.
- Why: The names say what each returns; the module interface may still change before 1.0.
- Cost of change: medium

## 2026-12-31 Everything around the scheduled tasks is called cron

- Type: change
- Phase: feedback on phase 03
- What: Container `cron`, command `app:cron`, folder `src/Cron/`; the entity is `ScheduledTask`, the interface `ScheduledTaskInterface`. Names of interfaces end in `Interface`.
- Why: The user's wish: one name.
- Cost of change: medium

## 2026-12-31 The containers start again by themselves

- Type: change
- Phase: feedback on phase 03
- What: All three containers have `restart: unless-stopped`; a container stopped by hand stays stopped.
- Why: After a restart of the server the application has to be there again.
- Cost of change: low

## 2026-12-31 A setting is saved the moment it is set

- Type: decision
- Phase: phase 04
- What: `Settings::set(name, value)` writes at once, also flushing other unsaved changes of the caller, and `get(name)` returns null for a name with nothing stored. `set` with null deletes the value (2027-01-01).
- Why: The smallest service; modules need no second step to save.
- Cost of change: medium

## 2027-01-01 The administrator's password is set with `app:admin:password`

- Type: decision
- Phase: phase 05
- What: The server command for OPS-05 is `app:admin:password`; it asks for the password hidden, refuses one that is too short, fails when there is no administrator yet and answers in German.
- Why: It names what it changes in the `app:` namespace of the core's other commands.
- Cost of change: medium

## 2027-01-01 The pages of users and passwords have fixed addresses

- Type: decision
- Phase: phase 06
- What: The routes are `/password/forgotten`, `/password/new`, `/password`, `/users`, `/users/{id}` with the actions invitation, lock, unlock and delete, and `/theme/{light|dark|device}`.
- Why: Short German-free paths beside the existing ones; only `/password/new` appears in mails.
- Cost of change: medium

## 2027-01-01 The pages of roles live under the settings

- Type: assumption
- Phase: phase 07
- What: The routes are `/settings/roles`, `/settings/roles/{id}` and its delete action, all needing `app.users`.
- Why: "Rollen" stands under "Einstellungen" in the menu, like the modules at `/settings/modules`.
- Cost of change: medium

## 2027-01-02 A failed mail carries its technical reason for the command only

- Type: decision
- Phase: phase F4
- What: `MailResult` gets an optional `reason`, which `app:mail:test` prints and no page shows.
- Why: The command has to name the technical reason, and the mailer is the only place that knows it.
- Cost of change: medium

## 2027-01-02 A right provider names the heading of its group

- Type: decision
- Phase: phase F4
- What: `RightProviderInterface::heading()` returns a `TranslatableInterface`, and providers with equal headings share one group in the role form.
- Why: ROLE-16 groups the rights under headings, and "Verwaltung" holds the rights of two providers.
- Cost of change: medium

## 2027-01-02 `AreaChoiceType` takes the right and follows `required`

- Type: decision
- Phase: phase F6
- What: `AreaChoiceType` requires the option `right`; required it shows "Bitte wählen" and refuses an empty choice with "Bitte wähle einen Bereich.", optional it checks nothing and the form names its placeholder ("Überall" on the card "Rollen"); its texts lie in the core's domains `messages` and `validators`.
- Why: one field type for modules and the card "Rollen" without a second option for the empty choice.
- Cost of change: high

## 2027-01-02 `Core:DeleteDialog` takes id, title, question and address and brings its texts itself

- Type: change
- Phase: feedback
- What: the component `Core:DeleteDialog` takes the id the opening button names, the title, the question and the address the form posts to; the sentence "Das lässt sich nicht rückgängig machen." after the question, the buttons "Abbrechen" and "Löschen" and the token are part of it.
- Why: the user's finding of 2027-01-02 (MOD-36): every delete dialog says the same, so no page passes these texts.
- Cost of change: high
- Replaces: 2027-01-02 `Core:DeleteDialog` takes id, title, question, address and two button texts
