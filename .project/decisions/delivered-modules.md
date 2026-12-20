# Delivered modules: core modules and optional modules

Decided by the user on 2026-12-20 in a clarification session. This file
records the decisions, the reasons and the rejected alternatives. It changes
no other document; the consequences for IDEA.md, REQUIREMENTS.md, SPEC.md,
ARCHITECTURE.md, ROADMAP.md and DECISIONS.md are listed at the end and are
still to be worked in.

## Starting point

The user noticed that `members` and `mass_mail` lie in `modules/` and had
expected `modules/` to be the folder for third-party modules (those go to
`<data dir>/modules/`). The user's underlying point: members, finances and
mass mail are the base of a club administration. "Without them it is not a
club administration." They should always be active.

## Question 1: where the delivered modules live and whether they can be switched

### Decision

- Vereinshafen has a fixed base of **core modules**. A core module is always
  switched on and cannot be switched off; the administrator gets no switch
  for it and takes no step to activate it, neither in a fresh installation
  nor after an update that brings a new core module.
- The core modules are:
  - members (`members`),
  - mass mail (`mass_mail`),
  - finances (`finance`), including the file import of account statements,
  - login (built later, see "Login" below).
- Core modules stay built like modules (same module interface as a
  third-party module, own folder each) but are marked as fixed. They are not
  moved into `src/`.
- The folder of the application that holds them is renamed from `modules/`
  to `core-modules/`, so it is not confused with the operator's
  `<data dir>/modules/`.
- A club cannot leave finances out. The user accepts this: who does not want
  to manage finances with Vereinshafen simply does not use them.
- When phase 07 brings finances, they appear at once in existing
  installations too. The user accepts this (only test installations exist).

### Reasons

- The user's wish (always there, no switch, base of the product) is met
  completely for the administrator.
- No rework of phases 05 and 06; phases 07 to 10 are built as planned, only
  as core modules in `core-modules/`.
- The project's own large parts keep using the module interface third
  parties use, which keeps proving that the interface carries (goal 3).
- It can be changed later in both directions: removing the mark makes a core
  module switchable again; moving it into `src/` stays possible.

### Rejected alternatives

- **Keep everything as it is** (`modules/`, every delivered module
  switchable, switched on in a fresh installation): rejected, because the
  base must not be switchable and the folder name misled the user.
- **Move the base into `src/` and make it part of the core, no longer
  modules**: this was the user's first wording ("anchored in the core").
  Rejected after comparison: the administrator notices no difference to
  fixed core modules, but it costs a rework of phases 05 and 06 (code,
  tables, translations, tests, documentation), leaves only the small example
  module as proof of the module interface, and is hard to undo.
- **Only rename the folder, keep the modules switchable**: rejected, the
  base must always be on.
- **Other folder names**: `system-modules/` and keeping `modules/` were
  offered; the user chose `core-modules/`.

### File import

- The file import of account statements is always present together with
  finances. Whether it becomes part of the `finance` folder or stays a
  component of its own (`finance_import`) marked as core module is not
  decided; the user notices no difference. Left to the planning of its
  phase.

## Question 2: a later update brings a new delivered module

### Decision

- A new **core module** is active at once after the update (follows from
  question 1).
- A new **optional module** delivered with the application arrives switched
  off, and the page "System > Module" shows it. A running club gets no new
  menu entry and no new rights unasked.
- A module the operator copies into `<data dir>/modules/` starts switched
  off, as before.
- With the decisions under "Further decisions" the application delivers no
  optional module for the time being, so the rule for optional delivered
  modules is a precaution.

### Rejected alternative

- **Switch a new optional delivered module on automatically**: rejected; a
  menu entry and rights nobody granted would appear unasked.

### No longer needed

- The earlier decision "in a fresh installation the delivered modules are
  switched on without any step of the administrator" is replaced: core
  modules are always on, so no rule for "fresh installation" (first start
  with an empty database) is needed, and "a delivered module the
  administrator switched off stays off after an update" only applies to
  optional delivered modules, of which there are none yet.

## Further decisions made on the way

### Optional subject areas become module repositories of their own

- Website, password manager and inventory are not delivered with the
  application. Each becomes a module repository of its own; an operator
  installs it on request by copying it into `<data dir>/modules/`, where it
  starts switched off.
- FinTS becomes a module repository of its own that extends finances,
  installed by the operator in the same way. It is not part of the finance
  core module.

### Login

- Login becomes a core module: always present. It replaces the "optional
  login module" of IDEA.md.
- Being present does not mean being in use: login must be switched on
  actively in the settings.
- The user's idea, not yet a fixed requirement: whether a person may log in
  is a right (for example the board may, ordinary members may not).
- OIDC, SAML, LDAP and SCIM are not part of the login core module. Each
  becomes a module repository of its own that an operator installs first.
- The order of building is unchanged (login after finances).

### Core modules are not shown on the module page

- The page "System > Module" lists only modules that can be switched. Core
  modules do not appear there.

### The example module moves to a repository of its own

- The example module is no longer kept in the repository of the application.
  It becomes a repository of its own, like the other modules an operator
  installs.

### Other modules may rely on core modules

- A module may depend directly on a core module (for example inventory on
  members), because core modules are always present.
- An extension requires the module it extends, also when neither is a core
  module (for example FinTS requires finances, an OIDC module requires
  login). This is unchanged: an extension already names the modules it
  requires and cannot be switched on without them.
- Unchanged as well: two subject-area modules that are not core modules (for
  example inventory and website) do not depend on each other directly; an
  extension connects them and requires both.

## Consequences still to be worked in (by the main session)

- IDEA.md, goal 2 ("Subject areas are modules that can be switched on one by
  one; a club only runs what it needs") and "Layers" no longer fit. New
  meaning: members, mass mail, finances and login are the fixed base; all
  further subject areas are modules installed and switched on by the
  operator.
- IDEA.md, "Login module": today an optional module with several IAM
  providers inside. New: login core module plus separate modules for OIDC,
  SAML, LDAP and SCIM.
- IDEA.md, target vision: website, password manager, inventory and FinTS are
  separate repositories, not parts of the application.
- DECISIONS.md, "A newly installed module starts switched off" (2026-12-19):
  still true for copied and optional delivered modules, not for core
  modules. The entries of 2026-12-20 about delivered modules ("A delivered
  module wins over a copy of the same name" and related) keep their meaning
  with the new folder name.
- IDEA.md, "Layers": the principle "modules depend on the core, not on each
  other" gets the exception decided above: a module may depend on a core
  module.
- IDEA.md ("A small example module outside the core"), DECISIONS.md "The
  repository holds one example module" (2026-12-19) and "The example module
  is not delivered in the image" (2026-12-20): the example module moves to a
  repository of its own. The tests of this repository that load the example
  module (module interface, success criterion "the example module is loaded
  without any change to the core") then need another way to get a module to
  load; how is not decided.
- Modules in repositories of their own will have to state which Vereinshafen
  version they fit; today a module deliberately does not ("A module does not
  state which Vereinshafen version it needs", 2026-12-19). Not needed in
  milestone 1.

## Not decided

- Whether the commands and the file-access emergency way for switching a
  module off refuse a core module, and what safe mode does with core
  modules.
- How the tests of this repository get a module to load once the example
  module lives in a repository of its own.
- When the example module moves (it is used by the tests of milestone 1).

## Technical notes

- How a core module is marked (a field in the module's `composer.json`, a
  list in the core, or simply "everything in `core-modules/`") is left to
  planning.
- The rename touches the paths in the module source, the image build, the
  tests and the documentation; the cache directory name depends on the paths
  of the module folders.
