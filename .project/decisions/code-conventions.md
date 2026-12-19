# Code conventions

Decided by the user on 2026-12-19, in a discussion of the open decisions Q2,
Q3 and Q4 of STATUS.md. The user read the code of phase 01 and disliked its
conventions. Nothing was changed in code or configuration during the
discussion; this file is the instruction for the change.

Settled before the discussion: one space on each side of the concatenation
dot (`'a' . $b`), and no solution that intervenes too much in Symfony.

## 1. Folder structure (Q2)

### Decision

- `src/` is ordered by topic: one folder per topic, and everything that
  belongs to the topic lies directly in it (controller, form, entity,
  repository, listener, command, exception, service). There are no folders
  by kind: no `src/Controller/`, `src/Command/`, `src/Twig/`, `src/Entity/`,
  `src/Form/`, and no kind folders inside a topic either.
- A topic folder is flat. It is not split into subfolders by kind, at any
  size.
- The templates of a topic lie in `templates/<topic in snake_case>/`, so a
  controller `src/<Topic>/<Topic>Controller.php` renders
  `templates/<topic>/<name>.html.twig`.
- Templates that belong to no topic stay at the root of `templates/`: the
  layouts (`base.html.twig`, `layout.html.twig`, `layout_card.html.twig`),
  the partials starting with `_`, `components/` and `bundles/` (the last
  place is prescribed by Symfony).
- The login belongs to the topic `Security`, not to a topic of its own.
- `tests/` mirrors the topics of `src/`; `tests/Support/` holds shared
  helpers.
- Modules: a module (`modules/<id>/`, one bundle) may serve several topics.
  Its `src/` and `templates/` follow the same rule as the core. A module
  with a single topic stays flat (classes directly in `src/`); topic
  folders appear with the second topic. A topic is no substitute for a
  module: what a club should be able to switch on or off separately is a
  module of its own. Table prefix, URL prefix, route names and translation
  domain stay per module as ARCHITECTURE.md says.

### Reasons (the user)

- The mixed state is confusing; there has to be one rule for code and
  templates, so that a controller and its template are found under the same
  name.
- Option by topic "sounds good already", on the condition that the naming of
  classes and files is taken care of (see section 2).
- Asked whether to mix both (topic folders with `Controller/`, `Entity/`
  inside), the user went with the recommendation to stay flat: the topics
  have two to eight files, the mix would create about twenty folders holding
  one file each and longer namespaces, and the suffixes already say the
  kind.

### Rejected

- By kind as in the Symfony documentation (`src/Controller/`, `src/Form/`,
  `src/Entity/`, ...): about half of the classes are plain services without
  a Symfony kind, so the structure would stay mixed or need a catch-all
  `src/Service/`; one feature would be spread over four to five folders.
- Topic folders with kind subfolders, always.
- Kind subfolders from a size threshold: two shapes side by side, and all
  namespaces of a topic change when it crosses the threshold.

### Technical note

Neither option needs a change of the Symfony configuration:
`config/services.yaml` loads all of `src/`, routes come from the controller
attributes, and the Doctrine mapping covers all of `src/`. Only namespaces
and the references to moved classes and templates change.

### Files that move

State of `src/` and `templates/` on 2026-12-19 (phase 02 was still being
built; files added later follow the same rule).

| Today | Target |
|---|---|
| `src/Controller/DashboardController.php` | `src/Dashboard/DashboardController.php` |
| `src/Controller/LoginController.php` | `src/Security/LoginController.php` |
| `src/Command/UpdateCommand.php` | `src/Schema/UpdateCommand.php` |
| `src/Twig/ClubExtension.php` | `src/Settings/ClubTwigExtension.php` (renamed, see section 2) |
| `templates/dashboard.html.twig` | `templates/dashboard/dashboard.html.twig` |

`templates/security/login.html.twig` and `templates/setup/setup.html.twig`
stay. The folders `src/Controller/`, `src/Command/` and `src/Twig/`
disappear. In `tests/`, `tests/Command/ResetAdminPasswordCommandTest.php`
moves to `tests/Security/`, and the command it tests belongs in
`src/Security/`.

## 2. Names of classes and files

### Decision

Without kind folders the name carries the kind. Symfony's own naming
conventions are mandatory:

| Kind | Rule | Example |
|---|---|---|
| Exception | ends in `Exception` | `InvalidEnvironmentException` |
| Interface | ends in `Interface` | `PrincipalInterface` |
| Abstract class | starts with `Abstract` | `AbstractOwnedMigration` |
| Trait | ends in `Trait` | |
| Controller | `...Controller` | `LoginController` |
| Form type | `...Type` | `SetupType` |
| Repository | `...Repository` | `AdminRepository` |
| Console command | `...Command` | `UpdateCommand` |
| Event listener / subscriber | `...Listener` / `...Subscriber` | `IdleSessionListener` |
| Twig extension | `...TwigExtension` | `ClubTwigExtension` |
| Security voter | `...Voter` | `RightVoter` |
| Entity, value object | no suffix, a plain noun | `Admin`, `Area`, `Right` |
| Service | no mandatory suffix; the name says what it does | `EnvironmentCheck`, `MigrationRunner` |

What carries no suffix of the table is an entity, a value object or a
service. `...Service` is allowed (`AreaService`) but not required.
`...TwigExtension` instead of Symfony's `...Extension`, because without a
`Twig/` folder the latter is confused with a bundle's dependency-injection
extension.

PHP-CS-Fixer cannot enforce these names; reviews check them.

### Reasons (the user)

- "We have to take good care with the naming of classes and files. Is
  `InvalidEnvironment.php`, for example, an exception or not?"
