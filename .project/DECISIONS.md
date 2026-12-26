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

## 2026-12-26 A module's account kind with a taken or malformed key makes the module faulty

- Type: assumption
- Phase: phase 50
- What: An account kind key must be unique and consist of lower-case letters, digits and `_` (at most 20 characters), returned by `key()` as a fixed string; otherwise the container build fails and the module is marked faulty, the installation runs on without it.
- Why: The key is stored in `finance__account.kind`, so two kinds with one key would mix accounts; the trial build already turns a failing build into a faulty module.
- Cost of change: medium

## 2026-12-26 Upgrade to wcc 0.54.0

- Type: approval
- Phase: upgrade
- What: project files brought from wcc 0.53.1 to 0.54.0: only the version line; rules and documents already match the templates
- Why: the skills of the installed version search for these keys and rules
- Cost of change: low

## 2026-12-26 PayPal leaves the core; modules add account kinds

- Type: change
- Phase: change
- What: Before the first release the account kind PayPal and the import of the PayPal activity file move out of the finance module into the module `module-finance-paypal` (repository of its own, id `finance_paypal`); for that the finance module takes account kinds from modules (phase 50, FIN-24, FIN-25, IMP-15) and then drops PayPal and league/csv (phase 51, IMP-16). The stored kind key `paypal` and the format key `paypal_csv` stay, so nothing is converted; an account of a kind without a running module stays visible as "Unbekannte Kontoart". The retrieval through the PayPal interface (IMP-10) becomes version 2 of that module.
- Why: User on 2026-12-26: PayPal should be pulled out of the core completely, account kind and import, and the automatic import be made possible there; a club without PayPal gets nothing of it, and no installation is released yet.
- Cost of change: high

## 2026-12-26 Import formats of the core: camt XML only

- Type: change
- Phase: change
- What: The application itself reads the banks' camt XML (camt.052 and camt.053); the PayPal activity CSV is read by the module `module-finance-paypal` from phase 51 on, and other formats come as extensions.
- Why: User confirmed on 2026-12-19 that all three bank accounts offer the XML format, which alone carries a unique id per booking and the balance; on 2026-12-26 the user moved PayPal into a module.
- Cost of change: low
- Replaces: 2026-12-19 Import formats of milestone 1: camt XML and PayPal CSV

## 2026-12-26 Receipts and mail attachments are given to the services as file paths

- Type: decision
- Phase: phase 45
- What: `BookingService::attachReceipt()` takes the path of one file and `MailingAttachments::attach()` the paths of one or more files instead of uploaded files; the form or controller turns an upload into a path and passes it, and the stored name is the base name of the path.
- Why: The user decided (Q32) that where a file comes from (an upload, a generated file, a download by a command) does not matter to the service, so pages and a module's server commands use the same call.
- Cost of change: high

## 2026-12-26 An archived area or category is refused only when newly chosen

- Type: decision
- Phase: phase 49
- What: The finance services refuse an archived area or category only when the booking or account does not already have it; an update or split that keeps it is served.
- Why: The pages already offer the current archived choice, and a booking must stay editable.
- Cost of change: medium

## 2026-12-26 Finance services refuse unknown and archived categories and areas as BookingRefusal cases

- Type: decision
- Phase: phase 49
- What: An unknown category, an archived category and an archived area are three new BookingRefusal cases with German texts; lengths and required fields are refused with InputRefusedException at the form's field names; the unknown category of a mass change stays an InvalidArgumentException.
- Why: These are the finances' existing refusal and the core's way for field rules (phases 47 and 48).
- Cost of change: medium

## 2026-12-26 The import commit classifies its bookings again and skips what is no longer new

- Type: decision
- Phase: phase 49
- What: BookingIntake::commit keeps its signature, classifies the given bookings again inside its transaction, skips what is no longer new without an error, refuses the whole commit for a day in a closed year, and treats an external id over 100 characters as a new invalid reason.
- Why: It keeps the public interface and trusts no earlier preview (SEC-28); a too long id would otherwise fail in the database.
- Cost of change: medium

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

## 2026-12-25 Actor returns the principal and refuses the system as an own account

- Type: decision
- Phase: 46
- What: The require methods of `Actor` return the principal, and `requireOwn` refuses the system because it is no account.
- Why: Phases 47 and 48 build their checks on these answers.
- Cost of change: medium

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

## 2026-12-25 The CI runs the fast tests with 4 workers and grants MariaDB the test databases

