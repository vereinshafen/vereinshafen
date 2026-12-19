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

The image sets `APP_SHARE_DIR` (`var/share` in `.env.example`): the
directory for sessions and the login rate limit. Without it Symfony uses the
cache directory, which a cache clear empties.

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
- **Areas and roles** (`Area\`, `Role\`): pages for the administrator under
  the sidebar section "System", entries "Bereiche" and "Rollen" (see "Rights and access checks").
- **Access** (`Access\`) and **lists** (`Listing\`): the two extension
  points below.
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
| `Core:Badge` | `color` (primary, secondary, success, warning, danger; default secondary); the block is the text |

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

The module interface is provisional and will change. Today three extension
points exist: public routes, rights and lists.

### Public routes

Every route requires a login, except `/login`, `/setup` and routes with the
route option `public: true`. A module sets it for pages meant for everyone:

```php
#[Route('/events', name: 'events_list', options: ['public' => true])]
```

### Rights and access checks

A module offers rights by implementing `Access\RightProviderInterface`; the
class is picked up by autoconfiguration, no registration needed. A right
has a key `<owner>.<name>` (lower case, digits and `_`, for example
`events.edit`), a translation key for its label and a flag `areaScoped`
(default true). The label is looked up in the translation domain named like
the owner, so `events.edit` needs its label in `translations/events.de.yaml`.

```php
final class EventRights implements RightProviderInterface
{
    public function rights(): iterable
    {
        yield new Right('events.edit', 'right.edit');
        yield new Right('events.export', 'right.export', areaScoped: false);
    }
}
```

A malformed or duplicate key throws a `LogicException`. Every registered right
appears as a checkbox on the role form; an administrator creates roles
from them.

Check a right in a controller or template with `is_granted`. The subject is
`null` (any area) or an `Area`:

```php
#[IsGranted('events.edit', subject: 'area')]
public function edit(Area $area): Response { /* ... */ }
```

```twig
{% if is_granted('events.edit', area) %}...{% endif %}
```

The administrator may use every registered right; everybody else needs a
grant of a role that has the right, either for all areas or for the area in
question. A right that is not registered is refused for everyone. Without an
area, or for a right that is not area-scoped, any grant counts.

To filter data, inject `Access\AccessControl`: `allows($principal, $right,
$areaId)` answers the same question, `areasFor($principal, $right)` returns
an `AreaSelection` (`isAll()`, `ids()`, `contains($areaId)`) to restrict a
query, and `rolesOf($principal)` lists the roles of a principal.

### Lists

A searchable, sortable, paged table is one class implementing
`Listing\ListProviderInterface`, shown with one tag:

```php
final class AreaList implements ListProviderInterface
{
    public static function name(): string { return 'core.areas'; }
    public function access(): string { return 'ROLE_ADMIN'; }   // for is_granted
    public function definition(): ListDefinition
    {
        return new ListDefinition(
            domain: 'core',
            columns: [new Column('name', 'area.name', 'a.name', searchable: true, sortable: true)],
            defaultSort: 'name',            // "-name" sorts descending
            rowLink: fn (object $row): string => $this->urls->generate('core_area_edit', ['id' => $row->getId()]),
        );
    }
    public function queryBuilder(): QueryBuilder { /* select('a')->from(Area::class, 'a') */ }
}
```

```twig
<twig:Core:DataList list="core.areas" />
```

- `ListDefinition`: translation `domain` of the labels, the `columns`, the
  `defaultSort`, an optional `rowLink` closure (the first cell becomes a link)
  and `emptyKey`, the translation key for an empty list.
- `Column`: `name` (used in the sort parameter), `labelKey`, `field` (a DQL
  expression such as `a.name`), optional `property` (path on the row object,
  default the name), `searchable`, `sortable` and `template` (a Twig template
  for the cell, which receives `row` and `value`).
- The query builder selects the row objects under one root alias. The search
  is a case-insensitive "contains" over the searchable columns; ties are
  ordered by the id; 25 rows make a page.
- The list is a live component; search, sort and page are kept in the URL
  (`q`, `sort`, `page`). The component checks `access()` on every request
  and throws `AccessDeniedException` without it.
