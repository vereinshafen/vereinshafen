# Developer handbook

For contributors and authors of modules.

## Setup

Everything runs in containers. The machine needs Docker with Compose and
`git`, nothing else: no PHP, Composer or Node.

```sh
cp .env.example .env          # then fill in the empty values
docker compose -f compose.tools.yaml build
docker compose -f compose.tools.yaml run --rm php composer install
docker compose -f compose.tools.yaml run --rm node npm ci
```

## Checks

| What | Command |
|------|---------|
| Fast tests | `docker compose -f compose.tools.yaml run --rm php bin/phpunit` |
| Static analysis | `docker compose -f compose.tools.yaml run --rm php vendor/bin/phpstan analyse` |
| Code style, check | `docker compose -f compose.tools.yaml run --rm php vendor/bin/php-cs-fixer check --diff` |
| Code style, fix | `docker compose -f compose.tools.yaml run --rm php vendor/bin/php-cs-fixer fix` |
| Build | `docker compose -f compose.tools.yaml run --rm php sh -c "composer validate --strict && bin/console lint:container"` |
| Documentation | `docker compose -f compose.tools.yaml run --rm node npm run build` |

The same checks run on GitHub for every push to `main` and to a milestone
branch, and for every pull request.

## Architecture overview

Vereinshafen is one Symfony application (the core) with Twig for pages and
Doctrine DBAL for the database. It runs on PostgreSQL and MariaDB. What
exists so far:

- **Environment check** (`Environment\EnvironmentCheck`): at start it
  validates `DATABASE_URL`, `APP_SECRET`, `APP_URL`, `VEREINSHAFEN_DATA_DIR`
  and `TRUSTED_PROXIES` and stops with a message that names the first
  wrong variable. `EnvironmentCheck::variables()` lists them.
- **Schema step** (`Schema\MigrationRunner`): runs the pending Doctrine
  Migrations of the core from `migrations/`. `bin/console vereinshafen:update`
  calls it, and the container runs that at every start.
- **Settings** (`Settings\Settings`): key/value settings in the table
  `core_setting`.
- **Login and setup** (`Security\`, `Setup\`): one administrator, created on
  the setup page while none exists; every route needs a login unless it is
  public (see "Public routes").
- **Layouts, components and translations** (`templates/`, `translations/`).

## Schema step

A migration extends `Schema\OwnedMigration` and changes tables only through
Doctrine's schema object. Before every change it asks whether it is already
there, so an interrupted run can be repeated. Use the helpers
`ensureTable`, `ensureColumn`, `ensureIndex`, `ensureForeignKey`,
`dropTableIfExists` and `dropColumnIfExists`:

```php
final class Version20261201000100 extends OwnedMigration
{
    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'core_setting', function ($table): void {
            $this->ensureColumn($table, 'name', Types::STRING, ['length' => 190]);
        });
    }
}
```

- `addSql()` throws: raw SQL is invisible to the runner's schema
  comparison. Move data in `postUp()` through the connection.
- Migrations are not transactional. The files live in `migrations/` in the
  namespace `Vereinshafen\Core\Migrations`.
- The versions run are recorded in the table `core_migration_versions`.
- The table-prefix guard (`Schema\OwnerGuard`) refuses a migration that
  creates, changes or drops a table or sequence whose name does not start
  with the prefix of its owner (`core_` for the core), with the message
  "Migration refused: touches tables outside core_: ...".

## Settings

```php
$settings->set('club.motto', 'Klar Schiff');
$settings->get('club.motto', 'none');   // 'Klar Schiff'
$settings->set('smtp.password', 'x', secret: true);
```

Values are stored as JSON; `get()` returns the default when the key is
unknown. The `secret` flag is stored with the value; a secret is never
shown in the interface once stored.

## Layouts

Two Twig layouts, both extending `base.html.twig`:

- `@Core/layout.html.twig`: the frame of every page after login (sidebar,
  top bar with the club name and the account menu, page header, flash
  messages). Blocks: `title`, `stylesheets`, `actions` (buttons of the page
  header, optional), `content`.
- `@Core/layout_card.html.twig`: a centred card without the frame, for
  login, setup and error pages. Blocks: `title`, `stylesheets`, `content`.

The club name reaches templates as the Twig global `club_name`.

## Components

Twig components in `templates/components/Core/`, used as
`<twig:Core:Name ...>`:

| Component | Props and blocks |
|-----------|------------------|
| `Core:Button` | `variant` (primary, secondary, danger, link), `icon`, `loading`, `disabled`, `type`, `href` (renders a link); the block is the label |
| `Core:Card` | `title`; blocks `content` and optional `footer` |
| `Core:PageHeader` | `title`, `subtitle`; optional block `actions` |
| `Core:FormRow` | `field` (a Symfony form field), `help`; renders label, widget and errors |
| `Core:EmptyState` | `text`, `icon`; the block holds the action |
| `Core:Alert` | `type` (success, info, warning, danger); the block is the message |

## Translations

The interface is German. Every text is a key of the translation domain
`core` in `translations/core.de.yaml`, used as `'login.title'|trans({}, 'core')`.
There is no fallback language: a missing key is a bug, and the tests report
it.

## Conventions

- Code, comments, documentation and commit messages are English; the
  interface is German.
- Tables of the core start with `core_`.
- A route needs a login unless it is public; see "Public routes".
- A change is done when the checks above pass.

## End-to-end tests

They run the Compose installation in a browser, once with PostgreSQL and
once with MariaDB. They are slow and not part of the fast tests.

```sh
sh e2e/run.sh                      # all tests
sh e2e/run.sh --grep "OPS_01"      # tests whose name matches
```

The script adds `E2E_ADMIN_USER` and `E2E_ADMIN_PASSWORD` to
`.env.test.local` when they are missing, and removes the test volumes
afterwards.

## Module interface

The module interface is provisional and will change. Today one extension
point exists.

### Public routes

Every route requires a login, except `/login`, `/setup` and routes with the
route option `public: true`. A module sets it for pages meant for everyone:

```php
#[Route('/events', name: 'events_list', options: ['public' => true])]
```