- Type: decision
- Phase: phase T1
- What: `ci.yml` runs `vendor/bin/paratest -p 4`, and the MariaDB jobs grant the `vereinshafen\_test%` databases to the test user by `docker exec` into the service container as root.
- Why: A GitHub runner has 4 vCPU, and the image's user rights cover one database only (E200).
- Cost of change: low

## 2026-12-25 Upgrade to wcc 0.47.1

- Type: approval
- Phase: upgrade
- What: project files brought from wcc 0.46.1 to 0.47.1: the delivery build (release archive and product image) is a line under "Build and test commands" and a job of the CI.
- Why: the skills of the installed version search for these keys and rules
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

## 2026-12-25 A backup records the number of its entries (Q31)

- Type: change
- Phase: change
- What: A backup records how many entries it holds and a restore refuses an archive whose number differs (OPS-11, phase 44); an archive that ends inside an entry or a header, or has a size field that is not octal digits, is refused as since phase 43 (E195); where the record sits in the archive is decided by phase 44, the format version rises, older backups without the record stay readable and a cut between two entries stays undetected in them; the same phase closes the backlog item on the preview of an uploaded statement after the booking right is lost (SEC-19).
- Why: The user decided it: a restore that silently loses data is worse than a small addition to the format, and the preview item is the protection against members with rights in the wrong area the user asked for.
- Cost of change: high
- Replaces: 2026-12-25 A backup archive that ends inside an entry is refused

## 2026-12-25 The page walk is a test helper modules call with their public pages

- Type: decision
- Phase: phase 42
- What: tests/Support/PageWalk.php offers findings(array $publicPages, ?string $routePrefix) reporting pages without a right, public pages not named and pages reached with the login alone without login_only; the core's public pages and reasons live in PageWalkTest.
- Why: Modules in their own repository use the same helper and the product holds nothing only a test reads.
- Cost of change: medium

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

## 2026-12-23 The update page asks for the code in a second form

- Type: decision
- Phase: phase 37
- What: After the password the update page asks for the code in a second form; the password step is carried by a five-minute signed cookie that covers the password hash.
- Why: The update page has no normal session, and phase 38 can add the key step at the same place.
- Cost of change: medium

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

## 2026-12-23 The security review is a page of the developer guide

- Type: assumption
- Phase: phase 33
- What: The review goes into the developer guide as a new page saying what was looked at, what was found sound and every fixed finding with its consequence and fix; a finding still waiting for the user appears only as "a security finding waits for a decision".
- Why: SEC-01 asks for the review in the developer guide and open findings must not be committed in detail.
- Cost of change: low

## 2026-12-23 Four system rights carry a warning

- Type: assumption
- Phase: phase 33
- What: The role form and the user guide warn that "Module und Schalter verwalten", "Rollen und Bereiche pflegen", "Sicherung" and "E-Mail verwalten" give full control of the installation.
- Why: The rights are kept as designed, so granters must know what they hand out.
- Cost of change: low

## 2026-12-23 Private reporting and alerts are switched on by the user

- Type: decision
- Phase: phase 33
- What: The run does not switch on GitHub's private vulnerability reporting or Dependabot alerts; they wait as a step for the user in the repository settings.
- Why: SPEC "Repository" leaves it to the user, and it changes settings of the user's GitHub account.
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

## 2026-12-22 Dashboard changes are saved at once

- Type: assumption
- Phase: phase 29
- What: Each change is saved at once for the account; from the first change on its dashboard no longer follows the default sets, except that default widgets of a module installed later appear at the end.
- Why: A saved arrangement must stay as the account left it, and new modules should still show up.
- Cost of change: medium

## 2026-12-22 The statement's booking list links back with its filter

- Type: assumption
- Phase: phase 28
- What: The filtered booking list of the statement links back to Auswertung with the chosen period and areas kept.
- Why: The user returns to the same view. Nobody confirmed it.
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

## 2026-12-22 The administrator is shown by e-mail address

- Type: assumption
- Phase: phase 27
- What: Wherever the administrator was shown by user name (dashboard greeting, account menu, "changed by" in change logs), the e-mail address is shown.
- Why: The user name no longer exists (AUTH-01).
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

## 2026-12-22 Mails to the administrator carry no name

- Type: assumption
- Phase: phase 27
- What: Mails to the administrator carry only the address, without a display name.
- Why: The user name was the only name the administrator had.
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

## 2026-12-22 Image tags and archive name carry the version without the v

- Type: decision
- Phase: phase 11
- What: Tag `v0.1.0` publishes `ghcr.io/vereinshafen/vereinshafen:0.1.0` and `vereinshafen-0.1.0.zip`, plus `latest` for a release tag that is no pre-release.
- Why: SPEC's `docker pull ...:<version>` names the version, and this is the usual semver tagging of metadata-action.
- Cost of change: medium

