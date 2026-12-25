# DECISIONS

Every decision Claude takes without asking, and every assumption, is recorded
here, as long as it holds. Newest entries first.

Format:

```
## <date> <short title>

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

## 2026-12-26 Upgrade to wcc 0.53.1

- Type: approval
- Phase: upgrade
- What: project files brought from wcc 0.53.0 to 0.53.1: only the version line; rules and documents already match the templates
- Why: the skills of the installed version search for these keys and rules
- Cost of change: low

## 2026-12-25 Reset and invitation links are issued inside the login module and leave it only by mail

- Type: assumption
- Phase: 48
- What: A new login service issues and mails invitations (members.read plus a grantable role, member may log in) and reset links (system only); issuing a token is private to it (`LoginTokens::issue` is removed, nothing outside the login module called it), redeeming tokens and confirming a new e-mail address are open to the system only.
- Why: SEC-25 lets the link leave the login module only inside the mail, and the steps without a login already run as the system.
- Cost of change: medium

## 2026-12-25 A required custom field is checked only when a call sets it

- Type: assumption
- Phase: 48
- What: Setting a required field to blank is refused, leaving it out is not; a member saves the own data although a required field the member may not edit is empty, and a custom field the member may not edit is refused instead of ignored.
- Why: SEC-26 checks the values a call sets and names the member whose record lacks a value the member may not edit.
- Cost of change: medium

## 2026-12-25 Steps without a login and module updates stay outside the write rule, with a reason

- Type: decision
- Phase: 47
- What: `SchemaRun::work`, `UpdateRun::work`, `ModuleTakeOver::work`, `EmergencyModules::apply`, `ModuleIntake::look` and `ModuleUpdater::update` carry an ignore of `vereinshafen.unaskedWrite` with their reason instead of a check; the rule does not see whether they are called by someone without the right.
- Why: The first four are built outside the container or run in step kernels where nobody acts, `ModuleIntake::look` serves the administrator's page, the upload and the steps alike, and SEC-23 does not name updating modules.
- Cost of change: low

## 2026-12-25 A core service's refused input carries the form's messages

- Type: decision
- Phase: 47
- What: Each core service holds its constraint lists, checks them through the application's validator and throws `Validation\InputRefusedException` (an `InvalidArgumentException`) with translation keys and parameters per field; the form type takes its constraints from the same lists and `InputRules::onto()` shows a refusal at the form.
- Why: The same validator gives the same German text (research of phase 47), so a direct call and the form refuse alike.
- Cost of change: medium

## 2026-12-25 RoleGranting takes who acts from Actor

- Type: decision
- Phase: 47
- What: `RoleGranting::grant` and `revoke` lose their actor parameter; an account that may not grant still gets `RoleGrantRefusedException` NOT_ALLOWED, nobody acting gets `AccessDeniedException`, the administrator and the system may grant everything; `grantable(actor)` and `mayRevoke(actor, grant)` keep theirs.
- Why: No service takes the actor from its caller (ARCHITECTURE.md "Overview"), and the page keeps its message.
- Cost of change: medium

## 2026-12-25 Upgrade to wcc 0.53.0

- Type: approval
- Phase: upgrade
- What: project files brought from wcc 0.51.0 to 0.53.0: the rule that a phase looks up single entries with `wcc list` and `wcc show` instead of reading the planning documents
- Why: the skills of the installed version search for these keys and rules
- Cost of change: low

## 2026-12-25 The member service refuses nobody already in phase 46

- Type: decision
- Phase: 46
- What: `MemberService` throws `AccessDeniedException` when nobody acts instead of logging the author `system`.
- Why: SEC-20 (phase 46) says nobody is refused, and a write by nobody must not appear as "System" in the change log.
- Cost of change: low

## 2026-12-25 The take-over and update cases prove the scope at TakeOverMail itself

- Type: decision
- Phase: 46
- What: The take-over and update cases of SEC_20_SystemSteps keep checking that the notice mail is sent, and who acts is checked by calling `TakeOverMail` in the full test kernel while an account is logged in in a request.
- Why: The take-over and the update write the mail in a kernel without modules, where the probe module is absent, and a seam in the product for the test is forbidden.
- Cost of change: low

## 2026-12-25 The shared member writer comes in phase 46

- Type: decision
- Phase: 46
- What: `MemberWriter`, the shared member writer without a check under its own service id, is built in phase 46 instead of phase 48.
- Why: SEC-22 removes the author parameter now, and a confirmed e-mail change must still be logged as the member while the system acts.
- Cost of change: medium

## 2026-12-25 No compiler pass against a module naming the scope's service id

- Type: decision
- Phase: 46
- What: The system scope is kept from modules only by its string service id; the SEC-21 test checks the refusal of a module asking for it by type.
- Why: E211 shows a module naming the id still gets it, and ARCHITECTURE.md accepts that the id stops carelessness, not intent.
- Cost of change: medium

## 2026-12-25 The system scope is opened at the entry points

- Type: decision
- Phase: 46
- What: The scope is opened in the setup, restore, invitation, reset and e-mail confirmation controllers, `CronRunner::run`, `TakeOverMail`, `LoginListener` and around the dispatch of `MemberDeleted`, not inside `LoginTokens`, `AdminSetup` or `SelfService`; sending an invitation stays the account's action, redeeming it and issuing and mailing reset links run as the system; the emergency files get no scope.
- Why: A module calling those services from a page must not get the system, and the emergency files run before any kernel and change only files.
- Cost of change: low

## 2026-12-25 Actor returns the principal and refuses the system as an own account

- Type: decision
- Phase: 46
- What: The require methods of `Actor` return the principal, and `requireOwn` refuses the system because it is no account.
- Why: Phases 47 and 48 build their checks on these answers.
- Cost of change: medium

## 2026-12-25 Finances and mass mail keep today's answer when nobody acts, until their own phase

- Type: decision
- Phase: 46
- What: Where nobody acts, the finances show no area or throw `LogicException`, and mass mail drafts throw `LogicException`; the `createdBy` parameter of drafts is removed now.
- Why: Refusing nobody is the work of phases 47 to 49; SEC-22 already says no caller chooses the author.
- Cost of change: low

## 2026-12-25 Earlier log entries keep their stored keys

- Type: decision
- Phase: 46
- What: Stored authors are not rewritten: first members of earlier setups still show the administrator, and older entries with the key `system` now display as "System".
- Why: No migration of log data for a display name.
- Cost of change: low

## 2026-12-25 The tests see who acts through a write probe of a fixture module

- Type: decision
- Phase: 46
- What: A fixture module records the acting principal at every write with a DBAL middleware writing to a file in the data directory, tried first in the shortest run; kernel tests calling a service directly act as the system by the command-line rule (E207), and the tests relying on nobody acting or on a given author are adjusted.
- Why: The ORM listener of E209 misses the restore's DBAL-only writes, and a file also catches child processes.
- Cost of change: low

## 2026-12-25 Upgrade to wcc 0.51.0

- Type: approval
- Phase: upgrade
- What: project files brought from wcc 0.49.0 to 0.51.0: only the version line; rules and documents already match the templates
- Why: the skills of the installed version search for these keys and rules
- Cost of change: low

## 2026-12-25 How a service learns who acts, and what stays without a check

- Type: decision
- Phase: change
- What: Phase 46 builds `Access\Actor` (what services ask) and `Access\SystemScope` (opened by the core where the system begins), as ARCHITECTURE.md describes; no service takes an actor or author from its caller; clean-ups ask for the system; a confirmed e-mail change is logged as the member; a listener of a module called inside a step of the system acts as the system; the key-value settings, the file storage, the logs and sending mails stay without a check, each with its reason; the check of the build (SEC-29) is a rule of the static analysis that follows writes, switched on module by module from phase 47 on.
- Why: The review and the feasibility check of the change (E204 to E208) asked for an interface before phases 47 and 48 run side by side, and found that calls between services, the queue worker and the tests break with a simpler design; the rule needs no attribute that could say something the code does not do.
- Cost of change: medium

## 2026-12-25 Every writing service checks rights and input itself; commands and background work act as the system

- Type: change
- Phase: change
- What: Before version 0.1.0, phases 46 to 49 (SEC-20 to SEC-29) move the check of the right and of the validity of the input into every writing service of the core and the core modules, 33 services by a survey of the code; who acts is a login account or the system, and server commands, background work (by command or by web address), the setup and the steps without a login act as the system, logged as "System". Phase 45 (the handbook) follows them, and the manual checks follow all of it.
- Why: User, on the finding that most services check nothing themselves: "Die Prüfungen sollten möglichst dort stattfinden, wo sie gebraucht werden und nicht unbedingt nahe am Frontend"; asked what is meant: "Beides, Rechte einheitlich im Dienst"; asked when, with the size named (26 services with the right only in the page, 16 with rules only in the form, about 75 test classes, about three phases; the plan has four): "Alles vor 0.1.0"; on who acts in background work the user chose the system and extended it: server commands "laufen auch als System" (before: as the administrator, because only the administrator has access to the server). Rejected: only the services the handbook describes, after 0.1.0, rights left to the pages, background work in the name of the administrator.
- Cost of change: high

## 2026-12-25 The handbook describes the services a module writes data with, passwords included

- Type: change
- Phase: change
- What: Phase 45 (DOC-10, DOC-11) adds a chapter to the developer handbook on the services a module writes data with, the ones for the setup and for passwords included, those with the warning to call them from a server command only; the example of a module's command that sets the administrator password is replaced by one that creates an area. The module interface stays declared provisional.
- Why: The demo module (a project of its own, planned on 2026-12-25) fills an installation through these services, and none of them was described for modules. User: "Dokumentieren sollten wir die Schnittstellen definitiv. Eine API Dokumentation ist schon wichtig."; the replaced example "ist gut"; asked whether the services for accounts and passwords belong into it, after doubting it at first ("Sicherheitsteufel") and after a look at WordPress, which documents setting any password and creating administrators for plugins without a check: "Mit Warnung beschreiben". Rejected: promising nothing and letting the demo module use the services at its own risk; leaving the services for accounts and passwords out.
- Cost of change: low

## 2026-12-25 Upgrade to wcc 0.49.0

- Type: approval
- Phase: upgrade
- What: project files brought from wcc 0.48.0 to 0.49.0: only the version line, no entry of the catalogue and no rule of the template asked for more
- Why: the skills of the installed version search for these keys and rules
- Cost of change: low

## 2026-12-25 Upgrade to wcc 0.48.0

- Type: approval
- Phase: upgrade
- What: project files brought from wcc 0.47.1 to 0.48.0: the project CLAUDE.md got "Checkout cleanup", a command that drops the test databases of a worktree before it is removed (tests/drop-worktree-databases.php), tried once with a probe worktree
- Why: the skills of the installed version search for these keys and rules
- Cost of change: low

## 2026-12-25 A test database per worktree, and the full run in parallel with ParaTest

- Type: change
- Phase: phase T1
- What: The test bootstrap gives every git worktree its own test database, and the full fast run becomes `vendor/bin/paratest -p 8` (CI `-p 4`) with a database, cache root, share and data folder per worker; `bin/phpunit` stays for one directory, file or `--filter`.
- Why: The user wished the full run faster (2026-12-25); 8 workers bring it from about 15:30 to about 3:20 and leave room for a second worktree at the same time (E199).
- Cost of change: low
- Replaces: 2026-12-23 A test database per worktree, no parallel run for now

## 2026-12-25 No per-test saving in the test setup

- Type: decision
- Phase: phase T1
- What: Module migrations and `cleanDatabase` stay per test; T1 gains its time only from running processes side by side.
- Why: A once-per-set migration needs a snapshot of seed rows and is not cheap, while 8 workers already reach about 3:20 (E197).
- Cost of change: low

## 2026-12-25 The CI runs the fast tests with 4 workers and grants MariaDB the test databases

- Type: decision
- Phase: phase T1
- What: `ci.yml` runs `vendor/bin/paratest -p 4`, and the MariaDB jobs grant the `vereinshafen\_test%` databases to the test user by `docker exec` into the service container as root.
- Why: A GitHub runner has 4 vCPU, and the image's user rights cover one database only (E200).
- Cost of change: low

## 2026-12-25 Tests that write `public/assets` hold a lock, enforced by an extension

- Type: decision
- Phase: phase T1
- What: A PHPUnit extension takes an exclusive file lock for every test of a class marked `#[WritesPublicAssets]` and, outside ParaTest, fails an unmarked test that changed `public/`.
- Why: The product fixes that folder, so parallel workers would break each other's assets (E199), and a later writer without the mark must be caught.
- Cost of change: low

## 2026-12-25 Every test run starts with one clean of its test database

- Type: decision
- Phase: phase T1
- What: The bootstrap cleans each worker's test database once at the start (`TestDatabase::clean()`), also in a serial run.
- Why: A killed run leaves rows behind that break the next one (E148, E199).
- Cost of change: low

## 2026-12-25 Upgrade to wcc 0.47.1

- Type: approval
- Phase: upgrade
- What: project files brought from wcc 0.46.1 to 0.47.1: the delivery build (release archive and product image) is a line under "Build and test commands" and a job of the CI.
- Why: the skills of the installed version search for these keys and rules
- Cost of change: low

## 2026-12-25 The backup files step counts the tables the database step wrote

- Type: decision
- Phase: phase 44
- What: The database step of a backup writes the number of tables it dumped to `<archive>.part.tables`, the first files call starts the entry count from it, and "finish" or a failed browser step deletes it.
- Why: Recounting the tables at the files step gave a wrong record, and so a backup that never restores, when a module added a table between the two steps of a browser backup.
- Cost of change: low

## 2026-12-25 The booking right on an upload preview is checked in ImportService::preview()

- Type: decision
- Phase: phase 44
- What: `ImportService::preview()` treats an upload whose account's area the current person may not book in as unknown (404), and the page, the live component, commit and discard all go through it.
- Why: One place keeps the four ways to an upload from drifting apart.
- Cost of change: low

## 2026-12-25 The backup command test expects the current format version

- Type: decision
- Phase: phase 44
- What: `tests/Backup/BackupCommandTest.php` expects `BackupManifest::FORMAT` instead of the number 1.
- Why: The format rises to 2 by the decision on Q31, and the test checks the format the writer declares.
- Cost of change: low

## 2026-12-25 The entry count of a backup is its last entry

- Type: assumption
- Phase: phase 44
- What: The number of entries is kept in one small last entry `end.json` (`{"entries": N}`) of the archive, written after all data, and a restore does not copy it into the data folder.
- Why: Claude chose the simplest form that fits OPS-11, SEC-19 and the decision on Q31; none was asked.
- Cost of change: low

## 2026-12-25 Backup format version 2; version 1 restores as before

- Type: assumption
- Phase: phase 44
- What: The backup format version rises to 2, a restore accepts 1 and 2, and a version 1 backup restores without the count, so a cut between two of its entries stays unnoticed.
- Why: Claude chose the simplest form that fits OPS-11, SEC-19 and the decision on Q31; none was asked.
- Cost of change: high

## 2026-12-25 The entry count counts every entry before the record

- Type: assumption
- Phase: phase 44
- What: The recorded number counts every file and folder before the record, `manifest.json` included, and a file written across several gzip members counts once.
- Why: Claude chose the simplest form that fits OPS-11, SEC-19 and the decision on Q31; none was asked.
- Cost of change: medium

## 2026-12-25 A version 2 backup without a matching record is refused in the check step

- Type: assumption
- Phase: phase 44
- What: A version 2 archive whose last entry is not the record, or whose count differs, is refused before the restore writes anything.
- Why: Claude chose the simplest form that fits OPS-11, SEC-19 and the decision on Q31; none was asked.
- Cost of change: low

## 2026-12-25 Messages for a cut backup say it is incomplete

- Type: assumption
- Phase: phase 44
- What: Every refusal of a cut archive opens with "The archive is incomplete: ", the two existing reader messages included, in English inside the German restore failure message like the other refusals.
- Why: Claude chose the simplest form that fits OPS-11, SEC-19 and the decision on Q31; none was asked.
- Cost of change: low

## 2026-12-25 An empty backup file is not a backup

- Type: assumption
- Phase: phase 44
- What: An empty file is still reported as not a backup, because nothing of it is left.
- Why: Claude chose the simplest form that fits OPS-11, SEC-19 and the decision on Q31; none was asked.
- Cost of change: low

## 2026-12-25 The backup entry count is kept while writing

- Type: assumption
- Phase: phase 44
- What: The count is carried in the step data while writing, without a second pass over the archive.
- Why: Claude chose the simplest form that fits OPS-11, SEC-19 and the decision on Q31; none was asked.
- Cost of change: low

## 2026-12-25 A lost booking right hides the own upload preview with 404

- Type: assumption
- Phase: phase 44
- What: Someone who uploaded a statement and lost the booking right for its account's area gets 404 on the preview, its live updates, commit and discard; the upload stays until it expires after a day and shows again if the right returns; without any booking right the page answers 403 as before.
- Why: Claude chose the simplest form that fits OPS-11, SEC-19 and the decision on Q31; none was asked.
- Cost of change: low

## 2026-12-25 A backup records the number of its entries (Q31)

- Type: change
- Phase: change
- What: A backup records how many entries it holds and a restore refuses an archive whose number differs (OPS-11, phase 44); an archive that ends inside an entry or a header, or has a size field that is not octal digits, is refused as since phase 43 (E195); where the record sits in the archive is decided by phase 44, the format version rises, older backups without the record stay readable and a cut between two entries stays undetected in them; the same phase closes the backlog item on the preview of an uploaded statement after the booking right is lost (SEC-19).
- Why: The user decided it: a restore that silently loses data is worse than a small addition to the format, and the preview item is the protection against members with rights in the wrong area the user asked for.
- Cost of change: high
- Replaces: 2026-12-25 A backup archive that ends inside an entry is refused

## 2026-12-25 The query-text rule leaves out tests and e2e by path

- Type: decision
- Phase: phase 43
- What: `vereinshafen.queryText` skips every file under `tests/` and `e2e/`, and 18 ignore comments in the product (19 entries) carry their reason (schema names through `quoteSingleIdentifier()`, constants, the root alias, columns of a list definition); what it cannot see stays unchecked: text inside expression objects, a false `literal-string` annotation, modules from outside.
- Why: Those folders hold only test code and fixtures, which build queries the product never sends (E164).
- Cost of change: low

## 2026-12-25 The template check boots the test kernel

- Type: decision
- Phase: phase 43
- What: `tests/Linter/check-templates.php` takes Twig from the test kernel's `test.service_container` and counts a function or filter as the project's when its class starts with `Vereinshafen\`; it reads all templates of the core and the core modules, also when the linter runs for one directory.
- Why: `twig` is private in the normal containers, and the check needs the functions the application registers.
- Cost of change: low

## 2026-12-25 Query parts handed in from outside are typed as literal-string

- Type: decision
- Phase: phase 43
- What: Aliases and conditions that are glued into query text (`restrict()`, `joinLatestPeriod()`, `touchDone()`) are declared `literal-string`, and lists of ids go in as one array parameter (`IN (?)` with `ArrayParameterType::INTEGER`).
- Why: Then the query text is fixed text that the build rule of SEC-15 can trust.
- Cost of change: low

## 2026-12-25 The account-provider check skips a class that cannot be loaded

- Type: decision
- Phase: phase 43
- What: The build check of account providers catches the error of a class whose parent or interface is missing (a dev package under `--no-dev`) and skips that class.
- Why: Since phase 42 the image and the release archive did not build (E182).
- Cost of change: low

## 2026-12-25 A camt file with a document type declaration is refused

- Type: decision
- Phase: phase 43
- What: The camt import refuses a file that declares a DOCTYPE as unreadable.
- Why: Internal entities let a small file take a gigabyte of memory outside PHP's limit (E193); ISO 20022 files carry no DOCTYPE, not checked against real bank files.
- Cost of change: low

## 2026-12-25 The update page redirects only to a local path

- Type: decision
- Phase: phase 43
- What: The update page and the update run redirect through the same clean-up of the path the take-over step uses (`FrontDoor::localPath()`).
- Why: A protocol-relative path could lead to another site after the administrator's login.
- Cost of change: low

## 2026-12-25 Live Components keep the library's protection against forged requests

- Type: decision
- Phase: phase 43
- What: Live Component requests rely on the required `X-Requested-With` header, POST for actions and SameSite=Lax, without a token of their own; docs/dev/security-review.md lists this as accepted.
- Why: It is the library's design, and no CORS answer opens the header to another site.
- Cost of change: low

## 2026-12-25 Risks before the installation and with file access are accepted

- Type: decision
- Phase: phase 43
- What: The installer's host and port chosen by the visitor, two installer posts racing, a symbolic link placed in the restore folder and an odd pax length are documented as accepted, not repaired.
- Why: Each needs file access or exists only before the installation, like the open setup.
- Cost of change: low

## 2026-12-25 The environment rule excepts the values Symfony reads by name

- Type: decision
- Phase: phase 43
- What: The build rule of SEC-18 leaves out `APP_ENV`, `APP_DEBUG` and `APP_BUILD_DIR` by name; request variables and the loops that copy `.env.local.php` are excepted at their place with a reason; `bin/module-process` and `bin/module-takeover` join the paths PHPStan reads.
- Why: ARCHITECTURE.md keeps those three outside the list of settings, and the rule must see every product file (E186).
- Cost of change: low

## 2026-12-25 The linter rules live under tests/Linter

- Type: decision
- Phase: phase 43
- What: The two PHPStan rules and the template check live under `tests/Linter/`, loaded through the autoload-dev namespace, so image and archive leave them out.
- Why: They are build checks, not product code.
- Cost of change: low

## 2026-12-25 Raw template output is listed by template and expression

- Type: decision
- Phase: phase 43
- What: The list of allowed unescaped outputs keys each `raw` use by template and printed expression; `icon`, `slot` and `mail_html` count as safe, and `icon()` takes a core icon name or a module's Twig path plus an optional class.
- Why: The list stays short and a new raw output anywhere else fails the linter.
- Cost of change: low

## 2026-12-25 A trial start builds its container anew

- Type: decision
- Phase: phase 42
- What: Kernel::boot() deletes the cached container main file before a start with a candidate set of modules (a trial), so the compiler passes run again.
- Why: Otherwise an update reuses the container of a normal start, from which the tag of a foreign account provider was already removed, and reports nothing (E164); a container class of its own broke MOD_05.
- Cost of change: low

## 2026-12-25 The login_only marks come before the rule that enforces them

- Type: decision
- Phase: phase 42
- What: The login_only marks of pages and components are set in plans before the plan that adds the rule.
- Why: The test suite stays green between the plans.
- Cost of change: low

## 2026-12-25 A page or component without a named right throws NoRightNamedException

- Type: decision
- Phase: phase 42
- What: A page or Live Component without a right is refused with Vereinshafen\Core\Access\NoRightNamedException, a subclass of AccessDeniedException.
- Why: The page walk tells "names no right" apart from a refusal by right.
- Cost of change: low

## 2026-12-25 The page walk is a test helper modules call with their public pages

- Type: decision
- Phase: phase 42
- What: tests/Support/PageWalk.php offers findings(array $publicPages, ?string $routePrefix) reporting pages without a right, public pages not named and pages reached with the login alone without login_only; the core's public pages and reasons live in PageWalkTest.
- Why: Modules in their own repository use the same helper and the product holds nothing only a test reads.
- Cost of change: medium

## 2026-12-25 The refusal of login accounts from outside has a fixed English reason

- Type: decision
- Phase: phase 42
- What: The reason reads "The module brings login accounts (<class>); only the core and the core modules may bring an AccountProviderInterface."
- Why: Tests and the module page show one text.
- Cost of change: low

## 2026-12-25 One ordered service AccountProviders puts the administrator first

- Type: decision
- Phase: phase 42
- What: Vereinshafen\Core\Security\AccountProviders holds the account providers with the administrator's first and is shared by PrincipalUserProvider, SecondFactor and PrincipalNames.
- Why: No provider of a module can rank before the administrator.
- Cost of change: low

## 2026-12-25 DOC-09 is a table in docs/dev/modules.md

- Type: decision
- Phase: phase 42
- What: The section "Was der Kern absichert" in docs/dev/modules.md has one row per extension point with the columns Erweiterungspunkt, Sichert der Kern, Bleibt beim Modul.
- Why: The DOC-09 test reads one table against the DOC-03 census.
- Cost of change: low

## 2026-12-25 The development firewall exception is overridden in the dev folder

- Type: decision
- Phase: phase 42
- What: config/packages/dev/security.yaml overrides only the pattern of the dev firewall, with the when@dev override of E163 as fallback.
- Why: Development settings live in files of their own since phase B3.
- Cost of change: low

## 2026-12-25 The Live Component route passes the route rule and meets the component rule

- Type: decision
- Phase: phase 42
- What: The ux_live_component route is let through by the page rule and checked by the component rule.
- Why: The two rules are built and reviewed in separate plans.
- Cost of change: low

## 2026-12-25 A page embedding a forbidden Live Component is refused whole

- Type: assumption
- Phase: phase 42
- What: A page that embeds a Live Component the account may not use answers "access denied" as a whole instead of being shown without the component.
- Why: It is the way tried in E163 and never shows the component's content.
- Cost of change: low

## 2026-12-25 A settings card sent without a valid token is refused

- Type: assumption
- Phase: phase 42
- What: A settings card form without its token, with a wrong token or for a card the account may not use answers "access denied" and saves nothing.
- Why: The members switch behaves so today.
- Cost of change: low

## 2026-12-25 Pages and components without a right answer 403, foreign downloads 404

- Type: assumption
- Phase: phase 42
- What: A page or Live Component without a right shows "access denied" (403), a download of another module's file shows "not found" (404).
- Why: Users see the same pages as today and a foreign file is not revealed.
- Cost of change: low

## 2026-12-25 An outside module with login accounts is marked faulty

- Type: assumption
- Phase: phase 42
- What: An outside module that brings login accounts is marked faulty on the module page with an English reason naming the class, and one already switched on is switched off at the next update.
- Why: It is the existing way of module faults (E164).
- Cost of change: low

## 2026-12-25 In development only the developer tools skip the login

- Type: assumption
- Phase: phase 42
- What: In development only /_profiler and /_wdt skip the login, and the developer tools and /_error carry login_only.
- Why: Assets are served before the firewall, and E163 tried the rest.
- Cost of change: low

## 2026-12-25 The handbook lists per extension point what the core secures

- Type: assumption
- Phase: phase 42
- What: The developer handbook has one overview of extension points saying for each what the core secures and what stays with the author, checked against the DOC-03 census.
- Why: DOC-09 asks for it and one census keeps it complete.
- Cost of change: low

## 2026-12-25 A module runs the page walk with its own list of public pages

- Type: assumption
- Phase: phase 42
- What: A module in its own repository runs the page walk from tests/Support/ with its own list of public pages and reasons.
- Why: SEC-07 holds for modules too and the core cannot know their public pages.
- Cost of change: low

## 2026-12-25 Sending invitations also needs the right to see members

- Type: assumption
- Phase: phase 42
- What: The "Send invitation" button and the dashboard box "Offene Einladungen" also need members.read.
- Why: An invitation shows member data.
- Cost of change: low

## 2026-12-25 Settings read before the kernel go through one list, and a build rule guards it

- Type: approval
- Phase: phase B3
- What: Every environment variable the product reads outside the container goes through one list in the product (a PHP enum) that the start check and the DOC-02 test read; phase 43 adds a build rule that reports a read past it (SEC-18) (answer to Q30, option 2).
- Why: The two variables read before the kernel cannot be recorded at run time (E170), and with the rule no new read slips past the documentation.
- Cost of change: low

## 2026-12-25 The folder of the delivered modules stays replaceable for the tests

- Type: approval
- Phase: phase B3
- What: `Kernel::deliveredDir()` stays the one replaceable place, a deliberate, named exception to the rule that product code holds only what the product uses; the two settings of the module take-over become required and the product passes the real kernel and `core-modules` itself through `ModuleTakeOver::ofApplication()` (answer to Q29, option 1).
- Why: The module tests keep their checks of a broken or missing core module, and only one small, named place remains.
- Cost of change: low

## 2026-12-25 The installer has no PHP version check of its own

- Type: approval
- Phase: phase B3
- What: The WebInstaller's check for a PHP version below 8.4, its parameter and the `version` case of HOST_01 go; `public/index.php` and Composer's platform check keep guarding the version (answer to Q28, option 1).
- Why: The check can never take effect for a club (E177), and the start page already says what is wrong.
- Cost of change: low

## 2026-12-25 No preloading of the container

- Type: decision
- Phase: phase B3
- What: `config/preload.php` goes; no `opcache.preload` setting ever pointed to it, so the product preloads nothing.
- Why: User's decision of 2026-12-24 on what the product does not use; containers of two module sets could not be preloaded together anyway.
- Cost of change: low
- Replaces: 2026-12-20 Preloading uses only the newest container

## 2026-12-24 The product image in development mode has no profiler and no error-page preview

- Type: decision
- Phase: phase B3
- What: With `config/packages/web_profiler.*`, `config/routes/web_profiler.php` and the test and dev settings left out of image and archive, `APP_ENV=dev` on the product image (MOD-28) runs without Symfony's profiler and without `/_error`.
- Why: Follows from the user's decision of 2026-12-24 that these developer files leave image and archive (E165).
- Cost of change: low

## 2026-12-24 The test database name is set by the test bootstrap

- Type: decision
- Phase: phase B3
- What: `tests/bootstrap.php` writes the full name of the test database (with `_test` and the worktree token) into `DATABASE_URL`, and FrontDoor and doctrine.yaml no longer append it.
- Why: The product must not ask for the test environment; if child processes do not inherit it, the plan B3-09 stops.
- Cost of change: low

## 2026-12-24 The update page and its checks of codes share one clock

- Type: decision
- Phase: phase B3
- What: UpdatePage takes the time from `Clock::get()` and hands the same clock to FactorCheck and SecurityKeys instead of the parameter `?int $now`.
- Why: Tests set the mock clock once, and codes and page then see the same time.
- Cost of change: low

## 2026-12-24 The rights of the core are tagged in services.yaml

- Type: decision
- Phase: phase B3
- What: `RightProviderInterface` loses its autoconfigured tag, and `CoreRights` and `ModuleRights` get the tag in `config/services.yaml`.
- Why: A tag attribute on the classes would put them into the enumeration of extension points the DOC-03 test reads; that is untried.
- Cost of change: low

## 2026-12-24 Upgrade to wcc 0.46.1

- Type: approval
- Phase: upgrade
- What: project files brought from wcc 0.46.0 to 0.46.1: the project CLAUDE.md takes the rules that a line shown to the user stands on its own and that no more than about seven decisions are asked at once
- Why: the skills of the installed version search for these keys and rules
- Cost of change: low

## 2026-12-24 Security is built in two phases; two rules of the build against injected code

- Type: change
- Phase: change
- What: Phase 42 holds what the core enforces and what changes the module interface (SEC-05, SEC-06, SEC-07, SEC-09, SEC-10, SEC-11, SEC-17), phase 43 the area walk, the session tests and two checks of the linter, each with a test that plants the fault: a PHPStan rule of the project (`vereinshafen.queryText`) so that query text is fixed text only (SEC-15; E164: phpstan-doctrine's `literalString` alone missed 9 of 14 planted faults, among them sorting and `fetch*`; the rule finds 26 places in 12 files today, none with a value from a request, each rewritten or excepted at its place with a reason), and a check under `tests/` that parses every template, embedded ones included, and reports unescaped output outside one list with reasons (SEC-16). Neither sees text inside expression objects of the query builder that a false annotation declares fixed, HTML built in PHP, the PHP templates of the installer, or a module from outside that does not run them.
- Why: The user wants injected code checked where the build reads code, proven by planted faults, and the large phase split so the interface change comes first.
- Cost of change: low

## 2026-12-24 Accounts come only from the core and the core modules

- Type: change
- Phase: change
- What: Account providers are no extension point for modules from outside any more (SEC-17): the administrator is always asked first, a core module may bring a provider, a module from outside that brings one is refused; the handbook and the example module drop the point.
- Why: Today a module can rank its provider before the administrator's and answer for that account; the planned OIDC, SAML and LDAP modules make Vereinshafen the login service for others and need no provider, and the user plans none besides administrator and members.
- Cost of change: medium

## 2026-12-24 A page without a named right is refused by the core

- Type: change
- Phase: change
- What: Phases 42 and 43 (split as the entry on the two phases says) make every page and Live Component closed by default (a right by `#[IsGranted]`, or the route option `login_only: true`), proves it by a walk over all pages with a careless fixture module, an area walk for finance, a token check of the core for settings cards, an owner for `FileDownload`, and tests for idle sessions, link expiry and the session cookie; the firewall exception for developer tools holds only in the development environment, and sending an invitation also needs the right to see members. Tried in E163: the core renders the form of a settings card and checks its token, so `render()` returns fields without a form; a Live Component that checks the right of what it shows carries `#[LoginOnly]`.
- Why: The user wants the protection to last when a page is added, also by a careless module, and chose the central rule over a test with a list of exceptions while no external module exists yet.
- Cost of change: medium

## 2026-12-24 The session cookie follows the address of the installation

- Type: decision
- Phase: change
- What: The session cookie is marked for HTTPS only whenever `APP_URL` is an HTTPS address, as the update page already does, not only when the request is recognised as HTTPS (SEC-14); the operation guide is corrected.
- Why: E163 showed that behind an HTTPS front without `TRUSTED_PROXIES` the cookie lacks the mark although the guide says `APP_URL` is enough; the stricter way matches the guide and needs nothing from the operator.
- Cost of change: low

## 2026-12-24 A stranger can advance a running restore: accepted

- Type: decision
- Phase: change
- What: While a restore runs, `core_setup_restore_advance` answers without an administrator; a stranger can make the run go on as it would anyway. It stays and is written into docs/dev/security-review.md as an accepted risk.
- Why: The user accepts it; it is the same risk as the open setup, and binding the run to one session could leave a restore stuck.
- Cost of change: low

## 2026-12-24 The roles of an account come back with the first login module

- Type: decision
- Phase: change
- What: `AccessControl::rolesOf()` is removed in phase B3 with the other module functions nobody uses (`ListSelection::isAllHits()`, `Core:PageHeader`, `BalanceService::compare()`); the planned login modules (OIDC, SAML, LDAP) will need the roles of an account, and it is built again with the first of them.
- Why: The user wants nothing in the product that the product does not use, and wants this need remembered.
- Cost of change: low

## 2026-12-24 What stays although only a module could use it

- Type: decision
- Phase: change
- What: The blocks `stylesheets`, `javascripts` and `importmap` of the base template stay.
- Why: The user keeps them because an external module could use them.
- Cost of change: low

## 2026-12-24 Whom the security of the data is measured against

- Type: decision
- Phase: change
- What: The data is to stay protected against strangers without a login and against logged-in members with few rights or rights in the wrong area, on three levels (core and core modules, the module interface against a well-meaning but careless module, external modules themselves, which cannot be checked); the administrator and installed modules count as trusted, and no scanner runs against a running installation.
- Why: The user set this as the goal before the release; requirements follow once the checks are agreed.
- Cost of change: medium

## 2026-12-24 Product code holds only what the product uses; the hand-kept list of extension points goes

- Type: change
- Phase: change
- What: Phase B3 removes `ExtensionPoints`, `EnvironmentCheck::variables()`, the parameters and hooks that exist only for tests, methods nothing calls and the developer files in image and archive. DOC-03 and MOD-07 are measured by what the core really collects from modules, taken from the running application: the tags by which it gathers their services, the delivering methods of the manifest, and what it reads or records per module (public pages, sources on other servers, style sheets, script controllers in `assets/controllers`, stored files by their owner). Form extensions, sending mail and background messages are calls or Symfony's own and stay in the handbook unmeasured; replacing the mail transport is documented and not part of MOD-07; account providers are no point for modules (see the entry on accounts). The example module lacks slots, a settings card, file storage, an import format and other servers, which its own project `module-example` adds in its phases 02 and 03.
- Why: The user wants nothing in the product that only a test reads, and a list kept by hand had already missed the account providers.
- Cost of change: medium
- Replaces: 2026-12-24 MOD-07 stays: the example module is to use every extension point
- Replaces: 2026-12-22 Dashboard widgets are a listed extension point
- Replaces: 2026-12-19 Extension point headings are German
- Replaces: 2026-12-19 Extension points are listed in one registry

## 2026-12-24 Upgrade to wcc 0.46.0

- Type: approval
- Phase: upgrade
- What: project files brought from wcc 0.45.0 to 0.46.0: the project CLAUDE.md takes the rule that product code holds only what the product uses
- Why: the skills of the installed version search for these keys and rules
- Cost of change: low

## 2026-12-24 The refused-input form extension gets the translator explicitly

- Type: decision
- Phase: phase 40
- What: `RefusedInputTranslationExtension` gets `arguments: ['@translator']` in `config/services.yaml`.
- Why: Symfony cannot autowire the intersection type the extension needs.
- Cost of change: low

## 2026-12-24 Refused-input keys are translated by a quiet validator translator and a form type extension

- Type: decision
- Phase: phase 40
- What: The core gives the validator a translator that records only ids the catalogue has, and a form type extension on FormType translates, after validation, an error whose template `validators` lacks but the field's domain defines.
- Why: Symfony 7.4 has no domain per constraint or form (E159), the other ways fail a condition (E161), and nothing existing changes, finished texts included (E160).
- Cost of change: low

## 2026-12-24 The form type extension is an autoconfigured core service, tried first

- Type: decision
- Phase: phase 40
- What: The extension is registered as a plain autoconfigured core service; if the form component ignores it, it is registered with a compiler pass of higher priority as in E160.
- Why: Simplest registration; E160 tried only the bundle variant.
- Cost of change: low

## 2026-12-24 No new row in "Wo im Beispielmodul"

- Type: decision
- Phase: phase 40
- What: The table in the developer handbook gets no row in phase 40, because the example module has added no example since it was written.
- Why: Its `main` ends with the dashboard widget, which the table lists.
- Cost of change: low

## 2026-12-24 New fields of the test module alpha are optional

- Type: decision
- Phase: phase 40
- What: The fields phase 40 adds to alpha's ItemType for refused-input tests are optional, so existing tests that save only `name` stay unchanged.
- Why: No existing test needs adjusting.
- Cost of change: low

## 2026-12-24 Upgrade to wcc 0.45.0

- Type: approval
- Phase: upgrade
- What: project files brought from wcc 0.43.0 to 0.45.0: three rules of the template added to CLAUDE.md (a long failed run counts as one repair attempt, only the base branch is pushed and no agent pushes, a check is green only for what it ran).
- Why: the skills of the installed version search for these keys and rules
- Cost of change: low

## 2026-12-24 The installer reads its address only from the request (Q27)

- Type: change
- Phase: change
- What: The web installer keeps reading the address (`APP_URL`) from the request alone and does not evaluate `X-Forwarded-Proto`; where an HTTPS front says so only in that header, `APP_URL` is corrected by file access in `.env.local.php`, as the operation guide says. No requirement and no phase follow.
- Why: The user's answer to Q27: the documented correction stays.
- Cost of change: low

## 2026-12-24 No accounts section without accounts

- Type: decision
- Phase: phase 41
- What: The statement page, the PDF and the table file leave the section "Konten" out when the selected areas have no account.
- Why: An empty table says nothing; the other sections stay as they are.
- Cost of change: low

## 2026-12-24 The statement's account rows carry no archive mark

- Type: decision
- Phase: phase 41
- What: The account rows of the statement have no archive mark and `StatementAccount` no `archived` field.
- Why: Accounts have no archive state yet; the phase that adds archiving of accounts adds the mark.
- Cost of change: low

## 2026-12-24 Phase 41 adjusts the test of the mass mail settings right

- Type: decision
- Phase: phase 41
- What: The existing test ROLE_08_SettingsFollowModuleRight is adjusted so that the right "Massenmail einstellen", not the send right, opens the settings page.
- Why: MASS-10 contradicts what the test expected.
- Cost of change: low

## 2026-12-24 IMP-14 is proven on the service and on the upload page

- Type: decision
- Phase: phase 41
- What: The refusal of an import into a cash box gets one service test and one page test, because the upload form refuses a forced cash box before the service is reached; the page shows "In dieses Konto kann nichts importiert werden."
- Why: The refusal is already built; only its proof was missing.
- Cost of change: low

## 2026-12-24 Statement accounts section: rows, balances and order

- Type: assumption
- Phase: phase 41
- What: The statement gets a section "Konten" after the transfers with one row per account of the selected areas (ones opened after the period left out, ordered by name, no total line): opening balance at the end of the day before the period, income and expenses as the account's own bookings in the period by sign (expenses negative), transfers as one signed number, and the closing balance of the period's last day; PDF and table file carry the same rows.
- Why: Simplest form of EUR-09 that adds up per row and matches the balance the account shows; nobody was asked.
- Cost of change: low

## 2026-12-24 The right "Massenmail einstellen" and its default holders

- Type: assumption
- Phase: phase 41
- What: The right `mass_mail.configure`, labelled "Massenmail einstellen", applies everywhere, hides and refuses the mass mail settings without it, is given to "Vorstand" on a fresh installation, and existing roles are not changed.
- Why: Follows MASS-10 and the setup rule that "Vorstand" holds every right registered at the setup; changing roles on existing installations was not asked for.
- Cost of change: low

## 2026-12-24 A forced import into a cash box uses the existing refusal

- Type: assumption
- Phase: phase 41
- What: Cash boxes stay out of the import choices and a forced upload is refused with "In dieses Konto kann nichts importiert werden." without saving anything.
- Why: The refusal exists already; IMP-14 only needs it proven.
- Cost of change: low

## 2026-12-24 The HTTPS test installations trust the proxy on app only

- Type: decision
- Phase: phase 38
- What: `e2e/compose.https.yaml` sets `TRUSTED_PROXIES: PRIVATE_SUBNETS` on `app` only, and `run.sh` starts the project `keys` only when the selection holds IAM_22 and the two hosting key projects only when it holds IAM_23, with the HTTPS `APP_URL` exported for that start alone.
- Why: The file also fronts the hosting installation, which has no `cron`, and `cron` serves no requests.
- Cost of change: low

## 2026-12-24 The login step offers keys on the code page only, with options made per render

- Type: decision
- Phase: phase 38
- What: The button "Sicherheitsschlüssel verwenden" appears on /login/code, not on the recovery page; each render makes new request options kept in the session for one use; an account with keys that cannot be used (APP_URL not https) and no app keeps the code field so the recovery link still works.
- Why: The recovery page needs no key, and a single-use challenge per render closes replays.
- Cost of change: low

## 2026-12-24 Keys are refused when APP_URL is not HTTPS

- Type: decision
- Phase: phase 38
- What: The server refuses every key ceremony unless APP_URL begins with https://, sets the allowed origin to scheme, host and port of APP_URL, uses the host as relying-party id and the account key ("admin", "member:<id>") as user id.
- Why: webauthn-lib accepts a listed http:// origin and without an allowed origin ignores the port (E153).
- Cost of change: medium

## 2026-12-24 A key is stored as its serialized CredentialRecord

- Type: decision
- Phase: phase 38
- What: The `data` column of a key holds webauthn-lib's serialized CredentialRecord, rewritten after every login with the same compare-and-swap as the app codes, with no counter check of our own.
- Why: The library checks the counter and accepts 0 after 0 for synced passkeys (E154).
- Cost of change: medium

## 2026-12-24 Key names are required and need not be unique

- Type: decision
- Phase: phase 38
- What: A key name is trimmed and must have 1 to 100 characters, the length of the existing column; two keys may share a name.
- Why: The simplest rule that fits the label column and IAM-20.
- Cost of change: low

## 2026-12-24 Addresses of the security keys

- Type: decision
- Phase: phase 38
- What: Keys use `/system/second-factor/keys/add`, POST `/system/second-factor/keys/{id}/remove`, `/login/setup/key` and POST `/login/key`; the update page takes a field `credential` at its own address.
- Why: Follows the addresses of phase 37.
- Cost of change: low

## 2026-12-24 The forced set-up offers a key instead of the app

- Type: decision
- Phase: phase 38
- What: Where keys are available the forced set-up offers "Stattdessen Sicherheitsschlüssel einrichten", shows the same recovery codes first and asks no password.
- Why: A key alone is a second factor (IAM-18 with IAM-20).
- Cost of change: low

## 2026-12-24 Wrong key answers count towards the code lock

- Type: decision
- Phase: phase 38
- What: A refused key answer counts towards the existing lock of the code step (five in 15 minutes), on the update page in the same failure file as wrong codes.
- Why: One lock per login step is simpler and closes the same guessing path.
- Cost of change: low

## 2026-12-24 The update page carries the key options in a signed cookie and an inline script

- Type: decision
- Phase: phase 38
- What: On the update page the request options travel in a signed five-minute cookie beside the step cookie, and a small inline script with the page's nonce does what the Stimulus controller does.
- Why: The update page runs without the kernel and cannot load the controller; it gets a nonce for this (E156).
- Cost of change: low

## 2026-12-24 Recovery codes get a card of their own on the page "Zweiter Faktor"

- Type: decision
- Phase: phase 38
- What: The recovery codes and "Neue Codes erzeugen" move into a card of their own, shown while any factor exists.
- Why: The codes belong to the account, not to the app, once keys exist.
- Cost of change: low

## 2026-12-24 Key tests run in Chromium; counter 0 is proven by a unit test

- Type: decision
- Phase: phase 38
- What: The end-to-end key tests run over a Caddy HTTPS service in Chromium with the CDP virtual authenticator, the IAM-23 key passes between runs as a saved credential in the git-ignored `e2e/.state/admin-key.json`, `run.sh` skips the HTTPS starts when `--grep` selects none of their tests, and the counter-0 passkey of IAM-22 is a unit row.
- Why: The browser's authenticator cannot keep the counter at 0 and only Chromium runs native WebAuthn with the throwaway certificate (E155, E157).
- Cost of change: low

## 2026-12-24 The settings of mass mails get a right of their own

- Type: change
- Phase: change
- What: The period after which sent mass mails are deleted is set only with the right `mass_mail.configure` ("Massenmail einstellen"), which the role form offers; the right to send no longer opens that page (MASS-10, phase 41). Until phase 41 is built the page checks the right to send.
- Why: The user chose a right of its own over the built behaviour, knowing that roles have to be given it; ARCHITECTURE.md named the right and the code did not have it.
- Cost of change: medium

## 2026-12-24 The statement shows the balances per account

- Type: change
- Phase: change
- What: For every account of the selected areas the statement shows opening balance, income, expenses, transfers and closing balance, also in both exports (EUR-09, phase 41).
- Why: Success criterion 4 of IDEA.md had no requirement; the user chose to build it over rewording the criterion, so that every account can be checked against its bank statement.
- Cost of change: low

## 2026-12-24 Phase 38 checks the factor rules for keys and tests over HTTPS

- Type: change
- Phase: change
- What: Phase 38 gets success criteria for IAM-12, IAM-17 and IAM-18 with keys; the key on the update page is a requirement of its own with a browser test (IAM-23, taken out of IAM-20); the end-to-end tests of the keys reach the installation over HTTPS through a service with a throwaway certificate in the end-to-end Compose project, every other test keeps its address.
- Why: The criteria checked none of these rules, and the address of the tests (`http://vereinshafen.test:8080`) is not secure for any browser. The user chose real HTTPS in the test environment over a browser switch that treats the address as secure, which would soften "only over HTTPS".
- Cost of change: low

## 2026-12-24 BookingSaved and the finance slots are planned, not built

- Type: change
- Phase: change
- What: ARCHITECTURE.md names the event `BookingSaved` and the slots `finance.booking.detail`, `finance.account.actions` and `finance.statement.actions` as planned; they are built when a module needs them.
- Why: They stood in ARCHITECTURE.md as built and no module uses them; the user chose "planned" over striking them or building them before the release.
- Cost of change: low

## 2026-12-24 Wording of FIN-16, FIN-20, MASS-02 and ROLE-09 follows what is built

- Type: change
- Phase: change
- What: FIN-16 and FIN-20 speak of the accounts and areas the account may read; MASS-02 says no recipient gets the mail twice and every recipient gets it unless the mass mail is stopped or the mail fails; ROLE-09 says "Finanzprüfer" is granted in addition to "Mitglied" and carries no right to log in itself.
- Why: The texts promised more than the rights per area and the stopping of a mass mail allow; the user confirmed that a holder of "Finanzprüfer" alone not logging in is meant.
- Cost of change: low

## 2026-12-24 An import into a cash box is refused, as a requirement

- Type: change
- Phase: change
- What: IMP-14 states what the code already does: an import into a cash box is refused; phase 41 adds its test.
- Why: IDEA.md says a cash box takes entries by hand only, and no requirement said so; the user wanted it written down.
- Cost of change: low

## 2026-12-24 The tools of the end-to-end tests are not checked for vulnerabilities

- Type: change
- Phase: change
- What: `npm audit` and Dependabot cover `docs/` and not `e2e/package.json`, and SPEC.md says so.
- Why: They are not shipped; the user chose to leave it.
- Cost of change: low

## 2026-12-24 HOST-09, DOC-06 to DOC-08 and the demo module stay as they are

- Type: change
- Phase: change
- What: No change for the test level of HOST-09 (fast tests already show that a copied module runs without a command), for the tests of DOC-06 to DOC-08 (a heading, not a description; low risk) and for blocking harmful actions in the demo, which belongs to the demo module, a project of its own.
- Why: Findings of the review of 2026-12-24 that the user confirmed need no change.
- Cost of change: low

## 2026-12-24 The example module, the homepage and the organisation profile are not changed by a phase

- Type: change
- Phase: change
- What: The example module is the wcc project `module-example` next to this repository, with its own planning and repository; no phase of this project changes or pushes it, the homepage repository or the organisation profile. What the example module has to follow is noted in `WORKSPACE.md` of the workspace and built in that project; the one push of the homepage that is still open is a step of Release.
- Why: The user: the example module is a wcc project of its own now, and a phase never writes outside its repository.
- Cost of change: low
- Replaces: 2026-12-21 The example module has a checkout next to this repository
- Replaces: 2026-12-21 Example module and organisation profile are changed on their main without a release

## 2026-12-24 Refused-input messages as translation keys become the practice for modules

- Type: change
- Phase: change
- What: A module hands the messages of refused input to its forms as translation keys in its own domain instead of finished texts, and the developer handbook says so (MOD-30), built as phase 40 in milestone 1.
- Why: The user wants it to be best practice and in the handbook before the first release, which would otherwise publish the opposite advice; the question came up in the example module, which follows with its UI-03.
- Cost of change: low

## 2026-12-23 Upgrade to wcc 0.43.0

- Type: approval
- Phase: upgrade
- What: project files brought from wcc 0.40.3 to 0.43.0: new rules in the project CLAUDE.md (worktrees in `.claude/worktrees/`, nothing with elevated rights, what another project must provide stops a plan), a section "Checkout setup" there, `.claude/worktrees/` in `.gitignore`, the rules that forbid reading `.env` files now hold in every folder, "Current state" in STATUS.md shortened, header texts of ROADMAP.md and DECISIONS.md from the templates.
- Why: the skills of the installed version search for these keys and rules
- Cost of change: low

## 2026-12-23 How the milestone is coordinated

- Type: decision
- Phase: change
- What: After every phase the CI run of `wcc/milestone-1` on GitHub is read before the next step; no full local test run starts while a phase runs in this checkout; while a phase runs, planning commits go onto its branch and STATUS.md is not edited.
- Why: Phases reported green while the CI was red, and a full run or an edit of STATUS.md beside a running phase disturbed it. Moved here from "Current state" in STATUS.md, which holds only where the project stands.
- Cost of change: low

## 2026-12-23 The tools containers work as the owner of the project folder

- Type: change
- Phase: change
- What: The tools containers of `compose.tools.yaml` do not write as root but as whoever owns the mounted project folder, found at the start of the container, with no user id or name in the repository or in `.env`.
- Why: Files the containers wrote belonged to root, so no phase could remove its worktree folders; the user: it must not be nailed to exactly their user, because other developers may join. Rejected: passing the user id from the environment (has to be set on every machine).
- Cost of change: low

## 2026-12-23 The set-up of the second factor is a centred card

- Type: decision
- Phase: phase 37
- What: Setting up the authenticator app, on the account page and right after the password, runs on the centred card of the login pages, not in the application frame; "Entfernen" on the page is completed by plan 37-05.
- Why: The page must hold no inline graphic except the QR code, and the frame carries icons everywhere.
- Cost of change: low

## 2026-12-23 Existing installations do not grant the factor reset by themselves

- Type: decision
- Phase: phase 37
- What: On an existing installation the role "Vorstand" does not get the new right "Zweiten Faktor zurücksetzen"; only roles the setup creates from now on hold it.
- Why: Changing the rights of an existing role without the club's word would surprise it.
- Cost of change: low

## 2026-12-23 The confirmation dialog can ask for the password

- Type: decision
- Phase: phase 37
- What: The ConfirmDialog component gets an optional password field, used for removing the authenticator app; its other uses do not change.
- Why: Removing a factor must ask for the password, and the dialog already exists.
- Cost of change: low

## 2026-12-23 The update page asks for the code in a second form

- Type: decision
- Phase: phase 37
- What: After the password the update page asks for the code in a second form; the password step is carried by a five-minute signed cookie that covers the password hash.
- Why: The update page has no normal session, and phase 38 can add the key step at the same place.
- Cost of change: medium

## 2026-12-23 New addresses of the second factor

- Type: decision
- Phase: phase 37
- What: The second factor uses `/login/code`, `/login/recovery`, `/login/setup`, `/system/second-factor` and POST `/login/members/{id}/second-factor/reset`.
- Why: They follow the existing login addresses and the pattern of the member's invitation address under `/login`.
- Cost of change: low

## 2026-12-23 An optional interface gives an account's mail address

- Type: decision
- Phase: phase 37
- What: Admin and MemberPrincipal implement a new optional `MailRecipientInterface`; `PrincipalInterface` and `AccountProviderInterface` stay unchanged.
- Why: The factor mails need an address without changing an interface modules build on.
- Cost of change: low

## 2026-12-23 Two mails for the second factor

- Type: decision
- Phase: phase 37
- What: A mail goes out when a factor is added and when one is removed; a reset and the server command send the "removed" mail, and the command also mails the administrator.
- Why: An account learns of every change of its factor, which is the warning sign of a takeover.
- Cost of change: low

## 2026-12-23 The password is asked again on the account page, not in the forced set-up

- Type: decision
- Phase: phase 37
- What: Setting up, removing and making new recovery codes on the page "Zweiter Faktor" ask for the password; the forced set-up right after the password does not.
- Why: The forced set-up follows a password given seconds before.
- Cost of change: low

## 2026-12-23 The rule per role is checked at login

- Type: decision
- Phase: phase 37
- What: Whether an account has to set up a second factor is checked only at login, an open session runs on, and there is no "trust this device".
- Why: The simplest form that fits IAM-19; sessions end within hours anyway.
- Cost of change: low

## 2026-12-23 The authenticator app shows the club name and the e-mail address

- Type: decision
- Phase: phase 37
- What: The entry in the authenticator app shows the club name as issuer and the account's e-mail address as label, with colons replaced.
- Why: The format of the otpauth link refuses colons, and the two names tell accounts of several clubs apart.
- Cost of change: low

## 2026-12-23 Five wrong codes lock the code step for 15 minutes

- Type: decision
- Phase: phase 37
- What: Five wrong codes in 15 minutes per account lock the code step for the rest of that time, even for the right code; on the update page wrong codes count together with wrong passwords.
- Why: A right password resets the login throttling, so the code step needs its own limit.
- Cost of change: low

## 2026-12-23 Recovery codes are 16 characters and stored as hashes

- Type: decision
- Phase: phase 37
- What: A recovery code has 16 characters of a-z and 2-9, is shown in groups of four, stored as sha256 independent of APP_SECRET, and removing the last factor removes the codes.
- Why: Long enough that a hash without a secret is safe, and still valid after a restore on another server.
- Cost of change: medium

## 2026-12-23 Codes of the authenticator app

- Type: decision
- Phase: phase 37
- What: The code has 6 digits and changes every 30 seconds (SHA1, 160-bit secret); it is accepted one step before or after the current one and only for a step later than the last accepted one, which is kept in the factor's data.
- Why: These defaults work with every common app, and the step check makes each code usable once.
- Cost of change: medium

## 2026-12-23 The first setup page's button reads "Weiter"

- Type: decision
- Phase: phase 36
- What: The button of page 1 of the setup reads "Weiter" instead of "Einrichten".
- Why: It now leads to the page "Erstes Mitglied" instead of finishing the setup.
- Cost of change: low

## 2026-12-23 The first member's address is checked in the form

- Type: decision
- Phase: phase 36
- What: The check that the member's address differs from the administrator's is a Callback constraint in `FirstMemberType` with the option `admin_email`.
- Why: The form knows the address of page 1 and shows the error at the field.
- Cost of change: low

## 2026-12-23 The setup service takes the administrator's password as a hash

- Type: decision
- Phase: phase 36
- What: `AdminSetup::run` takes the administrator's password hash instead of the plain password.
- Why: Page 1 keeps only the hash in the session between the two pages; the setup controller is the only caller.
- Cost of change: low

## 2026-12-23 The page "Erstes Mitglied" has its own form name

- Type: decision
- Phase: phase 36
- What: Page 2 uses the form prefix `first_member[...]` with the buttons `finish` and `skip`, and "Zurück" is the link `/setup?page=1`.
- Why: Page 1 has an `email` field too; the public route `/setup` keeps its URL.
- Cost of change: low

## 2026-12-23 The first member is created after the setup roles

- Type: decision
- Phase: phase 36
- What: The login-module listener for the first member runs at priority -10, finds "Mitglied" and "Vorstand" by name and skips a missing one.
- Why: The role listeners at priority 0 must have created both roles first.
- Cost of change: low

## 2026-12-23 ROLE-08 for the settings page is one case of the system pages table

- Type: decision
- Phase: phase 36
- What: ROLE-08 is tested by one new case in `SystemPagesTest::ROLE_08_PagesFollowTheirRights` instead of a test of the removed switch.
- Why: The only switch left, self-service, is already covered by `SELF_01_SwitchNeedsModulesRight`.
- Cost of change: low

## 2026-12-23 The setup leads from page 1 to the page "Erstes Mitglied"

- Type: assumption
- Phase: phase 36
- What: Page 1 (club and administrator) works as before but its button leads to page 2 "Erstes Mitglied", and the restore section stays on page 1 only.
- Why: UI-SPEC names two pages and the restore belongs to an empty installation's first look.
- Cost of change: low

## 2026-12-23 Page 2 of the setup has a back link

- Type: assumption
- Phase: phase 36
- What: A "Zurück" link returns to page 1 with club name and administrator address filled in; both passwords are typed again.
- Why: Passwords are never kept in plain text between pages.
- Cost of change: low

## 2026-12-23 The first member repeats the password

- Type: assumption
- Phase: phase 36
- What: Page 2 asks for "Passwort wiederholen" as page 1 does.
- Why: A typo would lock the member out until a mail server is set up.
- Cost of change: low

## 2026-12-23 Finishing the setup needs every field of page 2

- Type: assumption
- Phase: phase 36
- What: "Einrichtung abschließen" needs all fields of page 2; an error shows on page 2 and nothing is stored.
- Why: A half-filled member would be useless and stores nothing worth keeping.
- Cost of change: low

## 2026-12-23 Skipping ignores what page 2 holds

- Type: assumption
- Phase: phase 36
- What: "Überspringen" looks like a link but submits the page, ignores anything typed on page 2 and ends the setup as before.
- Why: Skipping must never create a partial member.
- Cost of change: low

## 2026-12-23 The first member cannot use the administrator's address

- Type: assumption
- Phase: phase 36
- What: The member's address is refused if it equals the administrator's, ignoring case and surrounding spaces, with a message saying it belongs to the administrator.
- Why: Two accounts with one address would make the login and password reset ambiguous.
- Cost of change: low

## 2026-12-23 The first member's password has at least 12 characters

- Type: assumption
- Phase: phase 36
- What: The member password follows the administrator's rule of at least 12 characters.
- Why: One rule for both passwords typed in the setup.
- Cost of change: low

## 2026-12-23 The first member gets only name and address

- Type: assumption
- Phase: phase 36
- What: The first member gets first name, last name and e-mail address; joining date, status and rank are added later on the member's page.
- Why: The setup stays short; a member without joining date has not left and can log in.
- Cost of change: low

## 2026-12-23 A lost session between the setup pages starts over

- Type: assumption
- Phase: phase 36
- What: If the browser session ends between the two pages, sending page 2 leads back to page 1 with a note; nothing has been stored.
- Why: The database is only written at the end of the setup.
- Cost of change: low

## 2026-12-23 No automatic login after the setup

- Type: assumption
- Phase: phase 36
- What: After the setup the browser lands on the login page with the success message, and the member logs in there with the new password.
- Why: Same end as before; logging in proves the password works.
- Cost of change: low

## 2026-12-23 The stored member-login switch value stays unused

- Type: assumption
- Phase: phase 36
- What: A `login.member_login` value stored by an earlier version stays in the database unused; no migration removes it.
- Why: It is harmless and a migration for one settings row is not worth it.
- Cost of change: low

## 2026-12-23 The member-login card and its note disappear

- Type: assumption
- Phase: phase 36
- What: The card "Mitglieder-Anmeldung" leaves System > Einstellungen and the note "Die Mitglieder-Anmeldung ist ausgeschaltet" leaves the roles card on a member's page.
- Why: Without the switch both would describe something that no longer exists.
- Cost of change: low

## 2026-12-23 Only the audit step sees the workflow token

- Type: decision
- Phase: phase F6
- What: `GITHUB_TOKEN` is set on the `importmap:audit` step of the CI and release workflows, not on the job, and the developer guide names the local limit of 60 requests per hour and a personal token as the way around it.
- Why: No other step needs the token, and a developer hitting the limit locally should know why.
- Cost of change: low

## 2026-12-23 The import-map audit authenticates with the workflow token

- Type: assumption
- Phase: phase F6
- What: The audit step in the CI and release workflows sends the workflow's own `GITHUB_TOKEN` to GitHub's advisory API through a client scoped to `api.github.com`; without the variable it runs unauthenticated as before and still fails when GitHub gives no answer.
- Why: The unauthenticated limit is shared by all runners on one address and failed the build without any vulnerability; a retry cannot help with an hourly limit.
- Cost of change: low

## 2026-12-23 The audit token settings give way to Symfony 8.3

- Type: assumption
- Phase: phase F6
- What: The scoped client `github_advisories.client` and the alias `asset_mapper.http_client` are replaced by `framework.asset_mapper.github_token` when the project moves to Symfony 8.3 or later.
- Why: Symfony 8.3 brings this option itself (pull request symfony/symfony#68178), and the two settings then only duplicate it.
- Cost of change: low

## 2026-12-23 Role deletion answers like rank deletion

- Type: decision
- Phase: phase 35
- What: A wrong security token on deleting a role answers 403 and an unknown role 404, and the confirmation text uses one plural translation for 0, 1 and many members.
- Why: It follows the existing rank delete and reads correctly for every count.
- Cost of change: low

## 2026-12-23 Setup roles are created by one listener per component

- Type: decision
- Phase: phase 35
- What: The core, the login module and the finance module each create their setup role in a listener on the setup-finished event (`SetupRolesListener` in the core, `SetupRoleListener` in the modules).
- Why: Each component owns its rights, as ARCHITECTURE.md says for the setup roles.
- Cost of change: low

## 2026-12-23 Vorstand holds every right registered at the setup

- Type: assumption
- Phase: phase 35
- What: "Vorstand" is created with every right registered when the setup runs plus "may grant all roles", tied to no area.
- Why: ROLE-09 asks for a board role that can do everything; a later module's rights are given by hand.
- Cost of change: low

## 2026-12-23 Finanzprüfer sees every area only when granted everywhere

- Type: assumption
- Phase: phase 35
- What: "Finanzprüfer" holds only "see finances" and sees every area only when granted "everywhere", like any role; the user guide says so.
- Why: Areas apply to every role the same way, so the role needs no special case.
- Cost of change: low

## 2026-12-23 Finanzprüfer and Mitglied are not linked

- Type: assumption
- Phase: phase 35
- What: "Builds on Mitglied" has no technical link between the roles; the guide says to give both together.
- Why: Roles have no inheritance, and adding it is a new concept beyond ROLE-09.
- Cost of change: medium

## 2026-12-23 Deleting a role from its edit page

- Type: assumption
- Phase: phase 35
- What: The delete button sits below the form of a role's edit page and asks in a confirmation dialog that names how many distinct members hold the role.
- Why: Ranks and members are deleted the same way.
- Cost of change: low

## 2026-12-23 A role one holds oneself may be deleted

- Type: assumption
- Phase: phase 35
- What: Deleting a role is not refused when the acting account holds it, even the one that manages roles.
- Why: The administrator can always restore access.
- Cost of change: low

## 2026-12-23 No role added on existing or restored installations

- Type: assumption
- Phase: phase 35
- What: The three roles are created only inside the setup; no migration or update step adds them.
- Why: Success criterion 3 of phase 35 forbids changing existing installations.
- Cost of change: low

## 2026-12-23 No lock against two test runs on one checkout

- Type: decision
- Phase: phase F5
- What: The test bootstrap gets no lock that stops a second `bin/phpunit` run on the same checkout; one run at a time per checkout stays a working rule (E148).
- Why: The red local run came from two overlapping runs, not from the cache, and a lock is new harness logic beyond the finding; CI and worktrees each have their own database.
- Cost of change: low

## 2026-12-23 Tests that break a test-setup rule are fixed in the test itself

- Type: decision
- Phase: phase F5
- What: MAIL_18 and MEM_17 get `#[SkipDatabaseRollback]` and SEC_02's `php -S` child gets `-d variables_order=EGPCS`, with no change to the shared harness (E147, E125).
- Why: Both rules already exist; only these three tests missed them.
- Cost of change: low

## 2026-12-23 The key dialog opens on a click

- Type: change
- Phase: change
- What: With an authenticator app and keys set up, the code field waits and the button starts the key; no cookie remembers a choice; only an account with keys alone gets the dialog by itself (phase 38).
- Why: The user doubted a cookie for it and chose the button over a preference in the account or a dialog on every device.
- Cost of change: low

## 2026-12-23 No way around the administrator's second factor without the command line

- Type: change
- Phase: change
- What: No emergency file removes the administrator's second factor and the guides describe no way through the database; the recovery codes are the way back, and the server command stays for servers with a command line.
- Why: The user: for that there are the recovery codes; anything more only opens security holes.
- Cost of change: low

## 2026-12-23 A key alone is a second factor; recovery codes come first

- Type: change
- Phase: change
- What: A security key or passkey is enough without the authenticator app; the recovery codes are made when the set-up of the first factor starts and shown before it; the update page in the browser accepts codes and keys.
- Why: The user wants key-only accounts, codes that exist only once a factor is really being set up, and an administrator who does not burn a recovery code at every update.
- Cost of change: low

## 2026-12-23 The second factor is built into the application, in milestone 1

- Type: change
- Phase: change
- What: A second factor at login (authenticator app, then security keys and passkeys) is built before the release as phases 37 and 38, inside the application and not as a module; every account may set one up, a role can require it, the roles of the setup do not, and the administrator may use one.
- Why: The user: it is important for the base system; a module of its own would need a public extension point in the middle of the login and would be missing where nobody installs it.
- Cost of change: high

## 2026-12-23 What surrounds the second factor

- Type: decision
- Phase: change
- What: Ten recovery codes; a right of its own to reset a member's factors; for the administrator a server command only; changing factors asks for the password and mails the account; a reset password never replaces the factor; the mechanism is in the core because the administrator logs in there.
- Why: A lost device must not need a developer, and resetting a factor must not be possible for whoever can merely change a member's e-mail address.
- Cost of change: medium

## 2026-12-23 Libraries for the second factor

- Type: decision
- Phase: change
- What: otphp, bacon-qr-code and webauthn-lib with a hand-written second step; not scheb/2fa-bundle, not endroid/qr-code, no JavaScript library.
- Why: The researcher: scheb has no WebAuthn of its own and two account kinds share one login; endroid needs PHP 8.5; current browsers bring the WebAuthn JSON functions.
- Cost of change: medium

## 2026-12-23 The administrator stays a separate emergency account; the setup asks for the first member

- Type: change
- Phase: change
- What: The administrator stays a separate account and no member, described in the guides as the account for the installation and for emergencies; the setup asks for the first member with the basic data for a login and gives it the roles "Mitglied" and "Vorstand", both at the user's wish (OPS-10, phase 36).
- Why: The user: the separation makes sense technically and is an emergency login when something went wrong, but the first steps after an installation should not need creating oneself by hand.
- Cost of change: medium

## 2026-12-23 No switch for the login of members

- Type: change
- Phase: change
- What: The switch "member login" is removed; whether a member logs in depends only on a role with the right "may log in" (IAM-01, AUTH-05, ROLE-08, phase 36).
- Why: The user: the switch is practically always on, because auditors and board members need access; the role already decides who logs in.
- Cost of change: medium

## 2026-12-23 The first member is a second page of the setup, can be skipped and gets a password there

- Type: change
- Phase: change
- What: The first member is asked on a second page of the setup, as the user wants; the page can be skipped, the password is typed there instead of being sent by invitation, and nothing is stored before the last page.
- Why: Who runs an installation need not be a member, no mail server is configured at the setup, and a setup left half way must not leave an installation with an administrator only half set up.
- Cost of change: low

## 2026-12-23 The test run has a memory limit of 1 GB

- Type: decision
- Phase: phase 33
- What: `phpunit.dist.xml` sets the memory limit of the test process to 1G instead of 512M.
- Why: A full run loads the classes of about 70 compiled containers, one per module set, which PHP cannot unload, and peaked at 488 to 518 MB without any leak.
- Cost of change: low

## 2026-12-23 The fresh-installation risk is recorded as accepted

- Type: decision
- Phase: phase 33
- What: The security review lists the takeover of a fresh installation under the knowingly accepted risks, not under the fixed findings.
- Why: Only guidance was added for it.
- Cost of change: low

## 2026-12-23 The members module tells the old address

- Type: decision
- Phase: phase 33
- What: `MemberService` queues the new template `members.email_changed_by_other` to the old address after an update by someone other than the member; a change confirmed through SELF-02 keeps only its own notice.
- Why: It knows every member and, from the change log, who made the change; a new template leaves an edited SELF-02 template working.
- Cost of change: low

## 2026-12-23 Editing members is listed among the strong rights

- Type: decision
- Phase: phase 33
- What: `members.write` joins the role form's list of rights carrying the full-control warning, without a new flag on rights.
- Why: One list already decides the warning.
- Cost of change: low

## 2026-12-23 The address confirmation mail is confidential too

- Type: decision
- Phase: phase 33
- What: Besides invitation and reset, `members.email_confirm` is marked confidential; the mark is written only when true.
- Why: It carries a link that acts for the member; writing only true avoids the PostgreSQL boolean issue.
- Cost of change: medium

## 2026-12-23 An unusable sources entry makes a module unfit

- Type: decision
- Phase: phase 33
- What: An unusable `extra.vereinshafen.sources` entry is reported after the requires-core check, so intake, update and switching mark the module faulty and an upload is refused; modules delivered with the application ignore it.
- Why: The existing fit check already covers all paths.
- Cost of change: medium

## 2026-12-23 The page policy names each fetch kind explicitly

- Type: decision
- Phase: phase 33
- What: `SecurityHeaders::forPage()` writes `font-src`, `connect-src` and `frame-src` as `'self'` so module origins can be appended; `forPlainPage()` stays.
- Why: Module sources must be added per kind.
- Cost of change: medium

## 2026-12-23 Roles can be deleted

- Type: change
- Phase: change
- What: A role is deleted after a confirmation that names its holders; its grants end with it (ROLE-10, phase 35).
- Why: The user wants roles to be deletable, also the three the setup creates.
- Cost of change: low

## 2026-12-23 Three roles ready after the setup

- Type: change
- Phase: change
- What: The setup creates the roles "Vorstand" (every right), "Finanzprüfer" (see finances) and "Mitglied" (log in), built as phase 35 before the release (ROLE-09).
- Why: The user: as the setup already creates an area and a bank account, it should create the usual roles too.
- Cost of change: low

## 2026-12-23 Only "Finanzprüfer" builds on "Mitglied"

- Type: change
- Phase: change
- What: "Mitglied" and "Vorstand" each hold the right to log in; "Finanzprüfer" holds only the right to see the finances and is given together with "Mitglied"; "Vorstand" is a fixed bundle and does not grow when a module brings a right later.
- Why: The user: a "Vorstand" who cannot log in without a second role is awkward, and "Finanzprüfer" alone is enough to show how a role that only adds rights is built.
- Cost of change: low

## 2026-12-23 Q26: only scripts of the installation run, and a module names the servers it loads from

- Type: change
- Phase: change
- What: Every page gets a strict script policy with a key per page (`csp_nonce()` for a module's own script in a template), and a module names the other servers it loads scripts, styles, images, fonts, data or frames from in its `composer.json`; the module page shows them.
- Why: The user wants the protection against injected scripts and asked for an interface through which a module says what it needs, instead of forbidding other servers outright; no module of others exists yet, so the rule costs nothing now.
- Cost of change: high

## 2026-12-23 Q25: a fresh installation is protected by guidance, not by a setup code

- Type: change
- Phase: change
- What: Installer, setup and setup restore stay as they are; the page on running an installation safely tells the operator to finish the setup right after the start and before the address is known to others.
- Why: The user chose guidance only over a setup code asked at every new installation.
- Cost of change: medium

## 2026-12-23 Q24: the text of a mail with a login link is never shown; the mail server stays with the mail right

- Type: change
- Phase: change
- What: Mails with a login link are marked when queued and the mail pages never show their text (MAIL-18); the SMTP settings stay with the right to manage mail, which the user guide describes as equal to the administrator.
- Why: The user chose this over making the SMTP settings administrator-only.
- Cost of change: medium

## 2026-12-23 Q23: whoever may edit members may change every address; the old address is told

- Type: change
- Phase: change
- What: A change of a member's e-mail address by someone else holds at once, without a confirmation link; the old address of every member, also one without an account, invitation or role, always gets a notice, and the right to edit members carries the full-control warning (MEM-17).
- Why: The user: whoever gives the right to edit member data to someone not trustworthy is to blame themselves, but a mail to the old address there has to be in any case.
- Cost of change: low

## 2026-12-23 The test harness clears the time limit before each test

- Type: decision
- Phase: phase 33
- What: A PHPUnit extension resets the PHP time limit before every test, and tests that change `$_SERVER` or `$_ENV` restore them in full.
- Why: Product code arms a time limit and copies configuration into the environment, which in one long test process made later tests fail.
- Cost of change: low

## 2026-12-23 Login limiters lock through the database

- Type: decision
- Phase: phase 33
- What: The login and reset rate limiters share a lock factory on the Doctrine lock table `core__lock`, which needs `framework.lock` switched on; an unknown login is checked against a fixed bcrypt hash of production cost by a listener on failed logins.
- Why: The framework's lock DSN cannot name the table, the table works on shared hosting too, and a fixed hash costs the same as a real check on every request.
- Cost of change: low

## 2026-12-23 composer bump raises every lower bound to the installed version

- Type: decision
- Phase: phase 33
- What: The library update ran `composer bump`, which raised the lower bound of every constraint in composer.json to the installed version, each still a caret bound at the major version.
- Why: The project config `bump-after-update` does this on every update; the lock moved only twig/twig and openspout/openspout.
- Cost of change: low

## 2026-12-23 One dummy password helper serves both logins

- Type: decision
- Phase: phase 33
- What: A shared helper makes an unknown login cost as much time as a known one, used by the main login and the update page; its timing is tested once, at the main login.
- Why: The behaviour is implemented once and tested where it is implemented.
- Cost of change: low

## 2026-12-23 Two review changes have no test

- Type: decision
- Phase: phase 33
- What: The PDF without JavaScript and the module page note on uploads get no test row.
- Why: One is configuration without logic, the other documentation within the accepted trust model.
- Cost of change: low

## 2026-12-23 The list of libraries outside composer.lock is a PHP file

- Type: decision
- Phase: phase 33
- What: `licenses/libraries.php` lists the import map packages, the copied libraries and the DejaVu fonts with version, licence and text path; `bin/third-party --check` compares its import map versions with `importmap.php`.
- Why: A PHP array is read by the script without a parser.
- Cost of change: low

## 2026-12-23 The security review is a page of the developer guide

- Type: assumption
- Phase: phase 33
- What: The review goes into the developer guide as a new page saying what was looked at, what was found sound and every fixed finding with its consequence and fix; a finding still waiting for the user appears only as "a security finding waits for a decision".
- Why: SEC-01 asks for the review in the developer guide and open findings must not be committed in detail.
- Cost of change: low

## 2026-12-23 Twig and OpenSpout are updated to their fixed versions

- Type: assumption
- Phase: phase 33
- What: twig/twig goes to 3.32.1 and openspout/openspout to 5.16.2 within the existing constraints, nothing else moves.
- Why: Both have known advisories and the build must pass the library check (E139).
- Cost of change: low

## 2026-12-23 The documentation build forces a fixed vite

- Type: assumption
- Phase: phase 33
- What: docs/package.json forces vite ^6.4.6 through `overrides`, so `npm audit` passes while VitePress stays at 1.x.
- Why: No VitePress 1.x release fixes the dev-server advisories and the published documentation does not change (E142).
- Cost of change: low

## 2026-12-23 An abandoned library fails the build

- Type: assumption
- Phase: phase 33
- What: The Composer default `audit.abandoned: fail` stays, so an abandoned package fails the build like one with a known hole.
- Why: It is the default and no package is abandoned today (E140).
- Cost of change: low

## 2026-12-23 Security fixes go only into the newest release

- Type: assumption
- Phase: phase 33
- What: SECURITY.md says that only the newest release gets security fixes and that reports go through GitHub's private vulnerability reporting.
- Why: One maintainer cannot keep older lines patched.
- Cost of change: low

## 2026-12-23 The safe-operation page covers five topics

- Type: assumption
- Phase: phase 33
- What: The operation guide page "Sicher betreiben" covers updates, HTTPS behind a proxy with TRUSTED_PROXIES, backups, the administrator password, and running the setup right after the start.
- Why: These are what an operator controls and the review found relevant.
- Cost of change: low

## 2026-12-23 THIRD-PARTY.md is made by a developer script

- Type: assumption
- Phase: phase 33
- What: A plain PHP script in `bin/` makes and checks THIRD-PARTY.md, listing the shipped Composer packages, the import map packages, Tabler, Tabler Icons, Jodit, the DejaVu fonts of dompdf and the copied Apache rules.
- Why: It is a build tool, not a server command, so the operation guide does not describe it.
- Cost of change: low

## 2026-12-23 Missing licence texts are committed once

- Type: assumption
- Phase: phase 33
- What: Licence texts the packages do not bring themselves are committed into `licenses/`, and the release archive and the Docker image carry that folder with THIRD-PARTY.md.
- Why: The build must not fetch licences over the network (E146).
- Cost of change: low

## 2026-12-23 All copied icons come from Tabler Icons 3.61.0

- Type: assumption
- Phase: phase 33
- What: The icons cash and users are copied anew from Tabler Icons 3.61.0, so every icon comes from one recorded release.
- Why: The copied icons came from no single release (E146); they look the same.
- Cost of change: low

## 2026-12-23 Update-page login failures are counted per client and for the administrator

- Type: assumption
- Phase: phase 33
- What: Wrong passwords on the update page are counted per client address and for the administrator, not per typed address.
- Why: Counting per typed address could be bypassed with variants of the address.
- Cost of change: low

## 2026-12-23 Login limits count simultaneous attempts

- Type: assumption
- Phase: phase 33
- What: The rate limiters of every login and reset form get a lock, so simultaneous attempts are counted correctly.
- Why: Without a lock, parallel requests passed the limit.
- Cost of change: low

## 2026-12-23 The client address follows the proxy settings everywhere

- Type: assumption
- Phase: phase 33
- What: Behind a proxy every login limit takes the client address as TRUSTED_PROXIES says.
- Why: Otherwise one client can lock out everyone behind the same proxy.
- Cost of change: low

## 2026-12-23 Every login takes the same time

- Type: assumption
- Phase: phase 33
- What: A login with an unknown address checks a dummy password hash, so the response time does not tell whether an account exists.
- Why: Accounts must not be discoverable by timing.
- Cost of change: low

## 2026-12-23 Reset mails are limited per account and per client

- Type: assumption
- Phase: phase 33
- What: "Passwort vergessen" counts requests per account (one mail in 15 minutes) and per client address (10 in 15 minutes); a request over the limit sends no mail and shows the same message.
- Why: A member must not be flooded with reset mails.
- Cost of change: low
- Replaces: 2026-12-21 Reset mails are limited per address

## 2026-12-23 A changed e-mail address ends open login links

- Type: assumption
- Phase: phase 33
- What: When a member's e-mail address changes, that member's open invitation and reset links stop working.
- Why: A link sent to an old address must not lead into the account.
- Cost of change: low

## 2026-12-23 An area-bound granter is not offered mixed roles

- Type: assumption
- Phase: phase 33
- What: A granter limited to one area is not offered a role that also carries rights without areas; roles with only area-bound rights are offered as before.
- Why: Such a role would otherwise hold everywhere.
- Cost of change: low

## 2026-12-23 A role is revoked only on its own member's page

- Type: assumption
- Phase: phase 33
- What: The revoke action removes a role only from the member whose page it was sent from.
- Why: It must not act on another account.
- Cost of change: low

## 2026-12-23 Four system rights carry a warning

- Type: assumption
- Phase: phase 33
- What: The role form and the user guide warn that "Module und Schalter verwalten", "Rollen und Bereiche pflegen", "Sicherung" and "E-Mail verwalten" give full control of the installation.
- Why: The rights are kept as designed, so granters must know what they hand out.
- Cost of change: low

## 2026-12-23 Uploading a module runs its code

- Type: assumption
- Phase: phase 33
- What: The module page and the operation guide say that uploading a module already runs its code; the module format stays.
- Why: Installed modules are trusted, but the upload itself must not be mistaken for harmless.
- Cost of change: low

## 2026-12-23 A restore refuses what a backup never holds

- Type: assumption
- Phase: phase 33
- What: A restore refuses an archive part that unpacks to far more than a backup writes and files in places a backup never fills; real backups restore as before.
- Why: A crafted archive must neither crash the restore nor write outside what a backup contains.
- Cost of change: low

## 2026-12-23 Every page sends the plain security headers

- Type: assumption
- Phase: phase 33
- What: Every page sends frame protection, a Referrer-Policy and nosniff, over HTTPS also HSTS, and no longer announces the PHP version.
- Why: None was set; they cost nothing for the application.
- Cost of change: low

## 2026-12-23 No page loads a script from another server

- Type: assumption
- Phase: phase 33
- What: The import map polyfill for old browsers is switched off and the unused hot-reload block is removed from the base template.
- Why: Scripts are served only by the installation itself.
- Cost of change: low

## 2026-12-23 The module take-over redirect stays inside the installation

- Type: assumption
- Phase: phase 33
- What: The redirect during a module take-over on hosts without a command line goes only to an address of the installation.
- Why: A redirect must not lead to another site.
- Cost of change: low

## 2026-12-23 The update-page cookie follows APP_URL for Secure

- Type: assumption
- Phase: phase 33
- What: The update page's cookie is marked secure whenever APP_URL starts with https.
- Why: Behind a TLS-terminating proxy the server variable does not show HTTPS.
- Cost of change: low

## 2026-12-23 Mail texts lose id attributes

- Type: assumption
- Phase: phase 33
- What: The mail sanitizer removes `id` attributes when mail texts are saved and sent.
- Why: Mail HTML is shown inside the application page.
- Cost of change: low

## 2026-12-23 PDF statements have JavaScript switched off

- Type: assumption
- Phase: phase 33
- What: Dompdf makes PDF statements with its JavaScript option off.
- Why: Defence in depth at no cost.
- Cost of change: low

## 2026-12-23 The cron address is not renewable

- Type: assumption
- Phase: phase 33
- What: The review records that the cron address cannot be renewed as an accepted risk and builds no way to renew it.
- Why: A leaked address only starts due work and shows no data.
- Cost of change: low

## 2026-12-23 Private reporting and alerts are switched on by the user

- Type: decision
- Phase: phase 33
- What: The run does not switch on GitHub's private vulnerability reporting or Dependabot alerts; they wait as a step for the user in the repository settings.
- Why: SPEC "Repository" leaves it to the user, and it changes settings of the user's GitHub account.
- Cost of change: low

## 2026-12-23 The frame page stores a new logo only on "Speichern"

- Type: decision
- Phase: phase 34
- What: On the frame page (`/system/mail/frame`, submenu "Rahmen" under E-Mail) an uploaded logo is stored only on "Speichern", preview and test mail use the saved logo and a fixed German sample text with the subject "Beispielmail", and "Logo löschen" opens a confirm dialog whose button "Logo entfernen" posts to its own route.
- Why: Preview and test mail must not store anything, and deleting the logo cannot be undone.
- Cost of change: low

## 2026-12-23 The test flag of a mail message is set only by the database default

- Type: decision
- Phase: phase 34
- What: `core__mail_message.test` has a database default of false and `MailService` writes it only for test mails.
- Why: An explicit `false` through Doctrine DBAL reached PostgreSQL as an empty string and failed.
- Cost of change: low

## 2026-12-23 The mail editor's form theme is registered globally

- Type: decision
- Phase: phase 34
- What: `config/packages/twig.yaml` registers `form/mail_html.html.twig` as a global form theme beside `form_div_layout`, and a fixed German help text `mail.html.help` below every mail editor says what is not allowed.
- Why: The project had no form theme setup; one line makes the editor widget available to every form.
- Cost of change: low

## 2026-12-23 The text part of a mail is plain text made through Markdown

- Type: decision
- Phase: phase 34
- What: league/html-to-markdown makes the text part (no tags kept, `#` headings, plain line breaks), then its backslash escapes and `**` are removed, `%2A`/`%5F` in addresses are decoded, non-breaking spaces become spaces and links read "text (address)".
- Why: The library cannot switch off escaping, and MAIL-11 needs whole addresses and links.
- Cost of change: low

## 2026-12-23 The mail templates of core, login and members are HTML with clickable links

- Type: decision
- Phase: phase 34
- What: These templates become `.html` files with each link as `<a href="{{link}}">{{link}}</a>`; the example module keeps its plain-text template and needs no change in its repository.
- Why: Links should be clickable in an HTML mail, and the example module shows that the plain-text way still works.
- Cost of change: low

## 2026-12-23 Every test mail goes through one test-mail helper

- Type: decision
- Phase: phase 34
- What: The test mail of the mail settings page uses the same helper as the other test mails, and the mail list marks it "Test".
- Why: One way for all test mails.
- Cost of change: low

## 2026-12-23 Preview and test mail submit the form without saving

- Type: decision
- Phase: phase 34
- What: On the template and frame pages "Vorschau aktualisieren" and "Testmail senden" submit the same form and the page is shown again unsaved; on the mass mail page they are live component actions.
- Why: It needs no JavaScript beyond the editor (E136).
- Cost of change: low

## 2026-12-23 The preview embeds the logo as a data URL in a sandboxed frame

- Type: decision
- Phase: phase 34
- What: The preview shows the saved logo as a data URL inside a sandboxed iframe, while the sent mail attaches it inline by `cid:`.
- Why: The preview needs no extra route for the logo and cannot run script.
- Cost of change: low

## 2026-12-23 Without logo and texts the mail head shows the club name

- Type: decision
- Phase: phase 34
- What: When the frame has no logo and no texts, the name shown in the mail is the club name from the settings (`club.name`).
- Why: It is the name members know.
- Cost of change: low

## 2026-12-23 Placeholder menus per editor

- Type: decision
- Phase: phase 34
- What: The frame editor has no "Platzhalter" menu, the template page lists the declared placeholders as written (`{{name}}`), and the mass mail page keeps its translated labels in the editor's menu, its old placeholder buttons removed.
- Why: The frame has no placeholders, and each page keeps the labels its users already know.
- Cost of change: low

## 2026-12-23 Broken placeholders are named at the field

- Type: decision
- Phase: phase 34
- What: An unclosed placeholder or one written with spaces counts as broken and is named at the field like an unknown one, checked by `MailHtml::placeholderProblems` for template, frame and mass mail.
- Why: Such a placeholder would reach members unreplaced.
- Cost of change: low

## 2026-12-23 Stored plain mail texts become paragraphs once

- Type: decision
- Phase: phase 34
- What: The data migrations turn stored plain texts into paragraphs with `MailHtml::fromText` and rely on running once by their version, without detecting texts already converted.
- Why: Migrations run once; detection would be guesswork.
- Cost of change: low

## 2026-12-23 A sent mass mail shows its body as cleaned HTML

- Type: decision
- Phase: phase 34
- What: The record page of a sent mass mail shows its body through a new display filter `mail_html`, while the mail detail page under System > E-Mail still shows the text part.
- Why: The record page should look like the mail; the mail list stays a plain log.
- Cost of change: low

## 2026-12-23 Jodit loads only where an editor is

- Type: decision
- Phase: phase 34
- What: The Jodit script is loaded by a lazily loaded Stimulus controller, not on every page.
- Why: It is 878 KB (E134).
- Cost of change: low

## 2026-12-23 No new documentation test rows for formatted mails

- Type: decision
- Phase: phase 34
- What: Phase 34 adds no DOC rows: no new setting variable, server command or extension point comes in, and `sendHtml` falls under the existing "Mail senden" section of the developer guide.
- Why: The existing DOC tests and the documentation build cover the documentation plan.
- Cost of change: low

## 2026-12-23 A module's mail transport factory takes precedence

- Type: decision
- Phase: phase 32
- What: `SmtpTransportFactory` is registered outside the resource scan, and the compiler pass `DefaultMailTransportPass` aliases `MailTransportFactoryInterface` to it only when no module has set the alias.
- Why: The alias of the core's scan was merged over a module's alias, so the documented way to replace the mail delivery did not work.
- Cost of change: low

## 2026-12-23 The dev profiler configuration is PHP

- Type: decision
- Phase: phase 32
- What: The dev configuration and routes of the web profiler moved to `config/packages/web_profiler.php` and `config/routes/web_profiler.php`, which apply only when the class exists; `framework.profiler` stays in YAML.
- Why: YAML cannot depend on whether a class exists, and the product image has no development packages.
- Cost of change: low

## 2026-12-23 The login block follows the form and its link

- Type: decision
- Phase: phase 32
- What: The block of `core.login` stands after the form and the "Passwort vergessen" link, with the separating line only when a block exists.
- Why: UI-SPEC says "below its form" and "no trace without a contribution".
- Cost of change: low

## 2026-12-23 The notice shows on every page of the login card

- Type: decision
- Phase: phase 32
- What: `core.notice` renders on login, forgotten password, setting a password, confirming an e-mail address and the error pages; setup and restore switch it off.
- Why: UI-SPEC excludes only setup, update, maintenance and restore, and update and maintenance are plain PHP pages without slots.
- Cost of change: low

## 2026-12-23 A fixture module `notice` for the slot tests

- Type: decision
- Phase: phase 32
- What: The slot tests use a fixture module `notice` of their own instead of alpha or beta.
- Why: A notice on every page would disturb the many tests that switch on alpha or beta.
- Cost of change: low

## 2026-12-23 `compose.module-dev.yaml` for the local installation

- Type: decision
- Phase: phase 32
- What: The override of the local installation for a mounted module is `compose.module-dev.yaml`, read-only mount and `APP_ENV: dev` for `app` and `cron`.
- Why: It stands next to `compose.module.yaml` of the tools container, and the developer guide names it.
- Cost of change: low

## 2026-12-23 No new documentation test row

- Type: decision
- Phase: phase 32
- What: The two new slots fall under the existing "Slots" extension point, so DOC-03 and DOC-06 keep their tests.
- Why: The new chapter does not change what DOC_06 checks.
- Cost of change: low

## 2026-12-23 The dev environment runs on the product image

- Type: decision
- Phase: phase 32
- What: `WebProfilerBundle` is registered only when its class exists and its dev configuration and routes take effect only then, so the local installation of MOD-28 runs the product image with `APP_ENV=dev` as ARCHITECTURE.md says.
- Why: The image has no development packages and failed in dev (E130); a second image or the checkout mounted at `/app` would write root-owned files into the checkout.
- Cost of change: low

## 2026-12-23 A module is not held for small edits in the dev environment

- Type: decision
- Phase: phase 32
- What: In the kernel environment `dev`, `ModuleHold` does not hold a module while it is being taken over and lets a manifest load error surface as an error page instead of holding it; a changed version is still held and taken over.
- Why: Each save of a mounted module otherwise gave 404s, take-overs and a failure mail (E132); `kernel.debug` is true in the test runs, the environment `dev` is used only by the override of MOD-28.
- Cost of change: low

## 2026-12-23 The modules folder of the data directory exists in the image

- Type: decision
- Phase: phase 32
- What: The image creates `<data dir>/modules` owned by `www-data` at build, so a mount below it does not leave a root-owned folder in a fresh volume.
- Why: With a mounted module, Docker created the folder owned by root and uploads failed (E131).
- Cost of change: low

## 2026-12-23 One mounted module at a time through `compose.module.yaml`

- Type: decision
- Phase: phase 32
- What: A committed `compose.module.yaml`, given as second `-f`, mounts the folder named by `VEREINSHAFEN_MODULE_DIR` as module `VEREINSHAFEN_MODULE_ID` into the tools container; the local installation gets its own override with the same variables; both names stand commented in `.env.example`.
- Why: `COMPOSE_FILE` breaks the plain `docker compose` calls of the local installation, and one file cannot hold an optional second module (E133).
- Cost of change: low

## 2026-12-22 An invalid bulk input becomes the error message

- Type: decision
- Phase: phase 31
- What: `ListBulkController` turns an `InvalidArgumentException` of a bulk handler (neither value chosen, unknown values) into the message `list.bulk.invalid` instead of an error page.
- Why: A request sent without the page's script must not count unchanged bookings as changed nor end on an error page.
- Cost of change: low

## 2026-12-22 Bulk messages are translation keys of the action

- Type: decision
- Phase: phase 31
- What: `BulkAction` gets `changedKey` and `leftOutKey`, the translation keys of the two result messages; the handler gives finished reason labels.
- Why: The core cannot word "Buchungen geändert" for every list.
- Cost of change: low

## 2026-12-22 The bulk action is a core POST route

- Type: decision
- Phase: phase 31
- What: `POST /system/lists/{name}/bulk` (`core_list_bulk`) with CSRF id `list-bulk-<name>` answers 303 to `return` only when it starts with `/` and not `//`, otherwise to `/`; an invalid form, token or empty selection gives an error message, a missing right 403.
- Why: A LiveAction ran twice on a late second click (E129).
- Cost of change: low

## 2026-12-22 Ticked ids pass through the list's own query

- Type: decision
- Phase: phase 31
- What: `ListSelection::ids()` filters ticked ids through the list's query, so a hand-made POST cannot reach rows outside the list's restriction.
- Why: Input from outside is validated against what the list shows.
- Cost of change: low

## 2026-12-22 A left-out booking counts under one reason

- Type: decision
- Phase: phase 31
- What: `changeMany` counts each left-out booking under the first reason in the order closed year, no right in the area, transfer or area transfer, split; a booking that already has the values counts as changed without a log entry; unknown ids are skipped and not counted.
- Why: The message names each booking once and the log shows only real changes.
- Cost of change: low

## 2026-12-22 Refusals of the mass change reuse the single change

- Type: decision
- Phase: phase 31
- What: `BookingRefusal` gets `Split` and `NotBookable`, `YearLock` gets `closedAmong()`; a target area without the right throws `AccessDeniedException`, an unknown or missing value `InvalidArgumentException`.
- Why: The form's choices prevent both whole-step refusals, so no extra message is needed.
- Cost of change: low

## 2026-12-22 The mass change offers only active values

- Type: decision
- Phase: phase 31
- What: The category select offers active categories grouped by kind, the area select active areas the account may book in, and there is no choice to remove a category.
- Why: FIN-21 promises giving a category, not removing one.
- Cost of change: low

## 2026-12-22 Core selection is tested on a test-only list

- Type: decision
- Phase: phase 31
- What: A list `core.test_bulk` over areas, registered under `when@test`, carries the core selection tests; no core list gets a bulk action in the product.
- Why: The core needs a list with a bulk action to be tested without the finances module.
- Cost of change: low

## 2026-12-22 The list keeps its page by a scope check

- Type: decision
- Phase: phase 31
- What: `Core:DataList` drops the `onUpdated: resetPage` hooks and `modifyFilters` and compares a stored scope after hydration instead; a change of search, sort or filters goes to page 1 and clears the selection, a page change clears it.
- Why: The live controller sends filter selects on nearly every request, so the hooks would clear every tick (E127).
- Cost of change: low

## 2026-12-22 Development from a folder and the review are checked by a person

- Type: decision
- Phase: change
- What: MOD-28, SEC-01 and SEC-04 are manual checks: the user sees the mounted module work while the demo module is developed that way, and reads the review and the reporting page; an open security finding is named in committed files only as "a security finding waits for a decision", its details stay in the uncommitted phase folder until it is fixed.
- Why: An automated test of the mount would need one more installation in the end-to-end run for a way that is used daily anyway; whether a review is thorough only a person can judge; the repository is public, so details of an open hole must not be committed.
- Cost of change: low

## 2026-12-22 A security review before the first release

- Type: change
- Phase: change
- What: Milestone 1 gets phase 33 (SEC-01 to SEC-04) as its last phase: a review of the whole application from an attacker's view with its findings fixed and tested, a build that fails on libraries with known vulnerabilities plus the weekly check of GitHub, and the way to report a vulnerability with a page on safe operation.
- Why: User asked how to make sure the system has no security holes and took the proposal in before the release; until now nothing checked the libraries, nobody had looked at the finished system as an attacker, and there was no way to report a hole; the planned public demo with a public administrator login raises the exposure. A review by Claude does not replace an independent test by third parties, which can follow later.
- Cost of change: low

## 2026-12-22 A list of the libraries of others with their licences

- Type: change
- Phase: phase 33
- What: REL-12: `THIRD-PARTY.md` lists every shipped library with version and licence, is made by a command, checked in the build and shipped with the licence texts in the release packages.
- Why: The user asked where the libraries of others are recorded; their licences demand that the text is shipped, and the project is published under the AGPL.
- Cost of change: low

## 2026-12-22 Formatted mails before the release

- Type: change
- Phase: phase 34
- What: Every mail becomes an HTML mail with a text part, in a frame the administrator sets up (logo, head, foot); templates, frame and mass mails are written in an editor with buttons and an HTML source view, with a preview and a test mail to any address (MAIL-11 to MAIL-17, phase 34, before the security review).
- Why: The user wants designed mails before the first release, wants to edit the HTML directly as well, define the frame himself and check the design in Gmail and Outlook.
- Cost of change: medium

## 2026-12-22 The frame is a logo, a head and a foot, not free HTML around the mail

- Type: decision
- Phase: phase 34
- What: The administrator writes the head and the foot of the frame with the same editor and uploads a logo; the skeleton of the mail (`<html>`, widths, base styles) stays a template of the core.
- Why: The user asked for a frame he defines himself (logo, club name, address); a skeleton written by hand breaks in mail programs and cannot be sanitized as a whole.
- Cost of change: low

## 2026-12-22 The logo is the only image of a mail

- Type: decision
- Phase: phase 34
- What: Formatted text holds no images; only the logo of the frame is shown, attached to the mail.
- Why: Images in the text need uploads, storage per mail and size limits, and linked images are blocked by mail programs and can track readers; the user confirmed it on 2026-12-22, until a reason for images comes up.
- Cost of change: medium

## 2026-12-22 A module's mail template may stay plain text

- Type: decision
- Phase: phase 34
- What: A template file ending in `.html` is formatted text, any other file is plain text as before; `MailService::send` with a text body stays, `sendHtml` is added.
- Why: The module interface is extended, not broken; a module written before the change still sends its mails.
- Cost of change: low

## 2026-12-22 Latest bookings show the booking's own amount

- Type: decision
- Phase: phase 30
- What: The latest-bookings widget shows each booking's own amount, also for an area transfer, where the bookings list shows the largest part.
- Why: The box is a short look at what came in and went out; the list stays the place for the details.
- Cost of change: low

## 2026-12-22 A set password takes its time from the clock

- Type: decision
- Phase: phase 30
- What: Account::setPasswordHash takes the time of a set password from the Symfony clock instead of the system time.
- Why: The open-invitations box compares it with the issue time of the invitation, which comes from the clock, so tests with a test clock agree; in operation both are the real time.
- Cost of change: low

## 2026-12-22 Open invitations list a member once, from the newest token

- Type: decision
- Phase: phase 30
- What: The open-invitations box shows one row per member from that member's newest invitation, skips members that no longer exist, and lists a member invited again while holding a password until they set the new one.
- Why: Avoids double rows and broken links and follows "An invitation replaces an existing password".
- Cost of change: low

## 2026-12-22 Phase 30 has no end-to-end tests

- Type: decision
- Phase: phase 30
- What: All five requirements of phase 30 are proven by fast tests, the year card's test computes its dates from today's date, and the user guide is checked by the documentation build.
- Why: The widgets are rendered server-side and BalanceService::today() reads the real date; no browser behaviour is new.
- Cost of change: low

## 2026-12-22 The latest bookings widget

- Type: assumption
- Phase: phase 30
- What: "Letzte Buchungen" is a lower-row box with the five newest bookings by booking date (same day: entered last first) of the areas the account may read, each with date, other party or purpose and amount, linking to the booking, with a link to the bookings list and "Noch keine Buchungen" when empty.
- Why: Planner's assumption for phase 30, not confirmed by the user.
- Cost of change: low

## 2026-12-22 The year figures widget

- Type: assumption
- Phase: phase 30
- What: "Einnahmen und Ausgaben im Jahr" is an upper-row card for the current calendar year that counts exactly like the statement over all readable areas, uncategorised bookings included and transfers left out (surplus as headline, income and expenses as text) and links to that statement; both finance widgets need the right to read finances.
- Why: Planner's assumption for phase 30, not confirmed by the user.
- Cost of change: low

## 2026-12-22 The mail widgets

- Type: assumption
- Phase: phase 30
- What: "Fehlgeschlagene Mails" counts what the failed-mail list shows and links to it, "Wartende Mails" counts mails not yet sent and links to the mail list; both need the right to manage mail.
- Why: Planner's assumption for phase 30, not confirmed by the user.
- Cost of change: low

## 2026-12-22 The open invitations widget

- Type: assumption
- Phase: phase 30
- What: "Offene Einladungen" is a lower-row box listing members with an unused, unexpired invitation and no password set since, with name (linking to the member) and expiry day, soonest first, offered to every account that may send invitations (may grant a role and see members, IAM-04).
- Why: Planner's assumption for phase 30, not confirmed by the user.
- Cost of change: low

## 2026-12-22 Further widgets show zero and start off the dashboard

- Type: assumption
- Phase: phase 30
- What: Every widget of phase 30 also shows when its figure is zero, and none is in a default set, so no existing dashboard changes until an account adds one.
- Why: Planner's assumption for phase 30, not confirmed by the user.
- Cost of change: low

## 2026-12-22 Dashboard editing controls stand in a panel above the rows

- Type: decision
- Phase: phase 29
- What: In the editing view the up, down and remove forms sit in a panel above the rows, one line per shown widget, not inside the widget wrappers.
- Why: Keeps the grid columns of the rows intact.
- Cost of change: low

## 2026-12-22 Move buttons use chevron icons

- Type: decision
- Phase: phase 29
- What: The move buttons of the dashboard editing view use the chevron-left and chevron-right icons.
- Why: The icon set has no arrow-up or arrow-down.
- Cost of change: low

## 2026-12-22 Dashboard changes are plain POST forms

- Type: decision
- Phase: phase 29
- What: The editing view posts forms under /dashboard/widgets/... with CSRF id `dashboard`; success redirects 303 to /?edit=1, a bad token gets 403, an unknown or not-offered key 404, and the principal is always the logged-in account.
- Why: Simplest approach with Turbo, no Live Component needed.
- Cost of change: low

## 2026-12-22 Each widget is wrapped with display contents

- Type: decision
- Phase: phase 29
- What: Each widget sits in an element with `data-widget="<key>"` and `display: contents`; the rows keep `[data-dashboard="cards"]` and `[data-dashboard="boxes"]`.
- Why: The widget's column stays a direct grid item and existing tests keep their selectors.
- Cost of change: low

## 2026-12-22 Keys of the dashboard widgets

- Type: decision
- Phase: phase 29
- What: The widgets are keyed finance.no_category, finance.no_receipt, finance.balances, members.members, members.self_service, mass_mail.latest_mailings and example.notes (fixture alpha.card, alpha.box, alpha.extra).
- Why: The `<module id>.<name>` rule in ARCHITECTURE.md.
- Cost of change: medium

## 2026-12-22 Column sizes of the dashboard arrangement

- Type: decision
- Phase: phase 29
- What: core__dashboard_layout has principal_key varchar(100) and widget_key varchar(150).
- Why: Room for 'member:<id>' and module keys.
- Cost of change: medium

## 2026-12-22 Stable order of dashboard widgets

- Type: decision
- Phase: phase 29
- What: Ties in the default order are broken by key ascending, and labels in the selection are sorted alphabetically.
- Why: A stable order.
- Cost of change: low

## 2026-12-22 The last import stands above the bookings list

- Type: decision
- Phase: phase 29
- What: The bookings list shows the last import with its "Importieren" link as a line at the top of the page body, above the list.
- Why: UI-07 allows only actions in the page header, and the link leads to another page of the module.
- Cost of change: low

## 2026-12-22 Dashboard arranged in an editing view

- Type: assumption
- Phase: phase 29
- What: The dashboard header always has "Anpassen", which opens an editing view with "Entfernen" and up/down arrows per widget, a selection "Widget hinzufügen" of the widgets the account may see but does not show, and "Fertig"; no drag and drop.
- Why: Simplest way to remove, add and move that works without extra libraries.
- Cost of change: low

## 2026-12-22 Widgets move only within their row

- Type: assumption
- Phase: phase 29
- What: Cards stay in the upper row and boxes in the lower row; moving changes a widget's place only among widgets of its own kind.
- Why: Keeps the two-row layout agreed on 2026-12-20.
- Cost of change: low

## 2026-12-22 Dashboard changes are saved at once

- Type: assumption
- Phase: phase 29
- What: Each change is saved at once for the account; from the first change on its dashboard no longer follows the default sets, except that default widgets of a module installed later appear at the end.
- Why: A saved arrangement must stay as the account left it, and new modules should still show up.
- Cost of change: medium

## 2026-12-22 Empty dashboard after removing everything

- Type: assumption
- Phase: phase 29
- What: When every widget is removed the dashboard says "Du hast alle Widgets entfernt" and leads to "Anpassen"; with no widget to show at all it says "Zurzeit steht nichts an." as before.
- Why: The account must find the way back to its widgets.
- Cost of change: low

## 2026-12-22 The administrator arranges their own dashboard

- Type: assumption
- Phase: phase 29
- What: The administrator arranges their own dashboard like any member account.
- Why: One mechanism for every account.
- Cost of change: low

## 2026-12-22 A widget without the right disappears and keeps its place

- Type: assumption
- Phase: phase 29
- What: A widget the account loses the right for disappears from its dashboard and from the selection; its place is kept, so it returns there if the right returns.
- Why: Rights decide what is shown; the arrangement stays the account's.
- Cost of change: low

## 2026-12-22 Widgets of switched-off modules are ignored

- Type: assumption
- Phase: phase 29
- What: A widget whose module is switched off or uninstalled disappears; the account's arrangement keeps it and ignores it.
- Why: Switching a module on again brings it back where it was.
- Cost of change: low

## 2026-12-22 No reset of the dashboard

- Type: assumption
- Phase: phase 29
- What: There is no "Zurücksetzen" back to the default sets.
- Why: No requirement asks for it.
- Cost of change: low

## 2026-12-22 Names of the widgets

- Type: assumption
- Phase: phase 29
- What: The selection names the widgets "Buchungen ohne Kategorie", "Buchungen ohne Beleg", "Mitglieder", "Meine Daten", "Kontostände", "Letzte Serienmails" and "Beispielnotizen"; all are in the default sets.
- Why: They are the existing cards and boxes, named by what they show.
- Cost of change: low

## 2026-12-22 The last-import card is deleted

- Type: assumption
- Phase: phase 29
- What: The card "Letzter Import" is deleted completely, not kept as a widget to add.
- Why: IMP-13 moves the last import to the bookings page.
- Cost of change: low

## 2026-12-22 Last import line on the bookings page

- Type: assumption
- Phase: phase 29
- What: The bookings page shows under its title "Letzter Import am <date> für <account>: <n> neue Buchungen", counting only accounts in areas the person may read, or "Noch kein Import".
- Why: Names the last import where bookings are checked.
- Cost of change: low

## 2026-12-22 The import link needs the right to book

- Type: assumption
- Phase: phase 29
- What: On the bookings page the link "Importieren" shows only to someone allowed to book, because the import page needs that right.
- Why: No link to a page that would refuse the person.
- Cost of change: low

## 2026-12-22 No import line in the statement's bookings view

- Type: assumption
- Phase: phase 29
- What: The bookings view of the income surplus statement does not show the import line.
- Why: The statement is about a year, not about the latest import.
- Cost of change: low

## 2026-12-22 The balances box keeps its last-import column

- Type: assumption
- Phase: phase 29
- What: The balances box keeps its column with the day of the last import and gets its test row under IMP-13.
- Why: It already shows what IMP-13 asks there.
- Cost of change: low

## 2026-12-22 The calendar closes when the field loses focus

- Type: decision
- Phase: phase 28
- What: The date-picker controller closes the calendar on blur; a press inside the calendar keeps the focus in the field.
- Why: An open calendar otherwise covered the next button, as in the account form.
- Cost of change: low

## 2026-12-22 The menu entry Mail is called E-Mail

- Type: decision
- Phase: phase 28
- What: The core menu label `layout.menu.mail` reads "E-Mail", and back links to the mail page reuse it.
- Why: The assumptions name the entry "E-Mail"; one label for menu and back link.
- Cost of change: low

## 2026-12-22 Sphären is listed as Steuerliche Bereiche

- Type: decision
- Phase: phase 28
- What: The finance submenu entry for spheres uses the existing page title "Steuerliche Bereiche".
- Why: The entry reads like the page it opens; no new text.
- Cost of change: low

## 2026-12-22 The back link to the mass mails reads Serienmails

- Type: decision
- Phase: phase 28
- What: A new text `mailing.back` = "Serienmails" names the back link, because the list title reads "Serienmail".
- Why: The link names the list it leads to.
- Cost of change: low

## 2026-12-22 The back link uses a copied Tabler arrow icon

- Type: decision
- Phase: phase 28
- What: `assets/tabler/icons/arrow-left.svg` is copied from Tabler Icons like the other icons.
- Why: The repository had no arrow icon.
- Cost of change: low

## 2026-12-22 The back link is a component Core:BackLink

- Type: decision
- Phase: phase 28
- What: The back link is the component `Core:BackLink` (href, label), placed in the optional layout block `back` as Tabler's `page-pretitle`.
- Why: One place renders every back link; no extra Twig variables.
- Cost of change: low

## 2026-12-22 Back-link labels reuse existing titles

- Type: decision
- Phase: phase 28
- What: Each back-link label reuses the existing translation of the menu or list title it points to.
- Why: Few new texts, and the link reads like the page it leads to.
- Cost of change: low

## 2026-12-22 UI-10 is tested per component

- Type: decision
- Phase: phase 28
- What: UI-10 has one table-driven row per component (core, members, finance, mass mail), with one case per page.
- Why: Each module's pages need that module's test base and fixtures.
- Cost of change: low

## 2026-12-22 UI-07 is tested on the menu extension and per module

- Type: decision
- Phase: phase 28
- What: UI-07 has two unit rows on MenuTwigExtension and one shared page test with one case per module and per list page.
- Why: The logic lives in the extension; the page test shows it is wired in.
- Cost of change: low

## 2026-12-22 UI-08 gets two unit rows besides its end-to-end row

- Type: decision
- Phase: phase 28
- What: One row checks the attributes CalendarDateType adds, one that the statement accepts both date formats.
- Why: Quick feedback on the logic without a browser.
- Cost of change: low

## 2026-12-22 The interface spec joins the second PostgreSQL project

- Type: decision
- Phase: phase 28
- What: `e2e/tests/interface.spec.ts` is added to the `testMatch` list of the second `postgresql` project in `e2e/playwright.config.ts`.
- Why: Otherwise the run does not pick it up.
- Cost of change: low

## 2026-12-22 Clicking a module's menu entry opens its main page

- Type: assumption
- Phase: phase 28
- What: The submenu below a module's entry lists only its further pages; the main page is not repeated in it, unlike the mockup.
- Why: The entry itself already leads to the main page, so a second link to it adds nothing. Nobody confirmed it.
- Cost of change: low

## 2026-12-22 A submenu is open only on its module's pages

- Type: assumption
- Phase: phase 28
- What: The submenu is open while the module's main page or one of its pages is shown and closed elsewhere, without a click to fold it open.
- Why: Simplest behaviour that shows where one is; no script needed. Nobody confirmed it.
- Cost of change: low

## 2026-12-22 The Finanzen submenu lists six pages

- Type: assumption
- Phase: phase 28
- What: Konten, Import, Auswertung, Jahresabschluss, Kategorien and Sphären, each shown by its own right; Sphären moves there from the categories header.
- Why: These are all finance pages that were header links. Nobody confirmed it.
- Cost of change: low
- Replaces: 2026-12-20 The statement is opened from the bookings page

## 2026-12-22 The Mitglieder submenu lists Status, Ränge and Felder

- Type: assumption
- Phase: phase 28
- What: They show to accounts that may change members.
- Why: They were header links of the member list. Nobody confirmed it.
- Cost of change: low
- Replaces: 2026-12-20 Statuses, ranks and custom fields have their own pages

## 2026-12-22 The Serienmail submenu lists Einstellungen

- Type: assumption
- Phase: phase 28
- What: It shows to accounts that may send mass mail.
- Why: It was a header link of the mass mail page. Nobody confirmed it.
- Cost of change: low

## 2026-12-22 The system entry E-Mail gets a submenu

- Type: assumption
- Phase: phase 28
- What: It lists Vorlagen and Einstellungen, so the core follows the same rule as modules.
- Why: They were header links of the mail page. Nobody confirmed it.
- Cost of change: low

## 2026-12-22 Failed mails are reached through the warning

- Type: assumption
- Phase: phase 28
- What: The page of failed mails stays reachable from the warning on the mail page and links back to E-Mail instead of the button Alle Mails.
- Why: It is a filtered view, not a page of its own in the menu. Nobody confirmed it.
- Cost of change: low

## 2026-12-22 Page headers keep only actions

- Type: assumption
- Phase: phase 28
- What: Buttons that only lead to another page leave the headers; Buchung anlegen, Umbuchung, Bearbeiten, Erneut senden and the export stay.
- Why: UI-08 and UI-SPEC.md allow only actions in headers. Nobody confirmed it.
- Cost of change: low

## 2026-12-22 The back link leads to a fixed page

- Type: assumption
- Phase: phase 28
- What: It leads where Abbrechen leads, never to the previous page of the browser history.
- Why: Predictable target, works after a reload or from a bookmark. Nobody confirmed it.
- Cost of change: low

## 2026-12-22 Back links of new and edited records

- Type: assumption
- Phase: phase 28
- What: A new record links back to its list; an edit form links back to the record's detail page, named by its title.
- Why: That is the page the form belongs to. Nobody confirmed it.
- Cost of change: low

## 2026-12-22 Menu pages get no back link

- Type: assumption
- Phase: phase 28
- What: Pages reached from a menu (system settings, background work, backup, mail and mass-mail settings, Passwort ändern, Meine Daten) have no back link; every other form and detail page has one.
- Why: The menu already marks where they belong. Nobody confirmed it.
- Cost of change: low

## 2026-12-22 The statement's booking list links back with its filter

- Type: assumption
- Phase: phase 28
- What: The filtered booking list of the statement links back to Auswertung with the chosen period and areas kept.
- Why: The user returns to the same view. Nobody confirmed it.
- Cost of change: low

## 2026-12-22 Back links of import preview, uninstall and compose

- Type: assumption
- Phase: phase 28
- What: The import preview links back to Import, the uninstall page to Module, the compose page of a mass mail to Serienmails.
- Why: These are the pages they are started from. Nobody confirmed it.
- Cost of change: low

## 2026-12-22 The calendar opens on click or focus

- Type: assumption
- Phase: phase 28
- What: It shows in German with weeks from Monday, a pick writes TT.MM.JJJJ, Escape or leaving the field closes it.
- Why: E126; matches the existing field format. Nobody confirmed it.
- Cost of change: low

## 2026-12-22 Typed dates stay as typed

- Type: assumption
- Phase: phase 28
- What: The calendar never rewrites typed text; an impossible date is refused by the server with the existing message.
- Why: E126: flatpickr rewrote input, air-datepicker does not. Nobody confirmed it.
- Cost of change: low

## 2026-12-22 The statement's Von and Bis become TT.MM.JJJJ fields

- Type: assumption
- Phase: phase 28
- What: They get the calendar like every other date field; old links with ISO dates still work and the PDF and table links keep ISO dates.
- Why: One date format in all forms without breaking existing links. Nobody confirmed it.
- Cost of change: low

## 2026-12-22 The example module's second page becomes a submenu entry

- Type: assumption
- Phase: phase 28
- What: Notiz per Mail moves from a link on the module's main page to a submenu entry, showing module authors how a submenu works.
- Why: The example should follow the rule it demonstrates. Nobody confirmed it.
- Cost of change: low

## 2026-12-22 The demo club is reset by a script on the user's server

- Type: change
- Phase: change
- What: Every night a script on the user's server, kept in the repository of the demo module, throws the demo installation away with its volumes, starts it fresh, copies the module in, switches it on and lets a command of the module create the invented club; the application gets nothing for it and phase 32 stays at the two slots (answer to Q22, details in `decisions/demo-reset.md`).
- Why: User chose the script after the three ways were laid out; it needs nothing from the core, the sample dates are always fresh, and a failed reset shows at once. Rejected: the module restores a saved backup or empties and refills the data itself, which would put a function into every installation that overwrites or deletes all its data.
- Cost of change: low

## 2026-12-22 A local working folder vereinshafen-dev, planning stays in each repository

- Type: change
- Phase: change
- What: After phases 27 to 32 are built and before the demo module and the release, the development folders on the user's machine move into one folder `vereinshafen-dev`, which is no repository: the core (its folder keeps the name `vereinshafen`), the homepage and every `module-<name>` lie in it side by side, each with its own repository and its own planning documents. Claude sets it up together with the user, gives the example module planning documents for what it is, and creates the demo module there with its planning. The developer guide gets a chapter on how this layout is meant (phase 32).
- Why: User: the repositories lie beside the core, which "we should perhaps still adapt, so that you can create new modules automatically"; asked whether a central planning forecloses a better solution, the user took planning per repository, and then: the working folder "need not be public, here on my development machine is enough", with "a note in the developer documentation on how it is meant", and "you help me set everything up and also supply the example module and the demo module with planning data". Rejected: a central planning repository (the release would wait for an extension of the wcc plugin, requirements would be separated from their code, modules tied to the core's milestones), a public repository for the folder.
- Cost of change: low

## 2026-12-22 A module is developed from its own folder by a mount, not a link

- Type: change
- Phase: change
- What: Phase 32 gets MOD-28: a module's folder beside the application is mounted into the tools container and into a local installation by a Compose override file from the developer guide, so nothing is copied while developing.
- Why: User: "when developing modules it should also be possible to work with symlinks"; today the folder is cloned or copied into `modules/<id>` for tests and copied into the data volume to try it. A symbolic link to a folder outside the checkout points nowhere inside the containers, a mount does what the link is meant to do.
- Cost of change: low

## 2026-12-22 The demo club is a module of its own, the application gets two slots

- Type: change
- Phase: change
- What: The public demo club the user will host (fixed address, fixed logins including the administrator, an invented club, blocked harmful actions, a nightly reset) is a module outside the application in the public repository `vereinshafen/module-demo`, whose description says at once that it is meant for a demo installation only; milestone 1 gets phase 32 (MOD-26, MOD-27) with the two slots such a module lacks, on the login page and above every page. The module is built as a project of its own after phase 32 and before the release, so gaps it finds in the module interface still reach version 0.1.0.
- Why: User: the aim is only "a demo club (hosted by me)" with "fixed URL, fixed users"; build "a module of its own for the sample club", which brings the data and blocks actions and is "also a test for modules and the API"; it "may well go into a public repo, it should just say directly what it is meant for". A look at the code showed a module can already do the rest (own command, nightly task, refusing core routes, creating administrator and data, no mail delivery). Rejected: sample data as a choice of every setup, a demo mode inside the core, a private repository.
- Cost of change: low

## 2026-12-22 The demo module is built outside the phases of this project

- Type: decision
- Phase: change
- What: Like the example module, the demo module lives in its own repository and is tested there against a checkout of the application; no phase of this project builds it, and this project takes over only what it shows to be missing in the module interface, as changes.
- Why: It is no part of the application or its release; the way of every module outside the application is already set (the example module).
- Cost of change: low

## 2026-12-22 The mass change is one write of the booking service and a bulk action of lists

- Type: decision
- Phase: change
- What: Lists of the core learn a row selection with one bulk action a module defines; finances implement it with `BookingService::changeMany`, which sets category and area on the single part and logs `update` per booking; a target area the account may not book in or an unknown category refuses the whole step.
- Why: Review of the change: UI-SPEC.md and ARCHITECTURE.md had nothing for a selection in lists, and `update` could not set an area; one generic selection keeps other lists free to use it later without building them now.
- Cost of change: medium

## 2026-12-22 Mass change of bookings before the release

- Type: change
- Phase: change
- What: Milestone 1 gets phase 31 (FIN-21 to FIN-23): in the bookings list several bookings, ticked singly, per page or as all hits of the current search and filter, get a category, an area or both in one step.
- Why: User: wants it before the release, "so that I can for example assign a category to many bookings"; the user chose category and area (not only the category, and not also "needs no receipt") and the selection with "all hits".
- Cost of change: low

## 2026-12-22 The mass change leaves out what it cannot set

- Type: decision
- Phase: change
- What: Split bookings, transfers, bookings of a closed year and bookings in areas the account may not change are left out of a mass change and counted in its message; nothing is changed halfway.
- Why: They have no single category and area or are refused for a single change too; skipping with a count is simpler and safer than stopping the whole step or overwriting a split.
- Cost of change: low

## 2026-12-22 The update that drops the user name has its own test

- Type: decision
- Phase: phase 27
- What: A unit test proves that the migration removing the user name keeps the administrator, and one that a restore creates no extra "Verein" or "Bankkonto".
- Why: A mistake there would lose the administrator's account or duplicate data in normal operation.
- Cost of change: low

## 2026-12-22 Finance answers the setup with its own listener

- Type: decision
- Phase: phase 27
- What: The event `SetupCompleted` lives in `src/Setup/`, and finance creates "Bankkonto" in `SetupAccountListener` of its own module.
- Why: The core does not know finance; modules react to core events.
- Cost of change: low

## 2026-12-22 The administrator is shown by e-mail address

- Type: assumption
- Phase: phase 27
- What: Wherever the administrator was shown by user name (dashboard greeting, account menu, "changed by" in change logs), the e-mail address is shown.
- Why: The user name no longer exists (AUTH-01).
- Cost of change: low

## 2026-12-22 One login field "E-Mail-Adresse"

- Type: assumption
- Phase: phase 27
- What: The login page labels its field "E-Mail-Adresse" and its error names the e-mail address, for administrator and members alike.
- Why: The administrator logs in with the e-mail address like members (AUTH-01).
- Cost of change: low

## 2026-12-22 The hosting update page asks for the e-mail address

- Type: assumption
- Phase: phase 27
- What: The shared-hosting update page asks for e-mail address and password and no longer accepts the old user name, even before the migration ran.
- Why: One way to name the administrator keeps the lookup simple.
- Cost of change: low

## 2026-12-22 The setup asks for club name, e-mail address and password

- Type: assumption
- Phase: phase 27
- What: The setup page asks only for "Name des Vereins", "E-Mail-Adresse", "Passwort" and "Passwort wiederholen"; the password rules stay (at least 12 characters).
- Why: OPS-02 drops the user name and nothing else.
- Cost of change: low

## 2026-12-22 The update removes the administrator's user name

- Type: assumption
- Phase: phase 27
- What: On an existing installation the update removes the user name; the administrator stays logged in and logs in with the e-mail address, the old user name fails like any wrong login.
- Why: Success criterion 2 of phase 27.
- Cost of change: medium

## 2026-12-22 Old backups restore without the user name

- Type: assumption
- Phase: phase 27
- What: A backup made before phase 27 restores as before and its stored user name is dropped.
- Why: Backups must stay usable across versions.
- Cost of change: medium

## 2026-12-22 The setup's area and account show on the dashboard

- Type: assumption
- Phase: phase 27
- What: Right after the setup the balance box of the dashboard shows "Bankkonto" (Verein, 0,00 €).
- Why: The account exists, so the box lists it like any account.
- Cost of change: low

## 2026-12-22 The setup creates administrator, area and account together

- Type: assumption
- Phase: phase 27
- What: Administrator, area "Verein" and account "Bankkonto" are created in one transaction or not at all.
- Why: A failed setup must not leave half its data behind.
- Cost of change: low

## 2026-12-22 Mails to the administrator carry no name

- Type: assumption
- Phase: phase 27
- What: Mails to the administrator carry only the address, without a display name.
- Why: The user name was the only name the administrator had.
- Cost of change: low

## 2026-12-22 Starter area and account are ordinary records

- Type: assumption
- Phase: phase 27
- What: "Verein" and "Bankkonto" are stored as ordinary German names and can be renamed like any other (the area also archived); the account opens with 0 on 1 January of the setup year.
- Why: Same as the starter categories.
- Cost of change: low

## 2026-12-22 The README links to the guides instead of repeating their steps

- Type: assumption
- Phase: phase 26
- What: The README introduces Vereinshafen for clubs, lists only what it does today, names the Docker and the webspace way in a few sentences each with links to their sections of the operation guide (published and in the repository), and leaves setup and checks to the developer guide, which gains the README's clone, Docker Desktop and Git Bash notes.
- Why: A half command list in the README would drift from the operation guide and could leave out needed settings.
- Cost of change: low

## 2026-12-22 The restore without processes is proven by a unit test

- Type: decision
- Phase: phase B2
- What: The browser-built assets after a restore without `proc_open` are checked by a unit case of HOST-14 in a PHP with `proc_open` disabled, not by the hosting end-to-end run.
- Why: The end-to-end run would first have to install a copied module with a stylesheet before the backup, which costs far more than the unit run.
- Cost of change: low

## 2026-12-22 The restore page reuses the module-run controller

- Type: decision
- Phase: phase B2
- What: While a run request is due, the restore page uses the existing module-run Stimulus controller, and `BackupReader::forArchive()` takes an optional `$ended` parameter instead of a new method.
- Why: Simplest reuse of what switching modules without processes already does; existing calls keep working.
- Cost of change: low

## 2026-12-22 The restore builds module assets through the browser without processes

- Type: decision
- Phase: phase B2
- What: The restore ends with an `assets` step that compiles the assets of the restored modules through `ModuleProcess::compileAssets` in a process of its own; where `proc_open` is missing, the restore page lets the browser run that compile in a request of its own (`/system/modules/run/{token}`), as switching a module on does, and a failure there ends the restore normally without a message.
- Why: Without it a restored module has no stylesheet until the next module change on a web space, and a second kernel in the running process would collide.
- Cost of change: low
- Replaces: 2026-12-21 The restore compiles the assets of restored modules

## 2026-12-22 Switching modules checks the set as the next start runs it

- Type: assumption
- Phase: phase B2
- What: When another module's changed folder waits to be taken over, switching a module off or marking a failed switch-on faulty checks the remaining set with the waiting module treated as missing, exactly as the next start runs it; if that set still fails, switching off still goes through and a failed switch-on is still marked faulty with both messages.
- Why: The backlog item names the ignored start check; switching off stays the way out of a misbehaving module.
- Cost of change: low

## 2026-12-22 A restore page shows "läuft" while the browser builds the assets

- Type: assumption
- Phase: phase B2
- What: On a web space without PHP processes the restore page stays at "läuft" a few seconds longer while the stylesheets are built, and the restore by server command or with processes stays as it is.
- Why: The browser request is the only way to compile there, as for switching modules.
- Cost of change: low

## 2026-12-22 The login heading names the club without placeholder marks

- Type: assumption
- Phase: phase F4
- What: The login heading reads "<club name> anmelden" and, without a club name, "Anmelden"; only the login page passed the placeholder wrongly.
- Why: Feedback on UI-01 showed "%Testverein% anmelden"; every other template passes its placeholders correctly.
- Cost of change: low

## 2026-12-22 Five further widgets before the first release

- Type: change
- Phase: feedback
- What: Phase 30 adds the widgets latest bookings, income and expenses of the year, failed mails, waiting mails and open invitations, all outside the default sets (FIN-19, FIN-20, MAIL-09, MAIL-10, IAM-15).
- Why: The user asked for proposals of widgets for the current modules and chose these five; diverging balances, last import and latest member changes were not chosen.
- Cost of change: low

## 2026-12-22 Form and detail pages link back

- Type: change
- Phase: feedback
- What: Every form and detail page shows a link back to the page it belongs to above the title, and "Abbrechen" stays (UI-10, phase 28).
- Why: The user missed a back button on "Buchung bearbeiten" and chose the link on all pages over a more visible "Abbrechen".
- Cost of change: low

## 2026-12-22 The administrator has no user name

- Type: change
- Phase: feedback
- What: The setup asks for no user name and the administrator logs in with the e-mail address only; an existing installation keeps its administrator and loses the user name by a migration (AUTH-01, OPS-02, phase 27).
- Why: The user said the administrator has no user name but only an e-mail address, like all other users.
- Cost of change: high
- Replaces: 2026-12-19 Login accepts the user name or the e-mail address

## 2026-12-22 The setup leaves an area and an account

- Type: change
- Phase: feedback
- What: After the setup the area "Verein" and the bank account "Bankkonto" (0 €, opening date 1 January of the current year) exist and can be changed (OPS-09, phase 27).
- Why: The user wants an area and an account to be there by default after the setup; names, balance and date were proposed and confirmed.
- Cost of change: low

## 2026-12-22 Pages of a module are a submenu on the left

- Type: change
- Phase: feedback
- What: The further pages of a module are a submenu under its menu entry as in the mockup, and page headers hold only actions (UI-07, phase 28).
- Why: The user found the buttons in the page header ugly and the way back from a subpage hard to see, and chose the submenu over tabs.
- Cost of change: medium
- Replaces: 2026-12-20 Finances are one menu entry

## 2026-12-22 Date fields offer a calendar

- Type: change
- Phase: feedback
- What: Every date field offers a calendar to pick from and still takes a typed date (UI-08, phase 28).
- Why: The user asked for a calendar widget at date fields.
- Cost of change: low

## 2026-12-22 The dashboard is made of widgets every account arranges; the import card goes

- Type: change
- Phase: feedback
- What: A module brings any number of dashboard widgets and a default set; every account adds, removes and reorders widgets for itself, before the first release; the import card leaves the dashboard and the last import is named on the bookings page (UI-09, IMP-13, phase 29).
- Why: The user wants a fitting dashboard for every use, for example a treasurer with finances on top and a secretary with everything about e-mail, and said the import card is not needed on the dashboard.
- Cost of change: medium

## 2026-12-22 Dashboard widgets replace the dashboard slots

- Type: decision
- Phase: feedback
- What: Cards and boxes come from services implementing `DashboardWidgetInterface` as ARCHITECTURE.md describes it, and the slots `core.dashboard` and `core.dashboard.boxes` are removed in phase 29.
- Why: A widget needs a stable key, a name for the selection and a mark for the default set, which a slot contribution does not have, and no version is released yet that a module could rely on.
- Cost of change: medium
- Replaces: 2026-12-20 The dashboard has a second slot for the larger boxes
- Replaces: 2026-12-20 The order on the dashboard comes from the priority of the service tag

## 2026-12-22 The README addresses clubs, not developers

- Type: change
- Phase: feedback
- What: The README of the application is written for someone who wants to use Vereinshafen or set it up for their club and only leads developers to the developer guide, where setup and check commands stand (REL-11, phase 26).
- Why: At the manual check F1-04 the user found the README aimed more at developers than at someone who wants to use Vereinshafen or set it up for their club, and chose the README for clubs over keeping both parts in it.
- Cost of change: low

## 2026-12-22 The take-over test's web server child runs with variables_order=EGPCS

- Type: decision
- Phase: phase 11
- What: The `php -S` child of the MOD-20 take-over test is started with `-d variables_order=EGPCS`; ci.yml keeps setup-php's production php.ini.
- Why: Under `GPCS` a cli-server request does not see the job's environment variables (E125), so the test answered 500 only in CI.
- Cost of change: low

## 2026-12-22 The release build writes the tag's version into Version::CURRENT

- Type: decision
- Phase: phase 11
- What: A Docker build argument `VERSION` replaces `Version::CURRENT` before the cache warmup in the release build; the repository keeps `0.1.0-dev`.
- Why: The version comes from the tag, as in the example module's release workflow, without a commit per release.
- Cost of change: low

## 2026-12-22 Image tags and archive name carry the version without the v

- Type: decision
- Phase: phase 11
- What: Tag `v0.1.0` publishes `ghcr.io/vereinshafen/vereinshafen:0.1.0` and `vereinshafen-0.1.0.zip`, plus `latest` for a release tag that is no pre-release.
- Why: SPEC's `docker pull ...:<version>` names the version, and this is the usual semver tagging of metadata-action.
- Cost of change: medium

## 2026-12-22 A build stage archive-export holds only the release archive

- Type: decision
- Phase: phase 11
- What: A `FROM scratch` stage `archive-export` holds only the ZIP, so the release workflow exports it with `type=local`; the targets `app`, `archive` and `hosting` stay as they are.
- Why: The export then contains the archive alone and the end-to-end hosting build is untouched.
- Cost of change: low

## 2026-12-22 release.yml checks an anonymous pull after publishing

- Type: decision
- Phase: phase 11
- What: release.yml builds the archive, pushes the image, creates the GitHub release with notes from the tag, then pulls the image anonymously and fails with the instruction to make the package public once if that is refused.
- Why: A new ghcr package may start private and GitHub has no API to change its visibility; SPEC's done criterion is an anonymous pull.
- Cost of change: low

## 2026-12-22 release.yml has a trial run that publishes nothing

- Type: decision
- Phase: phase 11
- What: A `workflow_dispatch` run of release.yml builds image and archive and uploads the archive as a workflow artifact, without login, push or release; it is available once the workflow is on `main`.
- Why: It proves the builds before the first tag; a locally built archive with a lower `VERSION` also serves the update check on the hosting.
- Cost of change: low

## 2026-12-22 The phone check crawls the pages at 360 px

- Type: decision
- Phase: phase 11
- What: UI-02 is tested by visiting one page per path pattern (at most 120) as administrator, member and logged out at 360 px width, failing when the page scrolls sideways (`scrollWidth > clientWidth`); a table scrolling inside its own box passes.
- Why: It is the cheapest test that covers every page, and UI-SPEC sets 360 px as the phone width.
- Cost of change: low

## 2026-12-22 The homepage change waits for the first release to be pushed

- Type: decision
- Phase: phase 11
- What: The homepage links to guides and download are committed in the Pages repository (`../vereinshafen.github.io`) and not pushed; pushing them is a step of Release, taken only after `gh release view v0.1.0` lists the archive. No phase pushes them.
- Why: The homepage must never offer a download that does not exist (REL-09).
- Cost of change: low

## 2026-12-22 The Hetzner check guide lives only in the manual checks

- Type: decision
- Phase: phase 11
- What: The step-by-step guide for HOST-11 on Hetzner Webhosting is written as a manual check; the public operation guide stays hoster-neutral.
- Why: The Hetzner details are partly unconfirmed and specific to the user's account.
- Cost of change: low

## 2026-12-21 Uninstall action hidden by required module names

- Type: decision
- Phase: phase 25
- What: The module page hides "Deinstallieren" for a module whose name another listed module requires, comparing names because the status carries names, not ids; the manager refuses such an uninstall by id anyway.
- Why: The page status has no ids of required modules.
- Cost of change: low

## 2026-12-21 Core module ids for the upload check come from core-modules

- Type: decision
- Phase: phase 25
- What: An upload reads the core module ids and packages from the project's `core-modules/` folders (folder name is the id) plus the state entries of those packages.
- Why: The delivered folder is empty in the test kernel and cannot be the source.
- Cost of change: low

## 2026-12-21 The unpacked-size limit of an upload is enforced while copying

- Type: decision
- Phase: phase 25
- What: The 200 MB limit of an uploaded archive is checked while its files are unpacked, not only against the sizes the archive declares.
- Why: Declared sizes in a crafted archive can lie.
- Cost of change: low

## 2026-12-21 Upload refusals are German messages with their own exception

- Type: decision
- Phase: phase 25
- What: Refusals of a module upload are German translation keys (`module.upload.refused.*`) carried by a new `ModuleUploadRefusedException`.
- Why: HOST-15 asks for a message that says why, read by the person uploading, unlike the English fault messages of the start check.
- Cost of change: low

## 2026-12-21 Replaced and uninstalled module folders are renamed away before deletion

- Type: decision
- Phase: phase 25
- What: Each folder of a package being replaced or uninstalled is renamed to `<data dir>/run/removed-<random>` first and deleted afterwards.
- Why: A half-deleted folder never stays in the modules directory.
- Cost of change: low

## 2026-12-21 Uninstall removes the modules.json entry last

- Type: decision
- Phase: phase 25
- What: Uninstalling deletes the database rows first, then the folders, and removes the `modules.json` entry last.
- Why: An interrupted uninstall still lists the module, so the page can run it again.
- Cost of change: low

## 2026-12-21 Module upload documented as operation without a command line

- Type: decision
- Phase: phase 25
- What: Uploading a module becomes one more case of the DOC-07 test, with the operator guide section "Ein Modul hochladen"; the developer handbook covers upload and uninstall in `docs/dev/module-repository.md`.
- Why: Both places already hold the neighbouring topics.
- Cost of change: low

## 2026-12-21 Uploaded modules that do not fit this version are refused

- Type: assumption
- Phase: phase 25
- What: An uploaded module whose stated Vereinshafen versions do not fit this version is refused with the reason, so a running module is never replaced by one that cannot run.
- Why: HOST-15 names only "no usable module"; one that cannot run counts as unusable.
- Cost of change: low

## 2026-12-21 An upload never replaces a module of another package

- Type: assumption
- Phase: phase 25
- What: An archive whose module has the id of another installed module from a different package is refused with a message and changes nothing.
- Why: Replacing a foreign module by id would silently swap code and data owner.
- Cost of change: low

## 2026-12-21 Mac leftovers in a module ZIP are ignored

- Type: assumption
- Phase: phase 25
- What: The folder `__MACOSX/` and similar leftovers macOS adds to a ZIP are ignored when a module is uploaded.
- Why: A ZIP made on a Mac should be accepted.
- Cost of change: low

## 2026-12-21 Module archives have a size and entry limit

- Type: assumption
- Phase: phase 25
- What: An archive that unpacks to more than 200 MB or has more than 20,000 entries is refused with a message.
- Why: A crafted archive must not fill the disk.
- Cost of change: low

## 2026-12-21 An upload may install an older module version

- Type: assumption
- Phase: phase 25
- What: An upload may replace a module with an older version, as copying a folder may; migrations are not undone and the operator guide says so.
- Why: Same rule as replacing the folder by hand.
- Cost of change: low

## 2026-12-21 Messages after a module upload

- Type: assumption
- Phase: phase 25
- What: After an upload the module page says "hochgeladen, ausgeschaltet" for a new module and "ersetzt" for a replaced one, which then shows "Wird übernommen" until it runs again.
- Why: The user sees at once what the upload did.
- Cost of change: low

## 2026-12-21 Which modules can be uninstalled

- Type: assumption
- Phase: phase 25
- What: "Deinstallieren" is offered for switched-off, faulty (also a failed take-over) and missing modules, not for switched-on, paused or being-taken-over ones, nor for one another installed module requires.
- Why: Only a module that does not run can lose its data safely.
- Cost of change: low

## 2026-12-21 Uninstall also removes stored files and task runs

- Type: assumption
- Phase: phase 25
- What: Uninstalling also deletes the files the module stored through the core's file storage (except files attached to a mail in the mail log) and its record of scheduled task runs; mail log entries and backups stay.
- Why: A reinstalled module must really start empty.
- Cost of change: low

## 2026-12-21 The uninstall confirmation lists what goes

- Type: assumption
- Phase: phase 25
- What: The confirmation page lists the module's tables by name and counts its granted rights, adapted mail templates, settings and stored files, plus its folder.
- Why: The user decides about an irreversible deletion knowing its extent.
- Cost of change: low

## 2026-12-21 Upload and uninstall only on the module page

- Type: assumption
- Phase: phase 25
- What: There is no server command to upload or uninstall a module; both are on the module page only, also in safe mode.
- Why: The requirements name the module page only.
- Cost of change: low

## 2026-12-21 A restore forgets the stored module fingerprints

- Type: decision
- Phase: phase 24
- What: The last step of a restore empties the stored folder fingerprints (`seen` in `modules.json`), so the next look stores new ones instead of starting a take-over.
- Why: The restore gives the module folders new file times, so every switched-on module looked changed and was taken over (OPS_06).
- Cost of change: low

## 2026-12-21 A module being taken over cannot be switched

- Type: decision
- Phase: phase 24
- What: The module page shows no active switch for a module in the take-over queue, and `ModuleManager::enable()`/`disable()` change nothing for it (the page shows the existing "switching failed" message).
- Why: A switch-on would run its trial and migrations alongside the running take-over.
- Cost of change: low

## 2026-12-21 The Compose services run with an init process

- Type: decision
- Phase: phase 24
- What: The shared `x-installation` block of `compose.yaml` sets `init: true`, so `app`, `cron` and the end-to-end overlays collect finished child processes.
- Why: `frankenphp` as PID 1 never collects foreign children, so every take-over process would stay a zombie until the container restarts (E122).
- Cost of change: low

## 2026-12-21 A take-over process is started through a backgrounding shell with its settings passed

- Type: decision
- Phase: phase 24
- What: The take-over process starts via `setsid sh -c '… &'` with all output to /dev/null and `APP_ENV`, `APP_DEBUG`, `VEREINSHAFEN_DATA_DIR` and `DATABASE_URL` passed explicitly, never via Symfony Process `start()`; the starting web request first clears the module folder's PHP files from OPcache.
- Why: Process `start()` kills the child at the end of the request, the child does not inherit request-only settings (FPM `clear_env`), and a command-line child cannot clear the web OPcache (E122-E124).
- Cost of change: low

## 2026-12-21 The take-over process runs one kernel per step

- Type: decision
- Phase: phase 24
- What: `bin/module-takeover` runs each step of the take-over in a fresh blocking child PHP, like the step-by-step path without processes.
- Why: Each step must see the module's new classes without the old ones loaded in the same process.
- Cost of change: low

## 2026-12-21 One take-over run at a time, listed in run/takeover-modules.json

- Type: decision
- Phase: phase 24
- What: The step run "takeover" handles all modules listed in `<data dir>/run/takeover-modules.json`; the kernel holds every listed module, and a module found held during a run is added to the list.
- Why: One run avoids two take-overs migrating at once and keeps the front door's check to one run file.
- Cost of change: low

## 2026-12-21 Without processes a busy take-over run does not redirect

- Type: decision
- Phase: phase 24
- What: Where no process can be started, a request that finds the take-over run busy or finished is answered normally instead of redirected.
- Why: Redirecting while another request holds the 60-second lease would loop.
- Cost of change: low

## 2026-12-21 A failed take-over keeps the module switched on but faulty

- Type: decision
- Phase: phase 24
- What: A failed take-over marks the module switched on, faulty and not running, so it is retried; a failure when switching on by hand still switches it off (MOD-05).
- Why: The module should run again by itself once a fixed copy is in place.
- Cost of change: low
- Replaces: 2026-12-20 Taking over a version that does not fit switches the module off

## 2026-12-21 A faulty module's folder is checked at most every 5 seconds

- Type: decision
- Phase: phase 24
- What: The check whether a failed module's folder changed runs at most every 5 seconds, in one request at a time, through a lock file in run/.
- Why: The digest check is expensive for large modules (E121) and must not run on every request.
- Cost of change: low

## 2026-12-21 The failure mail goes out once per version

- Type: decision
- Phase: phase 24
- What: `modules.json` gets the optional key `notified` (the version a failure mail went out for, empty by default); the mail is fixed German text from the translations, sent to the administrator, and none goes out without one.
- Why: One mail per broken version is enough, existing files stay valid, and the list of editable mail templates stays unchanged.
- Cost of change: low

## 2026-12-21 The module page shows "Wird übernommen"

- Type: decision
- Phase: phase 24
- What: A module being taken over is shown with the state "Wird übernommen".
- Why: Otherwise it would show as "Eingeschaltet" while not running, or as "Fehlt".
- Cost of change: low

## 2026-12-21 The update treats only a changed running module as a take-over

- Type: decision
- Phase: phase 24
- What: In `vereinshafen:update` and the update in the browser, only a switched-on module whose folder changed in that update fails as a take-over (stays on but faulty, retried, mailed); every other failure switches the module off as before.
- Why: That is the case MOD-20 to MOD-24 describe; the rest keeps MOD-05.
- Cost of change: low

## 2026-12-21 The example module's release workflow sets the version from the tag

- Type: decision
- Phase: phase 24
- What: The release workflow of the example repository writes the tag's version into `composer.json` and `ExampleModule::version()` of the archive, no longer refuses a differing tag, and gives only the rewritten files the build time; the repository keeps 1.0.0.
- Why: The release must carry the tag's version without a commit per release.
- Cost of change: low

## 2026-12-21 The idea names the upload of a module as part of the first version

- Type: change
- Phase: feedback
- What: IDEA.md no longer lists uploading a module as an archive under "Not in the first version".
- Why: The user asked to plan the installation from an uploaded ZIP now.
- Cost of change: low

## 2026-12-21 Q21: a module is uninstalled with its data and its files, before the release

- Type: change
- Phase: feedback
- What: The module page gets "Deinstallieren" for a switched-off module: after a confirmation its tables, what the core keeps for it and its folder are deleted; existing backups stay untouched (MOD-25, phase 25).
- Why: The user wants a module to be removable cleanly so that it can be installed afresh, chose "before the release, with the upload" and "data and files".
- Cost of change: low
- Replaces: 2026-12-19 No command uninstalls a module or deletes its data yet

## 2026-12-21 Modules are uploaded as a ZIP on the module page, by everybody with the module right

- Type: change
- Phase: feedback
- What: Uploading a module as an archive moves from "Later" into milestone 1 (HOST-12, HOST-15, phase 25); whoever holds "Module und Schalter verwalten" may upload, not only the administrator.
- Why: The user asked to plan the installation from an uploaded ZIP right away and chose "everybody with the module right" against the recommendation, knowing that the right then lets its holder bring own code onto the server.
- Cost of change: low

## 2026-12-21 A take-over shows no update notice

- Type: change
- Phase: feedback
- What: While a module is taken over nobody sees a notice; the module does not run for that time and everything else answers as usual.
- Why: The user: "Den Update Hinweis braucht es nicht". This changes point 4 of the decision file of Q20.
- Cost of change: low

## 2026-12-21 No file list and no lock for an upload; a failed take-over is tried again

- Type: change
- Phase: feedback
- What: Nothing checks whether the copy of a module has finished: there is no list of files with checksums and no mark in `composer.json`. A take-over that fails leaves the module held and faulty and is tried again by itself as soon as the folder has changed; the mail goes out once per version, at the first failure.
- Why: The user rejected the mark in `composer.json` ("das ist Mist") and sees no need for a lock for an upload; asked what should happen after a failure in the middle of an upload, the user chose "try again by itself". This changes points 3 and 5 of the decision file of Q20.
- Cost of change: low

## 2026-12-21 The take-over of a module runs as a step run of its own that any request advances

- Type: decision
- Phase: feedback
- What: A run file in the data directory marks a take-over in progress; a process of its own does it, and without `proc_open` GET requests (each then redirected to itself) and the cron address advance it by one step, with no notice for anybody; a module is also held when the version in its `composer.json` differs from the stored one; a manifest class must be self-contained (E121).
- Why: The lock of `modules.json` lasts one request and the user wants no update notice, so the take-over needs a run of its own that works beside the running application; the version in `composer.json` closes the time until the manifest file of a copy arrives.
- Cost of change: medium

## 2026-12-21 Q20: a replaced module folder is taken over by itself

- Type: change
- Phase: feedback
- What: On every request the application compares the version a running module reports with the one taken over last, holds the module at once when they differ or it cannot be loaded, and takes the new folder over by itself at once (start check, migrations, assets); a failure leaves it not running, marks it faulty and mails the administrator; the button "Übernehmen" and the advice to rename a folder go away; modules get no install function of their own; switching off keeps the data (MOD-20 to MOD-24, phase 24, before the release).
- Why: The user rejects any state in which new code runs against old tables and wants it to work without knowing a button, as in WordPress; the mail is the user's addition because nobody watches the take-over. Rejected: the click, taking over only on the module page, a hint on every page, comparing all files on every request, a waiting time as the sign of a finished copy, dropping the tables on switching off.
- Cost of change: medium
- Replaces: A changed folder of a switched-on module is taken over by a click; A switched-on module pauses when its remembered folder is gone; Changing to a second copy needs no button of its own; A waiting broken module does not make another one faulty; Switching off beside a waiting broken folder stays as it is

## 2026-12-21 Dark mode text on the homepage reaches a contrast of 4.5:1

- Type: decision
- Phase: phase 23
- What: Every text colour in dark mode reaches a contrast of at least 4.5:1 against its background.
- Why: It makes "readable" in REL-10 measurable.
- Cost of change: low

## 2026-12-21 The documentation names the homepage modes in at most one sentence

- Type: decision
- Phase: phase 23
- What: Phase 23 changes at most one sentence in docs/dev/index.md, because the homepage is not part of the documentation site.
- Why: The homepage has its own README in the Pages repository.
- Cost of change: low

## 2026-12-21 The homepage follows the device and hides the switch without JavaScript

- Type: assumption
- Phase: phase 23
- What: The homepage is light or dark by the device setting through CSS alone; without JavaScript the switch is not shown.
- Why: It is the default the user chose and works without the script.
- Cost of change: low

## 2026-12-21 The homepage switch flips between light and dark only

- Type: assumption
- Phase: phase 23
- What: A round sun/moon button at the top right of the blue header flips light and dark; there is no third "follow device" setting.
- Why: It matches the switch in the application.
- Cost of change: low

## 2026-12-21 The homepage remembers the choice in the browser

- Type: assumption
- Phase: phase 23
- What: The choice is kept in localStorage under `vereinshafen-theme` and shown at load without a flash; until a choice is made the page follows live device changes.
- Why: A static page has no other place to keep it.
- Cost of change: low

## 2026-12-21 The homepage 404 page gets light, dark and the switch too

- Type: assumption
- Phase: phase 23
- What: The 404 page uses the same styles, script and switch as the homepage.
- Why: It shares the stylesheet and would look broken otherwise.
- Cost of change: low

## 2026-12-21 The homepage dark colours stay close to the application

- Type: assumption
- Phase: phase 23
- What: Dark mode uses a dark blue-grey background and light text, keeps the blue header with the white logo, and lightens links, headings and the note box.
- Why: The homepage and the application should look related.
- Cost of change: low

## 2026-12-21 The homepage gets a light and a dark version with a switch

- Type: change
- Phase: feedback
- What: The homepage follows the light or dark setting of the device and gets a switch that remembers the choice (REL-10), built in phase 23 before the release; for the switch the homepage may carry one small script of its own.
- Why: The user wished for a dark and a light version when looking at the homepage and chose "device plus switch" and "before the release".
- Cost of change: low

## 2026-12-21 The screenshot installation publishes no port

- Type: decision
- Phase: phase 22
- What: `e2e/compose.screenshots.yaml` removes the published port of `app` for the project `vereinshafen-screenshots`, and `e2e/screenshots.sh` runs Playwright as the host user and unpacks the module ZIP with Python, since `unzip` is not on the machine.
- Why: Otherwise it collides on port 8080 with a local installation, and its output would belong to root.
- Cost of change: low

## 2026-12-21 Templates reach mapped assets through the Twig function mapped_asset

- Type: decision
- Phase: phase 22
- What: A Twig function `mapped_asset(path)` in the existing module styles extension returns AssetMapper's public path of an asset and fails for an unknown path; symfony/asset is not installed.
- Why: No new dependency, and the name cannot clash with `asset()` if symfony/asset is added later.
- Cost of change: low

## 2026-12-21 The logo file in the code is the single source of all pictures

- Type: decision
- Phase: phase 22
- What: `assets/images/logo.svg` is an unchanged copy of the approved drawing; every other picture is generated from it, and the tab icon keeps it unchanged with the chimney.
- Why: One source is the simplest and keeps all pictures alike.
- Cost of change: low

## 2026-12-21 Branding pictures are made by one command in the Playwright image

- Type: decision
- Phase: phase 22
- What: `sh e2e/branding.sh` renders the banners, the profile picture (512x512), the link preview (1280x640), the apple-touch icon and `favicon.ico` in the Playwright image (E120); they are committed under `.github/branding/` and `public/`.
- Why: No new tool, and the files stay out of the release archive and the Docker image.
- Cost of change: low

## 2026-12-21 The README banner has a light and a dark version

- Type: decision
- Phase: phase 22
- What: The READMEs show the banner through `<picture>` with a light and a dark source.
- Why: It reads well in GitHub's dark mode.
- Cost of change: low

## 2026-12-21 The browser tab gets an SVG icon with ICO and apple-touch fallbacks

- Type: decision
- Phase: phase 22
- What: Pages link an SVG icon, `/favicon.ico` and an apple-touch icon; the plain-PHP installer pages link none and rely on the browser fetching `/favicon.ico`.
- Why: Safari before 26 shows no SVG icons.
- Cost of change: low

## 2026-12-21 The core README shows the release badge before the first release

- Type: decision
- Phase: phase 22
- What: The newest-release badge is in the core README now, although it reads "no releases" until the first version.
- Why: REL-06 asks for the badges in this phase.
- Cost of change: low

## 2026-12-21 Screenshots come from a separate Compose project with made-up data

- Type: decision
- Phase: phase 22
- What: `sh e2e/screenshots.sh` starts its own Compose project `vereinshafen-screenshots` with made-up data and the example module from its newest release, outside `run.sh` and the end-to-end suite, and takes the dashboard, members, bookings and the example module's page.
- Why: REL-06 wants a command that remakes the screenshots without touching the end-to-end run or a local installation.
- Cost of change: low

## 2026-12-21 The homepage gets the logo and icons but no link preview tags

- Type: decision
- Phase: phase 22
- What: `index.html` and `404.html` of the homepage show the logo in the header, and the icon files lie at its root; no link-preview meta tags.
- Why: REL-07 promises only the logo.
- Cost of change: low

## 2026-12-21 The documentation's tab icon is added only in the build

- Type: decision
- Phase: phase 22
- What: The documentation shows the logo through `themeConfig.logo` and adds its tab icon only through `transformHead` with `siteConfig.site.base` (E119), so `vitepress dev` shows none.
- Why: A plain `head` link breaks under the base /docs/.
- Cost of change: low

## 2026-12-21 The user uploads the profile picture and the link preview by hand

- Type: decision
- Phase: phase 22
- What: The organisation's profile picture and the repositories' link previews are uploaded by the user in GitHub's settings, as the developer guide describes.
- Why: GitHub offers no API for either.
- Cost of change: low

## 2026-12-21 Q19: The homepage links to guides and download go public with the release

- Type: change
- Phase: change
- What: The homepage commit prepared for the release carries the links to the guides at `/docs/` and to the download of the newest release, without the note that no version exists, and goes public with the release (REL-09).
- Why: The user followed the recommendation of phase 21, which left the links out because nothing is released yet.
- Cost of change: low
- Replaces: 2026-12-21 Until the first release the homepage links only to GitHub

## 2026-12-21 The logo is a white anchor under a roof with a chimney in a harbour blue circle

- Type: change
- Phase: change
- What: The logo is the drawing in `.project/mockups/logo.svg`: a white anchor under a roof with a small chimney on its right side, in a circle of the primary colour `#0f5e9c`; phase 22 takes it over unchanged, derives banner and word mark ("Vereinshafen", "Klar Schiff im Verein") from it, and may widen or drop the chimney only in the browser tab symbol, where it is too small to read.
- Why: The user chose draft C of three, asked for "a small chimney on the roof" and confirmed the result with "fits like this".
- Cost of change: low

## 2026-12-21 Logo, banner, screenshots and badges come before the first release

- Type: change
- Phase: change
- What: Phase 22, after phase 21 and before phase 11, brings a logo and a banner (an anchor with a roof above it), puts them into the application, the homepage, the documentation, the READMEs and the organisation's profile, and extends the READMEs of the application and the example module with screenshots and badges (REL-06, REL-07, REL-08, UI-06).
- Why: The user asked for logo, banner, screenshots and badges, chose a phase of its own before the release and all three places of use, and said: "an anchor with a roof above it fits".
- Cost of change: low

## 2026-12-21 Q17: The homepage is published right away

- Type: change
- Phase: change
- What: The homepage is plain HTML and CSS without a build step, committed and pushed on `main` of `vereinshafen/vereinshafen.github.io`, and public from phase 21 on, before the first release; until then it says that no version can be downloaded yet.
- Why: The user chose "publish now" over keeping it local or making the repository private until the release.
- Cost of change: low
- Replaces: 2026-12-21 The homepage is plain static pages and goes public with the release

## 2026-12-21 The core modules are named vereinshafen/module-<id>

- Type: decision
- Phase: phase 21
- What: The four core module packages become `vereinshafen/module-<id>`, including `vereinshafen/module-mass_mail`.
- Why: REL-05 names this pattern and E118 confirms the underscore is a valid name.
- Cost of change: medium

## 2026-12-21 The example module's archive keeps the name vereinshafen-example-X.Y.Z.zip

- Type: decision
- Phase: phase 21
- What: The archive of the example module is not renamed.
- Why: It names the product, not the organisation, and the guides already use it.
- Cost of change: low

## 2026-12-21 The documentation base /docs/ is set only in the publishing build

- Type: decision
- Phase: phase 21
- What: `--base /docs/` is passed on the build command line in `pages.yml`, never in `config.mts`.
- Why: Local dev, CI and the dead-link test stay unchanged (E117).
- Cost of change: low

## 2026-12-21 pages.yml replaces only docs/ of the Pages repository and pushes only changes

- Type: decision
- Phase: phase 21
- What: The publishing workflow replaces the folder `docs/` of the Pages repository, commits and pushes only when something changed, with `contents: read` and a non-cancelling concurrency group.
- Why: The homepage outside `docs/` is kept by hand, and a release that changes nothing makes no commit.
- Cost of change: low

## 2026-12-21 pages.yml is checked without actionlint until the release

- Type: decision
- Phase: phase 21
- What: The publishing workflow is checked by a YAML parse and one local build with the base; it first runs at the release.
- Why: actionlint is not installed and the workflow cannot run before a version tag.
- Cost of change: low

## 2026-12-21 The homepage has its own 404 page and no Jekyll

- Type: decision
- Phase: phase 21
- What: The homepage has a root `404.html`, `.nojekyll`, the AGPL-3.0 LICENSE and a README saying `docs/` is written only by the release.
- Why: GitHub Pages serves only the root 404 page and Jekyll would hide or render files (E116, E117).
- Cost of change: low
- Replaces: 2026-12-21 The homepage links relatively and has its own 404 page

## 2026-12-21 A module renamed with the same id is removed before the new version

- Type: decision
- Phase: phase 21
- What: The developer handbook says a module renamed under the same id is removed before the renamed version is copied in.
- Why: An installation rejects a copied module whose id is already used by another package name (E118).
- Cost of change: low

## 2026-12-21 The homepage is separate from the core; only the documentation comes from it

- Type: change
- Phase: change
- What: The homepage lives in `vereinshafen/vereinshafen.github.io`, apart from the application, for the first release as one plain German page (what Vereinshafen is, for whom, links to the guides, the download and GitHub); the source of the documentation stays in `docs/` of the core, and every release writes the built documentation into the folder `docs/` of the Pages repository, served at `/docs/`.
- Why: The user: "the homepage should be separate from the core; only the documentation (perhaps as a subpage `docs/`) should come through the core", after choosing that the texts of the documentation stay with the code.
- Cost of change: low

## 2026-12-21 Organisation and homepage are a phase of their own

- Type: change
- Phase: change
- What: Phase 21, before phase 11, renames the organisation in code, documentation and example module, builds the homepage and the publication of the documentation (REL-03, REL-04, REL-05).
- Why: The user asked for "the whole thing in an extra phase".
- Cost of change: low

## 2026-12-21 The project lives in the GitHub organisation vereinshafen

- Type: change
- Phase: change
- What: The core is `vereinshafen/vereinshafen`, the example module `vereinshafen/module-example` (every module outside the core gets a repository `module-<name>`), and `vereinshafen/vereinshafen.github.io` publishes documentation and homepage; both existing repositories were transferred from `webcodingcat` on 2026-12-21, and phase 21 renames what code, documentation and the example module still call `webcodingcat`.
- Why: The user expects many modules and created an organisation of its own for the project; nothing was released under the old name yet.
- Cost of change: medium
- Replaces: 2026-12-19 Repository in the GitHub organisation webcodingcat

## 2026-12-21 Composer packages take the vendor vereinshafen

- Type: decision
- Phase: change
- What: The application is the Composer package `vereinshafen/vereinshafen`, a module `vereinshafen/module-<id>`, and the Docker image is `ghcr.io/vereinshafen/vereinshafen`.
- Why: The names follow the organisation and the repository names the user chose; no package or image was published under `webcodingcat`.
- Cost of change: medium

## 2026-12-21 Deploy keys are allowed in the organisation for the publication

- Type: approval
- Phase: change
- What: The user had Claude transfer both repositories, create the Pages repository, switch on deploy keys in the organisation `vereinshafen` and create one write key for `vereinshafen/vereinshafen.github.io`, stored as the Actions secret `PAGES_DEPLOY_KEY` of the core.
- Why: The user: "you do everything, I give you the official permission", and "you switch them on, we take deploy keys".
- Cost of change: low

## 2026-12-21 The second hosting installation is a Compose overlay

- Type: decision
- Phase: phase 20
- What: The end-to-end test of HOST-14 uses `e2e/compose.hosting-second.yaml` with `app2` (alias `zweite.vereinshafen.test`), `web2` and `db2`.
- Why: It keeps the first hosting installation untouched.
- Cost of change: low

## 2026-12-21 An upload on the setup page starts the restore at once

- Type: decision
- Phase: phase 20
- What: `POST /setup/restore/upload` stores the archive and starts the restore at once, then redirects to `/setup/restore`.
- Why: The operator uploaded it to restore it; a second choice would add a step for nothing.
- Cost of change: low

## 2026-12-21 Downloads stream instead of sending a file response

- Type: decision
- Phase: phase 20
- What: The backup download, the list export and the statement export answer through `FileResponse::attachment`, a streamed response with `Content-Disposition: attachment`.
- Why: Symfony's file response fails where the hoster disables `ignore_user_abort`.
- Cost of change: low

## 2026-12-21 Switching modules without processes replays the manager's decisions

- Type: decision
- Phase: phase 20
- What: Without `proc_open`, a module switch is the step run `module-<id>` with one step and a marker file `run/module-switch-marker.json`; each request replays `ModuleManager`'s decisions with the results of finished run requests, and the first call without a result becomes a run token for the browser.
- Why: It keeps `ModuleManager` unchanged and never holds the module state lock across requests.
- Cost of change: low

## 2026-12-21 The setup restore keeps going once started

- Type: decision
- Phase: phase 20
- What: On `/setup`, the restore runs under its own step run `setup-restore`, the command restore drops the setup's marker, and progress and advance of a running setup restore stay allowed after its database step has created the administrator, while start and upload require that no administrator exists; setting up an administrator through the form drops a left-over restore marker.
- Why: A restore must finish once begun, and an abandoned run must not wipe a new setup.
- Cost of change: low

## 2026-12-21 The restored installation test waits for the restored page

- Type: decision
- Phase: phase 20
- What: restored.spec.ts waits for the URL and one row before it opens the booking; the end-to-end run backs up by command after the PostgreSQL prerequisites, restores into a fresh installation by command and runs the project `restored`.
- Why: The spec clicked before the page was ready.
- Cost of change: low

## 2026-12-21 The backup page keeps the running archive in a file of its own

- Type: decision
- Phase: phase 20
- What: The browser backup keeps its run state in `run/backup.json` and the path of the archive being written in `run/backup-archive.txt`, removed when the run ends or fails; the browser advances the run through a Stimulus `step_run` controller.
- Why: A step run keeps no data across steps of its own.
- Cost of change: low

## 2026-12-21 The backup page test logs the user in

- Type: decision
- Phase: phase 20
- What: BackupPagesTest logs its user in the way FinanceTestCase does; its assertions are unchanged.
- Why: The test's helper never logged in, so every request went to the login page.
- Cost of change: low

## 2026-12-21 The update page serves only installations without a command line

- Type: decision
- Phase: phase 20
- What: The front door routes to the update page only for installations configured by `.env.local.php`; Docker sets `DATABASE_URL` and runs `vereinshafen:update` before serving.
- Why: HOST-04 concerns the environment without a command line, and Docker already updates at its start.
- Cost of change: low

## 2026-12-21 The restore test compares migration tables by version only

- Type: decision
- Phase: phase 20
- What: OPS_06_RestoresSameData compares the `*__migration_versions` tables only by their `version` column.
- Why: The backup leaves these tables out and the restore runs the migrations anew, so their times can never equal the original.
- Cost of change: low

## 2026-12-21 The restore steps

- Type: decision
- Phase: phase 20
- What: The restore runs the steps check (the whole archive before the first write), files (database rows spooled to `<data dir>/run/restore-db`), `migrate:core`, `migrate:<id>` per module in the manifest, and database (loaded in one transaction with types and foreign-key order from DBAL introspection).
- Why: Nothing is written before the archive is known to be safe, and restored modules need no ORM mapping in the running container.
- Cost of change: low

## 2026-12-21 A backup step can be repeated by cutting the archive back

- Type: decision
- Phase: phase 20
- What: Each backup step first records the length of the `.part` archive and a repeated step cuts it back to that length before writing again; the files step ends a gzip member about every 8 MiB.
- Why: A step interrupted by the hoster can then be repeated without a damaged archive.
- Cost of change: low

## 2026-12-21 The backup takes its tables from the ORM schema plus the unmapped core tables

- Type: decision
- Phase: phase 20
- What: The backup reads all tables in one step and one transaction, with the column types declared in the entity mapping (join columns take the type of the column they point to), plus the unmapped tables `core__messenger_messages`, `core__setting` and `core__task_run`, leaving out `core__lock` and the migration version tables.
- Why: Declared types keep the archive database-neutral.
- Cost of change: low

## 2026-12-21 The backup command always makes a new backup

- Type: decision
- Phase: phase 20
- What: `vereinshafen:backup:create` discards an earlier run state of its own at its start.
- Why: A finished step run stays done, and a command call is meant to make a new archive.
- Cost of change: low

## 2026-12-21 A failed module migration in the web update is repeated, not marked faulty

- Type: decision
- Phase: phase 20
- What: In the browser update, a failed migration of a non-core module fails its step and is repeated on the next attempt; after its third failed attempt the module is marked faulty as the command does and the update goes on.
- Why: HOST-05 requires that a failed step is repeated, and a module whose migration always fails must not block the update for good.
- Cost of change: low

## 2026-12-21 The steps of the web update

- Type: decision
- Phase: phase 20
- What: The browser update runs the steps core, modules, `migrate:<id>` (core modules first), check, core-check, `trial:<id>` per non-core module and assets; check writes the marker `<data dir>/run/update-check-failed` when the whole set fails, and core-check and the trials run only with it.
- Why: One candidate kernel per request keeps each step within the time limits of shared hosting.
- Cost of change: low

## 2026-12-21 The web update leaves cache cleanup to the command

- Type: decision
- Phase: phase 20
- What: The browser update does no cache retire or prune and no final check after the trials, unlike `vereinshafen:update`, and names a broken core generically.
- Why: Each extra step costs a request on shared hosting, and the trials already decide what runs.
- Cost of change: low

## 2026-12-21 The administrator's reset link is a token purpose of its own

- Type: decision
- Phase: phase 20
- What: The administrator's reset link is the token purpose `admin_reset` in the existing `login__token` table holding the administrator's id 1, redeemed through `AdminPassword::reset`, without a migration.
- Why: The table already serves the members' reset links and has no foreign key.
- Cost of change: low

## 2026-12-21 The administrator's reset shares everything with the members' reset

- Type: decision
- Phase: phase 20
- What: The administrator's address is looked up first, without regard to case, and shares the rate limit, the mail template `login.reset` and the page answer with the members' reset.
- Why: Nothing may show whether an address exists (AUTH-05).
- Cost of change: low

## 2026-12-21 The update page keeps the administrator logged in with its own cookie

- Type: decision
- Phase: phase 20
- What: The update page keeps the administrator logged in with a cookie holding an expiry and an HMAC keyed with `APP_SECRET` over the expiry and the stored password hash, valid 2 hours, so a password change invalidates it.
- Why: No Symfony session runs before the schema is updated.
- Cost of change: low

## 2026-12-21 Failed update page logins are counted in a file

- Type: decision
- Phase: phase 20
- What: Failed logins on the update page are counted in `<data dir>/run/update-login.json`, at 5 in 15 minutes as AUTH-02.
- Why: The database schema may be mid-update.
- Cost of change: low

## 2026-12-21 Visitors see the update notice with 503

- Type: decision
- Phase: phase 20
- What: Until the update is finished, everyone without the update login gets the notice with HTTP 503 and `Retry-After`.
- Why: It tells browsers and monitors that the site is temporarily unavailable.
- Cost of change: low

## 2026-12-21 Only the administrator starts an update in the browser

- Type: change
- Phase: change
- What: After new files are uploaded, the update page asks for the administrator's login before it starts or continues the update; every other visitor sees only a notice that the installation is being updated, and background work rests until the update is finished (HOST-04).
- Why: The user: "the update should only be allowed to be started by the administrator", not by whichever visitor opens a page first.
- Cost of change: medium
- Replaces: 2026-12-20 The update in the browser needs no login

## 2026-12-21 A lost administrator password goes through "forgotten password", not through a file

- Type: change
- Phase: change
- What: "Forgotten password" also mails the administrator a reset link (AUTH-05) and the emergency file `reset-admin-password` is not built (HOST-08); where mail does not work and there is no command line, the password is set in the database, and the operation guide describes how.
- Why: The user calls a form that lets anyone set the administrator password while a file exists fatal, and chose the existing "forgotten password" alone over a file protected by a code.
- Cost of change: medium

## 2026-12-21 An older version in installed.json stands for an upload in the end-to-end test

- Type: decision
- Phase: phase 20
- What: In the end-to-end test of HOST-04, writing an older version into `installed.json` by `docker compose exec` stands for uploading the files of a newer version.
- Why: It saves building a second release archive; the update steps and their continuation are covered by the HOST-05 unit test.
- Cost of change: low

## 2026-12-21 HOST-14 is tested against a second fresh hosting installation

- Type: decision
- Phase: phase 20
- What: The end-to-end test of HOST-14 runs as one test against a second fresh hosting installation (own web volume, second database on the same MariaDB server) with a 150 s limit.
- Why: One test keeps the promise in one place instead of splitting it across two Playwright projects.
- Cost of change: low

## 2026-12-21 OPS-06 restores the data the earlier end-to-end specs leave behind

- Type: decision
- Phase: phase 20
- What: `e2e/run.sh` backs up the PostgreSQL installation by command after its specs, restores into a fresh installation by command and runs the project `restored` against it.
- Why: It needs no separate seeding test.
- Cost of change: low

## 2026-12-21 The restore in the setup runs module migrations in the running container

- Type: decision
- Phase: phase 20
- What: The browser restore runs the migrations of modules through the running container's MigrationRunner instead of booting a second kernel.
- Why: Two kernels in one PHP process collide, as phase 19 found.
- Cost of change: low

## 2026-12-21 The update page needs no run tokens

- Type: decision
- Phase: phase 20
- What: The update page handles each step before the normal kernel and boots one kernel for that step, like the schema run; only the module page uses `/system/modules/run/{token}`.
- Why: It reuses the pattern of the installation's schema run.
- Cost of change: low

## 2026-12-21 The role form offers the core's own rights and the backup right

- Type: decision
- Phase: phase 20
- What: The role form offers "Rollen vergeben", "Rollen und Bereiche pflegen", "E-Mail verwalten", "Module und Schalter verwalten" and, since the backup page exists, the backup right `core.backup`.
- Why: The backup page needs a right that roles can grant (HOST-13), and no checkbox appears that does nothing.
- Cost of change: low
- Replaces: 2026-12-21 The role form offers the core's own rights (phase 17)
- Replaces: 2026-12-21 The role form hides the core's own rights until phase 17
- Replaces: 2026-12-21 The role pages test leaves out only the backup right

## 2026-12-21 An update to an older version is refused

- Type: assumption
- Phase: phase 20
- What: If the uploaded files are older than the installed version, the update page refuses with a message and changes nothing; the operation guide says downgrades are not supported.
- Why: Migrations run forward only, so an older code base cannot run on a newer schema.
- Cost of change: low

## 2026-12-21 The maintenance file wins over everything

- Type: assumption
- Phase: phase 20
- What: While the maintenance emergency file exists, every address, including the update page and the background work address, answers with the maintenance page (HTTP 503).
- Why: The operator can switch maintenance on before uploading new files and off afterwards.
- Cost of change: low

## 2026-12-21 An emergency file works by existing

- Type: assumption
- Phase: phase 20
- What: Each file in `<data dir>/emergency/` takes effect when it exists, whatever it contains; the operator creates the folder by file access and the guide names it (`var/data/emergency/` on shared hosting).
- Why: The simplest form an operator with only FTP can produce without mistakes.
- Cost of change: low

## 2026-12-21 disable-module also switches off dependent modules

- Type: assumption
- Phase: phase 20
- What: The `disable-module` emergency file also switches off modules that need a listed module, ignores unknown ids and core modules, and is removed once read.
- Why: A dependent module cannot run without the module it needs; removing the file makes the action happen once.
- Cost of change: low

## 2026-12-21 The background work address is created once and shown to the administrator

- Type: assumption
- Phase: phase 20
- What: The cron address is created when first needed and shown with a copy button on "System > Hintergrundarbeit", visible only to the administrator, without a button to create a new address.
- Why: The hoster's cron entry is set up once; a new address would silently break it.
- Cost of change: low

## 2026-12-21 Wrong cron token answers not found, a busy run answers busy

- Type: assumption
- Phase: phase 20
- What: A wrong token answers "not found" like any unknown address, and a call that finds another run working ends at once with a short "busy" answer.
- Why: It reveals nothing about the address and keeps parallel cron calls from piling up.
- Cost of change: low

## 2026-12-21 The backup page creates and lists backups

- Type: assumption
- Phase: phase 20
- What: "System > Sicherung", for holders of the backup right, creates a backup with progress, continues an interrupted one when opened again, and lists the archives with date, size and download link, without a delete button.
- Why: HOST-13 asks for a backup in the browser; deleting old archives by file access keeps the page simple.
- Cost of change: low

## 2026-12-21 The backup command writes into the backups folder by default

- Type: assumption
- Phase: phase 20
- What: The server command writes into `<data dir>/backups/` when `--output` is not given, with archives named `vereinshafen-backup-<date>-<time>.tar.gz` (UTC).
- Why: One place for all archives, listed by the backup page.
- Cost of change: low

## 2026-12-21 Work continues while a backup runs

- Type: assumption
- Phase: phase 20
- What: The database is read in one step from a consistent snapshot and the files in later steps, so a file deleted in between can be missing but the archive always restores.
- Why: Locking the installation during a backup would stop the club's work on shared hosting.
- Cost of change: low

## 2026-12-21 The backup leaves out internal folders and tables

- Type: assumption
- Phase: phase 20
- What: The archive leaves out the backup, restore, run and emergency folders, the lock table and the migration bookkeeping table.
- Why: A backup never contains itself, and a restore starts no half-finished runs.
- Cost of change: medium

## 2026-12-21 An empty installation offers a restore on the setup page

- Type: assumption
- Phase: phase 20
- What: `/setup` of an empty installation offers "Sicherung wiederherstellen" next to the administrator form, listing archives in the restore folder and offering an upload within the server's upload limit; after a restore the login page opens.
- Why: HOST-14 asks for a restore in the browser into a fresh installation.
- Cost of change: medium

## 2026-12-21 The mail server password is not re-encrypted on restore

- Type: assumption
- Phase: phase 20
- What: After a restore into an installation with a different `APP_SECRET`, the stored mail server password shows as unreadable and must be entered again, and the guide says so or says to carry the old `APP_SECRET` over.
- Why: The archive does not carry the secret key, so it cannot decrypt the password.
- Cost of change: low

## 2026-12-21 The background work address survives a restore

- Type: assumption
- Phase: phase 20
- What: The cron token is restored with the settings, so the hoster's cron entry keeps working when only the database moves and `APP_SECRET` is carried over; under another `APP_SECRET` the encrypted token is unreadable, a new address is created and the operation guide says so.
- Why: The cron entry lives outside the installation and should not need changing; the token is a stored secret as ARCHITECTURE says.
- Cost of change: low

## 2026-12-21 Module switching without processes shows progress

- Type: assumption
- Phase: phase 20
- What: Without the possibility to start processes, switching a module on or off shows a short progress display while the browser makes the background requests; with processes it works as before.
- Why: HOST-09 asks for switching modules on shared hosting, which forbids starting processes.
- Cost of change: low

## 2026-12-21 The front controller checks the PHP version before anything else

- Type: decision
- Phase: phase 19
- What: `public/index.php` stays parseable by old PHP up to a version check at its top, which on PHP below 8.4 shows the installer's requirement page with its German text written inline, a copy of the `install` requirement texts of `translations/core.de.yaml`.
- Why: Composer's platform check in the autoloader would otherwise stop the request with its own English message, and the YAML cannot be read without the autoloader.
- Cost of change: low

## 2026-12-21 The HOST-10 test also accepts 400 for an address that climbs above the web folder

- Type: approval
- Phase: phase 19
- What: The end-to-end test of HOST-10 keeps the probe `/assets/%2e%2e/%2e%2e/composer.json` and accepts 400 besides 403 and 404, as long as the answer holds no file content (Q16); the approval covers this one change of the test.
- Why: User chose "Auch 400 gelten lassen": Apache answers 400 itself before the application is asked, and an answer without content proves that no file is delivered.
- Cost of change: low

## 2026-12-21 The hosting rebuild is a standalone compose file

- Type: decision
- Phase: phase 19
- What: `compose.hosting.yaml` stands alone (no overlay) under the project name `vereinshafen-hosting`, its web directory is the named volume `web`, its health check reads `/assets/manifest.json`, and `e2e/run.sh` passes the compose files of each installation to `start_installation`.
- Why: The hosting environment shares nothing with the Docker installation but the database image.
- Cost of change: low

## 2026-12-21 The front door loads only its own files before the Symfony runtime

- Type: decision
- Phase: phase 19
- What: `public/index.php` loads the front door files with `require_once` before `autoload_runtime.php`, and loads `vendor/autoload.php` only for the installer and the schema run.
- Why: `autoload_runtime.php` returns at once when `autoload.php` is already loaded, so the application would never run.
- Cost of change: low

## 2026-12-21 The schema run finds the core modules from their folders and feeds the kernel from .env.local.php

- Type: decision
- Phase: phase 19
- What: The setup run's steps come from `ModuleWork::describe` on each folder in `core-modules/`, ordered by `requires` and `optional`; its steps `core` and `modules` run under the `modules.json` lock, and it copies the values of `.env.local.php` into `$_SERVER` and `$_ENV` for the kernel; installer and schema run share their texts and styles through `InstallPage`.
- Why: The steps must be known before `modules.json` exists, and no Symfony runtime has loaded the configuration.
- Cost of change: low

## 2026-12-21 A failed step keeps its saved data

- Type: decision
- Phase: phase 19
- What: When a step of a step run fails, its saved data stays, so the next call repeats the step with the data it had.
- Why: A step can be repeated without starting over.
- Cost of change: low

## 2026-12-21 The installer's data directory check accepts a missing directory under a writable parent

- Type: decision
- Phase: phase 19
- What: The requirement check passes a data directory that does not exist yet when its nearest existing parent is writable.
- Why: A failed installation then writes nothing.
- Cost of change: low

## 2026-12-21 The installer writes mysql:// for MariaDB and postgresql:// for PostgreSQL

- Type: decision
- Phase: phase 19
- What: `DATABASE_URL` uses the scheme `mysql://` for MariaDB and `postgresql://` for PostgreSQL, and an unsupported server is an `UnsupportedDatabaseException`, a kind of `DatabaseAccessException`.
- Why: These are the schemes DBAL reads, and the installer catches one exception type.
- Cost of change: low

## 2026-12-21 The front controller recognises an unfinished setup by installed.json

- Type: decision
- Phase: phase 19
- What: The front controller sends a request to the schema run only when `.env.local.php` exists and `<data dir>/installed.json` does not, and `vereinshafen:update` writes that file as well.
- Why: A file check costs no database query, and Docker installations never take this path because their start runs the update.
- Cost of change: medium

## 2026-12-21 A step run does one step per request under a 60 s lease

- Type: decision
- Phase: phase 19
- What: A step run takes its lease in `core__lock` for one request and does one step per request, each booting at most one kernel, so a killed request blocks the run until the 60 s lease runs out.
- Why: No lock key has to be kept between requests, and two kernels in one PHP process collide on the container class.
- Cost of change: low

## 2026-12-21 The state of a step run holds the step index, its data and the last error

- Type: decision
- Phase: phase 19
- What: `<data dir>/run/<name>.json` holds the index of the current step, that step's data and the last error, and backup and update reuse it in phase 20.
- Why: The smallest state that lets a step be repeated and an error be shown.
- Cost of change: medium

## 2026-12-21 The setup run's steps are core, modules, the migrations of each core module and the start check

- Type: decision
- Phase: phase 19
- What: Setup runs `core`, `modules` (intake into `modules.json`), `migrate:<id>` per core module and `check`, with `ModuleWork` split out of `ModuleProcessMain` and `ModuleProcess::describe()` run in the request where `proc_open` is missing; the general `/system/modules/run/{token}` stays in phase 20.
- Why: Each owner's step fits a request with room to spare (E111).
- Cost of change: low

## 2026-12-21 The installer refuses MySQL and MariaDB older than 11.8

- Type: decision
- Phase: phase 19
- What: The installer accepts MariaDB from 11.8 and PostgreSQL without a version check, and refuses MySQL and older MariaDB.
- Why: 11.8 is the supported floor, and a version string without "MariaDB" silently selects the wrong platform (E114).
- Cost of change: low

## 2026-12-21 How the installer writes .env.local.php

- Type: decision
- Phase: phase 19
- What: The installer writes a short `serverVersion`, URL-encodes the credentials with `%` doubled, a 32-byte hex `APP_SECRET` and `APP_URL` from the request, with mode 0600, and never overwrites the file.
- Why: `resolve:` reads `%` as a parameter reference (E114), and the file holds secrets.
- Cost of change: low

## 2026-12-21 The installer has no CSRF token and no access protection

- Type: decision
- Phase: phase 19
- What: The database form of the installer is open without a token, like `/setup`, until the installation is done.
- Why: Before installation there is nothing to protect, and the installer never overwrites an existing configuration.
- Cost of change: low

## 2026-12-21 The installer is a plain PHP page with Tabler CSS and German texts from core.de.yaml

- Type: decision
- Phase: phase 19
- What: The installer uses the Tabler CSS through `public/assets/manifest.json` and `install.*` keys of `translations/core.de.yaml`, read with symfony/yaml, and its progress page reloads itself every second, showing a failed step with its message and "Erneut versuchen".
- Why: It runs before the Symfony runtime and needs no JavaScript.
- Cost of change: low

## 2026-12-21 The release archive is a ZIP built by a Dockerfile stage

- Type: decision
- Phase: phase 19
- What: `vereinshafen-<version>.zip` with the top folder `vereinshafen/` is built by a Dockerfile stage `archive` with ZipArchive, the `.htaccess` files come from `docker/hosting/`, and the hosting rebuild unpacks this same ZIP.
- Why: The repository root stays free of `.htaccess` files, and HOST-01 tests the real archive.
- Cost of change: low

## 2026-12-21 The hosting rebuild runs as a third installation of the end-to-end tests

- Type: decision
- Phase: phase 19
- What: The hosting rebuild reuses `e2e/compose.e2e.yaml` with its service `app` on Apache port 8080, started by `e2e/run.sh` as a third installation and run by the Playwright project `hosting`.
- Why: It shares the existing harness and its limits.
- Cost of change: low

## 2026-12-21 An installation sits at the root of a domain or subdomain

- Type: decision
- Phase: phase 19
- What: Vereinshafen is installed at the root of a domain or subdomain, not in a subfolder, and the operation guide says so.
- Why: `/setup` and other addresses are absolute.
- Cost of change: medium

## 2026-12-21 Step runs are tested once, through the installation

- Type: decision
- Phase: phase 19
- What: StepRun is tested in this phase under HOST-01 as behaviour of the installation after a reload, and phase 20 tests the update run against HOST-05 without testing the mechanism again.
- Why: Shared behaviour is tested where it is implemented.
- Cost of change: low

## 2026-12-21 The change log stores field keys

- Type: decision
- Phase: phase 18
- What: The log stores fixed keys (`street`, `periods`, ...) for fixed fields and `custom:<label at the time>` for custom fields, shown with their German labels.
- Why: Keys stay stable when labels of fixed fields change; custom fields keep the name they had.
- Cost of change: medium

## 2026-12-21 MemberService reports the changed fields

- Type: decision
- Phase: phase 18
- What: `MemberService::update` returns the list of changed field keys, and `create`/`update` take an optional author.
- Why: Self-service needs to know what changed and who changed it, without breaking existing callers.
- Cost of change: low

## 2026-12-21 An e-mail change is confirmed by a button

- Type: decision
- Phase: phase 18
- What: The confirmation link opens a card with a button; the address changes only on that button's POST.
- Why: Mail scanners that open links by themselves do not confirm the change.
- Cost of change: low

## 2026-12-21 The administrator mail on self-service is its own plan with AdministratorContact

- Type: decision
- Phase: phase 18
- What: The SELF-03 mail and the core class AdministratorContact come after the e-mail change, because a confirmed address is mailed too.
- Why: Keeps plans small and ordered by what they need.
- Cost of change: low

## 2026-12-21 SELF_04 has the long end-to-end limit

- Type: decision
- Phase: phase 18
- What: The SELF_04 end-to-end test gets 150 s like IAM_09, because the member is invited by a mail that cron sends.
- Why: The cron interval sets the wait.
- Cost of change: low

## 2026-12-21 DOC-08 is tested by the section Meine Daten

- Type: decision
- Phase: phase 18
- What: The user guide gets a section "Meine Daten" naming the switch and the field mark by their interface labels; the setting in docs/operation/settings.md has no test row.
- Why: The DOC-02 test covers only environment variables.
- Cost of change: low

## 2026-12-21 A self-service save without a difference changes nothing

- Type: assumption
- Phase: phase 18
- What: A save counts as a change only when a value really differs; saving without a difference adds no log entry and sends no mail.
- Why: Not settled by the requirements or decisions/member-login.md; the simplest fitting behaviour.
- Cost of change: low

## 2026-12-21 The change log names fields by their labels

- Type: assumption
- Phase: phase 18
- What: The log names fields by their German labels (fixed fields, status, rank, membership periods as one field, custom fields under their label at the time); extra fields other modules add to the member form are not logged.
- Why: Not settled by the requirements or decisions/member-login.md; the simplest fitting behaviour.
- Cost of change: low

## 2026-12-21 Field deletions and renames are not logged per member

- Type: assumption
- Phase: phase 18
- What: Deleting a custom field or renaming a status or rank adds no entries to the members' logs.
- Why: Not settled by the requirements or decisions/member-login.md; the simplest fitting behaviour.
- Cost of change: low

## 2026-12-21 The change card lists every entry newest first

- Type: assumption
- Phase: phase 18
- What: The card "Änderungen" on the member's page lists every entry, newest first, with time, author and changed fields.
- Why: Not settled by the requirements or decisions/member-login.md; the simplest fitting behaviour.
- Cost of change: low

## 2026-12-21 The administrator gets one mail per self-service save

- Type: assumption
- Phase: phase 18
- What: The administrator gets one mail per save on "Meine Daten", naming the member and the changed fields; a new address is logged and mailed when the member confirms it, as a change by the member.
- Why: Not settled by the requirements or decisions/member-login.md; the simplest fitting behaviour.
- Cost of change: low

## 2026-12-21 The old address is notified on confirmation without the new one

- Type: assumption
- Phase: phase 18
- What: The old address gets its notice when the new address is confirmed; it does not name the new address.
- Why: Not settled by the requirements or decisions/member-login.md; the simplest fitting behaviour.
- Cost of change: low

## 2026-12-21 No notice without an earlier address

- Type: assumption
- Phase: phase 18
- What: A member with no address before gets no notice.
- Why: Not settled by the requirements or decisions/member-login.md; the simplest fitting behaviour.
- Cost of change: low

## 2026-12-21 Meine Daten shows the waiting address

- Type: assumption
- Phase: phase 18
- What: Until confirmation, "Meine Daten" shows the waiting address with a hint that a link was sent to it.
- Why: Not settled by the requirements or decisions/member-login.md; the simplest fitting behaviour.
- Cost of change: low

## 2026-12-21 A second address request replaces the waiting one

- Type: assumption
- Phase: phase 18
- What: A second request replaces the waiting one; the earlier link stops working.
- Why: Not settled by the requirements or decisions/member-login.md; the simplest fitting behaviour.
- Cost of change: low

## 2026-12-21 The own e-mail address cannot be emptied

- Type: assumption
- Phase: phase 18
- What: On "Meine Daten" the e-mail address cannot be emptied, because it is the login name.
- Why: Not settled by the requirements or decisions/member-login.md; the simplest fitting behaviour.
- Cost of change: low

## 2026-12-21 The confirmation link works without login

- Type: assumption
- Phase: phase 18
- What: The confirmation link works without login and shows the centred card; expired, used, unknown links or an address taken meanwhile get a message there.
- Why: Not settled by the requirements or decisions/member-login.md; the simplest fitting behaviour.
- Cost of change: low

## 2026-12-21 The confirmation link survives switching self-service off

- Type: assumption
- Phase: phase 18
- What: The link keeps working within its 24 hours even if "edit own data" is switched off meanwhile.
- Why: Not settled by the requirements or decisions/member-login.md; the simplest fitting behaviour.
- Cost of change: low

## 2026-12-21 An administrator address change drops a waiting one

- Type: assumption
- Phase: phase 18
- What: When the administrator changes a member's address in the member form, a waiting change for that member is dropped.
- Why: Not settled by the requirements or decisions/member-login.md; the simplest fitting behaviour.
- Cost of change: low

## 2026-12-21 A member editing through the member form is logged as author

- Type: assumption
- Phase: phase 18
- What: A member holding "Mitglieder bearbeiten" who edits the own record in the normal member form is logged as author; no administrator mail; a new address holds at once.
- Why: Not settled by the requirements or decisions/member-login.md; the simplest fitting behaviour.
- Cost of change: low

## 2026-12-21 Where Meine Daten appears

- Type: assumption
- Phase: phase 18
- What: "Meine Daten" appears for a logged-in member while the switch is on in the side menu, the account menu and a dashboard card; the administrator never sees it.
- Why: Not settled by the requirements or decisions/member-login.md; the simplest fitting behaviour.
- Cost of change: low

## 2026-12-21 The self-service switch is off by default

- Type: assumption
- Phase: phase 18
- What: The settings card "Eigene Daten bearbeiten" is off by default and has no effect for a member who cannot log in.
- Why: Not settled by the requirements or decisions/member-login.md; the simplest fitting behaviour.
- Cost of change: low

## 2026-12-21 After saving the member stays on Meine Daten

- Type: assumption
- Phase: phase 18
- What: After saving, the member stays on "Meine Daten" with a success message; if the address changed, the message says a link was sent.
- Why: Not settled by the requirements or decisions/member-login.md; the simplest fitting behaviour.
- Cost of change: low

## 2026-12-21 The rank is shown with its fee

- Type: assumption
- Phase: phase 18
- What: The rank is shown with its fee kind, interval and amount in the existing formats.
- Why: Not settled by the requirements or decisions/member-login.md; the simplest fitting behaviour.
- Cost of change: low

## 2026-12-21 The documentation test also checks the core's rights

- Type: decision
- Phase: phase 17
- What: A new test row DOC_08_CoreRightsAreDescribed checks that the user documentation describes the core's rights offered in the role form.
- Why: The existing DOC_08 test covers only the rights of modules.
- Cost of change: low

## 2026-12-21 Saving a role ignores unknown grantable roles

- Type: decision
- Phase: phase 17
- What: `RoleService::create`/`update` ignore role ids that name no role and clear the selection when the role lacks "Rollen vergeben".
- Why: The form's choices already limit the input.
- Cost of change: low

## 2026-12-21 One check decides who may revoke a grant

- Type: decision
- Phase: phase 17
- What: `RoleGranting::mayRevoke(actor, grant)` decides whether the roles card shows "Entziehen" and whether `revoke()` refuses.
- Why: One rule for the button and the action keeps them consistent.
- Cost of change: low

## 2026-12-21 An area-limited granter cannot grant everywhere

- Type: decision
- Phase: phase 17
- What: A granter limited to an area who leaves the area empty is refused with the existing NOT_ALLOWED refusal; no new message is added.
- Why: The case does not arise through the form, which offers only that granter's areas.
- Cost of change: low

## 2026-12-21 The grantable roles are chosen under "Rollen vergeben"

- Type: assumption
- Phase: phase 17
- What: In the role form, "Alle Rollen" and a checkbox per role sit under the right "Rollen vergeben", always visible, stored only when that right is ticked and cleared otherwise.
- Why: The simplest form that holds the selection ROLE-08 asks for.
- Cost of change: low

## 2026-12-21 A granter limited to an area grants only area roles for that area

- Type: assumption
- Phase: phase 17
- What: A holder of the granting role for one area grants only roles that ask for an area, and only for that area; a holder everywhere grants the selected roles everywhere or for any active area.
- Why: A role without area rights holds everywhere, which an area-limited granter must not hand out.
- Cost of change: medium

## 2026-12-21 Revoking is offered only for grants the viewer could have made

- Type: assumption
- Phase: phase 17
- What: On a member's page "Entziehen" appears only next to grants of a role in the viewer's selection and, for an area-limited viewer, of that area.
- Why: Revoking follows the same selection as granting.
- Cost of change: low

## 2026-12-21 A granter may grant roles to themselves

- Type: assumption
- Phase: phase 17
- What: A person with the right to grant may grant roles from their selection to themselves.
- Why: The requirements do not forbid it.
- Cost of change: low

## 2026-12-21 The member page still needs "Mitglieder ansehen"

- Type: assumption
- Phase: phase 17
- What: Someone with only the right to grant roles does not reach the member list; a board or event role therefore also carries "Mitglieder ansehen".
- Why: Keeps one access rule for the member pages.
- Cost of change: low

## 2026-12-21 Each administration page needs its core right

- Type: assumption
- Phase: phase 17
- What: Areas and roles need "Rollen und Bereiche pflegen", the mail pages "E-Mail verwalten", the module page and the switches "Module und Schalter verwalten"; the administrator's own password, the setup page and the server commands stay with the administrator, who keeps reaching everything.
- Why: ROLE-07 names these rights for these pages.
- Cost of change: medium

## 2026-12-21 The member's password entry comes through a slot

- Type: decision
- Phase: phase 16
- What: The account menu links the administrator to `core_password` and shows the slot `core.account_menu` for everyone else; the login module fills it with "Passwort ändern" for a member.
- Why: The core frame must not name a route of a module.
- Cost of change: low

## 2026-12-21 Mass mail tests no longer share an address between members

- Type: decision
- Phase: phase 16
- What: The tests of MASS-02, MASS-04 and MASS-08 give every member an address of its own.
- Why: MEM-15 refuses an address that another member has.
- Cost of change: low

## 2026-12-21 A member with the administrator's address may not log in

- Type: decision
- Phase: phase 16
- What: `LoginAccess::mayLogIn` refuses a member whose e-mail address equals the administrator's e-mail address (case ignored), so such a member gets no invitation, no reset mail and no login.
- Why: IAM-07 sends that login to the administrator, so a member password could never work.
- Cost of change: low

## 2026-12-21 The core login page links to the forgotten-password page

- Type: decision
- Phase: phase 16
- What: The core login page always links to `/login/forgotten`.
- Why: `login` is a core module that is always loaded, so the route always exists; a login-page slot would be a later extension.
- Cost of change: low

## 2026-12-21 Each settings card recognises its own form

- Type: decision
- Phase: phase 16
- What: A POST to `/system/settings` goes to each granted card's `handle()` in turn; the first that returns true saves and redirects with "Die Einstellungen sind gespeichert.".
- Why: A card key with a dot cannot serve as a form name in PHP.
- Cost of change: low

## 2026-12-21 Login tables have no foreign key to members

- Type: decision
- Phase: phase 16
- What: `login__account` and `login__token` refer to a member by id without a foreign key; the login module deletes their rows when a member is deleted.
- Why: Modules keep their tables independent and react to `MemberDeleted`, as the other modules do.
- Cost of change: low

## 2026-12-21 RoleService keeps grant and revoke

- Type: decision
- Phase: phase 16
- What: `RoleService::grant/revoke` stay next to `RoleGranting`, which checks the actor and the area; test fixtures keep using them.
- Why: They have no product callers to move, and the fixtures grant without an actor.
- Cost of change: low

## 2026-12-21 Old duplicate e-mail addresses get no address key

- Type: decision
- Phase: phase 16
- What: The migration of MEM-15 fills `email_key` in member order and leaves it empty for a later member whose address is already taken.
- Why: An installation with old duplicates must not fail to update; the address itself is kept.
- Cost of change: low

## 2026-12-21 Password hash upgrades go to the owning account provider

- Type: decision
- Phase: phase 16
- What: `PrincipalUserProvider` passes a hash upgrade to the account provider of the key when that provider implements Symfony's `PasswordUpgraderInterface`.
- Why: Keeps `AccountProviderInterface` at its two documented methods.
- Cost of change: low

## 2026-12-21 Settings cards are a documented extension point

- Type: decision
- Phase: phase 16
- What: The cards of `/system/settings` are added to the module extension points and documented in the developer guide in the same plan.
- Why: The documentation test of the extension points checks them.
- Cost of change: low

## 2026-12-21 An equal e-mail address no longer gives a hint

- Type: decision
- Phase: phase 16
- What: The name-and-address hint of MEM-10 keeps only the equal name; an equal e-mail address is refused by MEM-15.
- Why: MEM-15 refuses what the hint used to warn about.
- Cost of change: low

## 2026-12-21 The administrator's login identifier is `admin`

- Type: decision
- Phase: phase 16
- What: The setup test expects the key `admin` as the administrator's identifier instead of the user name.
- Why: The principal providers identify accounts by key (E92).
- Cost of change: low

## 2026-12-21 The invitation end-to-end test gets 150 seconds

- Type: decision
- Phase: phase 16
- What: IAM_09 has a time limit of 150 seconds like MASS_05.
- Why: The invitation mail waits for the cron service.
- Cost of change: low

## 2026-12-21 No tests for the reset limit and link invalidation

- Type: decision
- Phase: phase 16
- What: The 15-minute reset limit and invalidating earlier links get no tests of their own.
- Why: Both are assumptions, not promises of a requirement.
- Cost of change: low

## 2026-12-21 The roles card on a member's page

- Type: assumption
- Phase: phase 16
- What: The card "Rollen" shows only to whoever may grant roles, lists each grant with its area ("überall" or the area name) and revokes with "Entziehen" without confirmation.
- Why: A revoked role can simply be granted again.
- Cost of change: low
- Replaces: 2026-12-19 Roles are granted without a page until a second account kind exists

## 2026-12-21 Granting a role asks for an area only when needed

- Type: assumption
- Phase: phase 16
- What: The grant form asks for an area ("überall" or an active area) only for a role with an area-scoped right, and a duplicate grant is refused with a short message.
- Why: The area means nothing for a role without area-scoped rights.
- Cost of change: low

## 2026-12-21 The roles card explains why a member cannot log in

- Type: assumption
- Phase: phase 16
- What: The card shows a line when the member has no e-mail address.
- Why: Otherwise the missing button would not be explained.
- Cost of change: low

## 2026-12-21 When an invitation can be sent

- Type: assumption
- Phase: phase 16
- What: "Einladung senden" shows only while the member holds the login right, has not left and has an e-mail address; a new link makes earlier unused links of the same kind invalid.
- Why: Only such a member could use the link.
- Cost of change: low

## 2026-12-21 An invitation replaces an existing password

- Type: assumption
- Phase: phase 16
- What: The invitation link also works for a member who already has a password and replaces it.
- Why: The administrator can thus help a member who is locked out.
- Cost of change: low

## 2026-12-21 No automatic login after setting a password

- Type: assumption
- Phase: phase 16
- What: After setting the password from an invitation or reset link the member lands on the login page with a success message and logs in there.
- Why: Simplest flow and it confirms the password works.
- Cost of change: low

## 2026-12-21 Forgotten password mails only members who may log in

- Type: assumption
- Phase: phase 16
- What: "Passwort vergessen" mails a member only if the member may log in now, never an unknown address or a blocked member, and always shows the same message; the administrator's address gets the administrator's reset mail (AUTH-05).
- Why: The page must not reveal which addresses exist.
- Cost of change: low

## 2026-12-21 A blocked member sees the general login error

- Type: assumption
- Phase: phase 16
- What: A member who may not log in gets the same "wrong login data" message as a wrong password.
- Why: The login page must not reveal the state of an account.
- Cost of change: low

## 2026-12-21 Members are named by first and last name

- Type: assumption
- Phase: phase 16
- What: The greeting and the name of a logged-in member use first and last name, not the nickname.
- Why: The nickname is optional and not always set.
- Cost of change: low

## 2026-12-21 The member's account menu

- Type: assumption
- Phase: phase 16
- What: A member's account menu has "Passwort ändern" (current password and the new one twice) and "Abmelden".
- Why: The same entries the administrator has.
- Cost of change: low

## 2026-12-21 The duplicate e-mail message

- Type: assumption
- Phase: phase 16
- What: Saving a member with an e-mail address another member has (case and spaces ignored, members who left included) shows "Diese E-Mail-Adresse hat schon ein anderes Mitglied." at the field.
- Why: The address identifies the login.
- Cost of change: low

## 2026-12-21 Invitation and reset mails use the mail queue

- Type: assumption
- Phase: phase 16
- What: Invitation and reset mails go through the background mail queue and show as failed in the outbox when mail is not set up, while the page confirms the invitation was queued.
- Why: Same path as every other mail.
- Cost of change: low

## 2026-12-21 Creating a booking does not log its no-receipt mark

- Type: decision
- Phase: phase F3
- What: The "created" entry of a booking's change log leaves out the field `no_receipt`; later changes of the mark are logged.
- Why: Otherwise every new booking's log would show "Kein Beleg nötig: nein".
- Cost of change: low

## 2026-12-21 New category parameter for no receipts is last and optional

- Type: decision
- Phase: phase F3
- What: The new `$noReceipts` parameter of the Category constructor and `CategoryService::create` is last and defaults to false; in `Category::update` and `CategoryService::update` it defaults to null, which keeps the stored value.
- Why: Extends the interface without changing existing callers; saving tax spheres must not clear the switch.
- Cost of change: low

## 2026-12-21 Marking a transfer as needing no receipt is refused

- Type: decision
- Phase: phase F3
- What: A new refusal `BookingRefusal::NotRegular` refuses the mark "Kein Beleg nötig" on transfers and area transfers.
- Why: The mark has no meaning there and refusing keeps the data clean.
- Cost of change: low

## 2026-12-21 BookingHints names why a booking needs no receipt

- Type: decision
- Phase: phase F3
- What: `BookingHints::exemption()` returns 'mark', 'category' or null, and the receipts card uses it to say why no receipt is needed.
- Why: One place holds the rule.
- Cost of change: low

## 2026-12-21 Route for the no-receipt mark

- Type: decision
- Phase: phase F3
- What: The mark is saved by POST `bookings/{id}/no-receipt` (route `finance_booking_no_receipt`, under the module prefix) with a CSRF token, handled by ReceiptController.
- Why: It belongs to the receipts card.
- Cost of change: low

## 2026-12-21 Category switch for no receipts is a form checkbox

- Type: assumption
- Phase: phase F3
- What: The category switch "Braucht keine Belege" is a checkbox in the category form for new and existing income and expense categories; the category list gets no new column.
- Why: Simplest place, next to the other category fields.
- Cost of change: low

## 2026-12-21 Booking mark for no receipt sits in the receipts card

- Type: assumption
- Phase: phase F3
- What: The booking mark "Kein Beleg nötig" is a switch with its own save button in the "Belege" card of the booking page, editable only for people allowed to book in an open year, read-only text elsewhere.
- Why: The user sets it where receipts are handled without opening the edit form.
- Cost of change: low

## 2026-12-21 Transfers get no no-receipt mark

- Type: assumption
- Phase: phase F3
- What: Only ordinary bookings show the mark "Kein Beleg nötig"; transfers between accounts and between areas never count as without receipt and do not get it.
- Why: They are never counted as without receipt anyway.
- Cost of change: low

## 2026-12-21 Receipts card names why no receipt is needed

- Type: assumption
- Phase: phase F3
- What: An exempt booking's "Belege" card says "Kein Beleg nötig", plus "laut Kategorie" when the category is the reason, instead of "0 Belege".
- Why: The user sees why the booking is not counted.
- Cost of change: low

## 2026-12-21 Exempt bookings lose the without-receipt tag everywhere

- Type: assumption
- Phase: phase F3
- What: Exempt bookings lose the "ohne Beleg" tag in the booking list, its filter, the dashboard card, the closing page count and the bookings behind a statement number.
- Why: One rule for every place that counts bookings without receipt.
- Cost of change: low

## 2026-12-21 A category's no-receipt switch applies to all years

- Type: assumption
- Phase: phase F3
- What: Changing a category's switch "Braucht keine Belege" affects every year, closed years included, so counts of closed years on the closing page can go down.
- Why: The switch is a property of the category, not of a booking.
- Cost of change: low

## 2026-12-21 No-receipt mark is logged, category switch is not

- Type: assumption
- Phase: phase F3
- What: Turning a booking's mark on or off adds an entry "Kein Beleg nötig: nein → ja" to its change log; a category's switch is not logged because categories have no change log.
- Why: Follows the existing change log rules.
- Cost of change: low

## 2026-12-21 Membership fee category found by its exact name

- Type: assumption
- Phase: phase F3
- What: Existing installations get the switch on "Mitgliedsbeiträge" only if an income category with exactly that name exists; a renamed one is left alone.
- Why: The migration cannot know which renamed category was meant.
- Cost of change: low

## 2026-12-21 Bookings that need no receipt do not count as without receipt

- Type: change
- Phase: feedback
- What: A category has a switch "needs no receipts" and a single booking a mark "no receipt needed"; a booking with the mark, or whose parts all lie in such categories, does not count as without receipt; "Mitgliedsbeiträge" comes with the switch set, also in existing installations; the mark is logged like any change of a booking and is read-only in a closed year; attaching a receipt stays possible (FIN-18, Q15, built in phase F3).
- Why: User: membership fees never have a receipt; "Es gibt Kategorien, die keine Belege benötigen, aber für Buchungen in anderen Kategorien kann ich auch sagen, dass ein Beleg nicht notwendig ist", and on the details "Die Annahmen passen für mich".
- Cost of change: low

## 2026-12-20 The statement starts with the latest year with bookings and all readable areas

- Type: decision
- Phase: phase 10
- What: Without parameters the statement shows the latest year with readable bookings and every area the account may read; the year choice lists every year from the first to the last readable booking; areas are ticked (archived ones included and marked), and no readable area or a start after the end is an error at the field without a statement.
- Why: An empty current year at the start of a year would show nothing useful.
- Cost of change: low
- Replaces: 2026-12-20 The statement starts with the current year and all readable areas

## 2026-12-21 A chosen year ignores the dates of the statement form

- Type: decision
- Phase: phase 10
- What: A chosen year in the "Zeitraum" select ignores from/to; from/to count only with "Eigener Zeitraum" or when no year is given.
- Why: The form always sends the dates of the year shown, so they cannot tell an own period from a new year choice.
- Cost of change: low
- Replaces: 2026-12-20 Changed dates under a chosen year make an own period

## 2026-12-20 The warning about uncategorised bookings links to the statement's booking list

- Type: decision
- Phase: phase 10
- What: The warning links to the statement's list of bookings behind the two "Ohne Kategorie" lines, limited to the chosen period and areas, not to the booking list filter.
- Why: The booking list filter takes no period.
- Cost of change: low

## 2026-12-20 The statement drops areas the account may not read

- Type: decision
- Phase: phase 10
- What: Area ids in the address that the account may not read are dropped before anything is counted.
- Why: No figures may leak across areas.
- Cost of change: low

## 2026-12-20 The statement leaves out categories without amounts

- Type: decision
- Phase: phase 10
- What: Categories without any amount in the selection are not listed; archived categories with amounts are.
- Why: Empty lines add nothing to the statement.
- Cost of change: low

## 2026-12-20 Uncategorised parts show as "Ohne Kategorie" on both sides

- Type: decision
- Phase: phase 10
- What: Positive parts without category show as "Ohne Kategorie" under income, negative ones under expenses, each with its number of bookings; with tax spheres on they form a group after the four spheres.
- Why: This is how the agreed mockup shows them.
- Cost of change: low

## 2026-12-20 Statement transfers are listed per movement and left out when they net to zero

- Type: decision
- Phase: phase 10
- What: The transfers section has one line per area transfer or account transfer (with its other side), date and purpose, and leaves out a movement that nets to 0 inside the selection.
- Why: It is the simplest reading of "zero when both sides lie inside the selection".
- Cost of change: medium

## 2026-12-20 Every statement number links to a plain list of its bookings

- Type: decision
- Phase: phase 10
- What: Every number, sums, surplus and transfer lines included, links to a page with date, other party, account, amount counted and a "no receipt" badge, each row linking to the booking with its receipts; the core list component is not used because its filters take no period.
- Why: EUR-07 asks for the way from a number to its bookings and receipts.
- Cost of change: low

## 2026-12-20 Statement addresses

- Type: decision
- Phase: phase 10
- What: The statement uses GET /finance/statement, /finance/statement/bookings, /finance/statement/pdf and /finance/statement/table with year or from/to and areas[] (bookings also lines[]), so they can be bookmarked.
- Why: They stay inside the module's own prefix like its other pages.
- Cost of change: medium

## 2026-12-20 Statement download names

- Type: decision
- Phase: phase 10
- What: Downloads are named "Einnahmen-Überschuss-Rechnung-<from>-<to>.pdf" and ".xlsx", with ASCII fallbacks statement.pdf and statement.xlsx.
- Why: The name tells the period like the other exported lists.
- Cost of change: low

## 2026-12-20 The statement PDF is split into tables and caches under var/

- Type: decision
- Phase: phase 10
- What: The PDF carries club name, title, period, areas, creation day, the warning about bookings without category and "Seite X von Y"; long transfer lists are split into tables of at most 100 rows, and Dompdf keeps fonts cache and temporary files under var/dompdf/.
- Why: One table of 1000 rows needs 148 MB (E109), and shared hosting gives no write access to vendor/.
- Cost of change: low

## 2026-12-20 The table file writer takes euro cells and formatted rows

- Type: decision
- Phase: phase 10
- What: SpreadsheetWriter::write() also accepts Euro values and writes them as exact euro number cells, and a new writeRows() takes rows with bold, blank rows and column widths.
- Why: It extends the interface without breaking it and delivers the euro cell due in phase 10.
- Cost of change: low

## 2026-12-20 The statement PDF renderer lives in the finance module

- Type: decision
- Phase: phase 10
- What: StatementPdf in the finance module renders the PDF; there is no core PDF component.
- Why: Nothing else needs PDFs yet, and a phase may not add a component.
- Cost of change: low

## 2026-12-20 The slot finance.statement.actions is not built yet

- Type: decision
- Phase: phase 10
- What: The slot for module actions on the statement named in ARCHITECTURE.md is not built in phase 10.
- Why: No requirement or test uses it, as with the other finance slots.
- Cost of change: low

## 2026-12-20 A pending upload that became refused is dropped with a message

- Type: decision
- Phase: phase 09
- What: When a pending upload is refused at its preview, import or discard (another import set the IBAN meanwhile, a year was closed), the upload is dropped, the reason is shown as a message and the upload page opens again.
- Why: A refused file stays refused, so keeping it would only repeat the error.
- Cost of change: low

## 2026-12-20 Entries the intake refuses count as unreadable in the preview

- Type: decision
- Phase: phase 09
- What: Entries the intake will not book (before the opening date, in a closed year, amount zero) are counted and shown under "Nicht lesbar" with their own reason; after an import or a discard the page returns to the booking list at `/finance`, filtered to the account.
- Why: Three counts as in the mockup, and no new address for the booking list.
- Cost of change: low

## 2026-12-20 A ZIP without any recognised file is refused

- Type: decision
- Phase: phase 09
- What: A ZIP in which no format recognises any entry is refused as not recognised, like a single unrecognised file.
- Why: There is nothing to preview and no source to report.
- Cost of change: low

## 2026-12-20 The reasons of an import format are translated in its module's domain

- Type: decision
- Phase: phase 09
- What: The translation domain of the unreadable reasons of a format is the module named in its namespace (`finance` for the shipped formats).
- Why: `FileFormatInterface` has no method for it; a `domain()` method would be the later replacement.
- Cost of change: low

## 2026-12-20 The preview checks known, zero, before opening and closed year in that order

- Type: decision
- Phase: phase 09
- What: The intake preview gives an entry the first reason that applies of known, zero amount, before the opening date and closed year; the preview reads closed years without a lock, the commit checks them again with the lock.
- Why: One reason per entry, and only the commit needs the guarantee of the lock.
- Cost of change: low

## 2026-12-20 The change log shows an imported booking like a created one

- Type: decision
- Phase: phase 09
- What: The change log page shows an entry of the action "Importiert" like one of "Angelegt", with the fields of the booking, under the text "Importiert".
- Why: Otherwise the first entry of an imported booking would be an empty row.
- Cost of change: low

## 2026-12-20 Test fixtures of the import lie in tests/Fixtures/import

- Type: decision
- Phase: phase 09
- What: The synthetic import files lie in the existing folder `tests/Fixtures/import/`, not in `tests/fixtures/` as SPEC.md writes.
- Why: The fixture folder of the tests already exists with that spelling.
- Cost of change: low

## 2026-12-20 Where the import is reached

- Type: decision
- Phase: phase 09
- What: The import is opened from a button "Importieren" on the bookings page, an action "Import" per bank or PayPal account in the account list; the bookings page names the last import (IMP-13); the date there and in the balances column is the day of the import.
- Why: The places where the treasurer already looks at accounts, without a new menu entry.
- Cost of change: low

## 2026-12-20 Imported bookings are logged as "Importiert"; the preview shows the balance after the import

- Type: decision
- Phase: phase 09
- What: Imported bookings get their own change-log action "Importiert", and the preview shows the balance computed after the import next to the file's closing balance, as in the mockup.
- Why: The change log tells imported from typed bookings; the comparison is what IMP-04 asks for before importing.
- Cost of change: low

## 2026-12-20 Uploads waiting for their preview are kept 24 hours

- Type: decision
- Phase: phase 09
- What: An upload waiting for its preview lies under `<data dir>/import/<token>/`, readable only by the person who uploaded it, and anything older than 24 hours is deleted at the next upload; on import the file goes into FileStorage, linked by `finance__intake.file_id`.
- Why: The preview and the import are two requests; the simplest store that needs no table.
- Cost of change: low

## 2026-12-20 Rules of the import preview

- Type: decision
- Phase: phase 09
- What: Entries dated before the account's opening date or in a closed year are shown with that reason and not imported; an id repeated within one upload counts as known; "Importieren" with nothing new still records an import.
- Why: The preview never offers what the booking rules would refuse, and the balance check and the note on the last import stay current.
- Cost of change: low

## 2026-12-20 Broken and unrecognised import files

- Type: decision
- Phase: phase 09
- What: A file a format recognises but cannot read becomes one unreadable line in the preview, inside a ZIP or alone; a single file no format recognises is refused.
- Why: genkgo/camt cannot tell the two apart, so recognition is decided by the namespace first (E104).
- Cost of change: low

## 2026-12-20 How camt entries become bookings

- Type: decision
- Phase: phase 09
- What: Only booked entries in EUR with a booking date are imported (the rest are unreadable); each entry becomes one booking from its first transaction detail; the purpose is all text lines joined with a space; the bank's booking label stands in for a missing counterparty or purpose.
- Why: The bank's files have one detail per entry and fee entries without parties (E103).
- Cost of change: low

## 2026-12-20 PayPal fees get the category "Gebühren" when it exists

- Type: decision
- Phase: phase 09
- What: The fee part of a PayPal booking gets the expense category "Gebühren" when it exists and is not archived, otherwise none.
- Why: The category hint `fee` of ARCHITECTURE needs a concrete category, and one named so is the obvious one.
- Cost of change: low

## 2026-12-20 How PayPal rows become bookings

- Type: decision
- Phase: phase 09
- What: A row is decided by its balance impact: Credit/Haben and Debit/Soll rows are imported whatever their status, Memo rows, unknown values and other currencies are unreadable, and without that column the sign of the net amount decides; the closing balance is the balance of the latest row, the counterparty the name or else the other e-mail address, the purpose the first filled of subject, item title, note and type, the date as stated.
- Why: A pending withdrawal is already in PayPal's balance, and the type texts are not reliable (E107).
- Cost of change: low

## 2026-12-20 The identifier of an account is optional and learned from the first import

- Type: decision
- Phase: phase 09
- What: The account form gets an optional field "IBAN oder PayPal-Adresse", stored normalised; an account without one accepts any fitting file and takes the IBAN of its first import; a PayPal file is checked only by account kind.
- Why: A PayPal file names no account, and existing accounts have no identifier yet.
- Cost of change: low

## 2026-12-20 Import formats say which kind of account they fit

- Type: decision
- Phase: phase 09
- What: `FileFormatInterface` gets `fits(AccountKind)`, and a file whose format does not fit the account's kind is refused as belonging to another account.
- Why: A PayPal file names no account, so the IBAN check alone would let it into a bank account.
- Cost of change: low

## 2026-12-20 The import reads a ZIP in memory

- Type: decision
- Phase: phase 09
- What: A ZIP is read in memory with at most 1000 entries, 5 MB per entry and 50 MB in all, only flat `*.xml` names, instead of being unpacked into a temporary folder; each entry is written to a temporary file only for `parse(path)`.
- Why: No temporary folder to clean up, no path tricks in entry names, and a guard against oversized archives (E106).
- Cost of change: low

## 2026-12-20 Years are closed one by one, in any order and for good

- Type: assumption
- Phase: phase 08
- What: Only calendar years that are over can be closed, in any order, after a confirmation, and there is no way to reopen one.
- Why: FIN-12 asks for protection; a correction is a new booking in an open year.
- Cost of change: low

## 2026-12-20 The closing page counts what is missing and stops nothing

- Type: assumption
- Phase: phase 08
- What: The page for closing shows how many bookings of each year lack a receipt or a category, and the year can be closed anyway.
- Why: Some receipts never arrive; the hint is enough.
- Cost of change: low

## 2026-12-20 A closed year takes no receipts

- Type: assumption
- Phase: phase 08
- What: In a closed year receipts can be neither added nor removed, so a missing receipt cannot be handed in later.
- Why: The receipts belong to what was checked when the year was closed.
- Cost of change: low

## 2026-12-20 No booking moves into or out of a closed year

- Type: assumption
- Phase: phase 08
- What: A booking cannot be moved into or out of a closed year, and a transfer whose sides lie in two years can be neither paired nor undone once one of the years is closed.
- Why: Both would change the closed year.
- Cost of change: low

## 2026-12-20 Closing protects bookings, not accounts and categories

- Type: assumption
- Phase: phase 08
- What: Names of accounts, categories and areas, the sphere of a category and the opening balance of an account can still be changed and change how a closed year is shown.
- Why: FIN-12 names bookings only.
- Cost of change: low

## 2026-12-20 What counts as without receipt and without category

- Type: assumption
- Phase: phase 08
- What: Every regular booking, income included, counts as without receipt until it has one, unless FIN-18 exempts it, and as without category as soon as one part has none; transfers never count, and closed years stay in the numbers.
- Why: The dashboard and the lists must agree, with one rule that is easy to explain.
- Cost of change: low

## 2026-12-20 The two finance cards are always shown

- Type: assumption
- Phase: phase 08
- What: The cards for missing categories and receipts are always shown and turn green at 0.
- Why: A card that disappears leaves open whether anything was counted.
- Cost of change: low

## 2026-12-20 Any number of receipts per booking, one at a time

- Type: assumption
- Phase: phase 08
- What: A booking, also a transfer, can have any number of receipts, added one at a time, up to 25 MB each in the Docker installation.
- Why: The simplest form that covers an invoice with its proof of payment.
- Cost of change: low

## 2026-12-20 Types of receipts

- Type: assumption
- Phase: phase 08
- What: Receipts are PDF, JPEG, PNG, WebP or HEIC and are downloaded, not shown in the page; the file field names the first four only, so that an iPhone hands over a JPEG, and the server also takes HEIC.
- Why: A photo that arrives unconverted should not be refused; not tried on a real phone.
- Cost of change: low

## 2026-12-20 Removing a receipt deletes the file for good

- Type: assumption
- Phase: phase 08
- What: Removing a receipt asks first and deletes the file; its name stays in the change log.
- Why: A mistaken upload must not stay on the server.
- Cost of change: medium

## 2026-12-20 The change log stands on the page of the booking

- Type: assumption
- Phase: phase 08
- What: Everyone who may read a booking sees its log, which also shows when it was created and names accounts, areas and categories as they were at that time; bookings from before phase 08 have no entries for the past.
- Why: Later renaming must not change what the log says.
- Cost of change: medium

## 2026-12-20 One guard row protects a closed year

- Type: decision
- Phase: phase 08
- What: Every write of a booking takes the single row of `finance__year_guard` shared before it locks its bookings, and closing a year takes it exclusively.
- Why: A second check after the write lets writes through, and a row per year can deadlock (E93 to E95).
- Cost of change: low

## 2026-12-20 The change log stores changed fields only

- Type: decision
- Phase: phase 08
- What: `before` and `after` hold only the fields that differ, with names as text (a category with its kind when one of the other kind has the same name) and the other side of a transfer as its booking number.
- Why: Keeps the log readable without the records it names.
- Cost of change: medium

## 2026-12-20 `PrincipalNames` turns an account key into a name

- Type: decision
- Phase: phase 08
- What: A class of the core gives the display name behind a stored account key and knows only the administrator until phase 16.
- Why: The closing of a year and the log show who did it.
- Cost of change: low

## 2026-12-20 Download links of mass mail bypass Turbo

- Type: decision
- Phase: phase 08
- What: The links to attachments in mass mail carry `data-turbo="false"`.
- Why: Otherwise the progress bar stays (E101).
- Cost of change: low

## 2026-12-20 A form is sent once

- Type: decision
- Phase: phase 08
- What: The submit button of every form stays disabled after a successful answer.
- Why: A click between the answer and the new page stored a file twice (E100).
- Cost of change: low

## 2026-12-20 Locks of background work and step runs live in the database

- Type: decision
- Phase: change
- What: Background work, update, backup and restore lock through Symfony Lock in the table `core__lock` of the installation's database; the file lock of `vereinshafen:cron` moves there in phase 20 (E89).
- Why: A web space may keep files on network storage where a file lock does not exclude, which cannot be tested locally, and a run in steps has to stay exclusive across requests.
- Cost of change: medium

## 2026-12-20 The backup archive is a series of small gzip members

- Type: decision
- Phase: change
- What: The backup stays one `.tar.gz` that `tar` reads, written by the application itself as gzip members of at most 8 MiB with `manifest.json` first; restore accepts only archives the application wrote (E88).
- Why: Only small members can be written and read in steps of seconds with bounded memory; nothing of the backup is built yet, so no archive of another shape exists.
- Cost of change: high

## 2026-12-20 Without a second process, module work runs in a request of its own

- Type: decision
- Phase: change
- What: Where `proc_open` is missing, reading a manifest, the start check, the trial start, the migrations of a module and compiling its assets run in a request the browser makes to `/system/modules/run/{token}`; a run that started and left no result counts as failed (E87). With a command line the process stays.
- Why: A broken module must not take the page that switches it on down with it; a call of the server to itself is blocked on many hosters, a request of the browser is not.
- Cost of change: medium

## 2026-12-20 Self-service is a topic of the members module, the accounts belong to login

- Type: decision
- Phase: change
- What: The member accounts, the invitation, and the password pages belong to the core module `login`, which requires `members`; the data page and the switch "edit own data" are a topic of the core module `members`, not a module of their own.
- Why: The self-service changes only member data and needs nothing but the key of the logged-in principal; a further always-on module would add a package without adding a boundary, as with the file import inside finances.
- Cost of change: low
- Replaces: 2026-12-20 The login core module owns the member accounts

## 2026-12-20 Without environment variables the configuration is the file .env.local.php

- Type: decision
- Phase: change
- What: The installation in the browser writes `DATABASE_URL`, `APP_SECRET`, `APP_URL` and `APP_ENV` into `.env.local.php` in the application folder; the names and the start check of OPS-03 stay the same.
- Why: Shared hosting has no way to set environment variables, and Symfony reads this file in their place without further code.
- Cost of change: medium

## 2026-12-20 The draft for login, self-service and shared hosting fits

- Type: approval
- Phase: change
- What: The user accepted the draft of the change: the requirements IAM-01, IAM-03 to IAM-10, ROLE-06 to ROLE-08, MEM-15, MEM-16, SELF-01 to SELF-04, HOST-01 to HOST-11, HOST-13, HOST-14 and DOC-07 with their test levels, the phases 16 to 20 before phase 11, and the listed assumptions.
- Why: User: "Passt so".
- Cost of change: high

## 2026-12-20 Backup and restore in the browser on shared hosting

- Type: decision
- Phase: change
- What: A backup is made in the browser as the same archive the server command writes, in small steps that continue (as the browser update), kept in the data directory outside the web directory and downloaded only with the right for it or fetched by file access (HOST-13); it is restored only into a fresh installation, offered by the installation in the browser, from an archive put into a folder by file access or, if small, uploaded (HOST-14). Not built: backups by schedule and restoring over a running installation.
- Why: User: "Ja, so bauen", on this proposal; a server command does not exist on shared hosting, and the common archive is the way to move between shared hosting and Docker. Rejected: pointing to the hoster's backup only.
- Cost of change: medium

## 2026-12-20 The hints without members who have left are proven by the existing tests

- Type: decision
- Phase: phase F2
- What: Card, banner, mark and filter are corrected in one plan, the existing tests of MEM-13 and MEM-14 are changed to the new promise instead of adding new ones, and they run once against MariaDB too.
- Why: All four share one query condition, and each promise already has its test.
- Cost of change: low

## 2026-12-20 Status "Ausgetreten" with "Pflichtwert fehlt" gives an empty list

- Type: assumption
- Phase: phase F2
- What: Choosing the status "Ausgetreten" together with the filter for missing required values shows the usual empty list; neither selection is hidden or switched off because of the other.
- Why: It follows from leaving out members who have left and needs no special case in the list.
- Cost of change: low

## 2026-12-20 The members card and the member list name different totals

- Type: assumption
- Phase: phase F2
- What: Once somebody has left, the card counts only the current members while the line above the list still names all members and how many have left; the user guide explains the difference.
- Why: The list keeps showing everybody, the card only those the club still looks after.
- Cost of change: low

## 2026-12-20 Member login, self-service and shared hosting move into milestone 1

- Type: change
- Phase: change
- What: Milestone 1 also builds the login of members (IAM-01, IAM-03 to IAM-10, IAM-14, ROLE-06 to ROLE-08, MEM-15; phases 16 and 17), the self-service (SELF-01 to SELF-04, MEM-16; phase 18) and operation on shared hosting without a command line (HOST-01 to HOST-11, HOST-13, HOST-14, DOC-07; phases 19 and 20, which also takes backup and restore, OPS-05 and OPS-06, from phase 11; the check by hand in 11); the login providers with roles as groups and the fee reminder stay "Later". Running the product on shared hosting keeps two ways side by side: commands for an operator with a server or Docker, the browser and file access for an operator without a command line.
- Why: User: "Wir ziehen übrigens noch folgende Punkte in Meilenstein 1: Login (ohne OIDC, SCIM, LDAP oder SAML) - nur die reine Option für Login; Self-Service - aber ohne Fee Reminder; Operation on Shared Hosting". The user was told that shared hosting is several phases and the riskiest part.
- Cost of change: medium
- Replaces: 2026-12-20 Shared hosting without a command line becomes a goal, built later

## 2026-12-20 First version: file import, mass mail, member login, self-service

- Type: change
- Phase: change
- What: The first version has manual booking, the statement file import, mass mail, the login of members and the self-service; fee reminder, FinTS, PayPal and the login providers come later.
- Why: The user picked mass mail and the file import on 2026-12-19 and added login and self-service on 2026-12-20.
- Cost of change: low
- Replaces: 2026-12-19 First version: file import and mass mail, no further extensions

## 2026-12-20 How members log in and maintain their data is decided in decisions/member-login.md

- Type: decision
- Phase: change
- What: Logging in is a right carried by a role; rights reach a member through roles only, granted on the member's page; access comes by an invitation the administrator sends; the e-mail address is the login name; the administrator stays a separate account; leaving blocks and deleting deletes the account; every administrative task gets a right; a granting role names the roles it may grant and holds where it is held; a member changes contact data and released custom fields, a new e-mail address holds after confirmation, changes are logged without values and mailed to the administrator. Every point with the user's words and the rejected options is in `decisions/member-login.md`, sections 1.1 to 2.6.
- Why: Answers of the user in the discussion of 2026-12-20; authentication is a decision with high consequences.
- Cost of change: high

## 2026-12-20 An equal name of members gives a hint, an equal e-mail address is refused

- Type: change
- Phase: change
- What: Saving a member whose name another member already has shows a hint and saves (MEM-10); a second member with an e-mail address another member has is refused, an empty address stays allowed (MEM-15), so two members never share an address, also not for mass mails.
- Why: User: "Ich denke die E-Mail sollte dann eindeutig sein", asked for whom: "Für alle Mitglieder"; the e-mail address is the login name.
- Cost of change: medium
- Replaces: 2026-12-20 An equal name or e-mail address of members gives a hint only
- Replaces: 2026-12-20 Members sharing an address each get their own mail

## 2026-12-20 Shared hosting is tested in a local rebuild and checked once at Hetzner

- Type: decision
- Phase: change
- What: The automated tests of shared hosting run in a local environment without a command line (Apache with PHP, MariaDB 11.8, no shell, no Composer, web directory not changeable); at the end of the milestone the user checks installation, a mail and an update by hand on the own Hetzner Webhosting (HOST-11). MariaDB 11.8 LTS becomes supported besides 12.3; MySQL stays unsupported, and shared hosting has no PostgreSQL. The facts are in `research/shared-hosting.md`.
- Why: User: "Dann beides: lokal testen und am Ende bei Hetzner prüfen".
- Cost of change: medium

## 2026-12-20 Assumptions of the draft for login, self-service and shared hosting

- Type: assumption
- Phase: change
- What: Shown to the user with the draft on 2026-12-20 and accepted ("Passt so"): everything marked "Assumed" in `decisions/member-login.md` (among it: invitation valid 7 days, confirmation link 24 hours, password of at least 12 characters, no "my data" page while "edit own data" is off, the member does not see the log, role grants are not in the log, revoking follows the selection of granting, "all roles" includes later roles, rights without areas hold completely in a role granted for one area); a page only the administrator reached so far takes the right of the task or module it belongs to; on shared hosting a module is still copied by file access, and the supported web server is Apache.
- Why: The simplest reading of what the user decided; the user was asked whether the draft with these assumptions fits.
- Cost of change: low

## 2026-12-20 Members who have left are left out of the hints and the card

- Type: change
- Phase: feedback
- What: The members card counts only members who have not left and drops "aktiv"; the number without an e-mail address, the hint, the banner, the mark and the filter for missing required values leave out members who have left.
- Why: User: "Sollten sie nicht. Ausgetretene Mitglieder werden nicht mehr gepflegt und sind für Dokumentation noch vorhanden", and on the headline number "Nein, ohne Ausgetretene".
- Cost of change: low
- Replaces: 2026-12-20 The hints on members count those who have left too; 2026-12-20 "Active" on the members card means not left

## 2026-12-20 Bookings are entered as Ausgabe or Einnahme with a positive amount

- Type: assumption
- Phase: phase 07
- What: A booking is entered as "Ausgabe" or "Einnahme" with a positive amount, and split parts are typed in the same direction.
- Why: A forgotten minus sign would go unnoticed.
- Cost of change: low

## 2026-12-20 The category of a booking is optional and not bound to its direction

- Type: assumption
- Phase: phase 07
- What: A booking may have no category, and any category fits any booking, so a refund reduces an expense category.
- Why: A refund belongs to the category it corrects, and a booking can be entered before its category is settled.
- Cost of change: low

## 2026-12-20 A booking needs a purpose but no counterparty

- Type: assumption
- Phase: phase 07
- What: The counterparty may stay empty, the purpose may not.
- Why: Cash takings often have no counterparty.
- Cost of change: low

## 2026-12-20 Accounts, bookings and categories cannot be deleted

- Type: assumption
- Phase: phase 07
- What: Only categories can be archived; a booking entered by mistake is edited or offset by a counter-booking.
- Why: No requirement names deletion, and the year closing corrects by new bookings.
- Cost of change: low

## 2026-12-20 Split and paired bookings keep their amount

- Type: assumption
- Phase: phase 07
- What: A split booking keeps its amount until it is merged into one part, a paired transfer its account and amount until it is undone.
- Why: Otherwise the parts or the pair would no longer match.
- Cost of change: low

## 2026-12-20 The area of an unsplit booking follows its account

- Type: assumption
- Phase: phase 07
- What: When the account of an unsplit booking changes, its area changes too, if it was the area of the old account.
- Why: FIN-04 takes the area from the account.
- Cost of change: low

## 2026-12-20 No booking before the opening balance of its account

- Type: assumption
- Phase: phase 07
- What: A booking dated before the account's opening balance is refused.
- Why: It would count twice.
- Cost of change: low

## 2026-12-20 Balances count up to today

- Type: assumption
- Phase: phase 07
- What: The shown balances leave out bookings dated later than today.
- Why: A balance says what is there now.
- Cost of change: low

## 2026-12-20 Both sides of a transfer fit each other

- Type: assumption
- Phase: phase 07
- What: The two sides of a transfer lie on different accounts and have exactly opposite amounts.
- Why: Anything else is no movement between two accounts.
- Cost of change: low

## 2026-12-20 A transfer may lack its other side, and marking removes the categories

- Type: assumption
- Phase: phase 07
- What: A booking can be marked as a transfer before its other side exists and loses its categories; undoing makes both sides regular bookings without a category.
- Why: The other account may be entered later, and a transfer is neither income nor expense.
- Cost of change: low

## 2026-12-20 A transfer between areas is corrected by a counter-transfer

- Type: assumption
- Phase: phase 07
- What: A transfer between areas cannot be edited or split; one in the other direction corrects it.
- Why: It is the simplest way that fits the requirements.
- Cost of change: low

## 2026-12-20 Tax spheres need a sphere on every category first

- Type: assumption
- Phase: phase 07
- What: The switch for tax spheres can be turned on only once every category, archived ones included, has a sphere; the starter list comes without spheres.
- Why: FIN-14 says every category, and choosing spheres for the club would be tax advice.
- Cost of change: low

## 2026-12-20 The starter list of categories

- Type: assumption
- Phase: phase 07
- What: It has 6 income and 8 expense categories, mostly from the mockups, and the kind of a category is fixed once it is created.
- Why: Changing the kind would turn past income into expense.
- Cost of change: low

## 2026-12-20 Reading one area shows every booking with a part in it

- Type: assumption
- Phase: phase 07
- What: Whoever may read an area sees its accounts and every booking with a part in it, including the parts in other areas.
- Why: A booking shown in part would not add up.
- Cost of change: medium

## 2026-12-20 The right finance.configure covers accounts, categories and spheres

- Type: assumption
- Phase: phase 07
- What: One right covers setting up accounts, categories and tax spheres.
- Why: They are set up by the same person.
- Cost of change: low

## 2026-12-20 The comparison with the closing balance stands in the list of accounts

- Type: assumption
- Phase: phase 07
- What: The comparison stands in the list of accounts, not above the bookings as in the mockup.
- Why: The filter of the booking list works in place, so a balance above it would go stale.
- Cost of change: low

## 2026-12-20 Parts of the finance schema and interface come with the phase that needs them

- Type: decision
- Phase: phase 07
- What: The import columns and account identifier come with phase 09, receipts, closed years, change log and `finance.close` with phase 08; the note on a part, archiving an account and the slots and events of the module have no phase yet and are to be taken up by the phase that first uses them (08 to 10).
- Why: Nothing uses them in phase 07, and adding them later is a plain migration.
- Cost of change: low

## 2026-12-20 Phase 07 adds no end-to-end test

- Type: decision
- Phase: phase 07
- What: The finance tests of phase 07 run in PHPUnit, the database ones on PostgreSQL and MariaDB.
- Why: The browser test of the finances is FIN-15 in phase 08.
- Cost of change: low

## 2026-12-20 Cards and boxes of the dashboard stand in two rows

- Type: decision
- Phase: phase 15
- What: The boxes start a row of their own below the cards, not in one row as in the mockup.
- Why: UI-05 wants the boxes below the cards, and with few cards a single row would put a box beside them.
- Cost of change: low

## 2026-12-20 Places of the dashboard parts

- Type: decision
- Phase: phase 15
- What: Default order of the cards: 400 bookings without category, 300 without receipt, 200 members; of the boxes: 200 balances, 100 mass mails.
- Why: The order of the mockup, with gaps for other modules.
- Cost of change: low

## 2026-12-20 Choices of the filter for missing required values

- Type: decision
- Phase: phase 15
- What: The selection offers "Alle Angaben" and "Pflichtwert fehlt".
- Why: Same form as "Alle Status" and "Alle Ränge".
- Cost of change: low

## 2026-12-20 A member lacking several required values counts once

- Type: assumption
- Phase: phase 15
- What: The mark in the member list reads "Pflichtwert fehlt" and does not name the fields; the member form shows them with a star.
- Why: The number is one of members, and the list stays short.
- Cost of change: low

## 2026-12-20 The member list has a selection for missing required values

- Type: assumption
- Phase: phase 15
- What: Beside status and rank stands a third selection with "Pflichtwert fehlt", only while a required field exists that can be missing; it combines with search, the other filters and the export.
- Why: Banner and dashboard need a filtered list to open, and filters already work this way.
- Cost of change: low

## 2026-12-20 Whoever may view members sees the hints on missing values

- Type: assumption
- Phase: phase 15
- What: Banner and marks appear also without the right to edit; the banner stays while the list is filtered and disappears once nobody lacks a value.
- Why: The hint reveals nothing the list does not show.
- Cost of change: low

## 2026-12-20 The members card always names its numbers, the hint only when needed

- Type: assumption
- Phase: phase 15
- What: The number of members and of those without an e-mail address are named also when they are 0; the hint on missing required values appears from one member on.
- Why: A constant card is read faster, and a hint without a cause would be noise.
- Cost of change: low

## 2026-12-20 The dashboard shows the three newest mass mails without drafts

- Type: assumption
- Phase: phase 15
- What: The box lists three mass mails as in the mockup and leaves drafts out.
- Why: Drafts have not been sent.
- Cost of change: low

## 2026-12-20 The date of a mass mail on the dashboard is the day its sending ended

- Type: assumption
- Phase: phase 15
- What: The date is the day the sending ended or was stopped, and the day of creation while it is still being sent; the newest date comes first.
- Why: That is the day the members received it.
- Cost of change: low

## 2026-12-20 Recipients on the dashboard are those with an e-mail address

- Type: assumption
- Phase: phase 15
- What: The number of recipients of a mass mail leaves out members without an e-mail address.
- Why: No mail goes to them.
- Cost of change: low

## 2026-12-20 Failed mails decide the badge of a mass mail

- Type: assumption
- Phase: phase 15
- What: The badge says "<n> fehlgeschlagen" as soon as mails failed, otherwise "Wird gesendet", "Gestoppt", "<n> unklar" or "Gesendet".
- Why: Failures are what the user has to act on.
- Cost of change: low

## 2026-12-20 The box of the mass mails leads to their pages

- Type: assumption
- Phase: phase 15
- What: The subject opens the page of the mass mail; without any sent so far the box says so and still offers "Serienmail schreiben".
- Why: The box is the short way to what it shows.
- Cost of change: low

## 2026-12-20 Each part of the dashboard follows the right of its module

- Type: assumption
- Phase: phase 15
- What: The members card needs the right to view members, the box of the mass mails the right to send mass mails; an account with neither sees neither (reading of success criterion 4 of phase 15).
- Why: Rights are asked where the linked pages ask them.
- Cost of change: low

## 2026-12-20 An empty dashboard only greets

- Type: assumption
- Phase: phase 15
- What: Without any card or box it says "Moin <name>." and below that nothing is pending, instead of the sentence about modules not set up yet.
- Why: The old sentence is wrong once modules fill the dashboard.
- Cost of change: low

## 2026-12-20 The dashboard of the mockup is built, each part with its module

- Type: change
- Phase: change
- What: The dashboard shows what the agreed mockup shows (greeting, cards for bookings without category and without receipt and members, the balances and the latest mass mails) except the card of the last import, which the user dropped on 2026-12-22: members card and mass mails in the new phase 15, the balances in phase 07, the booking cards in phase 08 (UI-05, MEM-14, MASS-09, FIN-16, FIN-17).
- Why: User pointed to the mockup ("Wenn ich das Mockup so ansehe sollte es aber vorhanden sein") and answered "Ja, die ganze"; no requirement had promised the content of the dashboard, so nothing of it was built.
- Cost of change: low

## 2026-12-20 Members lacking a required value are pointed out in three places

- Type: change
- Phase: change
- What: (Q14) A custom field that becomes required leaves existing members as they are, and they are pointed out by a hint on the members card of the dashboard, a banner above the member list and a mark at each member; banner and dashboard hint lead to the list filtered to them, and the members card also names the members without an e-mail address (MEM-13, MEM-14).
- Why: User: "Dann aber bitte mit einem Hinweis", named the three places and "Ja, Banner und Dashboard-Hinweis sollen zur gefilterten Liste führen"; that the card shows both hints follows the mockup and was put to the user, who did not object.
- Cost of change: low

## 2026-12-20 The version of a module is compared before the start check

- Type: decision
- Phase: phase 14
- What: The comparison runs when a folder is taken in, when a module is switched on or taken over and in every update, not inside the start check.
- Why: Every way to the start check already passes it, and inside it a fitting module would be blamed for another one.
- Cost of change: low

## 2026-12-20 The tests of the example module move out with it

- Type: decision
- Phase: phase 14
- What: `tests/Example/` is deleted here; MOD-06, MOD-09, UI-01 and MEM-07 stay covered by other tests of this repository.
- Why: The tests belong to the module.
- Cost of change: low

## 2026-12-20 A pushed release tag of the example module is never moved

- Type: decision
- Phase: phase 14
- What: A repair of a release gets the next patch version.
- Why: Others may already have loaded the tag.
- Cost of change: low

## 2026-12-20 A module that does not fit is listed as faulty

- Type: assumption
- Phase: phase 14
- What: A copied module whose stated versions do not fit is listed as "Fehlerhaft" with the reason once the module page is opened, and trying to switch it on leaves it off with the same reason.
- Why: MOD-15 asks that the page says why, and faulty modules are already shown this way.
- Cost of change: low

## 2026-12-20 The reason for a module that does not fit is in English

- Type: assumption
- Phase: phase 14
- What: The message names the versions the module fits and the version that runs, in English.
- Why: Every other message of a faulty module is the program's own, in English.
- Cost of change: low

## 2026-12-20 An update switches off a module that no longer fits

- Type: assumption
- Phase: phase 14
- What: A module that was on and does not fit after an update of Vereinshafen is switched off by that update and shows the reason; its data stays.
- Why: A module running against a version it does not fit could stop the whole application.
- Cost of change: low

## 2026-12-20 A module that fits again is switched on by the administrator

- Type: assumption
- Phase: phase 14
- What: After an update that makes a module fit again it stays off with its old reason until the administrator switches it on.
- Why: Nothing is switched on without a step of the administrator.
- Cost of change: low

## 2026-12-20 A faulty module gets a clean state with a new folder that fits

- Type: assumption
- Phase: phase 14
- What: When a faulty module that is off gets a new folder that fits, the old reason disappears and it is listed as "Ausgeschaltet".
- Why: The old reason belongs to files that are gone.
- Cost of change: low

## 2026-12-20 A module with unreadable files shows the version as the reason

- Type: assumption
- Phase: phase 14
- What: A module for another version whose files this version cannot read is listed under "Nicht verwendet" with the version as the reason.
- Why: The version is the cause the administrator can act on.
- Cost of change: low

## 2026-12-20 The tables of a module that does not fit are not touched

- Type: assumption
- Phase: phase 14
- What: The update runs no migrations for a module that does not fit.
- Why: Its migrations were not written for this version.
- Cost of change: low

## 2026-12-20 Modules copied in before phase 14 have to add their statement

- Type: assumption
- Phase: phase 14
- What: A module that states no versions is switched off by the next update until its author adds the statement.
- Why: MOD-15 refuses a module that states none, and no module of others exists yet.
- Cost of change: low

## 2026-12-20 The example module starts with release 1.0.0 for ^0.1

- Type: assumption
- Phase: phase 14
- What: The first release is 1.0.0, states `^0.1`, and its archive `vereinshafen-example-1.0.0.zip` holds the one folder `example`.
- Why: 1.0.0 is the version the module already states.
- Cost of change: low

## 2026-12-20 The example repository starts with a fresh history and a German README

- Type: assumption
- Phase: phase 14
- What: Its history does not contain the commits of this repository, and its README is German.
- Why: The documentation of the project is German, and the old commits mix it with the application.
- Cost of change: low

## 2026-12-20 The example module is tested on every push, on request and weekly

- Type: assumption
- Phase: phase 14
- What: Its tests run on PostgreSQL and MariaDB; GitHub may switch the weekly run off after 60 days without activity.
- Why: The weekly run notices when a change of the application breaks the module.
- Cost of change: low

## 2026-12-20 A release of the example module needs green tests

- Type: assumption
- Phase: phase 14
- What: The release is made only if the tests pass.
- Why: A release must not publish a module whose tests fail.
- Cost of change: low

## 2026-12-20 The test mail may take up to 5 minutes before the page gives up

- Type: decision
- Phase: phase 13
- What: The time limit of the request that sends the test mail is 300 instead of 90 seconds.
- Why: Each step of the handing over may wait 30 seconds for the mail server.
- Cost of change: low

## 2026-12-20 MASS_05 also sends an attachment chosen in the browser

- Type: decision
- Phase: phase 13
- What: The end-to-end test MASS_05 picks a file in the form and checks that it arrives.
- Why: PHPUnit cannot see files lost by the browser's upload queue (E68).
- Cost of change: low

## 2026-12-20 The PHP limits of uploads apply to every image

- Type: decision
- Phase: phase 13
- What: 25M per file, 30M per request and no error display are set in the `runtime` stage of the Dockerfile, so the tools image has them too and needs a rebuild.
- Why: Tests and installation run with the same limits.
- Cost of change: low

## 2026-12-20 An unreachable server does not use up the sending limit

- Type: decision
- Phase: phase 13
- What: A mail that was not handed over (no connection, a temporary refusal, a missing file) gives its place back; a finally refused or unclear one uses it up.
- Why: An outage could otherwise use up a daily limit.
- Cost of change: low

## 2026-12-20 Choosing several files attaches those that fit

- Type: decision
- Phase: phase 13
- What: The files that fit are attached and the others are named; the text typed so far is saved into the draft as well.
- Why: One file too large should not cost the others.
- Cost of change: low

## 2026-12-20 10 MB of attachments are 10 x 1024 x 1024 bytes

- Type: decision
- Phase: phase 13
- What: The limit counts all files of a mass mail together in binary megabytes.
- Why: PHP and the file managers people compare with count this way.
- Cost of change: low

## 2026-12-20 Files are deleted after the caller's commit

- Type: decision
- Phase: phase 13
- What: A crash in between can leave an unused file on disk, never a mass mail without its file.
- Why: The unused file is the harmless side.
- Cost of change: low

## 2026-12-20 `FileStorage::store()` takes a path when it gets a string

- Type: decision
- Phase: phase 13
- What: The file at that path is copied into the storage; content as a string is not accepted.
- Why: ARCHITECTURE.md left it open, and large files stay out of the memory.
- Cost of change: medium

## 2026-12-20 The addresses of the mass mail rework

- Type: decision
- Phase: phase 13
- What: POST `/mass-mail/{id}/stop` and `/remove`, `/mass-mail/settings` and `/mass-mail/{id}/attachments/{fileId}` are new; `/delete` stays for drafts only.
- Why: Deleting a draft that was just sent still does nothing.
- Cost of change: low

## 2026-12-20 `FileStorage` is a documented extension point

- Type: decision
- Phase: phase 13
- What: The developer handbook describes it under "Dateien speichern".
- Why: Modules use it.
- Cost of change: low

## 2026-12-20 Waiting times between the three attempts of a mail

- Type: assumption
- Phase: phase 13
- What: When the mail server cannot be reached, the second attempt follows about 5 minutes after the first and the third about 30 minutes after the second; until then the mail is shown as "wartet", and its page shows the last reason and the number of attempts.
- Why: Short outages pass within half an hour, and the reason is visible meanwhile.
- Cost of change: low

## 2026-12-20 "Erneut senden" gives a failed mail three new attempts

- Type: assumption
- Phase: phase 13
- What: A mail sent again by hand starts with three attempts of its own.
- Why: It is treated like a new mail.
- Cost of change: low

## 2026-12-20 Refused login data of the mail server count as a refusal

- Type: assumption
- Phase: phase 13
- What: With a wrong user name or password the mail is listed as failed at once.
- Why: Repeating the same login cannot succeed and may lock the account.
- Cost of change: low

## 2026-12-20 Up to 30 seconds for an answer of the mail server

- Type: assumption
- Phase: phase 13
- What: Vereinshafen waits up to 30 seconds instead of 5; with a server that does not answer at all the test mail can take about a minute to say so, and waiting mails are worked through slowly.
- Why: Slow servers no longer make delivered mails look "unklar".
- Cost of change: low

## 2026-12-20 A connection lost at the very end of a mail makes it unclear

- Type: assumption
- Phase: phase 13
- What: Such a mail is listed as "unklar" after 10 minutes, like a mail that was cut off, and is sent again only on request.
- Why: It may have arrived, and an automatic attempt could deliver it twice.
- Cost of change: low

## 2026-12-20 The test mail is tried only once

- Type: assumption
- Phase: phase 13
- What: The page says at once whether the test mail worked; there are no further attempts.
- Why: The administrator waits for the answer in front of the page.
- Cost of change: low

## 2026-12-20 The sending limit is a number per minute, hour or day

- Type: assumption
- Phase: phase 13
- What: Number and period are chosen in the mail settings; an empty number means no limit, which is the default.
- Why: Mail providers state their limits this way.
- Cost of change: low

## 2026-12-20 A period of the limit starts with its first mail

- Type: assumption
- Phase: phase 13
- What: An hour means 60 minutes from the first mail sent in it, not the full hour.
- Why: No more mails than the limit leave at a change of the hour.
- Cost of change: low

## 2026-12-20 All mails share the sending limit without priority

- Type: assumption
- Phase: phase 13
- What: A single mail may wait behind a large mass mail and is shown as "wartet".
- Why: The simplest rule; the provider counts all mails alike.
- Cost of change: low

## 2026-12-20 The test mail counts towards the limit

- Type: assumption
- Phase: phase 13
- What: When the limit is used up, the test mail is not sent and the page says so.
- Why: The limit would otherwise be exceeded.
- Cost of change: low

## 2026-12-20 A changed limit applies at once to new mails

- Type: assumption
- Phase: phase 13
- What: Mails already held back leave only when the period running at the change has ended.
- Why: Waiting mails need no rescheduling.
- Cost of change: low

## 2026-12-20 Old mails are deleted once a day

- Type: assumption
- Phase: phase 13
- What: "Unklar" mails are deleted like failed ones; waiting mails are never deleted.
- Why: A waiting mail still has to leave.
- Cost of change: low

## 2026-12-20 The switch for the certificate check carries a warning

- Type: assumption
- Phase: phase 13
- What: A note says that with the check off nobody checks whether the server is the right one; the switch has no effect without encryption.
- Why: The administrator should know what is given up.
- Cost of change: low

## 2026-12-20 Up to 10 attachments with 10 MB in all

- Type: assumption
- Phase: phase 13
- What: A mass mail carries up to 10 files of any type with 10 MB in all; an empty file is refused, and a smaller limit of the server per file is shown in the form.
- Why: Many mail servers refuse larger mails.
- Cost of change: low

## 2026-12-20 Choosing a file uploads it and saves the draft

- Type: assumption
- Phase: phase 13
- What: A file is uploaded as soon as it is chosen, which saves the mass mail as a draft; files can be removed until it is sent.
- Why: No extra step, and nothing typed is lost.
- Cost of change: low

## 2026-12-20 Who may open the attachments of a mass mail

- Type: assumption
- Phase: phase 13
- What: Whoever may send mass mails can download the attachments from the draft and the sent mass mail; the single mail under "System > Mail" only lists their names.
- Why: Follows the one right of the module.
- Cost of change: low

## 2026-12-20 A missing attachment makes the mail fail

- Type: assumption
- Phase: phase 13
- What: If an attachment is missing on the server at sending, the mail is listed as failed with that reason.
- Why: It must not leave incomplete without anyone noticing.
- Cost of change: low

## 2026-12-20 "Versand stoppen" asks for a confirmation

- Type: assumption
- Phase: phase 13
- What: A mail on its way at that moment may still arrive; all others are shown as "nicht gesendet".
- Why: A mail being handed over cannot be called back.
- Cost of change: low

## 2026-12-20 A stopped mass mail cannot be continued

- Type: assumption
- Phase: phase 13
- What: It shows "Gestoppt", and its unsent mails disappear from "System > Mail"; whoever wants to reach the rest writes a new one.
- Why: No requirement asks for continuing.
- Cost of change: medium

## 2026-12-20 A mass mail being sent is stopped before it is deleted

- Type: assumption
- Phase: phase 13
- What: Deleting is offered only once sending has ended or was stopped.
- Why: Nothing leaves for a mass mail that is gone.
- Cost of change: low

## 2026-12-20 Deleting a mass mail deletes its single mails

- Type: assumption
- Phase: phase 13
- What: This holds by hand and by its period; mails still waiting for a new attempt are not sent.
- Why: They belong to the record that is deleted.
- Cost of change: low

## 2026-12-20 The period for mass mails has a small settings page

- Type: assumption
- Phase: phase 13
- What: The period has a settings page of its own in the module, counts from the end of sending, and never deletes drafts.
- Why: It belongs to the module, not to the mail settings of the core.
- Cost of change: low

## 2026-12-20 A core module folder without a usable composer.json is also listed as not used

- Type: decision
- Phase: phase 12
- What: After a failed update without Docker the module page shows such a folder as "Nicht verwendet" with the reason.
- Why: It tells the operator why the update stopped; in a healthy installation there is none.
- Cost of change: low

## 2026-12-20 The update names the broken core module by trying them one by one

- Type: decision
- Phase: phase 12
- What: When the core modules together do not start, the update tries each with the core modules it needs, in the internal module process; there is no setting or environment variable that leaves a core module out.
- Why: The message of the start check often names no module.
- Cost of change: low

## 2026-12-20 Saving a member writes all membership periods anew

- Type: decision
- Phase: phase 12
- What: The stored periods are replaced on every save, so the id of a period changes.
- Why: Nothing refers to a period by its id.
- Cost of change: low

## 2026-12-20 The blank period row is ignored when saving

- Type: decision
- Phase: phase 12
- What: The form keeps its empty period row after a refused save; it is skipped when the member is saved.
- Why: Removing it in the form would take the row away after a refused save.
- Cost of change: low

## 2026-12-20 Tests of the core run without core modules

- Type: decision
- Phase: phase 12
- What: The test kernel loads no core module unless a test installs one; DOC_01 therefore does not see commands a core module brings (none so far).
- Why: Every core test would otherwise need the tables of members and mass mail.
- Cost of change: low

## 2026-12-20 The code keeps the name "delivered" for core modules

- Type: decision
- Phase: phase 12
- What: `InstalledModule::$delivered` and its relatives are not renamed.
- Why: Renaming adds nothing.
- Cost of change: low

## 2026-12-20 The member form shows a row per membership period

- Type: assumption
- Phase: phase 12
- What: Every period is a row with joining and leaving date, with one empty row below; filling the empty row is how a member joins again.
- Why: Works without JavaScript.
- Cost of change: low

## 2026-12-20 Emptying both dates of a row removes the period

- Type: assumption
- Phase: phase 12
- What: Saving a row with both dates emptied removes that period, without a question first.
- Why: A typing mistake has to be correctable.
- Cost of change: low

## 2026-12-20 Every membership period needs a joining date

- Type: assumption
- Phase: phase 12
- What: A leaving date without a joining date is refused at the field.
- Why: A period without a start cannot be ordered.
- Cost of change: low

## 2026-12-20 Membership periods do not overlap

- Type: assumption
- Phase: phase 12
- What: A period starts at the earliest on the day after the last leaving date, and only the latest one may have no leaving date; otherwise the form says so at the field and saves nothing.
- Why: A member belongs to the club once at a time.
- Cost of change: low

## 2026-12-20 The page of a member shows all periods, the newest first

- Type: assumption
- Phase: phase 12
- What: The member's page lists every period, the latest on top.
- Why: The current membership matters most.
- Cost of change: low

## 2026-12-20 The member list uses the latest period

- Type: assumption
- Phase: phase 12
- What: The list shows and sorts by the joining date of the latest period, and the mark "Ausgetreten zum ..." uses its leaving date.
- Why: One row per member stays readable.
- Cost of change: low

## 2026-12-20 The exported table gets a column for earlier memberships

- Type: assumption
- Phase: phase 12
- What: "Eintritt" and "Austritt" hold the latest period, and "Frühere Mitgliedschaften" the earlier ones as text.
- Why: The export stays one row per member and loses nothing.
- Cost of change: low

## 2026-12-20 The hint about an equal member appears after saving

- Type: assumption
- Phase: phase 12
- What: A yellow message on the member's page says that another member has the same name; it appears at every save while the match exists and cannot be switched off.
- Why: The user wants a hint and no blocker.
- Cost of change: low

## 2026-12-20 What counts as an equal name

- Type: assumption
- Phase: phase 12
- What: First and last name must both be equal, upper and lower case do not matter, and members who left count too.
- Why: A returning member is the likeliest duplicate.
- Cost of change: low
- Replaces: 2026-12-20 Two members may share name or e-mail address

## 2026-12-20 Required custom fields are marked

- Type: assumption
- Phase: phase 12
- What: A required field has a star in the member form, and the list of custom fields shows which ones are required.
- Why: Same marking as the name.
- Cost of change: low

## 2026-12-20 A field that becomes required leaves existing members as they are

- Type: assumption
- Phase: phase 12
- What: The form asks for the missing value the next time such a member is edited.
- Why: Nobody has to fill all members at once.
- Cost of change: low

## 2026-12-20 What counts as filled in a required field

- Type: assumption
- Phase: phase 12
- What: A yes/no field is never missing, 0 counts as a number, and a text of blanks only does not count.
- Why: Not ticked already means "Nein".
- Cost of change: low

## 2026-12-20 Switching a core module is refused with a message

- Type: assumption
- Phase: phase 12
- What: A command or a direct call that switches a core module says that it belongs to the application and is always on, and changes nothing.
- Why: The operator learns why nothing happens.
- Cost of change: low

## 2026-12-20 A broken core module stops the update

- Type: assumption
- Phase: phase 12
- What: If a core module does not start or its tables cannot be created, the update ends with a message and the application does not start in Docker; a faulty copied module is still only switched off.
- Why: The application is not usable without its core modules.
- Cost of change: low

## 2026-12-20 The module page of a fresh installation is empty

- Type: assumption
- Phase: phase 12
- What: It shows its existing notice, and a copied module that needs a core module still names it under "Braucht".
- Why: Core modules are not listed.
- Cost of change: low

## 2026-12-20 The module commands start without any module

- Type: decision
- Phase: phase 12
- What: The module commands treat all registered modules, core modules included, as switched off and do not look at their classes, except for the manifest of a core module that is not stored yet; safe mode does so for every module but the core modules, and a candidate set of the start check wins over safe mode.
- Why: The commands are the way out when a module crashes the start, and the start check must also work in safe mode.
- Cost of change: low
- Replaces: 2026-12-20 A start without modules ignores every module entry

## 2026-12-20 The remembered folder is the name in the modules directory

- Type: decision
- Phase: phase B1
- What: `modules.json` records the folder name as found in the modules directory, not the resolved path.
- Why: A linked folder would otherwise be recorded under the wrong name.
- Cost of change: low

## 2026-12-20 The trial without the waiting modules puts the asset files back

- Type: decision
- Phase: phase B1
- What: If the asset step fails while another module waits, the second trial always restores the asset files afterwards.
- Why: The running modules would otherwise lose their assets.
- Cost of change: low

## 2026-12-20 Only the start check and the asset step can be another module's fault

- Type: decision
- Phase: phase B1
- What: A failed migration always counts as the module's own fault, and a waiting module whose folder was missing and came back is left out of the second trial.
- Why: The start check with the whole set has passed before a migration runs, and a module that is not loaded cannot cause the failure.
- Cost of change: low

## 2026-12-20 Two small parts of phase B1 have no test

- Type: decision
- Phase: phase B1
- What: The asset step beside a waiting module and the date in the name of an exported list get no test; the reviews look at both.
- Why: The asset step runs only in production, and no requirement names the date.
- Cost of change: low

## 2026-12-20 A copied module keeps running from its remembered folder

- Type: assumption
- Phase: phase B1
- What: The installation remembers which folder a copied module was taken in from and keeps using that one; a second copy is listed as "Nicht verwendet", whatever its folder is called.
- Why: The first folder by name won, so a second copy could run without a start check.
- Cost of change: medium

## 2026-12-20 The first folder by name is taken in for a new module

- Type: assumption
- Phase: phase B1
- What: Of two copies of a module that is not known yet, the first folder by name is taken in, switched off, as before.
- Why: Nothing runs yet, so the order does no harm.
- Cost of change: low

## 2026-12-20 A module that is broken itself is marked faulty as before

- Type: assumption
- Phase: phase B1
- What: If the module being switched on fails the start check also without the waiting modules, it is marked faulty with its reason.
- Why: The waiting folder of another module must not hide its own fault.
- Cost of change: low

## 2026-12-20 The application always calculates in UTC

- Type: assumption
- Phase: phase B1
- What: The application sets UTC as PHP's time zone itself, whatever php.ini says, which covers all stored times; times an installation stored in local time before are not corrected.
- Why: Stored times are UTC, and no installation holds data.
- Cost of change: low

## 2026-12-20 The date in the name of an exported list is the German day

- Type: assumption
- Phase: phase B1
- What: The file name of an exported list carries the calendar day in Europe/Berlin.
- Why: With UTC, an export shortly after midnight would carry the previous day.
- Cost of change: low

## 2026-12-20 The example module moves into its own repository now

- Type: change
- Phase: change
- What: The example module leaves this repository in phase 14, before the finances, and defines the way of every module outside the application: its repository's CI checks the application out, copies the module in and runs its tests there; a version tag builds a ZIP the operator unpacks into the modules directory. This repository tests its module interface with fixture modules, and the end-to-end tests copy a self-contained test module without network access (answer to Q12).
- Why: User: "Wir ziehen das Beispiel-Modul am besten jetzt um. Dadurch definieren wir auch ein Vorgehen für andere optionale Module gleich mit"; the way was tried in E58.
- Cost of change: medium
- Replaces: 2026-12-19 The repository holds one example module; 2026-12-20 The example module is not delivered in the image

## 2026-12-20 A module states the Vereinshafen versions it fits

- Type: change
- Phase: change
- What: A module outside the core modules states the versions of the application it fits; one that does not fit, or states nothing, cannot be switched on and shows the reason. The application gets a version of its own, `0.1.0-dev` until the release sets it.
- Why: A module in a repository of its own is no longer updated together with the application; refusing a module without a statement is the safe side while no third-party module exists.
- Cost of change: medium
- Replaces: 2026-12-19 A module does not state which Vereinshafen version it needs

## 2026-12-20 The file import is part of the finance module

- Type: change
- Phase: change
- What: The file import of account statements is built into the core module `finance`; there is no module `finance_import`, and an extension with a further file format requires `finance`.
- Why: User: "Sollten wir es nicht besser direkt in das Finanz-Modul bauen?"; it is always present with finances anyway, and one module less is simpler.
- Cost of change: medium

## 2026-12-20 A member without a membership period has not left

- Type: assumption
- Phase: change
- What: A member can be saved without a period (the joining date is unknown); such a member counts as a current member and gets mass mails.
- Why: Until now everything but the name could be empty, and a member without dates did not count as left.
- Cost of change: low

## 2026-12-20 Core modules are always on and cannot be switched

- Type: change
- Phase: change
- What: Members, mass mail, finances (with the file import of account statements) and, once built, login are core modules: built like modules with the same module interface, always switched on in a fresh installation and after an update, without a switch for the administrator, refused by the commands that switch modules off, and not listed under "System > Module"; a club cannot leave finances out. Details, reasons and rejected alternatives: `decisions/delivered-modules.md`.
- Why: User: members, finances and mass mail are the base of a club administration, "ohne sie ist es keine Vereinsverwaltung"; moving them into `src/` would cost a rework of phases 05 and 06 and leave only the example module as proof of the module interface.
- Cost of change: medium
- Replaces: 2026-12-20 Waiting mass mails leave also with the module off

## 2026-12-20 The core modules lie in `core-modules/`

- Type: change
- Phase: change
- What: The folder of the application that holds the core modules is renamed from `modules/` to `core-modules/`; everything in it is a core module, and a folder of the same package name or module id in the operator's `<data dir>/modules/` is reported in the module list and not used.
- Why: The user took `modules/` for the folder of third-party modules, which is `<data dir>/modules/`; an update of the software is never overridden by an old copy (user: "Das mitgelieferte Modul soll gewinnen").
- Cost of change: medium
- Replaces: 2026-12-20 A delivered module wins over a copy of the same name; 2026-12-20 A delivered module also wins by its module id

## 2026-12-20 Only core modules are on without a step

- Type: change
- Phase: change
- What: A module the operator copies into `<data dir>/modules/` starts switched off and is switched on under "System > Module"; a module the application may later deliver as optional also arrives switched off, with an update too, and is listed there. The application delivers no optional module so far.
- Why: Installing and switching are two steps, and a running club gets no new menu entry and no new rights unasked.
- Cost of change: low
- Replaces: 2026-12-19 A newly installed module starts switched off

## 2026-12-20 Safe mode loads the core modules and no other module

- Type: assumption
- Phase: change
- What: With `VEREINSHAFEN_SAFE_MODE=1` only the core modules run; the module page says that safe mode is on, and a switch of another module takes effect when it ends.
- Why: Safe mode is the way out when a copied module crashes the application; a core module cannot be switched off, so a fault in one is repaired by an update of the application.
- Cost of change: low
- Replaces: 2026-12-19 Safe mode loads no module but lets modules be switched

## 2026-12-20 Further subject areas and providers are repositories of their own

- Type: change
- Phase: change
- What: Website, password manager and inventory are modules in repositories of their own and are not delivered with the application; FinTS is an extension of finances in its own repository; login is a core module, and OIDC, SAML, LDAP and SCIM are each a module in its own repository. A module may require a core module; two modules that are not core modules are connected only by an extension. The example module lies in a repository of its own as well.
- Why: Decided by the user in the clarification on delivered modules (`decisions/delivered-modules.md`): the application delivers the fixed base, everything else is installed on request.
- Cost of change: medium

## 2026-12-20 A transport error is tried three times, a refusal is final

- Type: change
- Phase: change
- What: A mail the mail server refuses counts as failed at once; when the server does not answer or the transport fails before the server took the mail, sending is tried up to three times in all before it counts as failed. A mail whose handing over ended unclear is not sent again by itself. The waiting time between the attempts is for the phase to choose.
- Why: User: "Wenn der SMTP Server nicht antwortet sollte es bis zu 3x versucht werden - also wenn es Transport Probleme gibt. Lehnt der SMTP Server sie jedoch ab soll nicht erneut versucht werden."; an unclear handing over is left alone so that nobody gets a mail twice (MASS-02).
- Cost of change: low
- Replaces: 2026-12-20 A failed mail is not retried automatically

## 2026-12-20 Single mails leave after a period, mass mails stay as a record

- Type: change
- Phase: change
- What: (Q13) Sent mails under "System > Mail", and failed ones counted from their creation, are deleted automatically after the period in the mail settings, 90 days by default, empty or 0 for never; a sent mass mail stays permanently with subject, text, attachments, counts and every recipient with name, address and state, has a period of its own that is "never" by default, and can be deleted by hand after a confirmation. Deleting a member still deletes every mail to them at once and takes name and address out of the recipient lists.
- Why: User chose "Variante 1" and confirmed the further points ("Passt so"): privacy is the only reason to delete, the outbox is a technical log, and a mass mail such as the invitation to the general meeting can be needed as proof; reasons and rejected alternatives are in `decisions/mail-retention.md`.
- Cost of change: low
- Replaces: 2026-12-20 Sent mails are deleted after an adjustable period

## 2026-12-20 The certificate check of the mail server can be switched off

- Type: change
- Phase: change
- What: The mail settings have a switch for the check of the mail server's certificate; it is on by default, and switched off a server with a self-signed certificate works with encryption.
- Why: User: "Bau dafür mal einen Schalter ein".
- Cost of change: low
- Replaces: 2026-12-20 The certificate of the mail server is always checked

## 2026-12-20 A mass mail carries attachments, can be stopped, and sending has a limit

- Type: change
- Phase: change
- What: A mass mail comes from the sender in the mail settings and can carry attached files; a confirmed mail starts with the next background run, usually within a minute, and can be stopped, after which the mails not sent yet stay unsent; the mail settings limit the number of mails sent per period, for all mails of the installation. The size limit of attachments and the unit of the limit are for the phase to choose.
- Why: User: "Es sollte die Möglichkeit geben Anhänge auch dort hinzuzufügen" and "Man sollte sie stoppen können und in den Mail-Einstellungen eine Drosselung konfigurierbar machen".
- Cost of change: medium
- Replaces: 2026-12-20 A mass mail is plain text without attachments; 2026-12-20 A confirmed mass mail cannot be stopped; 2026-12-20 Sending is not slowed down for mail providers

## 2026-12-20 A membership is a history of periods

- Type: change
- Phase: change
- What: A member has membership periods, each with the date joined and the date left; joining again adds a period and the earlier ones stay visible. A member still belongs to the club on a leaving date and counts as left from the next day; a leaving date may lie in the future and not before its joining date; no status is involved. The migration of the members module is rewritten, because no installation holds data.
- Why: User: "Es kann Mitglieder geben, die mal austreten und dann nach Zeit X wieder eintreten wollen", then chose the history of periods.
- Cost of change: high
- Replaces: 2026-12-20 Leaving is recorded only by the date; 2026-12-20 The leaving date may lie in the future

## 2026-12-20 A custom field can be required

- Type: change
- Phase: change
- What: Whether a custom field is required is set at the field. A new field is shown in the list unless that is switched off; at most 20 can be shown there (MariaDB limits the joined tables, E36).
- Why: User: "Ob sie Pflichtfelder sind sollte definierbar sein am Feld".
- Cost of change: low
- Replaces: 2026-12-20 Custom fields are never required

## 2026-12-20 Custom number fields sort as numbers

- Type: change
- Phase: change
- What: The table of custom values gets a column that holds the value of a number field so that both databases sort it as a number; the member list sorts by number fields with it (answer to Q10, user: "Nehmen wir").
- Why: Stored as text, 10 would come before 9 (E37); the column is cheap as long as no club has entered data.
- Cost of change: medium
- Replaces: 2026-12-20 Custom number fields are shown but not sorted for now

## 2026-12-20 What deleting a member deletes and what is kept

- Type: change
- Phase: change
- What: Deleted with the member: the record, the custom values, the membership periods, every mail to that person under "System > Mail" (a waiting one is not sent any more), the name and address in the recipient entries of mass mails (a sent mass mail stays and shows "Gelöschtes Mitglied") and what modules keep about the member. Kept: bookings with their counterparty texts, receipts, uploaded account exports and the booking log; a later link between a booking and a member is removed, never the booking. A later mail that is a business letter (fee reminder, invoice) is kept 6 years. Bookings are never deleted automatically; the periods of 10 years (booking records) and 6 years (business letters) become settings only when something evaluates them. Exports and backups keep a deleted member until they are deleted themselves, which the operation guide says.
- Why: User: "Nach DSGVO müssen wir ALLES löschen an solchen Daten", then "Es gibt Daten, die MÜSSEN wir aufheben. Gerade im Bereich Finanzen" and "Wir gehen von 10 und 6 Jahren aus"; the list was confirmed with "Passt so" (answer to Q11).
- Cost of change: medium
- Replaces: 2026-12-20 Deleting a member deletes every mail to them

## 2026-12-20 IDEA.md and HOST-01 no longer speak of a command that takes modules in

- Type: change
- Phase: change
- What: IDEA.md says that the module page finds a copied module itself, and HOST-01 no longer lists "modules taken in without a command" (answer to Q9, user: "Ja - korrigiere das!").
- Why: MOD-11 already does it in the first version.
- Cost of change: low

## 2026-12-20 Mails to a deleted member are found by address

- Type: decision
- Phase: phase 06
- What: The member module removes the mails by the member's address, whatever their state and also with mass mail switched off; when another member has the same address, only mails naming that other member stay; mass mails to an earlier address are found through their recipient.
- Why: A mail other than a mass mail holds no link to the member, and with a shared address deleting too much is safer than leaving personal data.
- Cost of change: low

## 2026-12-20 Placeholders of a mass mail are written exactly

- Type: decision
- Phase: phase 06
- What: `{{name}}`, `{{first_name}}` and `{{nickname}}` count only in exactly this spelling, without blanks or capitals; anything else between the braces is refused as unknown.
- Why: One spelling is easy to check, and the form names the wrong one before anything is sent.
- Cost of change: low

## 2026-12-20 Deleting a draft that was just sent does nothing

- Type: decision
- Phase: phase 06
- What: If somebody deletes a draft that another person has sent in the meantime, the mass mail stays and the list opens without a message.
- Why: Deleting a draft must not delete a sent mass mail, which leaves only by its own confirmed deletion (MASS-08), and the list shows what happened.
- Cost of change: low

## 2026-12-20 The member directory also names statuses and ranks

- Type: decision
- Phase: phase 06
- What: `MemberDirectory` gets `statuses()` and `ranks()` (id to name).
- Why: The compose form needs the choices, and modules use each other only through the published interface.
- Cost of change: medium

## 2026-12-20 The confirmation of a mass mail uses the shared dialog

- Type: decision
- Phase: phase 06
- What: The final confirmation uses `Core:ConfirmDialog` and posts only the token.
- Why: The mail is saved as a draft before, so the form itself need not be sent again.
- Cost of change: low

## 2026-12-20 Without a reachable recipient nothing is sent

- Type: decision
- Phase: phase 06
- What: If the last reachable recipient disappears between confirmation and sending, nothing is sent, the draft stays and a message says so.
- Why: A mass mail to nobody helps no one.
- Cost of change: low

## 2026-12-20 All recipients stand in one table

- Type: decision
- Phase: phase 06
- What: The page of a sent mass mail shows all recipients in one plain table without paging.
- Why: The shared list cannot be limited to one mailing.
- Cost of change: low

## 2026-12-20 A mass mail shows when it was created

- Type: decision
- Phase: phase 06
- What: List and page show the time of creation, not of sending.
- Why: The approved tables hold no sending time.
- Cost of change: medium

## 2026-12-20 Pages of the example module

- Type: decision
- Phase: phase 06
- What: The notes are mailed from `/example/mail`, the page without login is `/example/about`.
- Why: Each extension point stays easy to find in the example.
- Cost of change: low

## 2026-12-20 The test of mass mail waits longer

- Type: decision
- Phase: phase 06
- What: In MASS_05 the delivery step may take 90 s and the test 150 s.
- Why: The cron service runs only once a minute.
- Cost of change: low

## 2026-12-20 The member test switches the module on only when needed

- Type: decision
- Phase: phase 06
- What: `members.spec.ts` uses a helper that switches a module on only when it is off.
- Why: MASS_05 runs before it in the same installation; what MEM_08 checks stays the same.
- Cost of change: low

## 2026-12-20 Mass mail has its own menu entry

- Type: assumption
- Phase: phase 06
- What: Mass mail is a core module with its own menu entry, which opens the list of all mass mails, newest first.
- Why: The list is where drafts and sent mails are found again.
- Cost of change: low

## 2026-12-20 Members who left get no mass mail

- Type: assumption
- Phase: phase 06
- What: "All members" means everyone who has not left; the choice "Ausgetreten" of the mockup is dropped.
- Why: Somebody who left does not expect mail of the club.
- Cost of change: low

## 2026-12-20 Ticked statuses and ranks narrow each other

- Type: assumption
- Phase: phase 06
- What: Several ticked statuses or ranks widen a selection, status and rank together narrow it, a group with nothing ticked does not restrict, and with nothing ticked at all the page asks for a choice.
- Why: This is how filters usually work, and an empty selection never reaches everybody by accident.
- Cost of change: low

## 2026-12-20 Members without status or rank are reached through all members

- Type: assumption
- Phase: phase 06
- What: A member without a status or rank is reached through "Alle Mitglieder" or through the other of the two groups.
- Why: An extra choice "none" is not asked for.
- Cost of change: low

## 2026-12-20 The preview shows number, names and missing addresses

- Type: assumption
- Phase: phase 06
- What: The preview shows the number, the first five recipients and on request all of them, and the members without an e-mail address; without any recipient nothing can be sent.
- Why: MASS-01 and MASS-02 ask for the recipients and the missing addresses, and a long list would hide the form.
- Cost of change: low

## 2026-12-20 Recipients are worked out again when sending

- Type: assumption
- Phase: phase 06
- What: The recipients are worked out again at the moment of sending, so a change made after the preview counts.
- Why: A member deleted or changed in between must not get the mail by an old list.
- Cost of change: low

## 2026-12-20 Placeholders of a mass mail

- Type: assumption
- Phase: phase 06
- What: `{{name}}` (first and last name), and the nickname, which falls back to the first name, work in subject and text, and an unknown placeholder is refused.
- Why: MASS-03 asks for name or nickname, and a typing error must not reach all members.
- Cost of change: low

## 2026-12-20 A mass mail is saved as a draft before the confirmation

- Type: assumption
- Phase: phase 06
- What: "Senden" saves the mail as a draft and asks for confirmation; after a cancel the draft stays in the list and can be continued or deleted.
- Why: The confirmation needs one saved record, so that it can be sent only once.
- Cost of change: low

## 2026-12-20 A repeated confirmation sends nothing

- Type: assumption
- Phase: phase 06
- What: If the same confirmation reaches the server twice, only the first one sends and the second opens the mail already sent.
- Why: MASS-02 promises exactly one mail per recipient.
- Cost of change: low

## 2026-12-20 An interrupted delivery counts as not delivered

- Type: assumption
- Phase: phase 06
- What: After 10 minutes the recipient of an interrupted delivery is shown as "unklar" with the note that the mail may have arrived, and the mass mail counts as finished.
- Why: Otherwise such a mass mail would look unfinished forever.
- Cost of change: low

## 2026-12-20 Failed mass mails are sent again under System

- Type: assumption
- Phase: phase 06
- What: Sending again stays under "System > E-Mail", with the right "E-Mail verwalten"; the recipient shows "wartet" and then the new result, the mass mail stays finished and only its counts change.
- Why: MAIL-03 already offers it for every mail.
- Cost of change: low

## 2026-12-20 One right covers mass mail

- Type: assumption
- Phase: phase 06
- What: The right "Serienmails senden" covers writing, sending and all earlier mass mails with the names and addresses of their recipients, also without the right to see the members.
- Why: ARCHITECTURE.md names one right, and whoever sends has to see to whom.
- Cost of change: low

## 2026-12-20 The example module sends a mail only on request

- Type: assumption
- Phase: phase 06
- What: The example module can send a mail about its notes to an address the user enters and never sends by itself.
- Why: It shows the mail template without surprising anybody.
- Cost of change: low

## 2026-12-20 The example module has a public page and a member remark

- Type: assumption
- Phase: phase 06
- What: The example module has a small page visible without login that shows no notes, and adds a field "Bemerkung" to the member form.
- Why: MOD-07 asks for every extension point.
- Cost of change: low

## 2026-12-20 Remarks of deleted members are cleaned up daily

- Type: assumption
- Phase: phase 06
- What: A remark disappears with its member; if the example module was off at that time, its daily clean-up removes the remark once both modules are on.
- Why: This shows the scheduled task on something useful and leaves no personal data behind.
- Cost of change: low

## 2026-12-20 Table files have no own yes/no or euro cell

- Type: decision
- Phase: phase 05
- What: "Ja" and "Nein" are written as text, and a euro cell follows when an exported amount exists (phase 10).
- Why: No list needs more yet.
- Cost of change: low

## 2026-12-20 Lists are exported at `/system/lists/{name}/export`

- Type: decision
- Phase: phase 05
- What: One core route serves every exportable list and checks the right of that list, not the administrator role.
- Why: `/system/...` is the address space of the core.
- Cost of change: medium

## 2026-12-20 The addresses of the member pages

- Type: decision
- Phase: phase 05
- What: The module uses `/members/...` with the addresses, form field names and button texts the plan of phase 05 fixed, as the routes in the module show.
- Why: ARCHITECTURE.md settles only the prefix.
- Cost of change: medium

## 2026-12-20 Numbers and amounts are read in German notation only

- Type: decision
- Phase: phase 05
- What: "1.234" is 1234, and "1.5" is refused as ambiguous.
- Why: A misread amount would go unnoticed.
- Cost of change: low

## 2026-12-20 Only the name of a member is required

- Type: assumption
- Phase: phase 05
- What: Only first and last name are required; all other details, including status, rank, e-mail and date of joining, may stay empty.
- Why: Clubs often enter members with incomplete data.
- Cost of change: low

## 2026-12-20 The member module starts empty

- Type: assumption
- Phase: phase 05
- What: There is no status, rank or custom field at the start, and members can be entered before any exists.
- Why: Every club names these differently.
- Cost of change: low

## 2026-12-20 Statuses and custom fields are ordered by a number, ranks by name

- Type: assumption
- Phase: phase 05
- What: The user sets the order of statuses and custom fields with a number; ranks are sorted by name.
- Why: The agreed tables have a position only for the first two.
- Cost of change: low

## 2026-12-20 Names of statuses, ranks and custom fields are unique

- Type: assumption
- Phase: phase 05
- What: They must be unique within their kind, ignoring upper and lower case.
- Why: Two equal names cannot be told apart in a selection.
- Cost of change: low

## 2026-12-20 A status or rank in use cannot be deleted

- Type: assumption
- Phase: phase 05
- What: A message says how many members have it.
- Why: No member loses a detail unnoticed.
- Cost of change: low

## 2026-12-20 The fee of a rank may be 0

- Type: assumption
- Phase: phase 05
- What: A rank with the fee 0 € is for members who pay nothing.
- Why: Honorary members are common.
- Cost of change: low

## 2026-12-20 The member list shows all members, also those who left

- Type: assumption
- Phase: phase 05
- What: They are marked "Ausgetreten zum ...", and the line under the title gives the total and how many have left.
- Why: MEM-07 keeps them on record.
- Cost of change: low

## 2026-12-20 The status filter shows current members only

- Type: assumption
- Phase: phase 05
- What: Filtering by a status leaves out those who left; the extra choice "Ausgetreten" shows them.
- Why: Whoever asks for the active members means the current ones.
- Cost of change: low

## 2026-12-20 Empty values come last in every list

- Type: assumption
- Phase: phase 05
- What: Lists put rows without a value in the sorted column last in both directions, the existing lists too; the member list starts sorted by last name.
- Why: The two databases order them differently otherwise (E38).
- Cost of change: low

## 2026-12-20 What the member search covers

- Type: assumption
- Phase: phase 05
- What: It covers first and last name in either order, nickname, e-mail, and the custom text and choice fields shown in the list.
- Why: These are the texts people search for.
- Cost of change: low

## 2026-12-20 The search does not ignore accents

- Type: assumption
- Phase: phase 05
- What: With PostgreSQL "muller" does not find "Müller", with MariaDB it does; upper and lower case never matter.
- Why: The documents promise only a case-insensitive search (E39).
- Cost of change: medium

## 2026-12-20 A member has a detail page

- Type: assumption
- Phase: phase 05
- What: A click on the name opens all details; "Bearbeiten" opens the form, which also has the button to delete the member.
- Why: The agreed mockups show both pages.
- Cost of change: low

## 2026-12-20 Deleting a member is final

- Type: assumption
- Phase: phase 05
- What: It asks first, then removes the member and all custom values; there is no recycle bin.
- Why: MEM-07 demands that the personal data is gone.
- Cost of change: low

## 2026-12-20 Dates are typed as TT.MM.JJJJ

- Type: assumption
- Phase: phase 05
- What: Impossible dates, two-digit years and years before 1900 are refused at the field.
- Why: Typing errors are noticed at once.
- Cost of change: low

## 2026-12-20 Countries come from a full list

- Type: assumption
- Phase: phase 05
- What: Germany is preselected, and postal codes are not checked.
- Why: Uniform values without hindering foreign addresses.
- Cost of change: low

## 2026-12-20 The type of a custom field is fixed

- Type: assumption
- Phase: phase 05
- What: It cannot be changed after the field was created.
- Why: Stored values would not fit the new type.
- Cost of change: low

## 2026-12-20 Deleting a custom field deletes its values

- Type: assumption
- Phase: phase 05
- What: It asks first and removes the values for all members.
- Why: Values without their field have no meaning.
- Cost of change: low

## 2026-12-20 A choice in use cannot be removed or renamed

- Type: assumption
- Phase: phase 05
- What: A message says how many members have it.
- Why: No member keeps a value that is no longer offered.
- Cost of change: low

## 2026-12-20 A yes/no field is a checkbox

- Type: assumption
- Phase: phase 05
- What: Not ticked means "Nein", also for members entered before the field existed.
- Why: The simplest form of two answers.
- Cost of change: low

## 2026-12-20 The range of number fields

- Type: assumption
- Phase: phase 05
- What: They take a comma, up to 15 digits before it and 6 after it.
- Why: The range fits a later sort key (E37).
- Cost of change: low

## 2026-12-20 The export contains every matching member

- Type: assumption
- Phase: phase 05
- What: It follows the current search, filters and order over all pages and has all details, including address and all custom fields.
- Why: A table file is used for further work outside the program.
- Cost of change: low

## 2026-12-20 Whoever may see the members may export them

- Type: assumption
- Phase: phase 05
- What: The export needs no right of its own.
- Why: It contains nothing the reader does not see anyway.
- Cost of change: low

## 2026-12-20 Every mail leaves through the outbox, the test mail too

- Type: decision
- Phase: phase 04
- What: The test mail is written to the outbox like any other and sent in the request; its queue message then does nothing.
- Why: One path for all mails.
- Cost of change: low

## 2026-12-20 A mail template has a name for the interface

- Type: decision
- Phase: phase 04
- What: `MailTemplateDefinition` gets a fifth value `labelKey`.
- Why: The template list needs a readable name.
- Cost of change: medium

## 2026-12-20 The start check refuses broken mail templates

- Type: decision
- Phase: phase 04
- What: A module whose template has a foreign key, a missing file or an undeclared placeholder does not start.
- Why: The fault shows when switching on, not when a mail is sent.
- Cost of change: low

## 2026-12-20 The cron service does not run the update

- Type: decision
- Phase: phase 04
- What: `cron` waits for a healthy `app`, and the core step of `vereinshafen:update` takes the lock of `modules.json`.
- Why: Two updates at the same moment collide (E33, E34).
- Cost of change: low

## 2026-12-20 The image contains pcntl

- Type: decision
- Phase: phase 04
- What: The extension is added to the image and stays optional without Docker.
- Why: A stop lets the running message finish (E34).
- Cost of change: low

## 2026-12-20 The index of the queue table keeps Doctrine's name

- Type: decision
- Phase: phase 04
- What: The index of `core__messenger_messages` is the one exception from the naming of indexes.
- Why: With another name every schema comparison reports a rename (E30).
- Cost of change: low

## 2026-12-20 No new environment variables for mail and queue

- Type: decision
- Phase: phase 04
- What: The transports are fixed in the configuration.
- Why: The recipe configuration breaks the login where a variable is missing (E29).
- Cost of change: low

## 2026-12-20 Two tables keep a column named key

- Type: decision
- Phase: phase 04
- What: `core__mail_template` and `core__task_run` use `key`, as ARCHITECTURE.md names it, and quote it.
- Why: The document settles it; Q1 concerned the settings table only.
- Cost of change: high

## 2026-12-20 Failed mails are sent again one by one or all at once

- Type: assumption
- Phase: phase 04
- What: The list of failed mails has a button per mail and one for all.
- Why: After a wrong setting usually all of them are affected.
- Cost of change: low

## 2026-12-20 A cut-off mail counts as unclear after 10 minutes

- Type: assumption
- Phase: phase 04
- What: A mail whose sending was cut off is shown as "unklar" after 10 minutes with the note that it may have arrived, and is sent again only on request and one by one.
- Why: Nobody gets a mail twice unnoticed.
- Cost of change: low

## 2026-12-20 The test mail is sent at once

- Type: assumption
- Phase: phase 04
- What: The test mail leaves during the click and the page says whether it was sent or why not; all other mails leave with the next cron run.
- Why: A wrong setting has to show where it was entered.
- Cost of change: low

## 2026-12-20 The test mail has a template of its own

- Type: assumption
- Phase: phase 04
- What: It uses an editable template and goes to the administrator's address unless another one is entered.
- Why: It also shows that templates work.
- Cost of change: low

## 2026-12-20 Mails without usable settings are listed as failed

- Type: assumption
- Phase: phase 04
- What: Without mail settings, or with a stored password that cannot be read, a mail is listed as failed with that reason and can be sent again later.
- Why: No mail is lost and the reason is visible.
- Cost of change: low

## 2026-12-20 Three kinds of encryption for the mail server

- Type: assumption
- Phase: phase 04
- What: None, STARTTLS (default) or TLS; if the chosen one is not possible, nothing is sent.
- Why: Falling back silently would send the password in the clear.
- Cost of change: low

## 2026-12-20 The SMTP password is never shown

- Type: assumption
- Phase: phase 04
- What: An empty field keeps the stored password, and removing the user name deletes it.
- Why: The password cannot be read off the page.
- Cost of change: low

## 2026-12-20 A changed APP_SECRET makes the SMTP password unreadable

- Type: assumption
- Phase: phase 04
- What: After a change of `APP_SECRET` the SMTP password has to be entered again.
- Why: It is encrypted with a key derived from it, as ARCHITECTURE.md says.
- Cost of change: medium

## 2026-12-20 One menu entry for mail

- Type: assumption
- Phase: phase 04
- What: "E-Mail" under "System" opens the list of all mails, newest first, with the way to the failed mails.
- Why: Keeps the menu short.
- Cost of change: low

## 2026-12-20 Placeholders of a template are checked when saving

- Type: assumption
- Phase: phase 04
- What: A template lists its placeholders, a text with an unknown one cannot be saved, and an edited template can be set back to the original.
- Why: A typing error would otherwise reach the recipients.
- Cost of change: low

## 2026-12-20 Templates of a switched-off module are hidden

- Type: assumption
- Phase: phase 04
- What: They are not shown, and the edited texts are back when the module is switched on again.
- Why: Same as the data of a module.
- Cost of change: low

## 2026-12-20 Reasons of the mail server keep its wording

- Type: assumption
- Phase: phase 04
- What: They appear as the server sends them, mostly in English.
- Why: Translating them would lose what a search or the provider needs.
- Cost of change: low

## 2026-12-20 Background work of a switched-off module waits

- Type: assumption
- Phase: phase 04
- What: It stays in the queue and continues after the module is switched on, usually within ten minutes.
- Why: By default Messenger would drop it (E32).
- Cost of change: low

## 2026-12-20 A failed switch leaves a set that is ready

- Type: decision
- Phase: phase 03
- What: When switching on or taking over fails, the module is faulty, the previous asset files are put back and the cache directory of the remaining set is built before the state is written.
- Why: The other modules must keep working without a failing request.
- Cost of change: Low: one method of ModuleManager and one of ModuleProcess.

## 2026-12-20 The update reads rejected module folders again

- Type: decision
- Phase: phase 03
- What: vereinshafen:update reads every rejected or faulty module folder again, also an unchanged one; the module page reads it again only when it changed.
- Why: A module that needed a newer application would otherwise stay rejected after the update with the old message.
- Cost of change: Low: one condition in ModuleIntake.

## 2026-12-20 Only registered modules get their classes loaded

- Type: decision
- Phase: phase 03
- What: The class loaders cover the folders of modules that are registered in modules.json, the running ones first; a folder that merely lies there supplies no class.
- Why: A copied example module with a new package name but the old namespace would otherwise replace the classes of a running module without any check.
- Cost of change: Low: one method of the kernel.

## 2026-12-20 Unreadable files never stop the update

- Type: decision
- Phase: phase 03
- What: A module folder with an unreadable file makes a registered module faulty and a new one rejected, each with the reason; vereinshafen:update goes on.
- Why: The update runs at every container start, so one bad copy must not keep the application down.
- Cost of change: Low: one place in the updater.

## 2026-12-20 The module page recognises changed folders by a fingerprint

- Type: decision
- Phase: phase 03
- What: Each view compares path, size and times of every file in a folder with the stored fingerprint and reads the contents only when it differs; a folder is described in a child process limited to 10 s and not again until it changes.
- Why: A view stays fast, and a folder that is still being copied is read again at the next view (E26).
- Cost of change: low

## 2026-12-20 Only switched-on modules count for assets and the cache directory

- Type: decision
- Phase: phase 03
- What: Asset paths and the name of the cache directory cover the switched-on modules only, and assets are compiled when a module is switched on.
- Why: Opening the module page with a new folder must not move the running application to an unprepared cache directory.
- Cost of change: medium

## 2026-12-20 A module page view waits at most two seconds for the lock

- Type: decision
- Phase: phase 03
- What: A view takes the lock only when a folder changed and otherwise shows the known state; switching and the update wait for it.
- Why: The page stays usable while an update runs.
- Cost of change: low

## 2026-12-20 The update clears the entry of a copy that has the id of a core module

- Type: decision
- Phase: phase 03
- What: The entry a copy left in `modules.json` under the id of a core module is removed by `vereinshafen:update`; the copy is reported on every scan and never used.
- Why: Core modules change only with the application.
- Cost of change: low

## 2026-12-20 The module page finds new module folders itself

- Type: change
- Phase: phase 03
- What: A folder copied into the operator's modules directory is listed under "System > Module" as soon as the page is opened, switched off, and can be switched on there without a command or a restart; a replaced or removed folder is noticed the same way, and `vereinshafen:update` keeps doing the same at every start.
- Why: User: "Ja, die Modulseite soll neue Ordner schon in der ersten Version selbst finden".
- Cost of change: medium

## 2026-12-20 The update creates the operator's modules directory

- Type: decision
- Phase: phase 03
- What: `vereinshafen:update` creates `<data dir>/modules/` when it is missing.
- Why: There is always a folder to copy into.
- Cost of change: low

## 2026-12-20 Every unused module folder is reported with its reason

- Type: decision
- Phase: phase 03
- What: The module list names each folder that is not used and why, in the program's English wording.
- Why: Someone who copied the wrong folder level sees why nothing appears.
- Cost of change: low

## 2026-12-20 Switching on reads the module folder again

- Type: decision
- Phase: phase 03
- What: The start check at switching on uses the folder as it is then.
- Why: A repaired module can be switched on without a separate update.
- Cost of change: low

## 2026-12-20 The cache directory name depends on the paths of the module folders

- Type: decision
- Phase: phase 03
- What: The paths of the modules directories are part of the hash.
- Why: The compiled container contains them (E24).
- Cost of change: low

## 2026-12-20 The installation image holds no Composer

- Type: decision
- Phase: phase 03
- What: The image gets a build stage of its own without Composer, git and unzip; the development tools keep the stage `base`.
- Why: Nothing in an installation runs Composer any more, and a smaller image has less to attack.
- Cost of change: low

## 2026-12-20 The update does not wait after a module folder was replaced

- Type: decision
- Phase: phase 03
- What: Beside a running application the pages of that module can show errors for a few seconds.
- Why: Web requests see changed PHP files after up to three seconds (E23); with Docker the restart avoids it.
- Cost of change: low

## 2026-12-20 A module is a folder in a modules directory; Composer installs none

- Type: change
- Phase: change
- What: A module is a folder with a `composer.json` of type `vereinshafen-module`, a manifest class and one bundle; it gets into an installation as a folder in the modules directory and is switched on and off in the interface; the install command, Composer repositories, the reinstall at container start and the derived image are dropped, and phase 12 is dissolved into phase 03; which modules are on stays in `modules.json`, URLs stay `/<module id>/...`.
- Why: User: "Außerdem sollten Module nicht mehr per Composer installiert werden. Nur der Modul-Ordner ist relevant. Und dort kann jeder ein Modul hochladen. Damit brauchen wir auch kein ZIP Handling mehr direkt (das könnte man maximal später wie bei Wordpress anbieten)"; one way for every operator, also on shared hosting later.
- Cost of change: high
- Replaces: 2026-12-19 Modules are Composer packages found by their type

## 2026-12-20 A copied module brings its libraries along

- Type: change
- Phase: change
- What: A module in the modules directory ships the libraries it needs inside its folder; a library the application also has is used in the application's version, and a module that does not work with it fails the start check.
- Why: User chose "Modul bringt sie mit": copying is enough for the operator.
- Cost of change: high

## 2026-12-20 The operator's modules directory lies in the data directory

- Type: decision
- Phase: change
- What: Copied modules lie in `<data dir>/modules/<folder>/`.
- Why: The data directory survives a fresh container and an update of the application and is part of the backup, so MOD-10 needs no installation step.
- Cost of change: medium

## 2026-12-20 Retired cache directories are removed after an hour

- Type: decision
- Phase: phase 03
- What: A cache directory that is no longer used gets a marker file and is removed one hour later, never the active one.
- Why: A request still running with the old module set needs its files (E22).
- Cost of change: low

## 2026-12-20 The start check enforces the prefixes of a module

- Type: decision
- Phase: phase 03
- What: Rights must begin with `<id>.`, tables with `<id>__` and route names with `<id>_`, or the module is marked faulty.
- Why: Modules cannot get in each other's way, and the author sees the mistake at once.
- Cost of change: low

## 2026-12-20 Two DBAL deprecations are ignored for the whole process

- Type: decision
- Phase: phase 03
- What: `AbstractOwnedMigration` ignores the two DBAL links about changing a schema in place (pull/7373, pull/7389) as soon as a migration is built.
- Why: Doctrine reports a link once per process and the core migrations always come first, so a narrower exemption would show nothing more; the helpers are the one place to adapt for DBAL 5.
- Cost of change: low

## 2026-12-20 A menu entry ending in `_index` is active on all pages of its area

- Type: decision
- Phase: phase 03
- What: A menu entry counts as active when its route matches, and for a route ending in `_index` also when the current route begins with the same prefix.
- Why: Sub-pages such as a form keep their entry highlighted without configuration.
- Cost of change: low

## 2026-12-20 The cache directory is named after the module set

- Type: decision
- Phase: phase 03
- What: Cache and build directory are `var/cache/<env>-<hash>` over the application version and the modules and packages of `modules.json`.
- Why: A switch takes effect with the next request, and the start check can prepare the directory beforehand.
- Cost of change: low

## 2026-12-20 Two underscores separate the owner from the table name

- Type: change
- Phase: phase 03
- What: Every table is named `<owner id>__<name>`, in the core as well (`core__area`), the version table of each owner included; a module id must not contain `__` or end with `_`, the rule that an id must not begin with another module's id and `_` is dropped.
- Why: User, answering Q8: "Alle Tabellen für Module beginnen mit `<modul>__`", and for the core "Ja, einheitlich"; the owner of a table is then always clear.
- Cost of change: high

## 2026-12-20 The core migrations are rewritten for the new table names

- Type: decision
- Phase: phase 03
- What: The existing migrations of the core create the tables under their new names, and no renaming migration is added; a local development installation starts empty after it.
- Why: Nothing is released and no installation holds data (agreed with the user).
- Cost of change: low

## 2026-12-19 Module code runs for checks only in an internal script

- Type: decision
- Phase: phase 03
- What: The start check, a module's migrations and the reading of a new manifest run through `bin/module-process` in a process of their own, which gets the candidate module list on standard input.
- Why: Even a PHP compile error in a module cannot take down the page or the update, and the product needs no setting that overrides the module list.
- Cost of change: low

## 2026-12-19 The module state file describes each module completely

- Type: decision
- Phase: phase 03
- What: Beyond the fields in ARCHITECTURE.md, `modules.json` holds per module its package, manifest class, bundle class, Composer reference and a missing mark, plus the packages that could not be registered; missing keys get defaults.
- Why: The kernel starts without running code of switched-off modules, and fields can be added without a migration.
- Cost of change: medium

## 2026-12-19 The start check runs before a module's migrations

- Type: decision
- Phase: phase 03
- What: When a module is switched on, the start check comes first and its tables are created after it.
- Why: A module that fails the check leaves no tables behind.
- Cost of change: low

## 2026-12-19 Module ids that match the core's own addresses or asset folders are refused

- Type: decision
- Phase: phase 03
- What: Ids such as `system`, `login` or `styles` cannot be used by a module.
- Why: They would collide with pages or files of the core.
- Cost of change: low

## 2026-12-19 All modules are found through one interface

- Type: decision
- Phase: phase 03
- What: `ModuleSourceInterface` is the only place that finds module packages.
- Why: A second source of modules (Q5) can be added later.
- Cost of change: low

## 2026-12-19 The unit tests use a data directory of their own

- Type: decision
- Phase: phase 03
- What: `.env.test` points the data directory away from the one of the developer.
- Why: The modules a developer has switched on do not change test results.
- Cost of change: low

## 2026-12-19 Switching a module off keeps its data

- Type: assumption
- Phase: phase 03
- What: A module that is switched off and on again has all its data back.
- Why: Switching must be safe to try and to undo.
- Cost of change: low

## 2026-12-19 Switching on runs the start check first and takes a few seconds

- Type: assumption
- Phase: phase 03
- What: The switch shows that it is working, and the running application is not interrupted.
- Why: The check builds the new state beforehand, so no request fails (E22).
- Cost of change: low

## 2026-12-19 A faulty module shows the program's own message

- Type: assumption
- Phase: phase 03
- What: The list shows the reason in the technical wording of the program (English), and the module can be switched on again in the same place once the cause is fixed.
- Why: The message comes from PHP or Symfony and cannot be translated reliably.
- Cost of change: low

## 2026-12-19 Switched-on modules are checked again after every update and container start

- Type: assumption
- Phase: phase 03
- What: A module that no longer fits, or whose tables cannot be updated, is shown as faulty and stays off with the extensions that need it, while the rest starts; a start takes about two seconds longer.
- Why: A broken module must not keep the application from starting (MOD-05).
- Cost of change: low

## 2026-12-19 Every module brings a short description

- Type: assumption
- Phase: phase 03
- What: A module provides a description besides its name.
- Why: The agreed module list shows one.
- Cost of change: medium

## 2026-12-19 A module uses the core's icons or brings its own icon file

- Type: assumption
- Phase: phase 03
- What: Both ways are offered for the menu entry.
- Why: A module cannot add to the files of the core.
- Cost of change: low

## 2026-12-19 The example module is a small notes page

- Type: assumption
- Phase: phase 03
- What: It has a list, a form to add a note, one right, a menu entry, a card on the dashboard and a server command that prints the notes; mail template and scheduled task follow once phase 04 has built them, the field in the member form in phase 06.
- Why: It shows the extension points that exist at this point with as little code as possible.
- Cost of change: low

## 2026-12-19 Module authors do not rename tables or columns directly

- Type: assumption
- Phase: phase 03
- What: The handbook describes the safe way: create the new one, copy the data, drop the old one in a later version.
- Why: A rename shows up as drop and create and would lose the data.
- Cost of change: low

## 2026-12-19 The whole documentation website appears in German

- Type: assumption
- Phase: phase F1
- What: The whole site is German, including the labels VitePress adds around the text; commands, file names and messages of the server commands stay as the program prints them (English).
- Why: The user decided German documentation; quoted output has to match what appears.
- Cost of change: low

## 2026-12-19 Documentation addresses stay, and the guides say "du"

- Type: assumption
- Phase: phase F1
- What: The page addresses (`/operation/`, `/user/`, `/dev/`) stay as they are, and all guides and the README address the reader with "du".
- Why: Existing links keep working, and the interface and the user guide already use "du".
- Cost of change: low

## 2026-12-19 Lists sort and page with buttons inside the component

- Type: decision
- Phase: phase 02
- What: Core:DataList sorts by clicking a column header (a second click sorts descending) and pages with buttons, both as Live Component actions; its texts are `list.*` in the `core` domain.
- Why: Buttons keep the controls inside the Live Component, which also writes them to the address.
- Cost of change: low

## 2026-12-19 Guides and README are written in German

- Type: change
- Phase: change
- What: All three guides in `docs/` (operation, user, developer) and the README are German; code, code comments, commit messages and the planning documents in `.project/` stay English. It takes effect with the conventions phase after phase 02, which translates what exists and changes "Documentation" in SPEC.md.
- Why: User: "in this case we can write the complete documentation in German. Code and comments stay English."
- Cost of change: medium

## 2026-12-19 Q2-Q4: code conventions (folders by topic, names, style)

- Type: change
- Phase: change
- What: `src/` and `templates/` are ordered by topic with flat topic folders and no folders by kind; class names carry the kind by Symfony's naming conventions (`...Exception`, `...Interface`, `Abstract...`, `...TwigExtension`); global classes are imported with `use`, built-in functions and constants are written without backslash; the style stays `@Symfony` with one space around the concatenation dot, no space after `fn`, fully multi-line calls and no Yoda comparisons. The full rules, the moves and renames and the PHP-CS-Fixer configuration are in `decisions/code-conventions.md`. It takes effect with the conventions phase after phase 02; `Principal` becomes `PrincipalInterface` and `OwnedMigration` becomes `AbstractOwnedMigration` there, in code and in ARCHITECTURE.md.
- Why: The user read the code of phase 01 and found the mixed folders, the backslashes and the missing spaces confusing; decided point by point in a clarification session.
- Cost of change: medium

## 2026-12-19 The login throttling test runs on a test clock

- Type: decision
- Phase: phase 02
- What: The throttling test advances time with ClockMock of symfony/phpunit-bridge (dev dependency, registered for the rate limiter and cache classes in tests/bootstrap.php) instead of waiting in real time.
- Why: Symfony 7.4's rate limiter has no clock hook, and real waiting failed when requests are slower than the 2-second test interval.
- Cost of change: low

## 2026-12-19 Services the tests read before any page uses them are public

- Type: decision
- Phase: phase 02
- What: RightRegistry is public, and AreaService and AreaRepository are public under when@test, so tests can read them from the container before a page uses them.
- Why: Symfony removes private services nobody uses yet.
- Cost of change: low

## 2026-12-19 .env.example sets APP_ENV=prod

- Type: change
- Phase: feedback
- What: `.env.example`, the operator's template, carries `APP_ENV=prod`; developers change it to `dev` in their own `.env`. Symfony's own fallback (`dev` when `APP_ENV` is set nowhere) is left as it is; the entry points are not changed.
- Why: User: an operator who copies the template must run in production mode, and changing the default in the entry points "would intervene too much in Symfony".
- Cost of change: low

## 2026-12-19 Q1: the settings table names its key column `name`

- Type: change
- Phase: change
- What: `core__setting` keeps the columns `name`, `value` (JSON in a text column) and `secret` as phase 01 built them; ARCHITECTURE.md now says so instead of `key` and a `json` column.
- Why: User: "Stay with name"; `key` is a reserved word in MariaDB and would need quoting in every query.
- Cost of change: high

## 2026-12-19 Login throttling uses Symfony's built-in limiter

- Type: decision
- Phase: phase 02
- What: After 5 failed logins per e-mail address and client address within 15 minutes (25 per client address) the login is refused with a German "du" message to wait.
- Why: The standard mechanism of the framework fits AUTH-02.
- Cost of change: low

## 2026-12-19 Sessions and rate limits live in the share directory

- Type: decision
- Phase: phase 02
- What: The image sets APP_SHARE_DIR=/app/var/share (owned by www-data), so sessions and rate limits survive a cache clear but end when the container is recreated.
- Why: Without the variable the share directory falls back to the cache directory.
- Cost of change: low

## 2026-12-19 The administrator changes the own password at /system/password

- Type: decision
- Phase: phase 02
- What: The page asks for the current password and the new one twice (at least 12 characters); the current session stays logged in and every other session ends.
- Why: Symfony would otherwise log out every session, including the current one.
- Cost of change: low

## 2026-12-19 Password reset command on the server

- Type: decision
- Phase: phase 02
- What: `vereinshafen:admin:reset-password` asks twice with hidden input, refuses without a terminal, before setup and for a short or mismatched password, exits non-zero then, and ends all sessions.
- Why: Simplest safe form for an operator.
- Cost of change: low

## 2026-12-19 Area and role names are unique ignoring case

- Type: decision
- Phase: phase 02
- What: Names are trimmed, 1 to 100 characters, and unique ignoring case (archived areas included), with a unique index on name as a safety net.
- Why: Simplest rule that prevents confusing duplicates.
- Cost of change: low

## 2026-12-19 Archived areas stay listed and can be restored

- Type: decision
- Phase: phase 02
- What: An archived area stays in the list with an "archiviert" badge, can be restored, and archiving changes no grant.
- Why: Avoids an irreversible action and a confirm dialog.
- Cost of change: low

## 2026-12-19 A role is edited as one flat checkbox list

- Type: decision
- Phase: phase 02
- What: Roles are created, renamed and given rights as one flat checkbox list; saving keeps stored rights that are not registered now, so they return with their module.
- Why: The simplest form that shows every right; rights of a switched-off module must not be lost by saving.
- Cost of change: low

## 2026-12-19 Unregistered rights are refused for everyone

- Type: decision
- Phase: phase 02
- What: A right that is not registered is refused also for the administrator; a right that is not area-scoped is held through any grant of a role that has it; grants for archived areas keep working.
- Why: Follows "a right of a switched-off module does not exist".
- Cost of change: medium

## 2026-12-19 Rights are registered by tagged providers

- Type: decision
- Phase: phase 02
- What: Rights enter the RightRegistry through tagged RightProviderInterface services, keyed `<owner>.<name>` with the label translated in the owner's domain; phase 03 adds the provider for ModuleInterface::rights().
- Why: ROLE-02 must work before the module system exists.
- Cost of change: medium

## 2026-12-19 Lists keep search, sort and page in the address

- Type: decision
- Phase: phase 02
- What: Core:DataList keeps q, sort ('-' for descending) and page in the address (reload keeps them, the back button does not step through searches), searches case-insensitively with ESCAPE '!' and shows 25 rows a page.
- Why: Live Components replace the address rather than add to history.
- Cost of change: low

## 2026-12-19 System pages for areas and roles

- Type: decision
- Phase: phase 02
- What: /system/password is for the administrator only; the sidebar gets a "System" section with "Bereiche" and "Rollen", the account menu "Passwort ändern".
- Why: Follows the /system/... URLs and the System menu section of ARCHITECTURE and UI-SPEC.
- Cost of change: low

## 2026-12-19 Test-only rights and labels

- Type: decision
- Phase: phase 02
- What: A test-only right provider is registered under when@test, with its labels in tests/translations added to the translator paths under when@test.
- Why: Tests of the role form and the translation test need registered, translated rights.
- Cost of change: low

## 2026-12-19 Browser tests reach the app as vereinshafen.test

- Type: decision
- Phase: phase 01
- What: In the end-to-end stack the browser reaches the app under the network alias `vereinshafen.test:8080`, and `e2e/run.sh` sets a throwaway APP_SECRET only when none is in the environment.
- Why: Chromium upgrades single-word host names such as `app` to HTTPS.
- Cost of change: low

## 2026-12-19 Setup form fields carry plain names

- Type: decision
- Phase: phase 01
- What: The setup form has an empty block prefix, so its fields are named `club_name`, `email` and `password[first|second]`, and a password mismatch marks `password[first]`.
- Why: Browser tests and password managers find the fields by these names.
- Cost of change: low

## 2026-12-19 Idle sessions end through a request listener

- Type: decision
- Phase: phase 01
- What: A request listener before the firewall invalidates a session whose last use is more than two hours ago, and the logout leads to `/login?abgemeldet=1`, which shows a notice.
- Why: PHP's garbage collection alone runs too rarely to end idle sessions on time.
- Cost of change: low

## 2026-12-19 The image carries an empty .env

- Type: decision
- Phase: phase 01
- What: The app image contains an empty `.env` (the real one is excluded by `.dockerignore`), all configuration comes from the container environment, and the image build sets a placeholder APP_SECRET only inside its own build step.
- Why: Symfony's dotenv refuses to start without the file, and no secret may enter the image.
- Cost of change: low

## 2026-12-19 Owned migrations change tables through the schema only

- Type: decision
- Phase: phase 01
- What: `OwnedMigration::addSql()` always throws, so a migration changes tables through the schema object and moves data in `postUp` through the connection; `MigrationRunner::migrate()` accepts only the owner `core` until modules arrive.
- Why: Keeps every table change portable between PostgreSQL and MariaDB and checkable by the prefix guard.
- Cost of change: low

## 2026-12-19 Icons as SVG files, theme choice in localStorage

- Type: decision
- Phase: phase 01
- What: Tabler icons lie as SVG files in assets/tabler/icons/ and are inlined with the Twig path `@Icons`; the theme script assets/theme.js keeps the browser's choice under the localStorage key `vereinshafen-theme`.
- Why: Only the icons in use are copied, and the theme choice stays per browser.
- Cost of change: low

## 2026-12-19 Doctrine test bundle registered by hand

- Type: decision
- Phase: phase 01
- What: dama/doctrine-test-bundle is registered for `test` in config/bundles.php and its PHPUnit extension in phpunit.dist.xml by hand, because Flex skips contrib recipes.
- Why: Each test runs in a rolled-back transaction.
- Cost of change: low

## 2026-12-19 Core entities are mapped from src/

- Type: decision
- Phase: phase 01
- What: The Doctrine mapping `Core` reads attribute-mapped entities from `src/` with the prefix `Vereinshafen\Core`.
- Why: Core entities live beside the code that uses them.
- Cost of change: low

## 2026-12-19 Setup asks for the club name and the administrator

- Type: decision
- Phase: phase 01
- What: The setup page asks for the club name, the e-mail address and the password twice (at least 12 characters); the club name is stored as setting `club.name` and shown on the login page and in the top bar.
- Why: UI-SPEC shows the club name in the top bar.
- Cost of change: low

## 2026-12-19 Before setup every page leads to /setup

- Type: decision
- Phase: phase 01
- What: Before setup every page redirects to /setup; after setup /setup answers 404.
- Why: Simplest way to make a fresh installation lead to the setup page and keep it one-time.
- Cost of change: low

## 2026-12-19 Logout by POST, sessions end after two hours idle

- Type: decision
- Phase: phase 01
- What: Logout is a POST with a CSRF token, there is no "remember me", and a session ends after two hours without activity.
- Why: Protects against logout by foreign links and keeps sessions short on shared club computers.
- Cost of change: low

## 2026-12-19 Environment check at every kernel boot

- Type: decision
- Phase: phase 01
- What: Every kernel boot checks DATABASE_URL, APP_SECRET (at least 16 characters), APP_URL (absolute http/https, replaces the scaffold's DEFAULT_URI), VEREINSHAFEN_DATA_DIR (created, writable) and the optional TRUSTED_PROXIES; VEREINSHAFEN_SAFE_MODE follows in phase 03.
- Why: A wrong configuration shows a clear message instead of a later failure.
- Cost of change: low

## 2026-12-19 Public routes are read from a map written by a cache warmer

- Type: decision
- Phase: phase 01
- What: The route option `public: true` (also on /login and /setup) is read through a route-name map that a cache warmer writes.
- Why: The route collection is not cached in production, so reading it per request would be slow.
- Cost of change: low

## 2026-12-19 core__admin keeps its single row at id 1

- Type: decision
- Phase: phase 01
- What: The administrator row always has id 1, so a second setup running at the same time fails on the primary key.
- Why: Makes the one-time setup safe against two parallel submissions without a lock.
- Cost of change: medium

## 2026-12-19 Theme toggle per browser, error pages as centred card

- Type: decision
- Phase: phase 01
- What: The theme toggle from the mockups overrides the system setting for that browser only, and German error pages use the centred card layout.
- Why: Follows the mockups without storing a preference on the server.
- Cost of change: low

## 2026-12-19 Compose installation with app and db

- Type: decision
- Phase: phase 01
- What: compose.yaml has the services `app` (with `build` and `image: ghcr.io/vereinshafen/vereinshafen:latest`) and `db`, the DB password is fixed in the file, APP_SECRET is required from .env, `cron` follows in phase 04, and compose.mariadb.yaml is an override file.
- Why: Smallest installation that starts with one command and can later use the published image unchanged.
- Cost of change: low

## 2026-12-19 Container runs as www-data on port 8080

- Type: decision
- Phase: phase 01
- What: The app container runs as www-data and serves plain HTTP on port 8080 inside (SERVER_NAME=:8080).
- Why: A non-root user cannot bind port 80 (experiment E13).
- Cost of change: medium

## 2026-12-19 Core migrations in migrations/, settings unencrypted for now

- Type: decision
- Phase: phase 01
- What: Core migrations live in migrations/ (namespace Vereinshafen\Core\Migrations, table core__migration_versions), the table-prefix guard (`OwnerGuard`, from experiment E3) is in place while its MOD-08 tests follow in phase 03, and core__setting has its `secret` column now while encryption follows in phase 04.
- Why: Phase 01 needs only the core tables.
- Cost of change: low

## 2026-12-19 Fast tests use a PostgreSQL service in compose.tools.yaml

- Type: decision
- Phase: phase 01
- What: The fast tests run against a PostgreSQL service in compose.tools.yaml, and the CI keeps both databases with a valid DATABASE_URL and APP_URL in the checks job.
- Why: The tests need a real database, and the machine has none outside containers.
- Cost of change: low

## 2026-12-19 End-to-end harness starts a fresh stack per database

- Type: decision
- Phase: phase 01
- What: `sh e2e/run.sh [--grep <regexp>]` starts a fresh stack (`down -v`) for PostgreSQL, then MariaDB, runs Playwright in its official image inside the stack's network and logs the start and end of every test.
- Why: Tests run against the real installation as users get it.
- Cost of change: low

## 2026-12-19 Setup: development tools run from compose.tools.yaml

- Type: decision
- Phase: spec
- What: The setup created the Symfony 7.4 skeleton with the namespace `Vereinshafen\Core\` in `src/`, a `Dockerfile` with the stage `base` (FrankenPHP image, PHP extensions, Composer) and `compose.tools.yaml` with the services `php` and `node` (Node 24) for tests, linter and the documentation build; `compose.yaml` of the product and the end-to-end harness are left to phase 01.
- Why: SPEC.md allows nothing but Docker on the machine, and the installation itself is what phase 01 delivers.
- Cost of change: low

## 2026-12-19 Setup: only the packages in use are installed

- Type: decision
- Phase: spec
- What: The scaffold requires the Symfony skeleton, PHPUnit 13, PHPStan 2 with the Symfony extension (level 8) and PHP-CS-Fixer 3 (rule set `@Symfony`); every other package of the stack, the PHPStan Doctrine extension included, is required by the phase that first uses it, in the version SPEC.md names.
- Why: A package without code that uses it only adds configuration nobody tests.
- Cost of change: low

## 2026-12-19 Setup: .env is not committed, .env.example lists the names

- Type: decision
- Phase: spec
- What: Unlike the Symfony default, `.env` is ignored by git and holds the local secrets; `.env.example` is committed with the variable names and harmless defaults and is the template an operator copies for an installation, so it lists only what an installation needs and nothing of tests or development (user: "the E2E lines have no business there"); `.env.test` with the defaults of the test environment, and the CI copies `.env.example` to `.env`.
- Why: The project rules keep secrets in `.env` and never in a committed file.
- Cost of change: low

## 2026-12-19 First version is core, members and finances with EÜR

- Type: decision
- Phase: idea
- What: The first usable version contains the core, the member module and the finance module with the income surplus statement.
- Why: User: "These are the currently important points in our club."
- Cost of change: medium

## 2026-12-19 Only members and the administrator log in

- Type: decision
- Phase: idea
- What: There are no accounts for non-members; an account always belongs to a member, besides the administrator of the core.
- Why: User's answer to who has to log in; people who need access are entered as members.
- Cost of change: high

## 2026-12-19 No import of existing member or finance data

- Type: decision
- Phase: idea
- What: Members are entered by hand; finances are filled from online banking exports through the regular file import.
- Why: User: members are created by hand, and the accounts have not existed for long, so everything can be exported from online banking.
- Cost of change: low

## 2026-12-19 Public repository under AGPL-3.0

- Type: decision
- Phase: idea
- What: The code is public under AGPL-3.0; GitHub as host is an assumption.
- Why: User chose it; changes run as a service must be disclosed.
- Cost of change: high

## 2026-12-19 Documentation: operation, usage and module development

- Type: decision
- Phase: idea
- What: Every phase maintains an installation and operation guide, a user guide and a developer handbook for module and extension authors.
- Why: User chose it; the project is open source and meant for third-party modules.
- Cost of change: low

## 2026-12-19 Published as Docker image and release archive

- Type: decision
- Phase: idea
- What: Each version is published as a Docker image in a public registry and as a release archive for bare-metal installation.
- Why: User chose it; it covers both promised ways of installing.
- Cost of change: low

## 2026-12-19 Success criterion: local Docker test with real account exports

- Type: decision
- Phase: idea
- What: The first version is done by the twelve points in `decisions/success-criterion.md`; this adds receipts, categories, transfers, PayPal file import, backup/restore and a provisional example module to its scope.
- Why: User decided it in the clarification session: real exports show the banks' quirks before "done", test members keep it independent of data entry and the club's server.
- Cost of change: medium

## 2026-12-19 Categories are freely definable

- Type: decision
- Phase: idea
- What: Booking categories are freely definable and come with a starter list.
- Why: User chose it; it fits every club.
- Cost of change: medium

## 2026-12-19 Target vision is the seven parts, open for growth

- Type: decision
- Phase: idea
- What: The architecture is designed for core, members, finances, login, inventory, password manager and website builder, and must not rule out further modules.
- Why: User: "This is the target vision for now. Later further ideas can come and the software can grow."
- Cost of change: low

## 2026-12-19 Interface is German and built translatable

- Type: decision
- Phase: idea
- What: The interface ships in German; all texts, also those of modules, are translatable.
- Why: User chose it; the statement is German law but the project is public.
- Cost of change: medium

## 2026-12-19 The software is named Vereinshafen

- Type: decision
- Phase: idea
- What: The project name is Vereinshafen, slug `vereinshafen`, with the claim "Klar Schiff im Verein".
- Why: User chose it: everything docks there, it carries home and coast without naming a city, and it is easier to find than Vereinsheim.
- Cost of change: medium

## 2026-12-19 Tax spheres are a switch, off by default

- Type: decision
- Phase: idea
- What: The four tax spheres are an optional switch that is off by default; without it there are only categories.
- Why: The club's statutes contain no non-profit clauses, so the club does not need them; non-profit clubs do.
- Cost of change: medium
- Replaces: 2026-12-19 Categories are free and belong to one of the four tax spheres

## 2026-12-19 Assumptions of the idea, confirmed by the user as a list

- Type: assumption
- Phase: idea
- What: One administrator login in the first version with monthly import as typical use; member accounts belong to the member side, not the core; the import skips bookings already read; the statement is exported as PDF and table file; mass mail to all or by status and rank; custom fields are text, number, date, yes/no or choice; installed modules are fully trusted; the interface works on a phone; GitHub is the host; the proposals of the concept hold (fee reminder mechanics, access log in the password manager, websites per area with blocks, own look and fixed legal page types, inventory at position 5); the problem statement worded by Claude.
- Why: Claude proposed them; the user answered "fits" to the complete list.
- Cost of change: medium

## 2026-12-19 Gap check: full core, one club, manual overhead, plain statement

- Type: assumption
- Phase: idea
- What: The first version contains the whole core including CLI, mail templates and roles; one club per installation; overhead shares are manual transfers between areas shown in a separate transfers section; the statement is a plain category list, not the official form. Criterion 4 was reworded to include transfers in the account balance check.
- Why: Claude decided these after the idea gap check; retrofitting rights is expensive, and the others keep the first version small without ruling out more.
- Cost of change: medium

## 2026-12-19 Bookings can be split across areas and categories

- Type: decision
- Phase: idea
- What: The account's area is only the default; a booking can be split across several areas and categories.
- Why: User chose it; the club account pays for events, and PayPal payments contain fees.
- Cost of change: high

## 2026-12-19 Year closing with change log

- Type: decision
- Phase: idea
- What: A closed year is read-only, corrections are new bookings, and every change to a booking is logged.
- Why: User chose it; an audited statement must not change silently.
- Cost of change: high

## 2026-12-19 Cash box as an account type

- Type: decision
- Phase: idea
- What: An account can be a cash box with manual bookings and a manual opening balance.
- Why: User confirmed the club handles cash.
- Cost of change: low

## 2026-12-19 Stack must be PHP or JavaScript, not Python

- Type: decision
- Phase: spec
- What: The Python/Django proposal is rejected; the stack is chosen from PHP and JavaScript.
- Why: User: "Python is not my preferred language. I am more at home in PHP and JavaScript."
- Cost of change: high
- Replaces: 2026-12-19 No stack requirements from the user

## 2026-12-19 Import formats of milestone 1: camt XML and PayPal CSV

- Type: decision
- Phase: spec
- What: Milestone 1 reads the banks' camt XML (camt.052 and camt.053) and the PayPal activity CSV; other formats come later as extensions.
- Why: User confirmed all three bank accounts offer the XML format; only it carries a unique id per booking and the balance.
- Cost of change: low

## 2026-12-19 Euro only, administrator login by password

- Type: decision
- Phase: spec
- What: Amounts are in euro only; the administrator logs in with a password.
- Why: User agreed to both recommendations.
- Cost of change: high

## 2026-12-19 Background work is driven by a cron job

- Type: decision
- Phase: spec
- What: Queued and scheduled work (mail) is processed by a command that cron calls every minute, in every kind of installation; no permanently running worker is required.
- Why: User prefers the cron job: "I think all big PHP applications do it that way."
- Cost of change: low

## 2026-12-19 PostgreSQL and MariaDB are supported

- Type: decision
- Phase: spec
- What: PostgreSQL and MariaDB are tested and supported; the Docker package ships PostgreSQL; MySQL is not promised; SQLite is not supported.
- Why: User chose it: many hosters offer only MariaDB and the ORM evens out the differences; Claude's earlier cost estimate was too high.
- Cost of change: high
- Replaces: 2026-12-19 PostgreSQL only, euro only, administrator login by password

## 2026-12-19 Stack: PHP with Symfony LTS

- Type: decision
- Phase: spec
- What: The application is built with PHP and the Symfony long-term-support line, server-rendered Twig pages with Symfony UX, modules as bundles in a modules directory; details in `decisions/design-draft.md` and `decisions/stack-research-php.md`.
- Why: User knows Symfony and chose it; the LTS has security fixes to November 2029; the advantages of Laravel became small once cron drives background work.
- Cost of change: high

## 2026-12-19 Design draft confirmed by the user

- Type: approval
- Phase: spec
- What: The user confirmed the second design draft with Symfony ("Symfony, fits"): components, 84 requirements with test levels, eleven phases, PostgreSQL and MariaDB, cron, module table rules.
- Why: Ends the Design discussion; Elaboration finishes and checks the documents.
- Cost of change: medium

## 2026-12-19 Versions of the stack

- Type: decision
- Phase: spec
- What: Code requires PHP 8.4 or higher and the image is built on PHP 8.5; Symfony 7.4 LTS, Doctrine ORM 3.8 and DBAL 4.6, Symfony UX 3.9 with AssetMapper, PostgreSQL 19 in the Docker package, MariaDB 12.3 LTS, PHPUnit 13, PHPStan 2, Playwright 1.66, VitePress 1.6.
- Why: Newest stable or long-term-support versions per `decisions/stack-research-symfony.md`; PHP 8.6 is held back because doctrine/dbal 4.6 does not test against it yet. Rejected: Laravel 13 (no LTS, the user knows Symfony), Python with Django (the user's language is PHP), a TypeScript backend (build step for module authors).
- Cost of change: medium

## 2026-12-19 Interface library is Tabler, copied into the repository

- Type: decision
- Phase: spec
- What: The interface uses Tabler 1.8 (Bootstrap 5 based, MIT) and Tabler Icons as SVG, vendored without Tabler's `dist/libs`; light and dark mode follow the system.
- Why: Prebuilt classes work in third-party modules without a Node build; it has the admin layout, dark mode and a current release. Rejected: Bootstrap alone (no admin layout), Pico and Bulma (no recent release, no admin layout), Tailwind (needs a build that scans module templates).
- Cost of change: medium

## 2026-12-19 Runtime: FrankenPHP in Docker, PHP-FPM on bare metal

- Type: decision
- Phase: spec
- What: The Docker image runs FrankenPHP in classic mode with a second service of the same image for cron; the guide for bare metal uses PHP-FPM behind nginx or Apache and one crontab line.
- Why: One image with web server and PHP is the simplest Docker package and brings automatic HTTPS for the later website builder; worker mode is avoided because modules are switched at runtime. Rejected: PHP-FPM plus a web server container in Docker (two images to maintain).
- Cost of change: low

## 2026-12-19 Money is stored as integer cents

- Type: decision
- Phase: spec
- What: Amounts are signed integers in cents in the database and in code; a booking consists of parts that carry area and category and add up to its amount; transfers are bookings of their own kind.
- Why: Integers behave the same on PostgreSQL and MariaDB and never round; parts implement the user's decision that a booking can be split.
- Cost of change: high

## 2026-12-19 Backup is one archive in a database-neutral form

- Type: decision
- Phase: spec
- What: The backup command writes one `.tar.gz` with a manifest, every table as one row per line and the data directory; restore needs an empty installation of the same or a newer version, on either supported database.
- Why: Needs no dump programs in the image, whose versions must match the database server (PostgreSQL 19 has no client package in the base images yet). Rejected: `pg_dump` and `mariadb-dump`, as the research recommended, for that version coupling.
- Cost of change: high

## 2026-12-19 Assumptions of the specification

- Type: assumption
- Phase: spec
- What: The statement counts a booking in the year of its booking date; table files are `.xlsx`; mail templates replace `{{placeholders}}` as plain text without logic; the modules of this repository ship in the image switched off; the user guide is German like the interface while operation guide and developer handbook are English; the interface addresses the user informally ("du"); the first release is `v0.1.0`; a fresh installation can be claimed by whoever opens the setup page first.
- Why: Claude chose the simplest form that fits the requirements; none was asked.
- Cost of change: low

## 2026-12-19 Imported bookings are recognised by the bank reference

- Type: decision
- Phase: spec
- What: A booking read from camt.053 is identified per account by `ref:` plus the bank's entry reference (`AcctSvcrRef`), or without a usable reference by `h:` plus a hash of date, amount, counterparty account, counterparty name and purpose, with a counter for identical entries of one day; PayPal rows by their transaction code.
- Why: Only this key keeps a second upload from creating duplicates; the exact rule is in ARCHITECTURE.md. A later change would duplicate bookings already stored.
- Cost of change: high

## 2026-12-19 Package versions are bounded at the major version

- Type: decision
- Phase: spec
- What: Every dependency is required with a caret constraint, so newer minor and patch versions can be used and only a new major needs a change.
- Why: User: it must be possible to use newer versions of all packages; the limit should be the major version.
- Cost of change: low

## 2026-12-19 Mockups of the interface before Build

- Type: decision
- Phase: spec
- What: Static mockups of the main pages in `.project/mockups/` are shown to the user and agreed before the approval; UI-SPEC.md follows what is agreed.
- Why: User wants to be on the right track with the interface from the start.
- Cost of change: low

## 2026-12-19 Tables change through Doctrine Migrations per owner

- Type: decision
- Phase: spec
- What: A module brings only its own tables (`<id>__<name>`) and must not change those of the core or of other modules; core and modules change their tables with Doctrine Migrations, each owner with its own migrations and version table, written database-neutral and guarded so an interrupted run can be repeated; the core refuses a migration that touches a foreign table.
- Why: User: "If Doctrine already offers migrations, why don't we use them?" and chose them over the own comparison; the user's earlier rules (own tables only, repeatable) stay.
- Cost of change: high
- Replaces: 2026-12-19 Modules own their tables and install by comparing the schema; 2026-12-19 Tables follow a schema step instead of migrations

## 2026-12-19 Look of the interface agreed from the mockups

- Type: approval
- Phase: spec
- What: The user agreed the Tabler mockups in `.project/mockups/` ("fits"); they are the reference of UI-SPEC.md, including stacked rows on phones, a plain file field and numbers as links in the statement.
- Why: The user wanted mockups before Build to be on the right track from the start.
- Cost of change: medium

## 2026-12-19 The import reads ZIP archives of statement files

- Type: decision
- Phase: spec
- What: All statement files in an uploaded ZIP are read as one import (IMP-12).
- Why: User checked with a Sparkasse account: the CAMT V8 export arrives as a ZIP.
- Cost of change: low

## 2026-12-19 Specification approved by the user

- Type: approval
- Phase: spec
- What: The user approved what is built for milestone 1 ("I approve it like this"): 86 requirements in eleven phases, the stack, the components, the documentation and all decisions with high cost of change recorded above.
- Why: Ends Elaboration; the setup and Build follow.
- Cost of change: high

## 2026-12-19 The bank import reads camt.052 and camt.053

- Type: change
- Phase: spec
- What: IMP-01 reads the bank's XML export as a statement (camt.053) or as an account report (camt.052); the balance is compared only when the file states a closing balance (answer to Q6, user: "both formats").
- Why: The exports the user's bank delivers as "CAMT V8" are camt.052, so the club's own bank would not have worked with camt.053 alone. Rejected: camt.052 only (other banks deliver statements), camt.053 only (the user would need banking software to get such a file). That genkgo/camt reads camt.052.001.08 is an assumption phase 09 tries first.
- Cost of change: low
