# Vereinshafen

## Rules for the code

The user reads the code and wants to understand it without an explanation.
These rules come before everything below.

- As simple as possible, with the ordinary means of Symfony and Doctrine. No
  mechanism of our own where they have one; ask the user before deviating.
- One way instead of two, a fixed value instead of a setting.
- No special rule for a single case and nothing in advance. Name a rare case
  to the user instead of building it in.
- A class of our own exists only when it does something itself, not just to hand
  a call on to another service.
- Rights and input are checked in one place, not again in every service.
- A new requirement needs the user's yes.
- Queries go through Doctrine (ORM, DQL, query builder). No column type, index
  or function that only PostgreSQL has; migrations use Doctrine's schema API.
  Ask the user where only PostgreSQL's own means would do.
- Never commit data of a real club, credentials or real account exports, also
  not in planning documents.
- The user looks at the application in the demo: `scripts/demo ../module-example`
  starts it, with the example module switched on, with
  Mailpit, without a `.env`, at http://127.0.0.1:8080 and http://127.0.0.1:8025.
  After every phase the session that talks to the user runs it and names the
  addresses and logins. Every start empties it and stores the demo data anew;
  nobody stops or removes it otherwise. Every phase that brings something new to
  look at adds to the demo data, which are all invented. Tests and other trial
  installations run under a compose project name of their own and are removed
  afterwards.
- After every phase the session that talks to the user looks at every new or changed
  page in the demo itself: light and dark, wide and at phone width. It fixes small
  faults at once and names everything else to the user.
- What was cumbersome while building, and every pitfall that was worked around, goes
  into the report to the user, not only into STATUS.md.
- A contradiction between a wish and the documents, or a point it leaves open, is named
  to the user before building, also when the answer seems clear.
- No release and no published Docker image before the user asks for one.
- Stop after every phase, so the user can read the code. The next phase starts
  only when the user says so.

## Code style

PHP-CS-Fixer sets what it can (`composer fix`), `composer lint` checks it. It
holds for the core, the example module and every later module.