## 2026-12-22 The Hetzner check guide lives only in the manual checks

- Type: decision
- Phase: phase 11
- What: The step-by-step guide for HOST-11 on Hetzner Webhosting is written as a manual check; the public operation guide stays hoster-neutral.
- Why: The Hetzner details are partly unconfirmed and specific to the user's account.
- Cost of change: low

## 2026-12-21 Messages after a module upload

- Type: assumption
- Phase: phase 25
- What: After an upload the module page says "hochgeladen, ausgeschaltet" for a new module and "ersetzt" for a replaced one, which then shows "Wird übernommen" until it runs again.
- Why: The user sees at once what the upload did.
- Cost of change: low

## 2026-12-21 The uninstall confirmation lists what goes

- Type: assumption
- Phase: phase 25
- What: The confirmation page lists the module's tables by name and counts its granted rights, adapted mail templates, settings and stored files, plus its folder.
- Why: The user decides about an irreversible deletion knowing its extent.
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

## 2026-12-21 The homepage follows the device and hides the switch without JavaScript

- Type: assumption
- Phase: phase 23
- What: The homepage is light or dark by the device setting through CSS alone; without JavaScript the switch is not shown.
- Why: It is the default the user chose and works without the script.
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

## 2026-12-21 The backup page test logs the user in

- Type: decision
- Phase: phase 20
- What: BackupPagesTest logs its user in the way FinanceTestCase does; its assertions are unchanged.
- Why: The test's helper never logged in, so every request went to the login page.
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

## 2026-12-21 The HOST-10 test also accepts 400 for an address that climbs above the web folder

- Type: approval
- Phase: phase 19
- What: The end-to-end test of HOST-10 keeps the probe `/assets/%2e%2e/%2e%2e/composer.json` and accepts 400 besides 403 and 404, as long as the answer holds no file content (Q16); the approval covers this one change of the test.
- Why: User chose "Auch 400 gelten lassen": Apache answers 400 itself before the application is asked, and an answer without content proves that no file is delivered.
- Cost of change: low

## 2026-12-21 The front controller recognises an unfinished setup by installed.json

- Type: decision
- Phase: phase 19
- What: The front controller sends a request to the schema run only when `.env.local.php` exists and `<data dir>/installed.json` does not, and `vereinshafen:update` writes that file as well.
- Why: A file check costs no database query, and Docker installations never take this path because their start runs the update.
- Cost of change: medium

## 2026-12-21 The state of a step run holds the step index, its data and the last error

- Type: decision
- Phase: phase 19
- What: `<data dir>/run/<name>.json` holds the index of the current step, that step's data and the last error, and backup and update reuse it in phase 20.
- Why: The smallest state that lets a step be repeated and an error be shown.
- Cost of change: medium

## 2026-12-21 An installation sits at the root of a domain or subdomain

- Type: decision
- Phase: phase 19
- What: Vereinshafen is installed at the root of a domain or subdomain, not in a subfolder, and the operation guide says so.
- Why: `/setup` and other addresses are absolute.
- Cost of change: medium

## 2026-12-21 The change log stores field keys

- Type: decision
- Phase: phase 18
- What: The log stores fixed keys (`street`, `periods`, ...) for fixed fields and `custom:<label at the time>` for custom fields, shown with their German labels.
- Why: Keys stay stable when labels of fixed fields change; custom fields keep the name they had.
- Cost of change: medium

## 2026-12-21 DOC-08 is tested by the section Meine Daten

- Type: decision
- Phase: phase 18
- What: The user guide gets a section "Meine Daten" naming the switch and the field mark by their interface labels; the setting in docs/operation/settings.md has no test row.
- Why: The DOC-02 test covers only environment variables.
- Cost of change: low

## 2026-12-21 The documentation test also checks the core's rights

- Type: decision
- Phase: phase 17
- What: A new test row DOC_08_CoreRightsAreDescribed checks that the user documentation describes the core's rights offered in the role form.
- Why: The existing DOC_08 test covers only the rights of modules.
- Cost of change: low

## 2026-12-21 A granter limited to an area grants only area roles for that area

- Type: assumption
- Phase: phase 17
- What: A holder of the granting role for one area grants only roles that ask for an area, and only for that area; a holder everywhere grants the selected roles everywhere or for any active area.
- Why: A role without area rights holds everywhere, which an area-limited granter must not hand out.
- Cost of change: medium