- The proposed naming rules "sound good like this".

### Renames

| Today | Target |
|---|---|
| `src/Environment/InvalidEnvironment.php` | `InvalidEnvironmentException` |
| `src/Area/AreaNotFound.php` | `AreaNotFoundException` |
| `src/Listing/ListNotFound.php` | `ListNotFoundException` |
| `src/Role/UnknownRight.php` | `UnknownRightException` |
| `src/Validation/InvalidName.php` | `InvalidNameException` |
| `src/Security/Principal.php` | `PrincipalInterface` |
| `src/Schema/OwnedMigration.php` | `AbstractOwnedMigration` |
| `src/Twig/ClubExtension.php` | `src/Settings/ClubTwigExtension.php` |

`PrincipalInterface` and `AbstractOwnedMigration` are interfaces modules
will program against; ARCHITECTURE.md and the documentation have to name
them the same way.

## 3. Built-in functions, classes and constants (Q3)

### Decision

Global classes are imported with `use`; built-in functions and constants are
written plain, without a leading backslash and without `use function` /
`use const`.

```php
use LogicException;

throw new LogicException(sprintf('The right "%s" is registered twice.', $key));
$scheme = strtolower((string) parse_url($database, PHP_URL_SCHEME));
```

### Reasons (the user)

- The user dislikes the leading backslashes.
- "This is code I would write like that myself."

### Rejected

- Everything imported (`use function`, `use const`): the same code, but an
  import block per file that grows with every function used.
- Keep the backslashes.

### Finding

The configuration of phase 01 (`@Symfony`, not `@Symfony:risky`) enforced
the backslash only for classes (`global_namespace_import` with
`import_classes => false`). The backslashes in front of functions and
constants were written by hand and are inconsistent (`\sprintf` in one file,
`sprintf` in another).

## 4. Code style (Q4)

### Decision

`@Symfony` stays the base rule set (confirmed by the user), because it is `@PER-CS3x0` plus the
cleanup rules (unused and unsorted imports, single quotes, blank line before
`return`, PHPDoc cleanup), and PER alone would drop those. The user decided
each point where Symfony deviates from PER, and the comparison style:

| Point | Decision | Example |
|---|---|---|
| Concatenation | one space on each side (PER) | `$projectDir . '/' . $dir` |
| Short functions | no space after `fn` (PER) | `static fn(string $name): string => ...` |
| Empty body | braces on two lines (Symfony, unchanged) | `{` newline `}` |
| Comma after the last argument of a multi-line call | none (Symfony, unchanged) | |
| A call over several lines | all on one line or one argument per line (PER) | |
| Comparisons | variable on the left, enforced | `if ($database === '')` |

### Reasons (the user)

- Comparisons: "Yoda style is good against typos, but the variable on the
  left looks better." (PHPStan runs in the project and reports an accidental
  assignment in a condition.)
- The other points were chosen one by one from examples, without a stated
  reason.

### Rejected

- `@PER-CS` alone as the base (the recommendation in STATUS.md before the
  rule sets were read): PER has no rule about Yoda comparisons, so they
  would only stop being enforced, and all cleanup rules of `@Symfony` would
  be lost.
- `{}` on one line for an empty body, and the trailing comma after the last
  argument (both PER).

## Configuration that implements sections 3 and 4

For `.php-cs-fixer.dist.php`; option names and values were read in the
installed PHP-CS-Fixer 3.95.33, but the configuration was not run during
the discussion. The first run shows whether the combination acts exactly as
described.

```php
return (new PhpCsFixer\Config())
    // native_function_invocation and native_constant_invocation are risky
    // rules; here they only remove backslashes.
    ->setRiskyAllowed(true)
    ->setRules([
        '@Symfony' => true,
        // Test names carry requirement IDs (OPS_03_...) so a filter can select them.
        'php_unit_method_casing' => false,

        // Section 4
        'concat_space' => ['spacing' => 'one'],
        'function_declaration' => ['closure_fn_spacing' => 'none'],
        'method_argument_space' => [
            'after_heredoc' => true,
            'on_multiline' => 'ensure_fully_multiline',
        ],
        'yoda_style' => [
            'equal' => false,
            'identical' => false,
            'less_and_greater' => false,
        ],

        // Section 3
        'global_namespace_import' => [
            'import_classes' => true,
            'import_constants' => null,
            'import_functions' => null,
        ],
        'native_function_invocation' => [
            'include' => [],
            'strict' => true,
        ],
        'native_constant_invocation' => [
            'fix_built_in' => false,
            'include' => [],
            'strict' => true,
        ],
    ])
    ->setFinder($finder)
;
```

- `single_line_empty_body` (false) and `trailing_comma_in_multiline`
  (without `arguments`) keep their `@Symfony` values, as decided.
- `fully_qualified_strict_types` keeps its `@Symfony` value; it shortens a
  fully qualified class name for which an import exists.
- `native_function_invocation` with an empty `include` and `strict => true`
  removes the backslash in front of every function call;
  `native_constant_invocation` with `fix_built_in => false`, an empty
  `include` and `strict => true` does the same for constants.
- "Risky" means for these two rules: behaviour changes if the project
  defines a namespaced function or constant with the name of a built-in
  one. It defines none and must not start to.

## What follows

- Apply the moves, renames and the configuration, run the fixer over the
  whole code, and adjust the references (namespaces, `render()` paths,
  configuration that names a class).
- Put the folder rule and the naming rule where implementing agents read
  them (ARCHITECTURE.md, "Conventions all components share").
- Close Q2, Q3 and Q4 in STATUS.md.