- Spaces around the dot: `dirname(__DIR__) . '/modules'`
- Comparisons in natural order: `$modules !== null`
- No `\` before functions and constants of PHP itself, and no import for them
- Classes and interfaces of PHP itself are imported with `use` like all others,
  also in tests and PHPDoc: `use RuntimeException;`, then
  `extends RuntimeException`.
- Arguments and parameters stand all in one line or each in a line of its own.
- When a parameter has an attribute, every parameter stands in a line of its own
  and the attribute in the line above its parameter.
- A parameter gets a PHPDoc comment only when its name and type do not explain
  it: a special meaning of null, a unit, a limit, what an array holds.
- Names of interfaces end in `Interface`: `MenuProviderInterface`.
- Checks of our own for input lie in `Validator/` of their subject and end in
  `Constraint`: `NewPasswordConstraint`.
- Twig functions, filters and tests only for templates stand together per subject
  in `<Subject>TwigExtension`, with Twig's attributes and without
  `AbstractExtension`. What a class can do anyway and PHP code uses too keeps the
  attribute at its method, as `Settings::get()` does.
- No comma after the last element, also not in arrays and `match`. Excepted
  are files Symfony writes itself (`config/bundles.php`, `importmap.php`).
- PHP lines have at most 120 characters. Long chains of methods break before
  every `->`. A condition or text that is too long gets a well-named variable
  rather than a break in the middle of the expression.
- Migrations: `Version<timestamp>_<Content>`, file and class alike, one change
  each (ARCHITECTURE.md, "Migrations").
- A test is named after its requirement and what it checks:
  `testUI_02_LogoInMenuAndTab`. A browser test adds a few words as well:
  `UI_19 bar at the top and menu on a phone`. `tests/` holds PHP tests only, in
  the folders of subjects as in `src/`.
- A test that sends a form picks it by its button (`submitForm('Speichern', …)`), not
  by the name of the form or with a request of its own, so a missing button fails.
  Excepted are tests that check a forged request.

# Project rules (wcc)

wcc version: 0.60.0

These rules come from the wcc plugin; `/wcc:project` brings them up to date
when the plugin is newer.

## Language and documents

- Everything in the repository is English, the planning documents included.
  The conversation follows the person working with Claude.
- The planning documents live in the hidden folder `.project/` (the Grep and
  Glob tools search it; a plain `rg` needs `--hidden`). IDEA.md is the only
  source for goals and non-goals; REQUIREMENTS, SPEC, ARCHITECTURE and
  ROADMAP follow from it. `.project/STATUS.md` says where the project stands.
- Work from this repository only. Other folders on the machine (an older
  copy, a sibling project) hold decisions nobody approved for this project;
  do not search, read or copy from them.
- User and developer documentation lives where "Documentation" in SPEC.md
  says, describes what is built, and is updated at the close of each
  phase.

## Lists for the user

- What the user is asked to confirm or decide (assumptions, a summary,
  findings, backlog items, options) is written for someone who knows the
  project but not its code: one plain sentence per line, saying what
  happens or what is chosen and what the user will notice. Explain a
  technical term the first time, and keep the name its documentation
  gives it instead of translating it; use code names, file paths and
  commands only where the user acts on them.
- A line stands on its own. A number or code from a report, a list or an
  earlier message (`B7`, `H2`, `C10`) may follow as a handle for the
  answer and never replaces saying what is meant; several things share a
  line only when one sentence says what they have in common.
- More than about seven decisions are not put in one message: what the
  recommendation settles and nobody would decide otherwise is done and
  reported in one line, and the rest is asked in groups by subject.
- Choices only a developer would weigh (internal structure, interfaces
  between components, storage layout) are left out of the list and
  recorded where the list is recorded. They follow only when the user asks
  for them, in a short block of their own, marked as technical.

## During a phase

- Folder limit: 12 files

Nobody watches a phase while it is built, and nobody can be asked. In a normal
conversation, ask when something is unclear.

- Ask no questions. Decide with the simplest solution that fits the
  requirements and SPEC.md,
  record it in DECISIONS.md with its "Cost of change", and continue.
- `wcc list decisions|experiments|architecture|spec|ui <word>` prints the titles
  of the entries that hold a word, `wcc show E<n>`, `wcc show <requirement
  ID>` or `wcc show "<words of a title>"` one entry, `wcc phase-show
  <id>` a phase with its requirements, `wcc plan show <plan ID>` a plan
  with the shared interfaces and its rows of the test map. Use them
  instead of reading or searching these files.
- A decision with high consequences (data schema, file formats, public
  URLs and API shapes, authentication, anything needing a migration) that
  REQUIREMENTS.md, SPEC.md, ARCHITECTURE.md and DECISIONS.md do not settle
  is the user's:
  the plan waits.
- Build what the requirements and the test map promise, no more. Repairing and
  adding is allowed (a bug fix, error handling, validation of outside
  input, extending an interface without breaking it); changing and
  replacing is not (renaming or removing in an interface, swapping a part
  of the stack, adding or dropping a component). When in doubt, it is not
  allowed. Removing what the plan's own change left without any caller in
  product and tests is cleanup, also in an internal interface; a public
  interface (API, file format, command line, configuration) keeps it.
- While ROADMAP.md has no line `Done:`, or "Build and test commands"
  below says `Installations: none`, no installation holds an earlier
  state: a change of stored
  data, a schema or a configuration changes what creates it. Build no
  migration, update step, fallback or test that converts or still accepts
  an earlier state. A checkout set up before such a change still holds
  the old state in its test database: the plan that makes the change has
  "Checkout setup" build that store anew, so running it again is enough.
- Never build a way into the product or the tests for debugging (a debug
  endpoint, port, account, key, shell access, hidden command or encoded
  payload), and never work around a protection the project builds.
- A plan stops, and is never forced, when it would need something
  destructive, an unsettled decision with high consequences, a forbidden
  change, a missing credential or elevated rights (never fake or obtain
  them), something another project would have to provide (its repository
  and its installed copy are never changed from here), a package that cannot be installed (never try a similar name), or
  when its checks still fail after three repair attempts; a failed run of
  more than about ten minutes is one attempt. The run finishes
  everything else first, then sets `STATUS: BLOCKED`.
- Only the main session writes the planning documents; subagents report.

## Git

- Stage files by name; never `git add -A` or `git add .`.
- Never `git stash`, `git reset --hard`, `git clean`, a forced push or a
  checkout that discards changes.
- Only the base branch of a phase is pushed, by the session that closes
  the phase. No agent pushes: no branch or tag to try something on the
  host either. A plan that needs that stops.
- A subagent commits only on the branch of its own plan, in the worktree
  it was given. `wcc worktree add` and `wcc worktree remove` make and
  remove worktrees; they live in `.claude/worktrees/`. What a worktree
  needs to run comes from "Checkout setup" below, never from another
  checkout.
- `.project/phases/` is in `.gitignore` and never committed. A worktree
  does not contain it; an agent reads the phase folder at the path it was
  given. Nothing that is committed (planning documents, documentation,
  code comments) names a path inside it: write what matters there into
  the committed file itself.

## Secrets

- Secrets live in `.env`, never committed; `.env.example` lists the names.
  Credentials from a tool's own login stay with that tool; let the tool
  make the call. Read one out of the tool only where SPEC.md says so, for
  a program that cannot use the tool, inside that one command. Never
  print or write a secret anywhere. The `wcc` tool copies `.env` into a
  worktree; nobody else reads, copies or moves it.
- Nothing is deleted or changed with elevated rights, also not through a
  container that runs as administrator: what only an administrator can
  remove is named for the user.

## Tests

- Test what the requirements promise, once, at the cheapest level that proves it.
  Each phase plans its tests in `.project/phases/<id>/TESTS.md`
  first; the tests follow that map, no more.
- No tests for cases a requirement does not name unless they happen in normal
  operation or their failure destroys data or leaks a secret; none for glue
  code, data types or configuration without logic; none that read source
  files. Behaviour many resources share is tested with all its cases where
  it is implemented; across the resources only one case each, to show it
  is wired in.
  Shared helpers are used, not copied.
- Behaviour that moves or is stated again by a new requirement keeps its
  test, adjusted; no second test proves what one proves already. No test
  repeats a fixed value the code states, and an end-to-end test compares
  a fixed example instead of working out a rule the fast tests prove.
- Product code holds only what the product uses: nothing that only a
  test reads, calls or sets, and no branch that asks for the test
  environment. A test about every one of a kind (every page, every
  right) goes over what the product collects when it runs, never over a
  list kept by hand.
- End-to-end tests share the environment, expensive steps (a restart) and
  booted machines; one subtest per row of the map, named with its requirement
  ID only, so a filter can select it and still gets the shared setup.
  Independent waiting subtests run in parallel within the capacity of the
  environment; a test takes all it needs from a shared limit (slots,
  machines) in one step. The run logs each test as it starts and ends, with
  a time limit of about twice its last full run.
- No fixed waits; wait for a condition with a deadline. Every waiting step
  has a deadline of its own, well below the test's limit, including a
  framework's built-in wait for an element or a response. Time limits are
  tested with short values or a test clock.
- During development only the tests a change can break run; all end-to-end
  tests run at the end of a milestone.
- A check counts as green only for what it ran: what it skipped, cut
  off or refused is named, and a finding is fixed or excepted at its one
  place with the reason, never by leaving out a kind of finding, a file
  or a source of input.
- Change a test only if it contradicts a requirement; never weaken one to
  pass. A plan that removes or renames something adjusts the tests listed
  under `Adjusts:`: what they use, not what they check.

## Reviews

- Against the requirements, SPEC.md and the test map; decisions in
  ARCHITECTURE.md and DECISIONS.md stand. Blockers are fixed at once,
  including code that provably cannot be needed. What needs a change to
  REQUIREMENTS.md, SPEC.md or ARCHITECTURE.md goes to "Open decisions" in STATUS.md. A
  backlog item needs a real consequence; most reviews have none.

## Checkout setup

```
docker compose -p "$(scripts/name tools)" -f compose.tools.yaml build php
docker compose -p "$(scripts/name tools)" -f compose.tools.yaml up --detach --force-recreate --wait test-database
scripts/php composer install --no-progress
```

## Checkout cleanup

```
docker compose -p "$(scripts/name tools)" -f compose.tools.yaml down --volumes --rmi local
```

## Build and test commands

PHP and Composer run in containers only; each checkout has a test database of
its own. In a command below `<php>` stands for
`scripts/php`.

- The output of a test run, of the whole suite or of single folders, goes into a
  file. Whoever builds runs the tests its change can break. Reviewers and the verifier
  start NO tests, not even a single folder: they are given the path of the file of the
  last run and read it. Say so in every order to them.
- Two agents never use the same test database at the same time: each works in a
  checkout of its own, or one after the other.
- At the end of a phase the whole suite runs once, in `scripts/ci`. There is no run of the
  whole suite before it: not after the last plan, not beside the verifier, not before the
  handbooks are finished. First come the handbooks and the corrections of the verifier, then
  `scripts/ci`.
  When code changes after that, `scripts/ci` runs again; after a change to the
  handbooks alone `DocumentationTest` is enough.
- All end-to-end tests together run once too, at the end of the phase; before it only the
  ones a change can break.
- Tests that are red because their plan is not built yet are not sorted by hand:
  `wcc tests <id> --open` names them. Everybody who builds or checks is given this
  command.
- Fast tests: `scripts/php composer test`;
  one folder or name: `<php> vendor/bin/phpunit tests/Mail` or
  `<php> vendor/bin/phpunit --filter <name>`
- Linter: `scripts/php composer lint`;
  repair the style: `<php> composer fix`
- End-to-end tests: `scripts/e2e`, about a minute, in the Playwright image
- Delivery build: `docker build --target app --tag vereinshafen-ci .`
- CI run: `scripts/ci`
- Installations: none