## 2026-12-21 Each administration page needs its core right

- Type: assumption
- Phase: phase 17
- What: Areas and roles need "Rollen und Bereiche pflegen", the mail pages "E-Mail verwalten", the module page and the switches "Module und Schalter verwalten"; the administrator's own password, the setup page and the server commands stay with the administrator, who keeps reaching everything.
- Why: ROLE-07 names these rights for these pages.
- Cost of change: medium

## 2026-12-21 The administrator's login identifier is `admin`

- Type: decision
- Phase: phase 16
- What: The setup test expects the key `admin` as the administrator's identifier instead of the user name.
- Why: The principal providers identify accounts by key (E92).
- Cost of change: low

## 2026-12-21 Booking mark for no receipt sits in the receipts card

- Type: assumption
- Phase: phase F3
- What: The booking mark "Kein Beleg nötig" is a switch with its own save button in the "Belege" card of the booking page, editable only for people allowed to book in an open year, read-only text elsewhere.
- Why: The user sets it where receipts are handled without opening the edit form.
- Cost of change: low

## 2026-12-21 Receipts card names why no receipt is needed

- Type: assumption
- Phase: phase F3
- What: An exempt booking's "Belege" card says "Kein Beleg nötig", plus "laut Kategorie" when the category is the reason, instead of "0 Belege".
- Why: The user sees why the booking is not counted.
- Cost of change: low

## 2026-12-21 Bookings that need no receipt do not count as without receipt

- Type: change
- Phase: feedback
- What: A category has a switch "needs no receipts" and a single booking a mark "no receipt needed"; a booking with the mark, or whose parts all lie in such categories, does not count as without receipt; "Mitgliedsbeiträge" comes with the switch set, also in existing installations; the mark is logged like any change of a booking and is read-only in a closed year; attaching a receipt stays possible (FIN-18, Q15, built in phase F3).
- Why: User: membership fees never have a receipt; "Es gibt Kategorien, die keine Belege benötigen, aber für Buchungen in anderen Kategorien kann ich auch sagen, dass ein Beleg nicht notwendig ist", and on the details "Die Annahmen passen für mich".
- Cost of change: low

## 2026-12-20 Statement transfers are listed per movement and left out when they net to zero

- Type: decision
- Phase: phase 10
- What: The transfers section has one line per area transfer or account transfer (with its other side), date and purpose, and leaves out a movement that nets to 0 inside the selection.
- Why: It is the simplest reading of "zero when both sides lie inside the selection".
- Cost of change: medium

## 2026-12-20 Statement addresses

- Type: decision
- Phase: phase 10
- What: The statement uses GET /finance/statement, /finance/statement/bookings, /finance/statement/pdf and /finance/statement/table with year or from/to and areas[] (bookings also lines[]), so they can be bookmarked.
- Why: They stay inside the module's own prefix like its other pages.
- Cost of change: medium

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

## 2026-12-20 The change log stores changed fields only

- Type: decision
- Phase: phase 08
- What: `before` and `after` hold only the fields that differ, with names as text (a category with its kind when one of the other kind has the same name) and the other side of a transfer as its booking number.
- Why: Keeps the log readable without the records it names.
- Cost of change: medium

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

## 2026-12-20 Reading one area shows every booking with a part in it

- Type: assumption
- Phase: phase 07
- What: Whoever may read an area sees its accounts and every booking with a part in it, including the parts in other areas.
- Why: A booking shown in part would not add up.
- Cost of change: medium

## 2026-12-20 Failed mails decide the badge of a mass mail

- Type: assumption
- Phase: phase 15
- What: The badge says "<n> fehlgeschlagen" as soon as mails failed, otherwise "Wird gesendet", "Gestoppt", "<n> unklar" or "Gesendet".
- Why: Failures are what the user has to act on.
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

## 2026-12-20 `FileStorage::store()` takes a path when it gets a string

- Type: decision
- Phase: phase 13
- What: The file at that path is copied into the storage; content as a string is not accepted.
- Why: ARCHITECTURE.md left it open, and large files stay out of the memory.
- Cost of change: medium

## 2026-12-20 Refused login data of the mail server count as a refusal

- Type: assumption
- Phase: phase 13
- What: With a wrong user name or password the mail is listed as failed at once.
- Why: Repeating the same login cannot succeed and may lock the account.
- Cost of change: low

## 2026-12-20 A stopped mass mail cannot be continued

- Type: assumption
- Phase: phase 13
- What: It shows "Gestoppt", and its unsent mails disappear from "System > Mail"; whoever wants to reach the rest writes a new one.
- Why: No requirement asks for continuing.
- Cost of change: medium

