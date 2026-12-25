# Project rules (wcc)

wcc version: 0.53.1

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
  technical term the first time; use code names, file paths and commands
  only where the user acts on them.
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

```sh
docker compose -f compose.tools.yaml build
docker compose -f compose.tools.yaml run --rm php composer install
docker compose -f compose.tools.yaml run --rm node npm ci
```

`composer install` also installs the JavaScript libraries of the import
map. A page test that fails with a 500 or a container error after pulling
comes from an old `var/cache/test*`; delete that folder.

## Checkout cleanup

```sh
docker compose -f compose.tools.yaml run --rm php php tests/drop-worktree-databases.php
```

It drops the test databases named after this worktree (`..._test_wt_<name>`
and `..._test_wt_<name>_p<n>`) on the shared database server of the tools.
In the main checkout it drops nothing.

## Build and test commands

All commands run in containers; the machine has no PHP, Composer or Node.
`T` stands for `docker compose -f compose.tools.yaml run --rm`. In Git Bash
on Windows put `MSYS_NO_PATHCONV=1` in front of a command that passes a
path starting with `/` into a container (and not in front of `wcc`).

- Install: `T php composer install` and `T node npm ci`; after a change of
  the Dockerfile `docker compose -f compose.tools.yaml build`
- Build: `T php sh -c "composer validate --strict && bin/console lint:container"`
- Fast tests: `T php vendor/bin/paratest -p 8` (all of them, about 3.5
  minutes; set a time limit of about 8 minutes). A directory, a file or
  `--filter <regexp>`: `T php bin/phpunit tests/<dir>`, `--filter <regexp>`
  appended; ParaTest takes one path at most. Every git worktree has a test
  database of its own, so runs in several worktrees do not disturb each
  other. A parallel worker `<n>` uses the database `..._p<n>` and the
  folders `var/cache/p<n>`, `var/share/p<n>` and `var/data-test-p<n>`. A
  test class that creates or removes `public/assets` carries
  `#[WritesPublicAssets]` and runs one at a time. After a killed run delete
  a left `public/assets`.
- Linter: `T php sh -c "vendor/bin/php-cs-fixer check --diff && vendor/bin/phpstan analyse --no-progress --memory-limit=1G && VEREINSHAFEN_DATA_DIR=/tmp/empty php tests/Linter/check-templates.php"`;
  one directory: append the path to each of the two commands
  (`vendor/bin/php-cs-fixer check --diff src/<dir>`,
  `vendor/bin/phpstan analyse --no-progress --memory-limit=1G src/<dir>`; the template check always covers all
  templates); fix the style with
  `T php vendor/bin/php-cs-fixer fix`
- Documentation: `T node npm run build`
- Delivery build: `docker build --target archive-export --output type=local,dest=var/delivery . && docker build --target app .`
  (the release archive and the product image, as `release.yml` builds
  them; `var/` is not committed)
- End-to-end tests (Playwright against the Compose installation, slow):
  `sh e2e/run.sh [--grep <regexp>]`, e.g. `--grep "OPS_01|OPS_08"`. It adds
  missing `E2E_ADMIN_USER` / `E2E_ADMIN_PASSWORD` to `.env.test.local`, then
  (under its own Compose project name `vereinshafen-e2e`, so a local
  installation and its volumes are never touched) for PostgreSQL, for MariaDB (`compose.mariadb.yaml`) and for the web space without a command line (`compose.hosting.yaml`) starts a fresh
  installation (`down -v`, `up -d --build --wait`), runs that project's specs
  in the `playwright` container, and removes everything again. It logs
  `START`/`END` with the duration of every test and exits non-zero if any run
  failed. Limits: 60 s per test (MASS_05, IAM_09, IAM_21 and SELF_04 150 s, they wait for the cron service; HOST_14 150 s, it restores into a second installation), 8 min per project, 15 s per waiting step.