## 2026-12-20 The hint about an equal member appears after saving

- Type: assumption
- Phase: phase 12
- What: A yellow message on the member's page says that another member has the same name; it appears at every save while the match exists and cannot be switched off.
- Why: The user wants a hint and no blocker.
- Cost of change: low

## 2026-12-20 A copied module keeps running from its remembered folder

- Type: assumption
- Phase: phase B1
- What: The installation remembers which folder a copied module was taken in from and keeps using that one; a second copy is listed as "Nicht verwendet", whatever its folder is called.
- Why: The first folder by name won, so a second copy could run without a start check.
- Cost of change: medium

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

## 2026-12-20 The member directory also names statuses and ranks

- Type: decision
- Phase: phase 06
- What: `MemberDirectory` gets `statuses()` and `ranks()` (id to name).
- Why: The compose form needs the choices, and modules use each other only through the published interface.
- Cost of change: medium

## 2026-12-20 A mass mail shows when it was created

- Type: decision
- Phase: phase 06
- What: List and page show the time of creation, not of sending.
- Why: The approved tables hold no sending time.
- Cost of change: medium

## 2026-12-20 The example module sends a mail only on request

- Type: assumption
- Phase: phase 06
- What: The example module can send a mail about its notes to an address the user enters and never sends by itself.
- Why: It shows the mail template without surprising anybody.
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

## 2026-12-20 Statuses and custom fields are ordered by a number, ranks by name

- Type: assumption
- Phase: phase 05
- What: The user sets the order of statuses and custom fields with a number; ranks are sorted by name.
- Why: The agreed tables have a position only for the first two.
- Cost of change: low

## 2026-12-20 The search does not ignore accents

- Type: assumption
- Phase: phase 05
- What: With PostgreSQL "muller" does not find "Müller", with MariaDB it does; upper and lower case never matter.
- Why: The documents promise only a case-insensitive search (E39).
- Cost of change: medium

## 2026-12-20 A mail template has a name for the interface

- Type: decision
- Phase: phase 04
- What: `MailTemplateDefinition` gets a fifth value `labelKey`.
- Why: The template list needs a readable name.
- Cost of change: medium

## 2026-12-20 Two tables keep a column named key

- Type: decision
- Phase: phase 04
- What: `core__mail_template` and `core__task_run` use `key`, as ARCHITECTURE.md names it, and quote it.
- Why: The document settles it; Q1 concerned the settings table only.
- Cost of change: high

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

## 2026-12-20 Only switched-on modules count for assets and the cache directory

- Type: decision
- Phase: phase 03
- What: Asset paths and the name of the cache directory cover the switched-on modules only, and assets are compiled when a module is switched on.
- Why: Opening the module page with a new folder must not move the running application to an unprepared cache directory.
- Cost of change: medium

## 2026-12-20 The module page finds new module folders itself

- Type: change
- Phase: phase 03
- What: A folder copied into the operator's modules directory is listed under "System > Module" as soon as the page is opened, switched off, and can be switched on there without a command or a restart; a replaced or removed folder is noticed the same way, and `vereinshafen:update` keeps doing the same at every start.
- Why: User: "Ja, die Modulseite soll neue Ordner schon in der ersten Version selbst finden".
- Cost of change: medium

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

## 2026-12-19 The module state file describes each module completely

- Type: decision
- Phase: phase 03
- What: Beyond the fields in ARCHITECTURE.md, `modules.json` holds per module its package, manifest class, bundle class, Composer reference and a missing mark, plus the packages that could not be registered; missing keys get defaults.
- Why: The kernel starts without running code of switched-off modules, and fields can be added without a migration.
- Cost of change: medium

## 2026-12-19 Every module brings a short description

- Type: assumption
- Phase: phase 03
- What: A module provides a description besides its name.
- Why: The agreed module list shows one.
- Cost of change: medium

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

## 2026-12-19 core__admin keeps its single row at id 1

- Type: decision
- Phase: phase 01
- What: The administrator row always has id 1, so a second setup running at the same time fails on the primary key.
- Why: Makes the one-time setup safe against two parallel submissions without a lock.
- Cost of change: medium

## 2026-12-19 Container runs as www-data on port 8080

- Type: decision
- Phase: phase 01
- What: The app container runs as www-data and serves plain HTTP on port 8080 inside (SERVER_NAME=:8080).
- Why: A non-root user cannot bind port 80 (experiment E13).
- Cost of change: medium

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
