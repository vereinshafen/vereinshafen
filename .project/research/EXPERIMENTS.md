# EXPERIMENTS: Vereinshafen

What the feasibility check tried and what came out of it. The code of the
experiments is deleted; every entry contains what is needed to understand and
repeat the result.

The planning of every phase reads this file, so nothing is found out
twice.

Common setup of the experiments run on 2026-12-19: Docker 29.10.2 with Compose
v5.8.1 on Windows 11 (Git Bash). There were three services: `postgres:19` (server
19.0), `mariadb:12.3`, and a PHP container built from
`dunglas/frankenphp:1.14.2-php8.5-trixie` (PHP 8.5.14 ZTS) with
`install-php-extensions pdo_pgsql pdo_mysql intl zip bcmath gd` and Composer 2
copied from `composer:2`. Pitfall in Git Bash: `docker compose run ... sh /work/x.sh`
needs `MSYS_NO_PATHCONV=1`, or the path is rewritten to `C:/Program Files/Git/work/...`.

## E1 A module switch takes effect on the next request through a cache directory per module set

- Result: confirmed (with required design points)
- Checked on: 2026-12-19, with the Symfony 7.4 source (`HttpKernel/Kernel.php`, `FrameworkBundle/Kernel/MicroKernelTrait.php`, `FrameworkBundle/DependencyInjection/Configuration.php`) and DoctrineBundle 3.4.2 `Configuration.php`
- By: documentation (source code)
- Status: valid

How it was checked:

```
Kernel::initializeContainer(): if (is_file($cachePath) && ... (!$this->debug || $cache->isFresh()))  -> use it
otherwise build under flock($cachePath.'.lock', LOCK_EX)
FrameworkBundle Configuration: sessions save_path '%kernel.share_dir%/sessions', cache.app '%kernel.share_dir%/pools/app'
Kernel::getShareDir() defaults to getCacheDir()
```

Observed: with debug off, an existing container is never checked for freshness. A missing one is compiled on the first request, serialised by a file lock. The share dir (file sessions, `cache.app`, which the rate limiter also uses) is the cache dir unless overridden.

Consequence:
- Override `getCacheDir()` with a hash of the application version, each module's installed version and the enabled set.
- Override `getShareDir()` to a fixed `var/share`; otherwise every switch logs everyone out and resets the login rate limits.
- `var/cache` must be writable by the web user. Old `prod-*` cache directories must be deleted by `vereinshafen:update`.
- The data directory (`modules.json`) is a volume shared by `app` and `cron`.
- DoctrineBundle 3.4 always uses native lazy objects, so no proxy files are generated in production.

## E2 Per-owner schema comparison (SchemaTool and a schema assets filter) gives no false diffs on both databases

- Result: confirmed
- Checked on: 2026-12-19, with doctrine/orm 3.8.0, doctrine/dbal 4.6.0, PostgreSQL 19.0, MariaDB 12.3
- By: experiment
- Status: superseded (the design moved to Doctrine Migrations per owner, see E3, on 2026-12-19). It is still useful because `SchemaContractTestCase` compares entities with the migrated database in the same way.

How it was checked:

```php
$config = ORMSetup::createAttributeMetadataConfig([$entityDir], true);
$config->enableNativeLazyObjects(true); $config->setUseSchemaEditorApi($editorApi);
$em = new EntityManager($conn, $config);              // entity manager of its own
$conn->getConfiguration()->setSchemaAssetsFilter(fn (string|AbstractAsset $a) => /* owner's tables */);
$declared = (new SchemaTool($em))->getSchemaFromMetadata($metadata);
$existing = $conn->createSchemaManager()->introspectSchema();
$diff = $sm->createComparator((new ComparatorConfig())->withReportModifiedIndexes(false))->compareSchemas($existing, $target);
$sql  = $platform->getAlterSchemaSQL($diff);
```

The test used entities with integer, bigint, string, text, boolean, date_immutable, datetime_immutable and json columns, a FK from `mod_item` to `core_area` and a self-reference. It ran with the editor API off and on.

Observed: `RESULT schema pgsql|mysql editorApi=false|true: repeat-empty=yes foreign-and-recorded-kept=yes v2-no-drop=yes note-kept=yes memo-added=yes v2-repeat-empty=yes`. A second run gave 0 statements on both databases; an interrupted run finished on the next run.

Consequence (pitfalls that still hold for the contract test):
- The assets filter receives table names as strings (on PostgreSQL `schema.table` outside the current schema) and sequences as `AbstractAsset` objects. Handle both.
- `getSchemaFromMetadata()` dispatches `postGenerateSchema`; Symfony's Messenger, lock, session and cache listeners add their tables there if the current filter accepts the name. The Messenger table therefore needs the `core_` prefix.
- With the schema editor API on, DBAL emits unnamed FKs (`ADD FOREIGN KEY ...`) and the database names them. The comparison still stays empty, but migrations should name FKs and indexes explicitly.
- MariaDB: pass `defaultTableOptions` (`charset utf8mb4`, `collation utf8mb4_uca1400_ai_ci`) in the connection parameters. DBAL 4 has no default table collation of its own.

## E3 Doctrine Migrations 3.10 per owner: own directory and version table, guarded and repeatable, prefix guard before execution

- Result: confirmed
- Checked on: 2026-12-19, with doctrine/migrations 3.10.0 (programmatic, no bundle), DBAL 4.6.0, PostgreSQL 19.0, MariaDB 12.3
- By: experiment
- Status: valid

How it was checked:

```php
$storage = new TableMetadataStorageConfiguration(); $storage->setTableName($prefix.'migration_versions');
$cfg = new Configuration(); $cfg->addMigrationsDirectory($namespace, $dir);
$cfg->setMetadataStorageConfiguration($storage); $cfg->setAllOrNothing(false); $cfg->setTransactional(false);
$df = DependencyFactory::fromConnection(new ExistingConfiguration($cfg), new ExistingConnection($conn));
// prefix guard: must be set before the first get*() call, which freezes the factory
$df->setService(SchemaDiffProvider::class, new OwnerGuard(new DBALSchemaDiffProvider($conn->createSchemaManager(), $conn->getDatabasePlatform()), $conn, $prefix));
$df->getMetadataStorage()->ensureInitialized();
$plan = $df->getMigrationPlanCalculator()->getPlanUntilVersion($df->getVersionAliasResolver()->resolveVersionAlias('latest'));
$df->getMigrator()->migrate($plan, new MigratorConfiguration());

// OwnerGuard::getSqlDiffToMigrate($from, $to): compareSchemas($from, $to); collect getCreatedTables, getDroppedTables,
// getAlteredTables()->getOldTable(), created/dropped/altered sequences; throw if a name lacks the prefix;
// else return $inner->getSqlDiffToMigrate($from, $to)
```

Setup:
- The migration used guards only (`if (!$schema->hasTable())`, `hasColumn`, `hasIndex`, FK by foreign table and local columns) and `isTransactional(): false`. It created `demo_x` (FK to `core_area`) and `demo_y` (FK to `demo_x`).
- Interruption was simulated by creating `demo_x` by hand without the FK, index and one column, and leaving the version unrecorded.
- A bad `demo_` migration added a column to `core_area` and created `demo_z`.

Observed:
- `RESULT migrations pgsql|mysql: owners-separate=yes interrupted-run-finished=yes fk-to-core=yes note-added=yes demo_y=yes`
- `RESULT migrations-guard pgsql|mysql: refused: touches tables outside demo_: core_area; core_area-unchanged=yes demo_z-not-created=yes`
- `RESULT migrations-contract pgsql|mysql: with-prefix-filter=1 stmt(s) (DROP TABLE core_migration_versions); version-table-excluded=0 stmt(s)`

Consequence:
- The runner hooks the prefix check into `SchemaDiffProvider` (`DbalExecutor` calls `getSqlDiffToMigrate($from, $to)` after `up()`, before any SQL runs). `$from` is the whole introspected database, so only the migration's own changes appear.
- The guard does not see raw SQL added with `addSql()`. `OwnedMigration` must forbid `addSql` for structure, or the runner refuses migrations whose `getSql()` is not empty outside `postUp`.
- DM 3.10 passes the mutable `Schema` (the DBAL 4.5+ mutators `createTable`/`addColumn`/`addForeignKeyConstraint` are deprecated but work in 4.6). Expect a rewrite with DBAL 5 / DM 4.
- Each owner's version table is invisible to the other owner. Migrating `core_` again did not warn about `demo_` versions.
- Any entity-versus-database comparison (the `SchemaContractTestCase`, `doctrine:schema:validate`) must exclude every `*_migration_versions` table from the assets filter. Otherwise it reports `DROP TABLE <prefix>_migration_versions`.
- Name FKs and indexes explicitly in migrations, and make the FK guard compare by foreign table and columns, because names differ when the database generates them.
- On MariaDB every DDL statement commits implicitly. Keep migrations non-transactional and guarded.

## E4 Assets of modules (Stimulus controllers, CSS, Twig and Live Components) without editing application files

- Result: confirmed (with required design points)
- Checked on: 2026-12-19, with the source of symfony/asset-mapper 7.4 (`AssetMapper.php`), symfony/ux v3.9.1 (`StimulusExtension.php`, `ControllersMapGenerator.php`, `TwigComponentExtension.php`, `LiveComponentExtension.php`)
- By: documentation (source code)
- Status: valid

How it was checked:

```
AssetMapper::getPublicPath(): manifest.json from public/assets first, then the mapper paths
stimulus.controller_paths: arrayNode, defaultValue(['%kernel.project_dir%/assets/controllers']), scalarPrototype
ControllersMapGenerator: each controller must resolve to an asset-mapped file, else RuntimeException
twig_component.defaults: useAttributeAsKey('namespace'), namespaces must end in "\"
LiveComponent config/routes.php is not imported by the bundle
```

Observed: compiled assets resolve regardless of which bundles are loaded. A configured `controller_paths` list replaces the default; lists from several config blocks are appended.

Consequence:
- The core kernel registers `asset_mapper.paths` and `stimulus.controller_paths` for every installed module, whether switched on or not, and lists its own `assets/controllers` explicitly.
- Module JavaScript may use relative imports and packages in the core's `importmap.php` only (no npm packages of its own).
- The core imports `@LiveComponentBundle/config/routes.php` (prefix `/_components`) and owns `assets/controllers.json`. The layout needs a place for module CSS.

## E5 Messenger Doctrine transport: two workers never get the same message, nothing is lost by a crash

- Result: confirmed
- Checked on: 2026-12-19, with symfony/doctrine-messenger 7.4.24, DBAL 4.6.0, PostgreSQL 19.0, MariaDB 12.3
- By: experiment
- Status: valid

How it was checked:

```php
$o = Connection::buildConfiguration('doctrine://default?table_name=core_messenger_messages&queue_name=default&auto_setup=0');
$ma = new Connection($o, $dbalA); $mb = new Connection($o, $dbalB); $ma->setup(); // send m1, m2, m3
// B: SET lock_timeout='3s' (PG) / SET SESSION innodb_lock_wait_timeout=3 (MariaDB)
$dbalA->beginTransaction(); $a = $ma->get();   // A holds m1
$b = $mb->get();                               // must return m2 at once
$dbalA->rollBack();  $mb->ack((string) $b['id']);
```

Observed: `RESULT messenger pgsql: A=m1 B=m2 waited=0.01s left-after-ack-and-crash=2` and the same for mysql with `waited=0.00s`.

Consequence:
- `FOR UPDATE SKIP LOCKED` works on both databases; DBAL's MariaDB ≥ 10.6 platforms emit it.
- The base `Connection::buildConfiguration` rejects unknown DSN keys, so `use_notify` is allowed only with PostgreSQL. `ack()` takes a string id, and the row id from `get()` is an int on MariaDB.
- The cron command can stop early when the queue is idle: a listener on `WorkerRunningEvent::isWorkerIdle()` calls `$worker->stop()`, together with `StopWorkerOnTimeLimitListener(50)`.
- Use `FlockStore` for the cron lock (no table, released when the process dies).

## E6 Database-neutral backup (JSON lines through DBAL) restores on the other database

- Result: confirmed
- Checked on: 2026-12-19, with DBAL 4.6.0, PostgreSQL 19.0, MariaDB 12.3
- By: experiment
- Status: valid

How it was checked:

```php
// export: types from the DECLARED schema (SchemaTool::getSchemaFromMetadata), not from introspection
$v = Type::getType($typeName)->convertToPHPValue($raw, $platform);   // dates -> 'Y-m-d' / 'Y-m-d H:i:s' (UTC)
json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
// import: tables in FK order; self-referencing columns NULL first, UPDATE in a second pass
json_decode($line, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING); $conn->insert($table, $row, $types);
// PostgreSQL afterwards, per table:
SELECT setval(pg_get_serial_sequence('t','id'), (SELECT COALESCE(MAX(id),0)+1 FROM t), false)
```

The data included bigint 9007199254740993 and negative values, booleans, the leap day, a datetime in the DST gap (UTC), nested JSON, 75,000 characters of text with emoji, quotes, backslash and tabs, and a two-row self-reference cycle.

Observed: `RESULT backup pgsql->mysql: identical=yes next-id=3` and `RESULT backup mysql->pgsql: identical=yes next-id=3`.

Consequence:
- PostgreSQL ids are `GENERATED BY DEFAULT AS IDENTITY`, so explicit ids insert fine but the sequence must be reset. MariaDB adjusts AUTO_INCREMENT by itself.
- Do not rely on `session_replication_role` (superuser or SET privilege only); the second pass for self-references works without privileges.
- PostgreSQL text cannot hold NUL bytes, so input validation must refuse them.
- pdo_mysql returns booleans as 0/1, which is why the declared types are needed.

## E7 The planned stack installs together on PHP 8.5

- Result: confirmed
- Checked on: 2026-12-19, with Composer 2 in the PHP 8.5.14 container
- By: experiment
- Status: valid

How it was checked:

```
composer install   # composer.json: symfony/* 7.4.*, doctrine/orm ^3.8, dbal ^4.6, doctrine-bundle ^3.4,
                   # ux-turbo/live-component/twig-component ^3.9, stimulus-bundle ^3.9, dompdf ^3.1, genkgo/camt ^2.11,
                   # openspout ^5.16, league/csv ^9.31; dev: phpunit ^13.5, phpstan ^2.4 (+symfony, doctrine), php-cs-fixer ^3.95,
                   # dama/doctrine-test-bundle ^8.8; later doctrine/migrations ^3.10
```

Observed: `RESULT composer: resolved` with framework-bundle 7.4.27, ORM 3.8.0, DBAL 4.6.0, doctrine-bundle 3.4.2, UX 3.9.1, stimulus-bundle 3.9.0, dompdf 3.1.6, genkgo/camt 2.11.0, openspout 5.16.0, league/csv 9.31.1, phpunit 13.5.4, phpstan 2.4.0, php-cs-fixer 3.95.33, dama 8.8.0 and doctrine/migrations 3.10.0. DBAL picked `PostgreSQL120Platform` for 19.0.

Consequence:
- genkgo/camt pulls in moneyphp/money 4.10, which requires ext-bcmath (missing in the base image) and allows PHP only up to ~8.6.
- doctrine-bundle and Dompdf require ext-mbstring, which is in the PHP 8.5 image but not in the official 8.6 images.
- Extensions to add: `pdo_pgsql pdo_mysql intl zip bcmath gd`.
- DBAL 4.6 CI covers PostgreSQL 19rc1 and MariaDB 12.3 on PHP 8.3 to 8.5, not 8.6.

## E8 FrankenPHP classic mode serves Symfony 7.4, and the same image runs console commands for cron

- Result: confirmed
- Checked on: 2026-12-19, with `dunglas/frankenphp:1.14.2-php8.5-trixie`, `symfony/skeleton` 7.4.*
- By: experiment
- Status: valid

How it was checked:

```
composer create-project symfony/skeleton:"7.4.*" /tmp/sk
APP_ENV=dev frankenphp php-server --root /tmp/sk/public --listen 127.0.0.1:8080 &
curl http://127.0.0.1:8080/ ; curl http://127.0.0.1:8080/probe.php
php bin/console about --env=prod
```

Observed: the welcome page "Welcome to Symfony!" was served (HTTP 404, which is the skeleton's no-route page). The probe reported `sapi=frankenphp worker=no`, and `RESULT cron-style console call: exit=0`.

Consequence:
- The default Caddyfile runs classic mode (`worker` is commented out).
- Pin the PHP minor (`1.14-php8.5-trixie`), because unversioned tags have pointed to PHP 8.6 since 1.14.
- The image contains `/usr/local/bin/php` (ZTS CLI) for the cron service.

## E9 A web request can start a PHP CLI child, and its exit code shows a module that fails while loading

- Result: confirmed
- Checked on: 2026-12-19, with symfony/process 7.4.27 under FrankenPHP 1.14.2 / PHP 8.5.14
- By: experiment
- Status: valid

How it was checked:

```php
$php = (new PhpExecutableFinder())->find(false);
(new Process([$php, $file]))->run();   // files: ok, uncaught exception, class missing an abstract method, unclosed brace
```

Observed: `php-cli='/usr/local/bin/php'`; `ok: exit=0`, `exception: exit=255`, `compile-fatal: exit=255`, `parse-error: exit=255`.

Consequence:
- Under FrankenPHP the finder falls back to `PHP_BINDIR/php`. Set `PHP_BINARY=/usr/local/bin/php` in the image so the choice is explicit; the environment variable wins.
- Plain PHP exits 255 on uncaught errors, while a Symfony console command exits 1 on an exception. Treat any non-zero exit code as a failure.
- `cache:warmup` does not detect Twig syntax errors (the template warmer swallows them), so add `lint:twig` and `doctrine:mapping:info`.
- Bare metal needs `proc_open` enabled.

## E10 genkgo/camt 2.11 reads camt.053.001.08 with AcctSvcrRef and the closing balance

- Result: confirmed
- Checked on: 2026-12-19, with genkgo/camt 2.11.0 and its fixture `test/data/camt053.v8.xml` (from the GitHub tag; `test/` is not in the Composer package)
- By: experiment
- Status: valid

How it was checked:

```php
$m = (new Reader(Config::getDefault()))->readFile('camt053.v8.xml');
foreach ($m->getRecords() as $s) { foreach ($s->getBalances() as $b) if ($b->getType() === Balance::TYPE_CLOSING) ...;
  foreach ($s->getEntries() as $e) $e->getAccountServicerReference(); }
```

Observed: `RESULT camt closing: -2700 SEK on 2014-12-30T00:00:00+00:00` and `RESULT camt entry: ref=AAAASESS-FP-CN_98765/01 amount=885 booked=2014-12-31T13:15:00+01:00`.

Consequence:
- Amounts are `Money` objects with string minor units: use `(int) $money->getAmount()`; DBIT is negative.
- `BookgDt` may be a `DtTm` with an offset. Take the date in that offset or Europe/Berlin, never after converting to UTC.
- XSD validation is on by default; keep `disableXsdValidation()` as a fallback for deviating bank files.
- `Bal` entries with proprietary codes are ignored, and `CLBD` maps to `Balance::closing()`.

## E11 Tabler 1.8 vendored works without Node, external requests or layout breaks at 360 px

- Result: confirmed
- Checked on: 2026-12-19, with @tabler/core 1.8.4 (`dist/css/tabler.min.css`, `dist/js/tabler.esm.min.js` from jsDelivr), Playwright 1.66.1 (`mcr.microsoft.com/playwright:v1.66.1-noble`, npm `playwright-core@1.66.1`, Chromium)
- By: experiment
- Status: valid

How it was checked:

```js
// static page: navbar-vertical navbar-expand-lg sidebar, page header with two buttons, card with table-responsive (7 columns), form
const page = await browser.newPage({ viewport: { width: 360, height: 800 } });
document.documentElement.scrollWidth; tablewrap.scrollWidth / clientWidth; click('.navbar-toggler')
```

Observed: `RESULT tabler360 {"docScroll":360,"tableScroll":734,"tableClient":342,"togglerVisible":true,"menuHidden":true,"tablerLoaded":true,"menuOpensOnTap":true,"external":[],"failed":[]}`. The CSS has no `@import`, and all 36 `url(` entries are `data:` URIs.

Consequence:
- The page never scrolls sideways. The sidebar collapses into a burger menu that opens on tap.
- A wide table scrolls inside its card (734 px content in 342 px). The list component should hide minor columns on phones.
- The ESM build bundles Bootstrap and has no bare imports, so do not load Bootstrap separately.
- `tabler.esm.min.js` ends with a `sourceMappingURL` comment: vendor the `.map` file or strip the line.
- Do not ship `dist/libs`.

## E12 `vereinshafen:module:disable` can run while a module breaks the container

- Result: refuted (as long as the console boots the kernel normally)
- Checked on: 2026-12-19, with the Symfony 7.4 source `FrameworkBundle/Console/Application.php`
- By: documentation (source code)
- Status: valid

How it was checked:

```
Application::registerCommands() { ... $this->kernel->boot(); ... }   // before any command is looked up
```

Observed: every `bin/console` call compiles the container with the enabled modules first.

Consequence: `bin/console` (or the kernel) must recognise the `vereinshafen:module:*` commands, and `VEREINSHAFEN_SAFE_MODE`, before booting, and then boot without modules. The commands work on `modules.json` only.

## E13 A fresh container of the unchanged image reinstalls recorded third-party packages with Composer before it starts

- Result: confirmed (with required design points)
- Checked on: 2026-12-19, with `dunglas/frankenphp:1.14-php8.5-trixie` (PHP 8.5.14), Composer 2.11.4, `symfony/skeleton` 7.4.* (Flex 2.12.0), Docker 29.10.2 / Compose v5.8.1; packages `webmozart/assert` 2.6.0, `nesbot/carbon` 3.16.0, `ramsey/uuid` 4, `monolog/monolog` 1.27
- By: experiment
- Status: superseded (since 2026-12-20 a module is a folder in a modules directory and Composer installs none, see E24 to E26)

How it was checked: the image was built with `composer install --no-dev` and one dev package (`symfony/stopwatch`), with `psr/log` locked at 1.1.4 (v1) or 3.0.2 (v2). Services `app` and `cron` used the same image and a volume at `/app/var/data` holding `modules.txt` (`vendor/package:constraint` per line) and the Composer cache. The entrypoint ran the following and then called `exec docker-php-entrypoint "$@"`:

```sh
export COMPOSER_CACHE_DIR=/app/var/data/composer-cache COMPOSER_NO_INTERACTION=1
php -r 'require "vendor/autoload.php"; exit(Composer\InstalledVersions::isInstalled($argv[1]) ? 0 : 1);' "$pkg"  # per recorded package
composer require --update-no-dev --no-progress [--no-scripts --no-audit] $missing   # "vendor/pkg:constraint" ...
```

The test sequence:
- Install `composer require --update-no-dev webmozart/assert` in the running `app` container (2.1 s), and record the constraint Composer wrote (`^2.6`).
- Run `docker compose up -d --force-recreate` with a warm cache, a cold cache, `--network` internal, and v1 then v2, and run `docker compose restart`.
- Variant: `composer require --no-update` followed by `composer update --no-dev --with-dependencies <names>`.
- Derived image: `FROM v1` plus `RUN composer require --update-no-dev webmozart/assert:^2.6`.

Observed:
- Recreate: `REINSTALL rc=0`, and the class was autoloadable in web and cron. With one small package it took 1.46 s (warm) and 1.47 s (cold). With three packages (assert, uuid, carbon) it took 1.8 s (warm) and 2.5 to 3.0 s (cold); with `--no-scripts --no-audit` it took 1.23 s. A restart without recreate took 0.04 s (`present`).
- User: the default user is root (`uid=0`). As `www-data` with the unchanged image, `cannot create var/data/modules.txt: Permission denied` and `./composer.json is not writable.` (rc=1), and Caddy also failed: `mkdir /data/caddy/pki: permission denied`. A derived image with `chown -R www-data:www-data /app /data /config`, `setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp` and `USER www-data` worked, rc=0 and the class was present.
- Offline (internal network), warm cache: rc=0 in 1.17 s with `COMPOSER_DISABLE_NETWORK=1`, and rc=0 in 5.63 s without it. The output said "could not be fully loaded, package information was loaded from the local cache".
- Offline, cold cache: rc=100 (`curl error 6 ... Could not resolve host: repo.packagist.org`) in 0.88 s, and rc=100 (`Network disabled, request canceled`) in 0.27 s with the variable. composer.json and composer.lock were reverted ("Installation failed, reverting"), and the start went on without the package.
- `app` and `cron` started at once on one cache in 5 rounds (3 cold, 2 warm, 3 packages): every round rc=0 in both, with no corrupted archives or lock errors.
- v2 image (newer lock), plain `require`: only the 8 new packages were added; the diff against the v2 image's `composer show` contained only `>` lines.
- v3 image (v2 with `symfony/polyfill-mbstring` locked at 1.30.0), two-step `--with-dependencies`: `Upgrading symfony/polyfill-mbstring (v1.30.0 => v1.44.1)`, which changed an image package. Plain `require` left it at 1.30.0.
- Conflict (`monolog/monolog:^1.27` recorded under v1, image v2 has `psr/log` ^3.0): rc=2, `Your requirements could not be resolved ... monolog/monolog[1.27.0, ..., 1.27.1] require psr/log ~1.0 -> found psr/log[1.0.0, ..., 1.1.4] but it conflicts with your root composer.json require (^3.0).`, followed by "reverting". In the same call `webmozart/assert` was not installed either; called alone it gave rc=0. Image packages were unchanged.
- Derived image built with `--update-no-dev`: `REINSTALL present webmozart/assert`, rc=0 in 0.04 s. Built without `--update-no-dev`, the dev package `symfony/stopwatch` ended up in the image.

Consequence:
- Reinstall with plain `composer require --update-no-dev` (no `-w`/`-W`, no `update --with-dependencies`), so locked image packages are never upgraded, downgraded or removed.
- Without `--update-no-dev`, both the runtime and the derived-image install pull in `require-dev`.
- Install one package per call, or retry one by one after a failure. A combined call that fails installs nothing.
- Exit codes: 0 means installed; 2 means unresolvable (conflict with the image), so mark the module faulty; 100 means a network or download failure, so mark it "not installed, retry" and go on. E19 extends this: 100 holds only for Composer repositories.
- An offline start with a warm cache works without `COMPOSER_DISABLE_NETWORK`, but costs about 5 s of DNS failures. A cold cache fails within 1 s.
- Use `--no-scripts --no-audit` at start: Symfony's auto-scripts (`cache:clear`) would boot the kernel with all enabled modules (see E12) and could fail the call after the package was already unpacked. `vereinshafen:update` does the cache work afterwards. Plugins still run, and `vendor/autoload_runtime.php` stays intact.
- Flex fetches its recipe index from raw.githubusercontent.com on every `require` (cached, offline is tolerated). Flex auto-registers only packages of type `symfony-bundle`; a module of any other type is registered too when its bundle class is named after its namespace (see E14).
- The installed check is by name only (`Composer\InstalledVersions::isInstalled`, no Composer start, 0.04 s). A package baked into a derived image, or still in an unrecreated container, counts as present whatever the recorded constraint.
- A `module:install` in `app` does not reach the already running `cron` container (`assert=no` there until it was recreated). `cron` must run the same check before every `vereinshafen:cron` run, or be restarted.
- The FrankenPHP image's HEALTHCHECK marks a `cron` service (no web server) unhealthy and blocks `docker compose up --wait`. Set `healthcheck: disable: true` for `cron`.
- The image needs the PHP `zip` extension for dist archives. Without `unzip`/`7z`, Composer prints a warning on every install; add `unzip` to the image to silence it.
- Running as non-root needs the image prepared for it: `/app` (vendor, composer.json, composer.lock, var), `/data` and `/config` owned by that user, `CAP_NET_BIND_SERVICE` on frankenphp (or a port above 1024), and `/app/var/data` created in the image with that owner so a new named volume inherits it. The project does not need elevated host rights.

Common setup of E14 to E19 (phase 03), run on 2026-12-19 on Linux (WSL2): Docker
29.10.2, Compose v5.8.1, Composer 2.11.4, PHP 8.5.14, `symfony/flex` ^2 as
locked; the product image built from a copy of this repository
(`docker build --target app`, user www-data). Test modules had the type
`vereinshafen-module`, `extra.vereinshafen.module` and one real dependency the
image lacks (`webmozart/glob:^4.7`): `webcodingcat/vereinshafen-example` as a
folder, `acme/vereinshafen-remote` 1.0.0 and 1.1.0 as zip files with a static
`packages.json`, `acme/vereinshafen-git` as a bare git repository over https
(after `git update-server-info`), served by a FrankenPHP container with `tls
internal` (root certificate passed as `COMPOSER_CAFILE` and `GIT_SSL_CAINFO`).
"R" stands for `composer require --update-no-dev --no-scripts --no-audit
--no-progress -n <spec>`.

## E14 `composer require` installs a `vereinshafen-module` package from a path, Composer or git repository; Flex must be kept out with `--no-plugins`

- Result: confirmed (the repository must be registered first, and a failed call does not remove it)
- Checked on: 2026-12-19
- By: experiment
- Status: superseded (since 2026-12-20 a module is a folder in a modules directory and Composer installs none, see E24 to E26)

Observed:
- `composer require --repository=...` does not exist (rc=1). `composer repo add <name> <type> <url>` or `composer repo add <name> '<json>'` writes the entry to composer.json without contacting the URL (rc=0 even for a dead host); the same name is replaced; `composer repo remove <name>` gives rc=0 even if it is missing. `composer repo add -g` writes to `$COMPOSER_HOME/config.json` instead, and the install works the same.
- On failure `require` restores composer.json and composer.lock to their state before `require`; the repository entry stays.
- A dead repository left behind breaks every later install of any package (Composer repository rc=100, path repository rc=1). With `"only":["vendor/module"]` in the entry, dead Composer, vcs and path repositories disturbed nothing. A private dependency from the same repository must be listed in `only` too. Without `only`, the added repository is asked before Packagist for all names.
- Types: a Composer repository needs `composer`; git over https needs `vcs` (and `git`, which is in the image). Git with type `composer`: rc=100, 404 on `packages.json`. Composer repository with type `vcs`: rc=1, `No driver found to handle VCS repository`. `http://`: rc=100 (secure-http).
- Flex registers a package of any type in `config/bundles.php` and `symfony.lock` when a class `<Namespace>\<LastPart>Bundle` (or a prefixed variant) exists and its file names Symfony's `Bundle` or `AbstractBundle` (`flex/src/SymfonyBundle.php`, seen with type `vereinshafen-module`). Other packages stay untouched, as the test modules of this entry did. When the kernel also loads the module, every request fails with `Trying to register two bundles with the same name`. With `--no-plugins` `bundles.php` stays unchanged, `vendor/autoload_runtime.php` byte-identical, and the module works.
- After `repo remove`, a package from a Composer repository stayed installed and other installs worked; for a symlinked path package it does not (E16).

Consequence:
- Register with `composer repo add <package> '{"type":...,"url":...,"only":["<package>"]}'`, then R, and run `composer repo remove <package>` on failure.
- Add `--no-plugins` to R, in the install command and at the container start. A Composer call made by hand can still register a module in `config/bundles.php` (proposal, not tried: the kernel skips such entries).
- The URL alone does not tell git from a Composer repository, so the type has to be known or recorded.

## E15 A path repository is symlinked, and a package without a version is `dev-main` (or `dev-<branch>` in a git checkout)

- Result: confirmed (with pitfalls)
- Checked on: 2026-12-19
- By: experiment
- Status: superseded (since 2026-12-20 a module is a folder in a modules directory and Composer installs none, see E24 to E26)

Observed:
- Default is a symlink (relative inside the project, absolute outside); a read-only mount works. `COMPOSER_MIRROR_PATH_REPOS=1` or `"options":{"symlink":false}` copies; a changed source is then only picked up by `composer reinstall <package>`.
- Without a version, R without a constraint fails (rc=1, minimum-stability); with `:@dev` it works and `"@dev"` is recorded. With `version` in the module's composer.json or `"options":{"versions":{"<pkg>":"0.1.0"}}` in the repository, R works without a constraint and records `^0.1.0`. `composer validate --strict` on a module with a `version` field gives rc=1.
- A path that does not exist gives rc=1 for every `require` of any package; `modules/*` is accepted as long as `modules/` exists, even empty.
- As www-data through the entrypoint of a recreated container, with the module folder mounted read-only: `composer repo add webcodingcat/vereinshafen-example path /mounted/example`, then `R webcodingcat/vereinshafen-example:@dev` gave rc=0, and the web process found the module.

Consequence: an end-to-end test can install the example module from a read-only mount, without publishing it.

## E16 The example module as a development dependency: `--no-dev` and the image build work, but the development part must not stay in the image

- Result: confirmed (with required design points)
- Checked on: 2026-12-19
- By: experiment (five image variants)
- Status: superseded (since 2026-12-20 a module is a folder in a modules directory and Composer installs none, see E24 to E26)

Observed (the example in `require-dev` through a path repository, image built with `composer install --no-dev`):
- Every build gave rc=0 and left the module out, also with the folder excluded by `.dockerignore`.
- Later installs in the image: with `modules/*`, a fixed version through `options.versions` and the folder in the image, both an unrelated package and the example install (rc=0) and the rest of the lock is untouched. Without a fixed version the lock carries the branch name and is rewritten. With the folder excluded, R of any unrelated package fails (rc=2, or rc=1 if the url is `modules/example` itself), because Composer re-resolves symlinked path packages in partial updates.
- R of a package listed in `require-dev` moves it to `require` without a question under `-n`, rc=0.
- `--update-no-dev` still resolves against the locked development packages: `R sebastian/diff:^4` gave rc=2 because of php-cs-fixer and phpunit, though neither is in the image.
- Remedy, tested in the image build after `composer install --no-dev`: delete `require-dev`, `autoload-dev` and `repositories` from composer.json and set `packages-dev` to `[]` in composer.lock, then `composer update --lock --no-dev --no-install --no-scripts --no-audit -n`. All 78 production packages kept their versions, `sebastian/diff:^4` and `phpunit/phpunit:^9` then installed, and the excluded folder did no harm. Changing composer.json alone fails.

Consequence:
- Fixed version in `options.versions`; strip the development part in the image.
- Not tested: modules of this repository as path packages in `require`; their repository entry would have to stay.

## E17 `bump-after-update: true` does not affect `composer require`

- Result: confirmed (no effect)
- Checked on: 2026-12-19
- By: experiment and source (only `UpdateCommand.php` reads the setting)
- Status: superseded (since 2026-12-20 a module is a folder in a modules directory and Composer installs none, see E24 to E26)

Observed: `R acme/vereinshafen-remote:^1.0` installed 1.1.0 and kept `^1.0`; `composer update` raised it to `^1.1`. R adds only the new packages to the lock; locked image packages keep their versions. Running R again with the same constraint installs a newer matching version.

Consequence: a module is updated by running R again with its constraint.

## E18 Installed modules are found by type through `Composer\InstalledVersions`, but not by the process that installed them

- Result: confirmed (with one limit)
- Checked on: 2026-12-19
- By: experiment
- Status: superseded (since 2026-12-20 a module is a folder in a modules directory and Composer installs none, see E24 to E26)

Observed:
- `getInstalledPackagesByType('vereinshafen-module')` gives the names, `getInstallPath()` the folder (use `realpath()`), `getPrettyVersion()` the version. `extra` is not in it: read it from the package's own composer.json, or from `packages[].extra` in `vendor/composer/installed.json` (1.6 ms to decode).
- The process that ran the install sees neither package nor class, also not after `InstalledVersions::reload()` (which lists names twice). A new PHP process sees both. FrankenPHP showed the module on the next request without a restart.
- A plain `composer require` replaces the optimized class map of the image (4518 classes) with 40 entries; with `-o` it stays optimized.

Consequence: run everything that needs the module's classes in a new PHP process after the install, and add `-o` to R.

## E19 The install works as www-data through `docker compose exec` and is repeated by the entrypoint of a fresh container

- Result: confirmed (with required design points; corrects the exit codes of E13)
- Checked on: 2026-12-19, with `postgres:19` and a named volume at `/app/var/data`; an entrypoint read the recorded packages, installed them, ran `vereinshafen:update` and then the original entrypoint
- By: experiment
- Status: superseded (since 2026-12-20 a module is a folder in a modules directory and Composer installs none, see E24 to E26)

Observed:
- `/app`, `vendor`, composer.json and a new data volume are writable for www-data; Composer home is `/config/composer`. The default cache `/var/www/.cache/composer` is not writable (the install works, nothing is cached); `COMPOSER_CACHE_DIR=/app/var/data/composer-cache` works.
- `up -d --force-recreate --wait` reinstalled with a cold and a warm cache (rc=0, class loads in the web process); a `restart` installs nothing. Repository server down with a warm cache: rc=0. With a cold cache: rc=100 (Composer repository) or rc=1 (git), and the start goes on.
- Exit codes, passed through by `docker compose exec -T`: unknown package 1 without and 2 with a constraint; no matching version 2; Composer repository unreachable or 404 100; git repository unreachable 1; missing path or wrong repository type 1; `http://` 100.

Consequence:
- Set `COMPOSER_CACHE_DIR` in the data volume for the command and the entrypoint.
- Always pass the recorded constraint at start. rc=2 means unresolvable (faulty); every other non-zero code means "not installed, try again at the next start", because rc=1 also covers an unreachable git repository.
- Not tested: the `cron` service, two installs at the same time, repositories with a login.

Common setup of E20 to E23 (phase 03), run on 2026-12-19 on Linux (WSL2, 32
CPUs): an image derived from the existing product image
`ghcr.io/webcodingcat/vereinshafen:latest` (FrankenPHP 1.14.2 classic mode, PHP
8.5.14 ZTS, Symfony 7.4, www-data, no php.ini), PostgreSQL 19, `APP_ENV=prod`,
debug off; 29 small modules (bundle, services, routes, controller, entity,
template), two healthy and most others with one fault each. An experimental kernel read
`{"enabled":[...]}` from `$_SERVER['VH_STATE'] ?? var/data/modules.json` and
returned `var/cache/prod-<hash of the list>` from `getCacheDir()` and
`getBuildDir()`. One row in `core_admin` is needed, or every page redirects to
`/setup`.

## E20 Console checks in one child process find a broken module

- Result: confirmed (with a different list of checks than planned)
- Checked on: 2026-12-19
- By: experiment
- Status: valid

How it was checked: each command alone with an emptied cache, then all in one process with one booted kernel and one `Application` (`setAutoExit(false)`, `setCatchExceptions(false)`, a `BufferedOutput` per command), printing `[step] class: message` to stderr and ending non-zero at the first failure.

Observed:
- Boot alone finds: reference to a missing service, argument that cannot be autowired, invalid services YAML, route import of a missing file, invalid route YAML or key.
- Only `lint:container` finds a service whose class does not exist and an argument of the wrong type. Only `cache:warmup` finds an invalid regular expression in a route. Only `doctrine:schema:validate --skip-sync` finds an unknown column type and a `mappedBy` to a missing field (other mapping faults show there too). Only `lint:twig` finds a Twig syntax error or unknown filter. No command finds a route to a missing controller class or method: go through `router->getRouteCollection()` and test each `_controller`.
- `debug:router` and `doctrine:mapping:info` found nothing the others miss.
- A PHP compile error ends with 255 and cannot be caught.
- Found by no check: an unset environment variable, a scalar of the wrong type, an unused private service with a missing dependency, and in templates a missing parent, an unknown route name or component.
- Duration with a cold cache 1.3 to 1.6 s (also with one CPU), peak memory 56 MB, cache directory 4.9 MB. No database is needed (`serverVersion` is in the URL).

Consequence:
- Boot, `lint:container`, `cache:warmup`, the controller check, `doctrine:schema:validate --skip-sync`, `lint:twig <template directories of the module>`, in this order: `cache:warmup` must run before any command that loads Doctrine metadata in the same process, or it fails for a healthy module (`DoctrineMetadataCacheWarmer must load metadata first`).
- Every non-zero code is a failure. Faults no check finds show on use, so safe mode stays the way out.

## E21 A web request under FrankenPHP can run the trial process

- Result: confirmed (with required design points)
- Checked on: 2026-12-19, with `symfony/process` 7.4
- By: experiment
- Status: valid

Observed:
- Healthy set rc=0 in 1.48 s, faulty sets rc=1 or 255 in 0.24 to 1.5 s.
- The child gets the container's environment and what the Symfony runtime added, no request data; extra variables go into the third argument of `Process`. The constant `PHP_BINARY` is empty in the web SAPI, the environment variable of the image is right.
- `max_execution_time` is 30 s in web requests, and waiting for the child counts: the request dies with 500 and the child runs on as an orphan. A `Process` timeout ends the request with an exception and kills the child. A client that disconnects changes nothing.
- A script with its own stderr output gives a readable message. Plain `bin/console` mixes the streams: `lint:twig` and `schema:validate` write findings to stdout, PHP fatals dump a trace there.

Consequence:
- `symfony/process` must be in `require`; it was only in `packages-dev` and is missing in the product image.
- Use `PhpExecutableFinder`, a process timeout (for example 60 s) and `set_time_limit()` above it (90 s), and catch `ProcessTimedOutException`.
- Show the line with the own step marker (a `[critical]` line of the logger may come before it); for 255 the first non-empty line.

## E22 A module switch under load fails no request if the trial warms the target cache directory first

- Result: confirmed with preparation, refuted without
- Checked on: 2026-12-19
- By: experiment (8 parallel requests to a module page and `/login` during the switch)
- Status: valid

Observed:
- Switch without preparation: 6 requests to `/login` failed with 500, because Symfony releases the build lock before the cache warmers run. Trial builds into the target directory, then the switch: 0 errors in 2735 requests.
- State file overwritten in place: about a third of the requests failed with 500 (read while empty). Replaced by rename: 0 errors in 2082 requests.
- Active cache directory deleted under load: 15 requests with 500. A request still running with the old set fails when its directory is removed (`Failed opening required .../getLateService.php`) and works when it is kept.

Consequence:
- The trial gets the candidate set through an environment variable and writes into the cache directory that set will have; then the new `modules.json` is renamed into place.
- Delete the target directory before every trial and after a failed one, never when it is the active one.
- Keep old directories at a switch and remove them later by age (for example one hour). `UpdateCommand::removeStaleCaches()` deletes every other `prod*` directory at once, which is harmless only at container start.
- `getBuildDir()` returns the same directory as `getCacheDir()`.
- Not tested: each container has its own `var/cache`, so `cron` builds a new set itself on its next run.

## E23 Web requests see a JSON state file at once, but PHP files changed by Composer only after up to about 3 s

- Result: confirmed (no restart needed)
- Checked on: 2026-12-19, opcache with `validate_timestamps=1`, `revalidate_freq=2`, `file_update_protection=2`
- By: experiment (a web script polled while the file changed)
- Status: valid

Observed:
- JSON state file: next request. PHP state file: 1.65 to 2.44 s. New package from `composer require`: 0.6 to about 2.5 s. A PHP file replaced with the same modification time: not seen within 5 s.
- `composer require` alone caused 0 errors in 2022 requests. Composer and then the state file at once: 166 requests with 500 over 2.5 s (`Class ... not found`, stale autoload files). Composer, trial (1.9 s), state file: 81 errors. Composer, trial, 3 s wait, state file: 0.
- `opcache_invalidate()` works at once in a web request and has no effect from the CLI. The trial does not show the problem, because opcache is off there.

Consequence:
- JSON for the state file, and more than 3 s between the end of a Composer change and a state file that names the new or updated module. Comparing the modification time of `vendor/composer/autoload_static.php` with now would spare the wait for modules installed earlier (not tried).
- Not tried: replacing the files of a module that is switched on can mix old and new classes for up to 3 s.

Setup of E24 to E27 (2026-12-20): Docker 29.10.2 under Linux (WSL2), the
image `vereinshafen-tools-php` of `compose.tools.yaml` (PHP 8.5.14, Composer
2.11.4, libzip 1.11.3) run with `docker run --rm --user 1000:1000` on a copy
of the application (branch `wcc/phase-03` at commit 6e6434a, `vendor/` with
dev packages), a throwaway `postgres:19` on its own Docker network. The copy
got an experimental `DirectoryModuleSource` (sketch below) and a
`CompositeModuleSource` (Composer first, then the folder); the kernel
constructor called `DirectoryModuleSource::register($this->dataDir() . '/modules')`.
Pitfall: run the container with `--user 1000:1000`, or the bind mount fills
with files owned by root.

## E24 A module folder outside `vendor/` loads completely when the kernel registers its PSR-4 entries itself

- Result: confirmed (with conditions)
- Checked on: 2026-12-20, Symfony 7.4, DoctrineBundle 3.4, phase 03 kernel (`src/Kernel.php`)
- By: experiment
- Status: valid

How it was checked: the test module `alpha` was copied to `var/data/modules/gamma`, renamed to the namespace `Exp\Gamma` (unknown to Composer), given `assets/styles/gamma.css` and a controller with the route option `public: true` that renders `@Gamma/plain.html.twig` with a translation and `getClassMetadata(Item::class)->getTableName()`. `modules.json` listed `gamma` as switched on. Registration in the kernel constructor, before `effectiveState()` and `ModuleSet::of()` call `class_exists()`:

```php
$loader = new \Composer\Autoload\ClassLoader();          // no vendor dir: not added to getRegisteredLoaders()
foreach ($composer['autoload']['psr-4'] ?? [] as $prefix => $paths) {
    $loader->addPsr4($prefix, array_map(fn($p) => $path . '/' . rtrim($p, '/'), (array) $paths));
}
$loader->register(false);                                 // appended after the application's loader
```

Then in `APP_ENV=prod`, `APP_DEBUG=0`: `MigrationRunner::migrate('core')` and `migrate('gamma')`, `$kernel->handle(Request::create('/gamma/plain'))` twice in two processes (the second with the cached container), `debug:asset-map`, `doctrine:mapping:info`, `debug:translation de --domain=gamma`, `lint:twig var/data/modules/gamma/templates`, `asset-map:compile`.

Observed:
- `vereinshafen.modules.enabled` = `["gamma"]`; routes `gamma_index /gamma`, `gamma_new /gamma/new`, `gamma_plain /gamma/plain`.
- `migrate('gamma')` ran `Exp\Gamma\Migrations\Version20261219000000` and created `gamma__item` and `gamma__migration_versions` (the migration namespace needs no autoload entry, Doctrine Migrations requires the files by path).
- `GET /gamma/plain -> 200 GAMMA-TEMPLATE title=Gamma-Einträge table=gamma__item` in both processes, so the cached container works when the loader is registered again on every start.
- `debug:asset-map` lists `var/data/modules/gamma/assets` with namespace `gamma`; `asset-map:compile` wrote `public/assets/gamma/styles/gamma-Jr-bteN.css`. `doctrine:mapping:info`: `[OK] Exp\Gamma\Item`. Translations and Twig lint found.
- Pitfall: the application has no `symfony/asset`, so a module template cannot use `asset()`; it gets the same functions as core templates (importmap).

Consequence:
- The loader must be registered on every start, in the kernel constructor (it is not part of the compiled container), also for the trial process and for the commands without modules (harmless: PSR-4 runs no code until a class is used).
- The compiled container and the compiled assets hold absolute paths into the data directory; moving the data directory needs a new cache directory.

## E25 A module's own `vendor/autoload.php` must not be required; the core reads its maps and registers them appended, without the packages the core also has

- Result: refuted for `require vendor/autoload.php`; confirmed for reading the generated maps with the conditions below
- Checked on: 2026-12-20, module vendors built with Composer 2.11.4 (`composer install --no-dev`) from path repositories (`{"packagist.org": false}`, `"options": {"symlink": false}`)
- By: experiment
- Status: valid

How it was checked: three module folders with their own `vendor/`. `delta` requires `acme/pdf` (class plus a `files` autoload defining `acme_pdf_helper()`), a fake `symfony/yaml` 6.4.0 (its own `Yaml` class and a class `OnlyInModuleCopy` the core's copy does not have) and a fake `symfony/deprecation-contracts` whose `function.php` defines `trigger_deprecation()` without `function_exists()`. `epsilon` requires `other/dump`, whose `files` autoload defines `dump()` unguarded. `zeta` was built with `config.platform.php = 9.0.0`, so its `platform_check.php` demands PHP >= 9.0. Each was loaded after `/app/vendor/autoload.php` in three ways: (1) `require $module/vendor/autoload.php`; (2) "own": read `vendor/composer/autoload_psr4.php`, `autoload_namespaces.php`, `autoload_classmap.php` into a `new ClassLoader()` registered with `register(false)`, then require each entry of `autoload_files.php` unless `$GLOBALS['__composer_autoload_files'][$id]` is set (the identifier Composer uses; it is the same for the same package and file in two vendors); (3) "filtered": as (2), but every entry whose real path lies inside a package of `vendor/composer/installed.php` with `InstalledVersions::isInstalled($name)` true (the core has it) is left out.

Observed:
- (1) `require`: Composer's generated loader registers itself with prepend, so `Symfony\Component\Yaml\Yaml` came from `mods/delta/vendor/symfony/yaml` (the module's copy wins over the core's). `ClassLoader::getRegisteredLoaders()` put the module's vendor first, so `InstalledVersions::getRootPackage()['name']` = `exp/delta` (the cache directory hash in `Kernel::cacheDirFor()` changes), `getPrettyVersion('symfony/yaml')` = `6.4.0`, and `getInstalledPackagesByType('vereinshafen-module')` = `["exp/delta"]` (the module itself, as root package of its vendor, appears as a Composer package). For `zeta` the platform check threw `RuntimeException: Composer detected issues in your platform ...` and had already set the response code to 500 (`http_response_code()` = 500 after the exception was caught).
- (2) own: `Yaml` from `/app/vendor`, `Acme\Pdf\Pdf::make()` = `acme-pdf-1.2 helper-ok`, root package and `InstalledVersions` unchanged, `zeta` loads (no platform check runs). But `OnlyInModuleCopy` loaded from the module's copy of `symfony/yaml`: classes of one library from two versions.
- (3) filtered: skipped `symfony/deprecation-contracts` and `symfony/yaml` of the module, `Yaml` from the core, `OnlyInModuleCopy` not loadable, `acme/pdf` works.
- `files` autoloads: the duplicate `symfony/deprecation-contracts` was skipped in all modes (same identifier). `epsilon` in every mode: `Fatal error: Cannot redeclare function dump() (previously declared in /app/vendor/symfony/var-dumper/Resources/functions/dump.php:20)`, not catchable.

Consequence:
- The core never requires a module's `vendor/autoload.php`. It reads `vendor/composer/installed.php` and the `autoload_*.php` maps, leaves out every package the core has (and the core itself), registers the rest appended and requires `files` entries with Composer's identifier guard. Packages of the type `vereinshafen-module` inside a module's vendor are left out too (another module comes from the modules directory or Composer, named in `requires()`).
- A module's vendor is loaded only for a module that runs (switched on, not faulty, not missing, not safe mode, not the commands without modules): its `files` autoloads run code at start, and a fatal there would otherwise break the way out.
- A clash of global functions (`files` autoload of a library that is not in the core but defines a function the core already has) ends the process with a fatal error; the trial process in a child process (E20) finds it, so it shows as faulty.
- The platform check of the module's vendor does not run; PHP version or extension needs of the module's libraries surface as errors on use, or in the start check.
- Rule for module authors: build `vendor/` with `composer install --no-dev --optimize-autoloader` against the PHP version of the core; libraries the core ships (all `symfony/*`, `doctrine/*`, `twig/*`, `psr/*` and the rest of the core's `composer.lock`) are used from the core and must be required with a constraint the core's version meets; no other module inside `vendor/`.
- Not tested: PSR-0 (`autoload_namespaces.php`) entries and `exclude-from-classmap`.

## E26 A content hash over a module folder is cheap enough at update, the modification time is not a reliable reference

- Result: confirmed with a condition (the reference is computed when the folder is taken into `modules.json`, never per request)
- Checked on: 2026-12-20, `ext-zip` with libzip 1.11.3
- By: experiment
- Status: valid

How it was checked: two references over a folder: "stat walk" = xxh128 over sorted `relative path | size | mtime` of every file; "content" = xxh128 over sorted `relative path \0 hash_file('xxh128', file)`. Timed on folders of different size (bind mount from WSL2, cold `clearstatcache()`). Then two ZIP archives of a module with a file of the same size and the same modification time but different content, extracted one after the other with `ZipArchive::extractTo()` into the same folder.

Observed:
- 15 files: stat walk 1.1 ms, content 0.3 ms. 22 files: 0.7 / 1.0 ms. 3823 files (`vendor/symfony`): 51 / 97 ms. 8979 files (whole `vendor/`): 112 / 217 ms.
- `ZipArchive::extractTo()` and the `unzip` command restore the modification time stored in the archive (`2026-01-01 00:00:00` after both extracts). The stat walk gave the same reference for both versions; only the ctime differed.
- The cache directory name in `Kernel::cacheDirFor()` is built from the `reference` stored in `modules.json`, so nothing needs to be computed per request.

Consequence:
- The folder source computes `<version from composer.json>@<content hash>` only in `vereinshafen:update` and the start check, and writes it into `modules.json`; `packages()` of the folder source should not hash during a web request (it is called at container build and by the migration runner, both fine).
- A folder changed without a following update keeps its old reference and the old cache directory; that is the same as for Composer and is why MOD-11 says "at the next update".
- Together with E23 (opcache does not see a PHP file replaced with the same modification time): the update must give the PHP files of a changed folder the current time (`touch()`), or a module replaced from an unpacked archive keeps running its old code in web requests.

## E27 `ZipArchive::extractTo()` keeps every entry inside the target folder

- Result: confirmed
- Checked on: 2026-12-20, PHP 8.5.14, libzip 1.11.3
- By: experiment
- Status: superseded (archives are not handled since 2026-12-20; useful again when an upload in the interface is built, HOST-01)

How it was checked: a ZIP with the entries `../escape.txt`, `m/../../escape2.txt`, `/abs.txt`, `m/link` (Unix symlink attribute `0120777 << 16`, content `/etc/passwd`) and `m/ok.txt`, extracted with `extractTo('/tmp/t/target')`.

Observed: `extractTo()` returned true and wrote `target/escape.txt`, `target/escape2.txt`, `target/abs.txt`, `target/m/ok.txt` and `target/m/link` as a regular file (no symlink). Nothing was written outside the target.

Consequence: MOD-11 can use `ZipArchive::extractTo()` into a new temporary folder inside `<data dir>/modules/` and rename it into place; checking the entry names is still worth doing to give a clear error, but is not needed for safety. Whether the archive holds the package at its root or in one top folder is a decision for the install command.

## E28 Mailer, Messenger, the Doctrine transport and Lock install without changing the installation, if two Flex changes are dropped

- Result: confirmed with conditions
- Checked on: 2026-12-20, Symfony 7.4, Flex 2.12, PHP 8.5.14; mailer 7.4.27, messenger 7.4.27, doctrine-messenger 7.4.24, lock 7.4.26, egulias/email-validator 4.0.5
- By: experiment
- Status: valid

How it was checked: in a copy of the project with a dummy `.env`: `composer config --json extra.symfony.docker false`, then `composer require --no-interaction 'symfony/mailer:^7.4' 'symfony/messenger:^7.4' 'symfony/doctrine-messenger:^7.4' 'symfony/lock:^7.4'`.

Observed:
- 5 installs, 0 updates. New recipe files: `config/packages/lock.yaml`, `mailer.yaml`, `messenger.yaml`; `config/reference.php` changes at the next dev cache build.
- Without the Docker setting Flex creates `compose.override.yaml` with a Mailpit service, which every plain `docker compose up` would load. The setting prevents it and stays in `composer.json` as `"docker": false`.
- Flex adds `MESSENGER_TRANSPORT_DSN`, `LOCK_DSN` and `MAILER_DSN` to the git-ignored `.env`, so the machine that ran it stays green while CI and the image lack them. Without any `.env` the `cache:clear` script ends with 255 after the files are written.
- Files written by the container belong to root on Linux.

Consequence: drop `compose.override.yaml` and the three `.env` blocks, replace the three recipe configurations by those of E29, commit `composer.json`, `composer.lock`, `symfony.lock`, `config/reference.php`.

## E29 Without new environment variables the application runs only with fixed transports and `lock: false`

- Result: confirmed with the configuration below, refuted with the recipe files
- Checked on: 2026-12-20, versions as in E28, PostgreSQL 19
- By: experiment
- Status: valid

How it was checked: full fast tests, `lint:container` in dev, test and prod, the start check (E20), the production image with `vereinshafen:update` and `vereinshafen:module:enable example`, none of the three variables set.

Observed:
- Recipe files unchanged: 1 error and 6 failures (`Environment variable not found: "LOCK_DSN"`), because `login_throttling` takes `lock.factory` as soon as `framework.lock` is on. Neither the start check nor plain `lint:container` sees it; `lint:container --resolve-env-vars` does, and names the first missing variable.
- With this configuration and no mailer configuration everything passed (166 tests):

```yaml
framework:
    lock: false
framework:
    messenger:
        failure_transport: failed
        transports:
            async: 'doctrine://default?table_name=core__messenger_messages&queue_name=async&auto_setup=0'
            failed: 'doctrine://default?table_name=core__messenger_messages&queue_name=failed&auto_setup=0'
```

- The transports add `core__messenger_messages` to the ORM schema. PostgreSQL: `id BIGINT GENERATED BY DEFAULT AS IDENTITY`, `body TEXT`, `headers TEXT`, `queue_name VARCHAR(190)`, `created_at`, `available_at TIMESTAMP(0) WITHOUT TIME ZONE`, all NOT NULL, `delivered_at TIMESTAMP(0)` nullable, index `IDX_DF03D77DFB7336F0E3BD61CE16BA31DBBF396750 (queue_name, available_at, delivered_at, id)`.
- The image has neither `pcntl` nor `sysvsem`.

Consequence: no new environment variables. A lock is created by the core itself with `new LockFactory(new FlockStore(<folder in the data directory>))`; the default folder is `/tmp` and the file name depends only on the lock name, so two installations on one server would block each other.

## E30 A core migration creates exactly the table the Doctrine transport declares

- Result: confirmed, if the index carries the name DBAL generates
- Checked on: 2026-12-20, doctrine-messenger 7.4.24, DBAL 4.6.0, PostgreSQL 19.0, MariaDB 12.3.4
- By: experiment
- Status: valid

How it was checked: a migration on `AbstractOwnedMigration` run by `vereinshafen:update`, then `SchemaTool::getSchemaFromMetadata()` against `introspectSchema()` as in `SchemaContractTestCase`.

```php
$this->ensureTable($schema, 'core__messenger_messages', function ($table): void {
    $this->ensureColumn($table, 'id', Types::BIGINT, ['autoincrement' => true]);
    $this->ensureColumn($table, 'body', Types::TEXT);
    $this->ensureColumn($table, 'headers', Types::TEXT);
    $this->ensureColumn($table, 'queue_name', Types::STRING, ['length' => 190]);
    $this->ensureColumn($table, 'created_at', Types::DATETIME_IMMUTABLE);
    $this->ensureColumn($table, 'available_at', Types::DATETIME_IMMUTABLE);
    $this->ensureColumn($table, 'delivered_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
    if (!$table->getPrimaryKey()) { $table->setPrimaryKey(['id']); }
    $this->ensureIndex($table, ['queue_name', 'available_at', 'delivered_at', 'id'], 'IDX_DF03D77DFB7336F0E3BD61CE16BA31DBBF396750');
});
```

Observed: no difference on either database. With an index name after the project convention exactly one difference, a rename. `OwnerGuard` accepts the migration and refuses a table named `messenger_messages`. The migration runs again without an error.

Consequence: this index is the one exception from the naming convention. Other core tables show 8 known differences, so a schema test has to look at `core__messenger_messages` only.

## E31 A message whose worker was killed is handled again only after `redeliver_timeout`

- Result: confirmed
- Checked on: 2026-12-20, messenger 7.4.27, PostgreSQL 19.0, MariaDB 12.3.4
- By: experiment
- Status: valid

How it was checked: `kill -9` on the worker while the handler of the first of two messages slept.

Observed: the row stays with `delivered_at` set. The next run handles the second message and skips the first; after the timeout (8 s in the test, 3600 s by default) it is handled from the start. It carries no retry stamp.

Consequence: set `redeliver_timeout` explicitly, longer than the longest handler (600 proposed). A handler may run twice and must tolerate it; the mail handler needs its committed `sending` state.

## E32 Messages of a module that does not run stay in the queue with a parking serializer and a skip in the cron command

- Result: confirmed with that design, refuted for the default behaviour
- Checked on: 2026-12-20, versions as in E31, both databases (the endless loop below on PostgreSQL only)
- By: experiment
- Status: valid

How it was checked: a fixture module in the modules directory with a message class marked `#[AsMessage('async')]` (no routing in the core needed), in the cases switched off, safe mode and folder gone, with a core message behind it.

Observed, default:
- Switched off or safe mode: the class still loads, only the handler is missing. After three retries the row moves to `failed`, and switching the module on does not bring it back.
- Folder gone: `MessageDecodingFailedException` leaves `Worker::run()` and the row is deleted.

Observed, with the design: the row stays in `async` with the same id and body, messages behind it are handled in the same run, and all are handled once the module runs again.

The design:
- A serializer on both transports wraps `messenger.transport.native_php_serializer`; `decode()` turns a `MessageDecodingFailedException` into `new Envelope(new ParkedMessage($body, $headers))`, `encode()` writes the original body and headers back.
- A listener on `WorkerMessageReceivedEvent`, added to the dispatcher by the cron command and removed afterwards, calls `$event->shouldHandle(false)` when `messenger.bus.default.messenger.handlers_locator` has no handler for the envelope, and logs a warning.
- `new Worker(['async' => $receivers->get('async')], $bus, $dispatcher, $logger)` with `run(['time_limit' => 50])`, `$receivers` being `messenger.receiver_locator`; a `WorkerRunningEvent` listener calls `stop()` when `isWorkerIdle()`; `messenger.listener.reset_services` is added as a subscriber by hand.

Pitfalls:
- The skip listener registered globally makes `messenger:failed:retry --force` loop without end.
- `messenger:failed:retry` deletes the messages of a switched-off module after the fourth attempt and still reports OK: switch the module on first.
- After switching on, waiting messages start within `redeliver_timeout`. A damaged body and a core message without a handler wait too; the warning is the only sign.
- When repeating: delete `var/cache` after every code change in prod mode.

## E33 Two `vereinshafen:update` runs at the same moment collide in the core migrations unless the core step takes the module state lock

- Result: refuted without the lock, confirmed with it
- Checked on: 2026-12-20, Docker 29.10.2, Compose v5.8.1, PostgreSQL 19.0, MariaDB 12.3.4
- By: experiment
- Status: valid

How it was checked: `app` and `cron` of the image on one empty database and one data volume, both entrypoints held until the same clock tick, exit codes compared.

Observed:
- At 0 to 30 ms offset 4 to 6 of 6 rounds ended with a failed container (`relation "core__setting" already exists`, `Duplicate entry ... for key 'PRIMARY'`); at the usual 270 ms offset none. `modules.json` stayed valid (it has its own lock); assets and `var/cache` are per container.
- With `$versions = $this->stateFile->exclusive(fn(): array => $this->runner->migrate('core'));` in `UpdateCommand` 0 failures in 31 rounds.

Consequence: take that lock for the core step and release it before `ModuleUpdater::update()` takes it again; nested calls would wait for themselves forever. Not tested: a real reboot, a pending migration on a filled database.

## E34 The `cron` service runs a shell loop as www-data, waits for `app` and does not run the update

- Result: confirmed, with `pcntl` in the image for a clean stop
- Checked on: 2026-12-20, versions as in E33, PHP 8.5.14
- By: experiment
- Status: valid

How it was checked: a stand-in `vereinshafen:cron` started by this script as the entrypoint of a second service of the same image:

```sh
#!/bin/sh
period=60
stop=
child=
trap 'stop=1; [ -z "$child" ] || kill -TERM "$child" 2>/dev/null' TERM INT
run() {
    "$@" &
    child=$!
    wait "$child"
    status=$?
    # A signal ends `wait` early; the child is then still finishing its work.
    while kill -0 "$child" 2>/dev/null; do wait "$child"; status=$?; done
    child=
    return "$status"
}
while [ -z "$stop" ]; do
    run php /app/bin/console vereinshafen:cron || echo "vereinshafen:cron ended with code $?" >&2
    [ -n "$stop" ] || run sleep $((period - $(date +%s) % period))
done
exit 0
```

```yaml
app:
  healthcheck: {start_period: 60s, start_interval: 2s}
cron:
  entrypoint: ["vereinshafen-cron"]
  healthcheck: {disable: true}
  depends_on: {app: {condition: service_healthy}}
  stop_grace_period: 60s
  restart: unless-stopped
```

Observed:
- Runs at each full minute without drift. A failed, killed or database-less run is logged and the next one comes on time. `docker compose stop` takes 0.4 s, with exit 0; a plain `while ... sleep 60` loop takes 10.5 s and is killed.
- With `pcntl` the command gets SIGTERM and can finish its message; without it PHP is killed in the middle. A `SignalableCommandInterface` command without `pcntl` ended every run with code 255, so it must return no signals when the extension is missing (bare metal).
- `up -d --wait` takes 34 s with the default health check interval and 7.7 s with `start_interval: 2s`.
- `depends_on` is not respected on a host restart; a run that comes too early fails and the loop goes on.

Consequence: `cron` has only the core assets of the image in its manifest, so mail templates must not link module assets.

## E35 A module switched on in the interface is used by the next cron run in its own container

- Result: confirmed
- Checked on: 2026-12-20, versions as in E33
- By: experiment
- Status: valid

How it was checked: `/system/modules/example/enable` posted to `app` while `cron` ran in its own container with its own `var/cache`.

Observed: the next run had the module's service and table, 693 ms for the first run (new cache directory) and about 83 ms afterwards; after switching off the next run no longer had it. A run in progress finishes with the old set.

Consequence: no restart or update of `cron` is needed; this closes the untested point of E22. Only the small example module was measured.

**Common setup of E36 to E41 (2026-12-20)**
- doctrine/orm 3.8.0, dbal 4.6.0, doctrine-bundle 3.4.2, migrations 3.10.0, PHP 8.5.14, PHPUnit 13.5.4, ICU 76.1.
- PostgreSQL 19.0: provider libc, `en_US.utf8`, collation version 2.41, the default of `postgres:19`.
- MariaDB 12.3.4: `utf8mb4_uca1400_ai_ci`, set up as in `ci.yml`.
- Scratch copy of the repository with a module `modules/members` (entities, one migration). Tests extend `ModuleTestCase` with `#[SkipDatabaseRollback]`, call `self::install(on: ['members'])` and `MigrationRunner::migrate('members')`, and use the real, unchanged `ListQuery`.
- `DATABASE_URL` was passed with `-e` per database.


## E36 Custom fields in the list: a `LEFT JOIN ... WITH` per field works with `ListQuery`, a correlated subquery does not

- Result: confirmed for the join; refuted for the subquery
- Checked on: 2026-12-20, versions above
- By: experiment
- Status: valid

How it was checked:

```php
// Member: #[ORM\OneToMany(targetEntity: FieldValue::class, mappedBy: 'member', indexBy: 'field_id')] Collection $values
// FieldValue: composite key of two #[ORM\Id] #[ORM\ManyToOne] (member, field)
$qb = $em->createQueryBuilder()->select('m')->from(Member::class, 'm');
foreach ($fieldIds as $id) {
    $qb->leftJoin('m.values', "v$id", 'WITH', "v$id.field = :f$id")->setParameter("f$id", $id);
}
new Column('field_3', ..., field: 'v3.value', searchable: true, sortable: true);
```

Observed, the same on both databases:
- **Works with correct totals:** parameters or literal ids in `WITH`; also `leftJoin(FieldValue::class, 'v3', 'WITH', 'v3.member = m AND v3.field = 3')` without an association.
- **Paging:** 60 members, three joins, sorted by a custom field: total 60, 3 pages of 25/25/10 rows, 60 distinct names over the pages. Searching a custom field gave total 23 with 23 rows.
- **Why it counts correctly:** with `fetchJoinCollection: false` the paginator counts distinct root ids, and each join adds at most one row per member.

| Subquery variant | Outcome |
|---|---|
| In `ORDER BY (SELECT ...)` | `QueryException`: `Expected T_IDENTIFIER, got '('` |
| In `LOWER((SELECT ...)) LIKE` | `QueryException`: `Expected StateFieldPathExpression ... got '('` |
| `addSelect('(SELECT ...) AS HIDDEN x')`, sort by `x` | works, total correct |
| The same alias in the search | `QueryException`: `Expected '.' or '(', got 'x'` |
| `EXISTS(SELECT 1 ... AND LOWER(s.value) LIKE ...)` in `WHERE` | works, but `ListQuery` cannot build it |

Consequence (pitfalls):
- Use the join. Put integer field ids, never a user-entered key, into the alias.
- **A join without the `WITH` condition looks right in the total and loses rows.** Total stayed 14, but on PostgreSQL the page showed only 12 members, because the limit counts joined rows.
- Never `addSelect()` a scalar without `HIDDEN`: rows become arrays and `DataList` breaks.
- MariaDB allows 61 tables in one query. 60 joins worked; 61 joins gave `DriverException` 1116 `Too many tables`. PostgreSQL accepted 61. Join only fields with `in_list` and cap their number well below 60 (status and rank joins count too).
- **Showing the values:** reading `$member->values` for 25 rows ran 25 extra SELECTs. One query after the page is loaded replaces them all (1 SELECT, same 46 values): `SELECT m, v FROM Member m LEFT JOIN m.values v WHERE m IN (:rows)`. It fills the collections of the members already loaded. `ListQuery` has no hook for this today; without one, a page costs up to 25 small queries. `indexBy: 'field_id'` gives collections keyed by field id.

## E37 Numbers sort correctly only through an encoded sort key; ISO dates sort as they are

- Result: refuted for plain number text; confirmed for `Y-m-d` dates and the encoded key
- Checked on: 2026-12-20, versions above
- By: experiment
- Status: valid

How it was checked:

```php
// digits only, 22 characters: sign, 15 integer digits, 6 decimals; negative = nines' complement
function sortNumber(string $n): string {           // canonical input: "-5.25", dot, no grouping
    $neg = str_starts_with($n, '-');
    [$i, $f] = array_pad(explode('.', ltrim($n, '-'), 2), 2, '');
    $d = str_pad($i, 15, '0', STR_PAD_LEFT) . str_pad($f, 6, '0');
    if ($neg && trim($d, '0') === '') { $neg = false; }       // -0 is 0
    return $neg ? '0' . strtr($d, '0123456789', '9876543210') : '1' . $d;
}
```

Observed:
- Plain text on PostgreSQL: `0 -0.05 0.05 -10 10 100000 2.45 2.5 -5 -5.25 -5.5 9` (wrong, and MariaDB orders it differently again).
- Encoded on both: `-10 -5.5 -5.25 -5 -0.05 0 0.05 2.45 2.5 9 10 100000`.
- 606 numbers (600 random plus the edges up to ±999999999999999.999999) were compared with `bccomp`: 0 out of order on both databases.
- Dates stored as `Y-m-d` sorted correctly on both.
- `ORDER BY v.value + 0` works on MariaDB only; PostgreSQL: `42883 operator does not exist: text + integer`. `CAST` in DQL: `Expected known function, got 'CAST'`.

Consequence:
- **Keep two columns:** `value` (text, canonical, for display and search) and `sort_value` (string 190, nullable, for sorting). With only the encoded form, search breaks: searching `5` in it found 2.5, 2.45 and 0.05 but not -5, -5.25 or -5.5.
- A list column then has different expressions for search and sort, but `Column` has one `field` for both. Add an optional sort expression to `Column` (extends without breaking), or make only text and choice fields searchable.
- Use digits only in the key; signs and points are weighed differently by the two collations.
- Validate the range (at most 15 integer digits, 6 decimals). `str_pad` does not cut, so a longer number would sort wrongly without an error.
- Editing `value` must always rewrite `sort_value`; do both in one method of the entity.

## E38 Rows without a value: last on PostgreSQL, first on MariaDB; a `CASE` makes them equal

- Result: confirmed (they differ; DQL can fix it)
- Checked on: 2026-12-20, versions above
- By: experiment
- Status: valid

| Sort | PostgreSQL | MariaDB |
|---|---|---|
| ascending | NULL last | NULL first |
| descending | NULL first | NULL last |

The same holds for the nullable date column `left_on`.

What works, with identical order on both:

```php
// A: empty values always last, both directions (recommended)
$query->orderBy("CASE WHEN $field IS NULL THEN 1 ELSE 0 END")->addOrderBy($field, $direction)->addOrderBy('m.id');
// B: one expression, usable as Column::$field today: empty first ascending, last descending
"CASE WHEN v3.sortValue IS NULL THEN '' ELSE v3.sortValue END"
```

- A was tested with a text column, with `LOWER(...)` and with the date column `m.leftOn`. Paging stayed correct (25/25/10, 60 distinct).
- B also works inside `LOWER(...) LIKE`, so one column can be searched and sorted with it. It was tested on text only.

Consequence (pitfalls):
- Build A into `ListQuery` for every sort. It is one added line, needs no change in modules, and also fixes nullable columns of the core lists.
- `COALESCE` is not accepted in DQL `ORDER BY` or inside `LOWER()`: `Expected known function, got 'COALESCE'`. It works only as `addSelect("COALESCE(...) AS HIDDEN x")`.
- A with a `HIDDEN` alias (`CASE WHEN x IS NULL`) fails on PostgreSQL (`42703 column "sclr_3" does not exist`) and works on MariaDB. Use the field path.
- Without any change, passing `"CASE WHEN f IS NULL THEN 1 ELSE 0 END, f"` as `Column::$field` also sorts right, but only by accident of string concatenation, and that column cannot be searchable.

## E39 Umlauts: upper and lower case match alike on both databases, accents do not

- Result: refuted as assumed; confirmed with a folded column
- Checked on: 2026-12-20, versions above
- By: experiment
- Status: valid

How it was checked: 29 words (Müller, Muller, MÜLLER, Mueller, Österreich, Straße, Strasse, STRAẞE, René, "de Boer", Meyer-Z, ...) through `ListQuery` with `LOWER(v.value) LIKE :s ESCAPE '!'`.

| Search | PostgreSQL | MariaDB `ai_ci` |
|---|---|---|
| `müller`, `MÜLLER` | Müller MÜLLER müller | also Muller |
| `muller` | Muller | Müller Muller MÜLLER müller |
| `apfel` | Apfel apfel | also Äpfel |
| `oster` | nothing | Österreich |
| `ü` | 4 hits | 10 hits (every u) |
| `strasse` | Strasse | Strasse |
| `straße` | Straße STRAẞE | Straße STRAẞE |

- **Sorting:** both put ä with a, ö with o, ü with u and ß with ss.
- They differ in the order of spellings that differ only in accent or case: PostgreSQL has a fixed order (`apfel Apfel Äpfel`); MariaDB treats them as equal, so the id decides.
- They also differ on spaces and hyphens: PostgreSQL `Dean, de Boer, Deboer` and `Meyerb, Meyer-Z`; MariaDB `de Boer, Dean, Deboer` and `Meyer-Z, Meyerb`.
- **Equality differs too:** `WHERE m.lastName = 'muller'` finds nothing on PostgreSQL and four rows on MariaDB.

Two ways to make them alike, both tried:
1. **Folded column filled in PHP (recommended for members):** `Transliterator::create('Any-Latin; Latin-ASCII; Lower()')->transliterate($text)`, with the search term folded the same way.
   - All 7 searches tried then gave identical hits: `muller` and `müller` find both, `strasse` finds Straße.
   - For identical sorting, also strip everything except letters and digits from the sort key: `preg_replace('/[^a-z0-9]+/', '', $folded)`. 20 difficult names (O'Neil, Łukasz, Ødegaard, 1. FC, ...) then came out in the same order on both.
2. **MariaDB collation `utf8mb4_uca1400_as_ci`** (tried with `ALTER TABLE ... CONVERT TO`): all 14 searches tried then gave the same hits as PostgreSQL. Sorting still differs for spaces and hyphens, and `oster` finds nothing on either. It would mean changing `default_table_options` and migrating the existing tables.

Consequence:
- For custom text values, use the stripped folded text as `sort_value`. Accent-tolerant search needs a folded form with the spaces kept, plus folding in `ListQuery`, which today only applies `mb_strtolower` to the term.
- Simplest choice: accept the search difference, use the folded `sort_value`, and write tests that do not depend on it. Test data that passes on both must not contain pairs differing only in accent.
- On MariaDB, a unique index on a text column should treat `Müller` and `Muller` as the same (it follows from the equality result; not tried). Restrict `members__field.key` to `[a-z][a-z0-9_]*`.
- `mueller` finds neither `Müller` nor `Muller` on either database, also with folding.

## E40 Only `key` needs quoting, and only in the mapping; the contract test stays free of differences

- Result: confirmed
- Checked on: 2026-12-20, versions above
- By: experiment
- Status: valid

How it was checked: three tables, each with `key`, `options` (json), `position` and `value`:

| Mapping | Migration | Contract test | Insert, update, read on PostgreSQL | ... on MariaDB |
|---|---|---|---|---|
| ``#[ORM\Column(name: '`key`')]`` | `'key'` | no differences | works | works |
| ``#[ORM\Column(name: '`key`')]`` | ``'`key`'`` | no differences | works | works |
| `#[ORM\Column(name: 'key')]` | `'key'` | no differences | works | **`SyntaxErrorException` 1064 near `key, label, ...` on INSERT** |

Observed:
- `options`, `position`, `value`, `label`, `type`, `name`, and the tables `members__rank` and `members__status` need no quoting anywhere.
- `key` is a reserved word on MariaDB only. DBAL quotes it by itself in `CREATE TABLE`, so the migration passes unquoted. The ORM does not quote it.
- In DQL the property is used normally (`f.key`); a SELECT works even with the unquoted mapping.
- Deleting the version row and running the migration again on existing tables succeeded on both databases.

Consequence (pitfalls):
- Use ``#[ORM\Column(name: '`key`', length: 64)]`` in the entity and plain `'key'` in the migration. Naming the column differently (e.g. `name_key`) would avoid the topic.
- **The contract test does not catch the missing quotes.** Only a test that saves a field on MariaDB does.
- Code that builds SQL through DBAL (the backup) must quote column names.
- Every foreign-key column needs `#[ORM\Index(name: 'idx_members__...', columns: ['status_id'])]` with the name used in the migration. Without it the contract test fails with `RENAME INDEX idx_members__member_status TO IDX_6E87...`.
- Foreign-key names are not compared. A missing `ON DELETE CASCADE` in the migration is reported. **A missing `RESTRICT` is not reported.**

## E41 Deleting: values go with the member through the database; a status or rank in use raises the same exception class on both

- Result: confirmed
- Checked on: 2026-12-20, versions above
- By: experiment
- Status: valid

How it was checked:

```php
#[ORM\JoinColumn(name: 'member_id', nullable: false, onDelete: 'CASCADE')]   // FieldValue::$member
$this->ensureForeignKey($table, 'members__member', ['member_id'], ['id'], 'fk_members__field_value_member', ['onDelete' => 'CASCADE']);
```

Observed:
- `$em->remove($member); $em->flush()` without `cascade: ['remove']` took the values from 3 to 0 on both. `DELETE FROM Member m` in DQL also left 0 values.
- Deleting a status or rank in use throws `Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException` on both, through `flush()` and through a DQL `DELETE`. The row stays.

| Foreign key | PostgreSQL SQLSTATE | MariaDB |
|---|---|---|
| no `onDelete` | 23503 | 23000, code 1451 |
| `onDelete: 'RESTRICT'` | 23001 | 23000, code 1451 |

Consequence (pitfalls):
- Declare no `onDelete` for `status_id` and `rank_id`. `RESTRICT` gains nothing here, and the contract test does not guard it. Catch the exception class, never a SQLSTATE.
- After a failed `flush()` the entity manager is closed (`isOpen()` is false) on both, so the page cannot go on with it. Check with a `COUNT` of members first and show the message; keep the catch only for the race, followed by a redirect.
- Inside an outer transaction PostgreSQL rejects every further query (`25P02 current transaction is aborted`), while MariaDB goes on. This also applies to tests running under the DAMA rollback: a test that provokes the exception cannot query afterwards on PostgreSQL. Testing the check beforehand avoids it.
- If value entities are still loaded when their member is removed, changing one and flushing again throws `ORMInvalidArgumentException` (`new entity was found through the relationship FieldValue#member`). Do not reuse them; redirect or `clear()`.

## E42 An extension can register services only while an optional module runs

- Result: confirmed
- Checked on: 2026-12-20, PHP 8.5.14, Symfony 7.4, PostgreSQL 19, MariaDB 12.3
- By: experiment (example module with an optional part for `members`; PHPUnit and `APP_ENV=prod`)
- Status: valid

How it was checked: the manifest returns `optional(): ['members']`, `config/services.yaml` excludes `../src/Member/`, and the bundle adds

```php
public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
{
    parent::loadExtension($config, $container, $builder);
    if (in_array('members', (array) $builder->getParameter('vereinshafen.modules.enabled'), true)) {
        $container->import($this->getPath() . '/config/members.yaml');   // registers ../src/Member/, entity excluded
    }
}
```

Observed:
- The load order is corrected even if `modules.json` lists example before members. Listeners exist only while members runs.
- With members on, off and absent (folder moved away) the start check of example passes and `/example` and `/` answer 200. Switching members off and on leaves example on and the stored value intact.

Consequence (pitfalls):
- The entity stores a plain integer `member_id`: an association to `Member` fails the start check with members off or absent.
- No class in `src/` extends or implements a class of the optional module: that fails with members absent. Type hints, `use` lines and `X::class` are harmless.
- A broken optional part passes while members is off; switching members on then marks members faulty with the error of example. A test must switch both on.
- A member deleted while example is off leaves its row behind, because nobody receives `MemberDeleted`.
- In PHPUnit `autoload-dev` keeps the classes of members loadable: a test shows "off", never "absent".

## E43 A field added to the member form can be shown, stored and styled

- Result: confirmed, with a change to the form template
- Checked on: 2026-12-20, versions as E42, Playwright 1.66.1
- By: experiment (both databases)
- Status: valid

How it was checked:
- `MemberType::configureOptions`: default `'member_id' => null`, allowed types `null|int`; `MemberFormController` passes the id on edit and `null` on new. The form extension sets `data` of its unmapped field from it.
- A carrier service (`ResetInterface`) takes the value over from a `POST_SUBMIT` listener (only when `isValid()`, with the id or null); the `MemberSaved` listener takes it out once, if the id fits or was null.
- In `modules/members/templates/member/form.html.twig`, directly before `{{ form_rest(form) }}`:

```twig
{% do form.custom.setRendered() %}
{% set extra = form|filter(child => not child.rendered and 'hidden' not in child.vars.block_prefixes) %}
{% if extra|length %}
<twig:Core:Card title="{{ 'member.extra'|trans({}, 'members') }}"><div class="row g-3">
    {% for child in extra %}<div class="col-md-6"><twig:Core:FormRow :field="child" /></div>{% endfor %}
</div></twig:Core:Card>
{% endif %}
```

Observed: create (id exists only after saving), show again, change, clear and delete work; an invalid form stores nothing; `MemberService::create()` without a form leaves the value alone. Existing member, slot and module tests stay green.

Consequence (pitfalls):
- Without the template change `form_rest` prints the field unstyled below the last card. `form_rest` stays for the CSRF token; `form.custom.setRendered()` is needed when there are no custom fields.
- The `POST_SUBMIT` listener needs a negative priority (-10): at 10 an invalid form still reports `isValid()` true.
- The form has an empty block prefix: prefix the field with the module id (`example_remark`) and set its own `translation_domain`.
- Member and extra value are saved by two flushes; if the listener fails, the member is already saved.

## E44 A Live Component delivered by a module works in production

- Result: confirmed
- Checked on: 2026-12-20, ux-live-component and ux-turbo 3.9.1, stimulus-bundle 3.9.0, Symfony 7.4.27, Tabler 1.8.4, Playwright 1.66.1 (Chromium only), PostgreSQL 19
- By: experiment (throwaway module `mass_mail` in an exported copy, FrankenPHP with `APP_ENV=prod`, compiled assets and warmed cache)
- Status: valid

Observed: a class with `#[AsLiveComponent('MassMail:Compose', template: '@MassMail/compose.html.twig')]`, registered by the normal resource of the module's `services.yaml`, passes the start check and runs. No core change is needed.

Consequence (pitfalls):
- `/_components/<name>` is an address of its own: without `#[IsGranted(...)]` on the component class it answers 200 to everybody who is logged in and shows the recipients. With it render and action answer 403.
- The template needs exactly one root element with `{{ attributes }}`.

## E45 Compose form: named form with ComponentWithFormTrait, dialog inside, final send as a normal POST

- Result: confirmed; the empty form name and the final send as a Live action are refuted
- Checked on: 2026-12-20, versions as E44
- By: experiment (browser; answers of `/_components/**` held back 100 to 1200 ms)
- Status: valid

How it was checked:

```php
#[LiveAction] public function confirm(): void { $this->submitForm(); $this->dispatchBrowserEvent('mass-mail:confirm'); }
```
```twig
<div {{ attributes.defaults({'data-controller': 'mass-mail--compose', 'data-action': 'mass-mail:confirm->mass-mail--compose#openDialog hidden.bs.modal->mass-mail--compose#refocus'}) }}>
  {# in the form, its FIRST submit button #}
  <twig:Core:Button type="submit" data-mass-mail--compose-target="opener" data-action="live#action:prevent" data-live-action-param="confirm">Senden</twig:Core:Button>
  <button type="button" hidden data-mass-mail--compose-target="trigger" data-bs-toggle="modal" data-bs-target="#confirm-send"></button>
  {# after </form>, inside the root: the modal, whose button posts the form #}
  <twig:Core:Button type="submit" form="mailing-form">Jetzt senden</twig:Core:Button>
```
```js
openDialog() { this.triggerTarget.click(); }   refocus() { this.openerTarget.focus(); }
```

Observed:
- Named form: radio, checkbox groups, preview, field errors, quick clicks and late answers all end in the right state. Text typed during a late answer and the cursor survive; nothing like `data-live-ignore` is needed.
- The dialog inside the component shows the current subject and number while open; no damage by re-renders.
- Final send as POST with 303: single, double and late second clicks send once (Turbo disables the button); no backdrop is left, Back shows a clean form; a 422 shows the page with errors and the component stays live.

Consequence (pitfalls):
- Empty form name (`getBlockPrefix(): ''`): every input throws `Invalid model name` in the browser, while `submitForm(['' => ...])` in PHPUnit is green. The compose form deviates from the project's habit.
- Final send as Live action: a second click during a late answer sent twice, and Back showed a page stuck behind the backdrop.
- "Senden" has to be the first submit button, or Enter submits past the dialog. Without `refocus` the focus falls to `<body>`.
- A module cannot import Tabler's `Modal`; clicking a hidden `data-bs-toggle` button works. `Core:ConfirmDialog` brings its own form and token and does not fit as it is.
- `Core:FormRow` does not fit radio and checkbox groups: render them by hand with `group.vars.errors`, and `setRendered()` before `form_rest`.
- "At least one status" applies only for `who == selection` (a `Callback`); an unconditional `Count` blocked "all".
- Ids in `$this->formValues` are strings. With plain LiveProps integers cannot be unticked.
- A 422 of a Live request shows up as a console error; a test must not fail on it.
- Only Turbo prevents two POSTs from creating two mailings: the server needs its own guard (one record, conditional `draft -> sending`).

## E46 A Stimulus controller of a module loads and inserts at the cursor

- Result: confirmed
- Checked on: 2026-12-20, versions as E44
- By: experiment
- Status: valid

Observed: `modules/mass_mail/assets/controllers/mass-mail/placeholder_controller.js` becomes `mass-mail--placeholder`; after switching the module on in the interface the import map changes, Turbo reloads the page and the controller works.

```js
const field = this.element.querySelector('textarea');
field.setRangeText(params.text, field.selectionStart, field.selectionEnd, 'end');
field.dispatchEvent(new Event('change', { bubbles: true }));
field.focus();
```

Consequence (pitfalls):
- The event has to be `change`: the form model is `on(change)|*`. With `input` the text stays on screen but the component sends the old text; without an event it is lost.
- The sub-folder gives the prefix; without it the bare name can collide with another module.
- A field never focused has its cursor at the start.

## E47 InteractsWithLiveComponents drives a module component with the logged-in client

- Result: confirmed
- Checked on: 2026-12-20, versions as E44, PHPUnit 13.5.4
- By: experiment
- Status: valid

```php
$c = $this->createLiveComponent('MassMail:Compose', [], $this->client);
$this->client->catchExceptions(true);          // AFTER createLiveComponent, which switches it off
$c->set('mailing.status', [$a, $b]);           // a checkbox group as a whole
$c->call('confirm');                           // 422 when invalid
$this->assertComponentDispatchBrowserEvent($c, 'mass-mail:confirm');
```

Consequence (pitfalls):
- `submitForm()` sends arrays index by index: an empty array is dropped, a shorter one keeps old ticks. Use `set()`.
- Final send: the ordinary client; `selectButton('Jetzt senden')->form()` works. For a selection POST the array directly with `_token => 'csrf-token'` and `HTTP_ORIGIN: http://localhost`.
- A missing right: take the props as administrator, then POST to `/_components/<name>` as another user with `X-Requested-With: XMLHttpRequest`.

## E48 Recipients refer to members with SET NULL; a deleted member is cleared by `member_id IS NULL`

- Result: confirmed; finding the rows by the id of the deleted member is refuted
- Checked on: 2026-12-20, PHP 8.5.14, FrankenPHP 1.14.2, Symfony 7.4, DBAL 4.6, PostgreSQL 19.0, MariaDB 12.3.4, Mailpit v1.35
- By: experiment (throwaway module `mass_mail` in an exported copy, `APP_ENV=prod`)
- Status: valid

```php
#[ORM\ManyToOne] #[ORM\JoinColumn(name: 'member_id', nullable: true, onDelete: 'SET NULL')]
$this->ensureForeignKey($t, 'members__member', ['member_id'], ['id'], 'fk_mass_mail__recipient_member', ['onDelete' => 'SET NULL']);
// DQL, idempotent:
UPDATE Recipient r SET r.name = NULL, r.email = NULL WHERE r.member IS NULL AND (r.name IS NOT NULL OR r.email IS NOT NULL)
```

Observed:
- The migration passes the owner guard. The unique key `(mailing_id, member_id)` accepts several NULLs and refuses a second row of the same member, on both databases. A missing `onDelete` in the migration is reported by the contract test.
- `MemberDeleted` comes after the delete: `WHERE r.member = :id` finds 0 rows, the update above clears them. Deleted while the module was off: `member_id` is NULL, name and address stay until the update runs.

Consequence (pitfalls):
- `SchemaContractTestCase` installs only the module itself and fails for one that requires another; it has to install and migrate the required modules first.
- Clear from the `MemberDeleted` listener and from a scheduled task, because switching a module on has no hook. Never create a recipient row without a member.
- `core__mail_message` keeps address, subject and text after the member is deleted, and a queued mail is still sent.

## E49 1000 recipients are queued in one request and one transaction; a conditional update lets one send through

- Result: confirmed
- Checked on: 2026-12-20, versions as E48
- By: experiment (HTTP through FrankenPHP, memory_limit 128M, max_execution_time 30)
- Status: valid

```php
return $em->getConnection()->transactional(function () use ($id) {
    if (0 === $em->createQuery("UPDATE Mailing m SET m.state='sending' WHERE m.id=:id AND m.state='draft'")->execute(['id' => $id])) {
        return false;                       // has to be the FIRST statement
    }
    // select the members as arrays, persist all recipients, flush(), then MailService::send(..., 'mass_mail:' . $r->id), flush()
});
```

| Members | PostgreSQL | MariaDB | Peak memory |
|---|---|---|---|
| 500 | 1.9 s | 1.3 s | 6 MB |
| 1000 | 3.7 to 4.0 s | 2.6 to 2.7 s | 8 MB |
| 3000 | 11.3 s | 7.9 s | 20 MB |

Observed: an exception halfway and a request cut off at 30 s left nothing behind. Of two parallel sends exactly one queued, the other got `false` after waiting.

Consequence (pitfalls):
- With a SELECT in the transaction before the update, the loser on MariaDB gets a `DeadlockException` (1020) instead of 0 rows. Load and check the mailing before the transaction.
- pdo_mysql counts only rows whose values really changed: an update with unchanged values reports 0 on MariaDB. Decide by the count only when the statement always changes a value (the state); otherwise lock the row first (seen in plan 06-08).
- After an exception in `flush()` the entity manager is closed: redirect.
- The limit of 30 s is reached at roughly 7000 recipients (extrapolated).

## E50 One cron run sends about 855 mails, with `tcp_nodelay` all of 1000

- Result: refuted for 1000 mails with the core of phase 04, confirmed with one more line
- Checked on: 2026-12-20, versions as E48
- By: experiment (990 and 5940 queued mails to Mailpit, listener on `MailStateChanged`)
- Status: valid

`$stream->setStreamOptions(['socket' => ['tcp_nodelay' => true]]);` in `SmtpTransportFactory`, inside the existing `SocketStream` check.

Observed:
- Without it 855 mails in 50 s, the rest in the next run; with it 990 in 13.4 to 13.8 s, 3469 to 3776 in one run. An SMTP delivery takes 2.5 ms instead of 45 ms.
- Memory stays at 14 to 16 MB. No duplicates, also after `kill -9` during a run.

Consequence (pitfalls):
- Not tested with TLS (`SocketStream` adds its TLS options in addition, read in the source). A real server adds its own time per mail.
- Mailpit keeps 500 messages by default; `MP_MAX_MESSAGES: "0"` before counting more.

## E51 Recipient states need an alignment with the outbox besides the event

- Result: events alone refuted, alignment in DQL confirmed
- Checked on: 2026-12-20, versions as E48
- By: experiment
- Status: valid

```php
// for sent, failed, queued
UPDATE Recipient r SET r.state = :s
WHERE r.state <> :s AND r.mailMessageId IN (SELECT m.id FROM Vereinshafen\Core\Mail\MailMessage m WHERE m.state = :s)
UPDATE Mailing m SET m.state = 'done'
WHERE m.state = 'sending' AND NOT EXISTS (SELECT q.id FROM Recipient q WHERE q.mailing = m.id AND q.state = 'queued')
```

Observed: mails sent while `mass_mail` was off left all recipients `queued`; the alignment corrected 990 in about 50 ms and changed 0 rows in a second run. After `retryFailed()` the recipients go back to `queued` through the events, the mailing stays `done`.

Consequence (pitfalls):
- Keep the listener and run the alignment in a scheduled task; index `mail_message_id`.
- A process killed during a delivery leaves the outbox row `sending` without an event: the recipient stays `queued` and the mailing never ends unless a stuck mail (over 10 minutes) counts as failed.

## E52 SMTP outcomes: a reply code tells refused from not handed over; only the moment of the final dot tells unclear

- Result: confirmed with a condition: the exception alone does not separate "not handed over" from "unclear"; the transport has to note that it wrote the end of the data
- Checked on: 2026-12-20, symfony/mailer v7.4.27, PHP 8.5.14 (image `vereinshafen-tools-php`), a scripted fake SMTP server in PHP, timeout 2 s
- By: experiment
- Status: valid

```php
final class TrackingTransport extends EsmtpTransport {          // EsmtpTransport and executeCommand() are not final
    public bool $dataEnded = false;
    public function send(RawMessage $m, ?Envelope $e = null): ?SentMessage { $this->dataEnded = false; return parent::send($m, $e); }
    public function executeCommand(string $command, array $codes): string {
        if ($command === "\r\n.\r\n") { $this->dataEnded = true; }     // SmtpTransport::doSend() ends the data with this command
        return parent::executeCommand($command, $codes);
    }
}
// classify: code >= 500 refused; 400..499 refused for now (safe to retry); code 0 and !dataEnded not handed over; code 0 and dataEnded unclear
```

| Server behaviour | Exception, code | dataEnded |
|---|---|---|
| 550 on RCPT / 554 after the dot | `UnexpectedResponseException` 550 / 554 | no / yes |
| 451 on RCPT / 452 after the dot / 421 greeting | `UnexpectedResponseException` 451 / 452 / 421 | no / yes / no |
| 535 on AUTH | `TransportException` 535 (not Unexpected...: `handleAuth` rethrows with the code) | no |
| no listener, closed or silent at greeting, closed after MAIL, closed during DATA | `TransportException` 0 (`Connection could not be established`, `closed unexpectedly`, `timed out`, `Unable to write bytes on the wire`) | no |
| closed or silent after the dot | `TransportException` 0 (`closed unexpectedly` / `timed out`) | yes |

Consequence (pitfalls):
- Decide by `getCode()` of any `TransportExceptionInterface`, not by class: an authentication failure is a plain `TransportException` with 535. An exception that is no `TransportExceptionInterface` (for example `InvalidArgumentException` for a non-ASCII local part) is a refusal, never retried.
- A 4xx reply (greylisting, 421, 452) is a refusal for now; retrying it cannot duplicate the mail, because the server answered.
- Unclear is conservative: the kernel buffers writes, so a server that closes during DATA can surface only at the dot and is then reported unclear. That loses a retry, never duplicates.
- A timeout costs twice the timeout: after the failure `send()` calls `stop()`, whose `QUIT` waits again (4.0 s with 2 s). The project's 5 s timeout applies to the final reply too; servers that scan content may answer later (RFC 5321 allows 10 minutes), and every such mail becomes unclear. A longer timeout (about 30 s) trades that against slower failure on a dead server.
- A retry puts the row back with a conditional update (`state = 'sending'` to `'queued'`, attempts below 3) and dispatches `SendMail` with a `DelayStamp` (E54); the claim keeps a second delivery out.

## E53 `verify_peer` off through the stream options reaches a self-signed server with STARTTLS and with implicit TLS

- Result: confirmed
- Checked on: 2026-12-20, symfony/mailer v7.4.27, PHP 8.5.14, Mailpit v1.35 with `MP_SMTP_TLS_CERT=sans:<host>`, `MP_SMTP_TLS_KEY=sans:<host>` and `MP_SMTP_REQUIRE_STARTTLS=true` or `MP_SMTP_REQUIRE_TLS=true`
- By: experiment (transport built as `SmtpTransportFactory` does)
- Status: valid

```php
$options = ['socket' => ['tcp_nodelay' => true]];
if (!$verify) { $options['ssl'] = ['verify_peer' => false, 'verify_peer_name' => false]; }
$stream->setStreamOptions($options);   // inside the existing SocketStream check
```

Observed: with the check on, STARTTLS fails with `TransportException` 0 `Unable to connect with STARTTLS: stream_socket_enable_crypto(): ... certificate verify failed`, implicit TLS with `Connection could not be established with host "ssl://...": ... certificate verify failed`; with it off both mails arrived.

Consequence (pitfalls):
- `setStreamOptions()` replaces every earlier option: set `tcp_nodelay` (E50) and `ssl` in one call. `SocketStream::initialize()` builds one context that `startTLS()` reuses, so one setting covers both modes.
- The DSN option `verify_peer` is not usable: the project builds `EsmtpTransport` directly, not through `EsmtpTransportFactory`.
- A certificate failure has code 0 and counts as "not handed over" (E52): it is tried three times, then failed.

## E54 A sending limit holds with a `DelayStamp` on redispatch; waiting mails stay `queued` and block nothing

- Result: confirmed
- Checked on: 2026-12-20, symfony/messenger and doctrine-messenger v7.4.24/27, DBAL 4.6, SQLite (the `available_at` filter is the same SQL on every platform)
- By: experiment (Worker that stops when idle, started every second; limit 3 per 4 s; 8 mails and one other message)
- Status: valid

```php
// in SendMailHandler, before MailSender claims the row
if ($sentInPeriod >= $limit) {
    $bus->dispatch(new SendMail($id), [new DelayStamp(($periodEnd - time()) * 1000)]);
    return;                                   // the row stays queued, attempts unchanged
}
```

Observed: mails 1-3 and the other message at 0 s, 4-6 at 5 s, 7-8 at 9 s; 15 handler calls for 8 mails (each waiting mail is moved once per period); the idle worker stops at once.

Consequence (pitfalls):
- `Connection::get()` takes only rows with `available_at <= now`, ordered by `available_at`: delayed rows neither block other messages nor wake the worker; `CronRunner` stops on idle.
- `available_at` has second precision and is rounded up: a mail leaves up to a second plus one cron interval after the period starts.
- Messenger's own retry (`RecoverableMessageHandlingException`) does not fit: it counts towards `max_retries` and ends in the failure transport.
- Count the mails of the period in the database (one worker holds the cron lock, but the test mail is sent in the request). Counting `claimed_at` in `core__mail_message` misses rows deleted by `forget`/`forgetAddress`; a counter per period is exact. Decide whether the test mail counts.
- If the process dies between the redispatch and the acknowledgement, the old message comes back after `redeliver_timeout`; the claim makes the duplicate a no-op.

## E55 One attachment for hundreds of recipients: memory stays flat; `FileStorage` does not exist yet

- Result: confirmed for memory; refuted that the core already has `FileStorage`
- Checked on: 2026-12-20, symfony/mailer and mime v7.4.27, PHP 8.5.14, memory_limit 128M, fake SMTP sink on loopback
- By: experiment and reading `src/`
- Status: valid

```php
$email->addPart(new DataPart(new File($path), 'Protokoll.pdf', 'application/pdf'));   // or new DataPart(fopen($path, 'r'), ...)
```

| Mails | Attachment | Time | Peak memory |
|---|---|---|---|
| 200 (File) | 5 MB | 15.0 s | 9 MB after 1, 10 and 200 mails |
| 200 (stream) | 5 MB | 15.6 s | 8 MB after 1, 10 and 200 mails |
| 20 (File) | 20 MB | 3.5 s | 24 MB |

Consequence (pitfalls):
- Memory grows with the size of one attachment, not with the number of recipients; `RawMessage` spools a generated message to `php://temp`. A fresh `Email` and a fresh stream from `FileStorage::open()` per mail; close the stream.
- Traffic does: 300 recipients x 5 MB is 1.5 GB of upload, and base64 adds a third (20 MB becomes 27 MB, over many servers' size limit). Limit the total size of the attachments of a mass mail.
- About 75 ms per 5 MB mail on loopback; with a real server a cron run sends far fewer, the rest follows in later runs.
- No `FileStorage` class or `core__file` table is in `src/` or the migrations; it was planned with the receipts (FIN-08, phase 08), which now comes after phase 13. Phase 13 has to build it.

## E56 Core modules: the folder name sits in a few places; "always on" needs the module state to be forced, not read

- Result: confirmed with conditions
- Checked on: 2026-12-20, the source on branch `wcc/milestone-1` after phase 06
- By: reading the source
- Status: valid

The folder name: `Kernel::deliveredDir()` (`src/Kernel.php:134`, `/modules`), `composer.json` `autoload-dev` (lines 60-62), `.dockerignore` (`modules/example`), `phpstan.dist.neon` `paths`, `tests/Support/ModuleTestCase.php:241` (`folder()` looks in `/modules/`), `e2e/run.sh:63` (`cp -R modules/example`). `FolderModuleSource` keys unused folders as `basename(dir)/name`, so stored keys become `core-modules/<name>`. `TestKernel::deliveredDir()` uses `<data dir>/delivered`.

Switching assumed everywhere:
- Every running module comes from an entry in `modules.json` (`Kernel::effectiveState()`, `registerLoaders()`, `cacheDirFor()`, `ModuleSet::of()`, `ModuleManager::running()`); the intake registers a new delivered module "switched off" (`ModuleIntake.php:177`).
- Safe mode and the bare kernel of the module commands switch every entry off (`Kernel.php:74`, `:245`); `ModuleUpdater::check()` bisects a failing set by switching modules off and marking them faulty, and the intake can reject a delivered folder whose description fails.
- Tests install `members` and `mass_mail` as copied modules in `<data dir>/modules` and switch them (`MembersTestCase::modules()`, `install(on: ['members'], off: ['mass_mail'])` in `MailingTrackerTest.php:90` and `DeletedMemberMailsTest.php:41`, cases "while the module was off"); e2e `members.spec.ts:16` and `mass_mail.spec.ts:38-40` call `ensureSwitchedOn`, which fails when the module is not listed.

Consequence:
- Make "core" a property of the package (`InstalledModule::$delivered` from `core-modules/`) and force it in one place: `effectiveState()` adds or switches on every delivered entry, also in safe mode and when `modules.json` lacks it; the entrypoint's `vereinshafen:update` registers and migrates it. `requires()` checks then work unchanged.
- A core module that fails the check or the description cannot be switched off: the update reports that the application does not start (the bisection starts from the core modules), and a rejected core folder is an error, not a note.
- Tests: `ModuleTestCase` installs core modules into `<data dir>/delivered`; the "module was off" cases and the e2e switching are removed (`Adjusts:`).

## E57 `number_value` as Doctrine `decimal(21, 6)` sorts numerically on both databases

- Result: confirmed with a condition: `decimal` is not in the portable types of ARCHITECTURE.md yet
- Checked on: 2026-12-20, DBAL 4.6, PHP 8.5.14, `postgres:19`, `mariadb:12.3`
- By: experiment
- Status: valid

```php
$table->addColumn('number_value', Types::DECIMAL, ['precision' => 21, 'scale' => 6, 'notnull' => false]);
// ORM: #[ORM\Column(type: 'decimal', precision: 21, scale: 6, nullable: true)] ?string
```

Observed:
- DDL on both: `NUMERIC(21, 6) DEFAULT NULL`.
- Ascending on both: `-999999999999999.999999 -10.000000 -5.500000 -5.250000 -5.000000 -0.050000 0.000000 0.000001 0.050000 2.450000 2.500000 9.000000 10.000000 100000.000000 999999999999999.999999`; NULL last on PostgreSQL, first on MariaDB (E38). 600 random values: 0 out of order on both (`bccomp`).
- PHP gets a string padded to six decimals (`9.000000`) on both.
- 16 integer digits: `DriverException` SQLSTATE 22003 on both; 7 decimals: rounded silently (`1.1234567` to `1.123457`) on both.

Consequence (pitfalls):
- Add `decimal` (precision 21, scale 6, PHP string) to the portable types; it replaces the encoded `sort_value` of E37.
- Keep `value` for display and search; the padded `number_value` is for sorting only. `Listing\Column` has one `field` for search and sort, so a number column needs an optional sort expression (E37).
- Validate the range (DECISIONS.md "The range of number fields") before saving; the database rounds extra decimals without an error. Rewrite `number_value` whenever `value` of a number field changes, and fill it when a field's type becomes number.

## E58 A module in a repository of its own is tested inside a checkout of the application; the application needs a version of its own

- Result: confirmed with conditions
- Checked on: 2026-12-20, branch `wcc/milestone-1` at 0046eef, PHP 8.5.14, PHPUnit 13.5.4, PHPStan 2, composer/semver 3.6.2, `postgres:19`, Docker 29.10.2 on WSL2
- By: experiment and reading the source
- Status: valid

Setup: a clone of the application with `modules/example`, `tests/Example` and the `autoload-dev` entry `Vereinshafen\Example\` removed; a separate git repository with the module files plus `tests/` (the three tests of `tests/Example`, namespace changed to `Vereinshafen\Example\Tests`); the "CI step" copies that repository (`.git` included) to `modules/example` of the clone and runs the tools container of the clone (`APP_SECRET` needs at least 16 characters, `DATABASE_URL` of the `db` service, an empty `.env`).

```sh
cp -R example-repo app/modules/example
bin/phpunit modules/example/tests                      # OK (4 tests, 127 assertions)
vendor/bin/php-cs-fixer check --diff modules/example   # 0 of 24 files to fix
vendor/bin/phpstan analyse --memory-limit=1G modules/example   # 3 errors without autoload
vendor/bin/phpstan analyse --memory-limit=1G --autoload-file=modules/example-autoload.php modules/example   # No errors
```

`example-autoload.php`: `require vendor/autoload.php`, then `ModuleAutoloader::register(InstalledModule::fromFolder($dir))` for every `modules/*/composer.json`.

Observed:
- PHPUnit needs no `autoload-dev` entry for the module: `ModuleTestCase::entry()` registers the module's PSR-4 through `ModuleAutoloader`, and PHPUnit loads test files by path. `ModuleTestCase::folder()` finds a module only in `tests/Fixtures/modules/` or `modules/` of the application.
- PHPStan without the module's namespace autoloaded reports `property.onlyWritten` / `property.unusedType` on the entities `Note` and `Remark` (phpstan-doctrine sees no entity); with `--autoload-file` as above: no errors.
- `InstalledModule::reference()` and `fingerprint()` are the same with and without `.git` in the folder, and writing into `.git` changes neither (Symfony Finder ignores VCS folders by default; `ignoreDotFiles(false)` does not change that). A `tests/` folder is part of the reference (removing it changed the hash); its PHP files are touched at intake and never loaded (only `autoload.psr-4` is read).
- Version of the application: `InstalledVersions::getRootPackage()['pretty_version']` is `1.0.0+no-version-set` in the tools container (no tag; `.dockerignore` drops `.git`, so the image build is the same). `COMPOSER_ROOT_VERSION=0.1.0 composer install --no-scripts` sets it to `0.1.0`; `composer dump-autoload` alone does not change it; a tag on HEAD gave `dev-main`, not the tag. A `version` field in `composer.json` makes `composer validate --strict` fail (warning "The version field is present", exit 2).
- `Composer\Semver\Semver::satisfies()`: `^0.1` accepts `0.1.0`, `v0.1.0`, `0.1.0-dev`, `0.1.5`; refuses `1.0.0+no-version-set`, `0.2.0-dev`, `dev-main`. An invalid constraint throws `UnexpectedValueException`. composer/semver is installed as a production dependency only through `symfony/asset-mapper` (and php-cs-fixer).

Consequence (pitfalls):
- A module repository's CI checks out the application at a tag or branch, copies itself into `modules/<id>` (after phase 12 into a folder `ModuleTestCase` searches that is not the delivered folder), runs `composer install`, and calls the application's PHPUnit, CS fixer and PHPStan on that folder; PHPStan needs a bootstrap that registers the copied modules' autoload.
- The application needs a version source it controls (a constant or file set by the release, e.g. `0.1.0-dev` until `v0.1.0`), not Composer's guess; require `composer/semver` directly if MOD-15 uses it.
- The fixture modules in `tests/Fixtures/modules` extend `Vereinshafen\Core\Tests\Support\FixtureModule`, which is not in the image; a module copied into the running image by an end-to-end test must implement `ModuleInterface` itself.
- A module's release archive must not contain a `vendor/` built with dev packages: `ModuleAutoloader::registerLibraries()` requires the `autoload_files` of every package the application lacks at every start.

## E59 A `DataPart` from a stream keeps every file name; a MIME type without a slash throws, `message/rfc822` breaks the file

- Result: confirmed with a condition (the stored MIME type has to be checked)
- Checked on: 2026-12-20 with symfony/mailer and mime 7.4.27, PHP 8.5.14, Mailpit 1.35
- By: experiment; mails read back through the Mailpit API and with Python's `email`
- Status: valid

How it was checked: `$email->addPart(new DataPart($stream, $name, $mimeType))` with 3000 random bytes in `php://temp`.

Observed:
- Names with umlauts (also decomposed), blanks, quotes, backslash, emoji, 200 characters arrive identical (`filename*=utf-8''...`, quotes as `\"`). No name throws: invalid UTF-8 becomes `?`, CR/LF and NUL are encoded (no header injection), path parts (`../../x`) are passed on unchanged, an empty name makes Mailpit list no attachment.
- Types: `''` or `pdf` (no slash) throws a `TypeError` in the constructor; `null` gives `application/octet-stream`; a parameter in the type passes through; `message/rfc822` and `multipart/*` are misread by mail readers.

Consequence:
- At upload reduce the name to its base name (after `/` and `\`), remove control characters, require valid UTF-8 and a non-empty name.
- Pass the stored type only if it matches `~^[a-z0-9][a-z0-9.+-]*/[a-z0-9][a-z0-9.+-]*$~iD` and does not start with `message/` or `multipart/`; otherwise `application/octet-stream` (an uploaded `.eml` is detected as `message/rfc822`).

## E60 A missing file throws only after `DATA`; a closed stream breaks the next mail, a truncated file is sent empty

- Result: refuted that the exception comes before any SMTP command; confirmed that it is no `TransportExceptionInterface`, so the rule of E52 never retries it
- Checked on: 2026-12-20, versions as E59, scripted fake SMTP server with its dialogue logged, `TrackingTransport` of E52, timeout 2 s
- By: experiment
- Status: valid

Observed (the mail is rendered lazily while it is written):
- `new File($path)` missing: `InvalidArgumentException` after `DATA`; next mail clean. Unreadable or a directory: thrown in the constructor. `fopen()` gave `false`: `TypeError` in the constructor.
- Stream closed before `send()`: `TypeError` after `DATA`, the transport stays inside `DATA` (`SmtpTransport::doSend()` closes only for `\Exception`) and the NEXT mail fails with a timeout.
- File truncated after `fopen`, or the stream of a directory: no exception, sent with an empty attachment. File deleted after `fopen`: sent completely.
- A write-only stream loops forever in `bodyToIterable()`.

Consequence: open and check every attachment before `transport->send()`:

```php
$h = is_file($path) ? @fopen($path, 'rb') : false;
if ($h === false || fstat($h)['size'] !== $storedSize) { if ($h) { fclose($h); } throw new FileUnavailableException(); }
```

- Pass the opened stream, not `File($path)`; close it in a `finally` after `send()`, never before. `core__file` has to store the size.
- Any other `Throwable` from `send()` than a `TransportExceptionInterface`: mark the mail failed, never retry, and discard the transport (`MailSender::$transport = null`). The exception text holds the server path: store a translated reason instead.

## E61 One reused transport sends the next mail cleanly after a refused or broken-off mail with an attachment

- Result: confirmed for all failures of the server (the exception is the closed stream of E60)
- Checked on: 2026-12-20, setup as E60, attachments of 5 KB and 5 MB; refusal of RCPT also against Mailpit (`MP_SMTP_ALLOWED_RECIPIENTS`). Not covered: TLS, `SMTPUTF8`
- By: experiment: good mail, bad mail, good mail on one transport
- Status: valid

Observed:
- 550 on RCPT, 554 on DATA, 552 or 554 after the dot: that code, next mail on the same connection after `RSET`.
- Connection closed, 421 or 552 and close during DATA, server stops reading, silent after the dot: new connection, next mail intact. With 5 MB the code of a 421/552 followed by a close is lost (code 0, "Unable to write bytes on the wire", `dataEnded` false).

Consequence (pitfalls):
- Keep the one transport without reset code. Decide by `getCode()`, never by class: `UnexpectedResponseException` can have code 0.
- A server that refuses a large mail inside DATA and closes is tried three times, then failed: harmless, another reason for a size limit (E55). A stalled server costs up to three times the timeout per mail.
- After a failure the transport pings with `NOOP`: a fake server in tests has to answer `NOOP` and `RSET`.

Common setup of E62 to E67: 2026-12-20, the installation image built with
`docker build --target app` at `e7bb38b` (FrankenPHP 1.14.2, PHP 8.5.14 ZTS,
Caddy 2.11.9, symfony 7.4.27, `APP_ENV=prod`, www-data) with test routes, a
Live Component and a Stimulus controller on top; clients curl and Chromium
(`playwright:v1.66.1-noble`). By experiment.

## E62 The installation image runs on PHP defaults; a file in `conf.d` raises the limits for web and cron

- Result: confirmed
- Checked on: 2026-12-20
- Status: valid

Observed: no php.ini is loaded (`upload_max_filesize` 2M, `post_max_size` 8M, `max_file_uploads` 20, `max_execution_time` 30, `max_input_time` -1). `/usr/local/etc/php/conf.d/zz-vereinshafen.ini` applies to web and CLI; `php_ini` in `FRANKENPHP_CONFIG` only to the web. FrankenPHP and the shipped Caddyfile have no body limit (600 MB arrived).

Consequence: one ini file, copied in the Dockerfile before `USER www-data`; tested together:

```ini
upload_max_filesize = 25M
post_max_size = 30M
max_input_time = 300
display_errors = Off
log_errors = On
```

`post_max_size` counts all files of a request plus the fields. An installation without Docker needs the same values (operation guide), a reverse proxy may have a body limit of its own.

## E63 Over `post_max_size` PHP prints a warning before the page; uploads and downloads end after 30 s of real time

- Result: confirmed; the image of phase 12 is affected
- Checked on: 2026-12-20
- Status: valid

Observed:
- `curl -F f[]=@9MB`: the body starts with `<b>Warning</b>: PHP Request Startup...`, the status is forced to 200, a redirect is lost. Same with more than 20 files. Without php.ini `display_errors` is 1 at startup (`ini_get()` in the application misleads). `display_errors = Off` or `display_startup_errors = Off` removes it.
- The image has Zend Max Execution Timers, which count waiting: a 43 s upload gives HTTP 500 with an empty body; a 400 MB download is cut after 32 s (`curl --limit-rate`). `max_input_time = 300` and `set_time_limit(0)` first in the download callback cure both.

Consequence: the ini of E62 and `set_time_limit(0)` in the callback. Run the module trial tests after the change: `ModuleProcess` shows the error output of a PHP child process.

## E64 What arrives in an ordinary multipart form, and which German message appears

- Result: confirmed; Symfony brings German messages for both cases
- Checked on: 2026-12-20
- Status: valid
- Note: the answer to a request over `post_max_size` arrives in `curl` and Chromium only, see E99.

Observed (`FileType`, `multiple`, `All([new File()])`):
- One file over `upload_max_filesize`: fields and other files arrive, this one has `getError() = 1` and an empty path; 422 with the message at the field.
- Request over `post_max_size`: `$_POST` and `$_FILES` empty; `handleRequest()` recognises it (also without CSRF token); 422 with a form error, all text inputs empty.
- 21 files: the 21st is dropped silently.

Consequence: a Symfony form of its own with `handleRequest()`, 422 when invalid, `form.vars.errors` printed (`Core:FormRow` shows field errors only), the upload separate from subject and text, a maximum number of files below 20. `UploadedFile::getErrorMessage()` is English: do not show it.

## E65 The effective limit is `UploadedFile::getMaxFilesize()`

- Result: confirmed
- Checked on: 2026-12-20
- Status: valid

Observed: the smaller of the two settings in bytes, 0 counts as no limit; `1G / -1` gives -1 (treat a value below 1 as unlimited). `ServerParams::getPostMaxSize()` gives the request limit or null.

Consequence: limit per file = `min(limit of the application, getMaxFilesize())`, shown as a hint at the field. `ini_set()` cannot change it at runtime: a test injects the limit or uses `php -d`. The CLI may have other values than the web.

## E66 Files move to the data volume as www-data and `cron` reads them; the MIME type comes from the content

- Result: confirmed
- Checked on: 2026-12-20
- Status: valid

Observed: `$file->move('<data dir>/files/<owner>', bin2hex(random_bytes(16)))` creates folder (0755) and file (0644), also across file systems; `cron` reads them. `MimeTypes::getDefault()->guessMimeType($path)` works (`fileinfo` loaded): PDF, PNG, SVG, ODT, XLSX correct, a hand-made DOCX `application/zip`, CSV `text/plain`, HTML named `.pdf` `text/html`, empty file `application/x-empty`.

Consequence: `symfony/mime` and `ext-fileinfo` belong into `require` (mime comes only through the mailer). Never use `getClientMimeType()`; never allow or refuse Office files by type alone. Browsers send `"` in a name as `%22`.

## E67 A `StreamedResponse` works in classic mode; names with umlauts need a fallback name

- Result: confirmed
- Checked on: 2026-12-20
- Status: valid

Observed: parts arrive as sent, 400 MB with 2 MB peak memory, `Content-Length` kept. `HeaderUtils::makeDisposition()` without a fallback gives HTTP 500 for umlauts or `%`; `/` or `\` in the name gives 500 even with one.

```php
$clean = str_replace(['/', '\\'], '_', $name);
$fallback = preg_replace('~[^\x20-\x7e]|[%/\\\\]~u', '_', $clean);
return new StreamedResponse(static function () use ($stream) {
    set_time_limit(0);
    while (!feof($stream)) { echo fread($stream, 65536); flush(); }
    fclose($stream);
}, 200, ['Content-Type' => $mimeType, 'Content-Length' => (string) $size,
    'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $clean, $fallback),
    'X-Content-Type-Options' => 'nosniff']);
```

Consequence: one shared helper of the core; the rights check stays in the module. Open the stream before creating the response. Always `attachment`: stored HTML or SVG could run script in the application's origin.

## E68 The built-in upload of a Live Component loses files silently; a Stimulus controller with a queue does not

- Result: the built-in `files` modifier is refuted as reliable; the queue is confirmed
- Checked on: 2026-12-20, setup as E62, ux-live-component 3.9.1, `/_components/*` slowed by 600 to 1500 ms; Chromium only, no drag and drop
- Status: valid

Observed, built-in way (`<input type="file" multiple name="attachments[]" data-action="change->live#action" data-live-action-param="files|upload">`, action `upload(Request $request)` with `$request->files->all('attachments')`):
- Subject, text (also typed meanwhile), cursor, ticked groups and the confirmation dialog survive the upload and the re-render; the input is emptied, files are not sent again.
- Every response empties all registered file inputs: a second pick during an upload, or a pick during a re-render or "Senden", arrives as an action with no file and no error. `data-loading` does not cure it.
- `change->` must be written out (the default `input` runs too early); without `[]` in the name the answer is 400; a named file input inside the form throws `Invalid model name` in the browser.
- The files are no form values, the action validates them itself. Over `post_max_size` the action never runs: 400 "Could not decode request body" and the generic error overlay; only a `response:error` handler (`controls.displayError = false`) can replace it.

Observed, queue: no file lost with two and three quick picks, a pick during a render or "Senden", upload and "Senden" in one `_batch`.

```twig
<input type="file" multiple data-controller="mass-mail--upload" data-action="mass-mail--upload#choose">  {# no name; may stand inside the form #}
```
```js
import { getComponent } from '@symfony/ux-live-component';
waiting = [];
attach = (request) => {
    if (this.waiting.length > 0 && request.actions.some((a) => a.name === 'upload')) {
        request.files['attachments[]'] = this.waiting; this.waiting = [];
    }
};
async connect() {
    this.component = await getComponent(this.element.closest('[data-controller~="live"]'));
    this.component.on('request:started', this.attach);
}
disconnect() { this.component?.off('request:started', this.attach); }
choose() {
    const first = this.waiting.length === 0;
    this.waiting.push(...this.element.files); this.element.value = '';
    if (first && this.waiting.length > 0) { this.component.action('upload'); }
}
```

Consequence (pitfalls):
- Upload through the queue; start `upload` only when the queue was empty, or one `_batch` stores the files twice. Guard a pick before `connect()` has finished (not tested). The argument of `request:started` is typed `any`: recheck on an update.
- Check `File.size` and the total in `choose()` before sending, with a message on the page; the server checks again. A failed request loses its files from the queue.
- Inside a `<twig:Core:Card>` block `this` is the card: copy component values to variables at the top of the template.
- Fallback without a queue: a separate multipart form loses typed text; the compose form itself works with a button after "Senden" with `formaction`, `formmethod="post"`, `formenctype="multipart/form-data"`.

## E69 Requests of one component run one after the other, but an upload after the send creates a second draft

- Result: confirmed for uploads without a draft; refuted when the mailing is sent meanwhile
- Checked on: 2026-12-20, setup as E68
- Status: valid

Observed: the first upload creates the draft and sets `draftId`, the next request carries it: one draft in every case. But "Senden", a pick while `confirm` runs, then "Jetzt senden" at once: the upload arrives after the send, and `saveDraft()` creates a new mailing because the id is no draft any more.

Consequence:
- Attaching needs a method of its own: with an id it locks the row, requires `state = draft`, otherwise attaches nothing and says so; only `draftId === null` may create a draft (proposal, not run).
- `upload` must not call `submitForm()` (422 with an empty subject), so `formValues` are unvalidated: check the 255 characters of the subject. Return early without a file, so no empty draft appears.

## E70 A PHPUnit test passes files to a Live action (extends E47)

- Result: confirmed
- Checked on: 2026-12-20, PHPUnit 13.5.4
- Status: valid

```php
$c = $this->createLiveComponent('MassMail:Compose', [], $this->client);
$this->client->catchExceptions(true);
$c->set('mailing.subject', 'Fest');
$c->call('upload', [], ['attachments' => [new UploadedFile($tmp, 'a.pdf', 'application/pdf', null, true), $second]]);
```

Pitfalls: the key has no `[]`, the value is always a list (a single file: 400). A file above `upload_max_filesize` of the container arrives with error 1. Use temporary copies: `move()` would move a fixture. Lost files of the browser side (E68) are invisible here.

## E71 The example module in its own repository works with the application after phases 12 and 13 (repeats E58)

- Result: confirmed (PostgreSQL and MariaDB)
- Checked on: 2026-12-20, `wcc/phase-14` at 2834d5a, PHP 8.5.14, PHPUnit 13.5.4, PHP-CS-Fixer 3.95.33, PHPStan 2, `postgres:19`, `mariadb:12.3`
- By: experiment
- Status: valid

Setup in a clone: `example-module/*` plus `tests/Example` (as `tests/`, namespace `Vereinshafen\Example\Tests`) as a git repository, copied to `modules/example`; removed the `autoload-dev` line `Vereinshafen\Example\`, `example-module` in `phpstan.dist.neon` and the special case for `example` in `ModuleTestCase::folder()`, whose folders are then `/tests/Fixtures/modules/`, `/core-modules/`, `/modules/`; `composer dump-autoload`.

```sh
bin/phpunit --testdox modules/example/tests                                # OK (4 tests, 127 assertions), both databases
vendor/bin/php-cs-fixer check --diff modules/example                       # 0 of 24 files
vendor/bin/phpstan analyse --no-progress --memory-limit=1G modules/example # 3 errors without bootstrap, none with it
```

The bootstrap, a file of the application named under `bootstrapFiles` in `phpstan.dist.neon` (harmless without `modules/`):

```php
use Vereinshafen\Core\Module\{InstalledModule, ModuleAutoloader};
foreach (glob(__DIR__ . '/modules/*/composer.json') ?: [] as $file) {
    ModuleAutoloader::register(InstalledModule::fromFolder(dirname($file)));
}
```

Observed:
- MariaDB: `DATABASE_URL` as a real environment variable wins over `.env.test`. Without a `modules/` folder the full suite passes (419 tests).
- Both linters check the folder although `/modules/` is in `.gitignore` (control with a deliberate error).

Consequence (pitfalls):
- Helpers and base classes inside a module's `tests/` are not autoloaded: `require_once` them or use the application's support classes. `MembersTestCase` needs the `autoload-dev` entry `Vereinshafen\Members\`.
- `.dockerignore` must list `modules`, or `COPY . /app` takes it into the image.
- CS Fixer without a path also checks `modules/`; PHPStan on a module also analyses its `vendor/`. Excludes for both are not tested.

## E72 `git archive` with `export-ignore` gives a module folder that can be copied and switched on

- Result: confirmed
- Checked on: 2026-12-20, `wcc/phase-14` at 2834d5a, git 2.53.0, Compose 5.8.1
- By: experiment
- Status: valid

`.gitattributes` of the module: `* text=auto eol=lf` and `export-ignore` for `/.github`, `/.gitattributes`, `/.gitignore`, `/tests`.

```sh
git archive --format=zip --prefix=example/ -o example-1.0.0.zip v1.0.0
docker compose cp example app:/app/var/data/modules/example   # the unpacked folder
```

Observed:
- Files are 0644, folders 0755. The Playwright test MOD_01 passes with the copied folder.
- On GitHub (2026-12-20, `actions/checkout@v7`): a first push with workflow files starts them, a second checkout into `modules/example` of another public repository needs no token, and a tag push creates the release with the ZIP and, through `gh release create --verify-tag --notes-from-tag` after `git fetch --force --tags`, the tag's message. A rerun for an existing release is not tested.
- A module with libraries, appended to the same ZIP: `git archive --format=tar --prefix=example/ "$TAG" | tar -x`, `composer install -d example --no-dev --optimize-autoloader`, `zip -qr example.zip example/vendor`. PSR-4, PSR-0 and `files` libraries loaded, the dev package was absent.

Consequence (pitfalls):
- `.gitattributes` is read from the archived commit, so the tag must contain it.
- `vereinshafen:module:list` knows a copied module only after the module page was opened once.
- Replacing a version: remove the old folder first (`exec -u root`), `docker compose cp` merges.
- The version stands in `composer.json` and in `ExampleModule::version()`; the release should fail when the tag differs.
- A module with libraries commits its `composer.lock`. `zip` is not in the tools image.
- Building with `compose.yaml` retags `ghcr.io/webcodingcat/vereinshafen:latest`; a scratch run needs another `image:`.

## E73 Which version constraints accept `0.1.0-dev`, and what invalid ones do

- Result: confirmed
- Checked on: 2026-12-20, composer/semver 3
- By: experiment
- Status: valid

`Composer\Semver\Semver::satisfies($version, $constraint)`:

| Constraint | 0.1.0-dev | 0.1.0 | 0.2.0-dev | 0.2.0 | 0.3.0 | 1.0.0 |
|---|---|---|---|---|---|---|
| `^0.1`, `^0.1.0`, `~0.1.0`, `0.1.*`, `>=0.1 <0.2` | yes | yes | no | no | no | no |
| `~0.1` | yes | yes | yes | yes | yes | no |
| `>=0.1`, `>=0.1.0`, `*` | yes | yes | yes | yes | yes | yes |
| `>=0.1.0 <0.3`, `^0.1 \|\| ^0.2` | yes | yes | yes | yes | no | no |
| `0.1.0`, `0.1` | no | yes | no | no | no | no |

Observed:
- Empty, blank or invalid constraints and an empty or invalid version throw `UnexpectedValueException`. Non-strings are not rejected cleanly (`0.1` as float returns true, an object throws `Error`).
- `composer require composer/semver:^3` changes one line in `composer.json` and the `content-hash` in `composer.lock`, nothing else. The package is in the production image.

Consequence (pitfalls):
- Check `is_string` and not blank first, then catch `UnexpectedValueException`.
- `~0.1` means below 1.0; recommend `^0.1` to authors.

Setup of E74 to E79 (booking split form, phase 07):

- Checked on 2026-12-20: ux-live-component 3.9.1, symfony/form 7.4.27, PHP 8.5.14, PHPUnit 13.5.4, Playwright 1.66.1 (Chromium only), PostgreSQL 19 only.
- It ran as a throwaway core module `splitx` in an exported copy of HEAD. The browser checks used the `app` image (`APP_ENV=prod`) and PHPUnit used the tools image.
- Answers of `/_components/**` were held back 700 to 1200 ms with `page.route`.
- The stored booking is 238,00 € with parts 0 (100,00), 1 (50,00) and 2 (88,00).

```php
// BookingType: getBlockPrefix() = 'booking'
->add('parts', LiveCollectionType::class, ['entry_type' => PartType::class, 'label' => false, 'error_bubbling' => false, 'constraints' => [...]])
// PartType: area (ChoiceType), category (ChoiceType, required false), amount (EuroType, NotNull)
#[IsGranted(...)] #[AsLiveComponent(...)] final class Split { use DefaultActionTrait; use LiveCollectionTrait; /* contains ComponentWithFormTrait */ }
```
The page passes the form of the controller: `<twig:Splitx:Split :form="form" />`. `instantiateForm()` creates the same form with the same stored data.

## E74 Adding and removing parts in the browser: values survive, indices are fresh, but a late value can bring a removed part back

- Result: confirmed, with one gap (a removed part comes back) that needs a guard
- Checked on: 2026-12-20, by experiment (PostgreSQL and Chromium only)
- Status: valid

Observed:
- **Remove:** after typing 77,7 into part 2 and removing part 1, the value is kept. It travels in the same request as the action, and the DOM node of part 2 is the same one as before.
- **Fresh index:** remove 1, then add, gives 0, 2, 3. Remove 3, then add, gives 4. `liveCollectionRemovedKeys` remembers the removed ones.
- **Late answer to a removal:** text typed meanwhile in another part, the focus and the cursor position all survive. The same holds for text and a select in a new part while a second add is running.
- **Quick clicks:** add, add, remove and a double click on remove all end in the right state. A second removal of the same index does nothing.
- **Gap:** if a value is typed into a part and the field is left while the removal of that part is still running, the next request sends `booking.parts.1.amount`. The removed part comes back empty, with an error (422).

Consequence: this guard was tested and the part stays away:
```php
#[PreReRender(priority: 10)]   // before submitFormOnRender
public function dropRemoved(): void {
    foreach ($this->liveCollectionRemovedKeys['booking[parts]'] ?? [] as $i) { unset($this->formValues['parts'][$i]); }
}
```
- The key is the exact `name` the action was called with, so always use the full name `booking[parts]`.

## E75 Rows and buttons by hand with Core:FormRow and Core:Button; rows need an `id`, and the focus needs a small controller

- Result: confirmed; a `key` is not needed
- Checked on: 2026-12-20, by experiment (PostgreSQL and Chromium only)
- Status: valid

```twig
{% for part in form.parts %}
<div class="row" id="{{ part.vars.id }}">
  <twig:Core:FormRow :field="part.area" /> ... <twig:Core:FormRow :field="part.amount" />
  <twig:Core:Button {{ ...part.vars.button_delete.vars.attr }} aria-label="...">...</twig:Core:Button>
</div>
{% endfor %}
<twig:Core:Button icon="plus" {{ ...form.parts.vars.button_add.vars.attr }}>Teil hinzufügen</twig:Core:Button>
{% do form.parts.setRendered() %}{{ form_end(form) }}
```

Observed:
- The spread attributes are:
  - both buttons: `data-action="live#action"`, `data-live-action-param="addCollectionItem"` or `"removeCollectionItem"`, `data-live-name-param="booking[parts]"`
  - remove only: `data-live-index-param="1"`
- `Core:Button` renders `type="button"`. `Core:FormRow` keeps the `attr` of the form type (`inputmode`, `data-model`).
- Values are never mixed up, with or without a row id, because the morphing finds the rows by the ids of their fields.
- **Focus after a removal:** without a row id it jumps to the remove button of the NEXT part, so a second Enter would remove that one too. With the id it falls to `<body>`.
- **Focus after adding:** it stays on the add button.

Consequence (tested): own actions wrap those of the trait and tell the page where the focus goes. They also let a new part start with the rest.
```php
use ComponentToolsTrait;
#[LiveAction] public function addPart(PropertyAccessorInterface $pa): void {
    $rest = ...;                                            // before the add
    $this->addCollectionItem($pa, 'booking[parts]');
    $i = array_key_last($this->formValues['parts']);
    $this->formValues['parts'][$i] = ['area' => '2', 'category' => '', 'amount' => (new Euro($rest))->format()];  // strings
    $this->dispatchBrowserEvent('finance:focus', ['id' => "booking_parts_{$i}_amount"]);
}
#[LiveAction] public function removePart(PropertyAccessorInterface $pa, #[LiveArg] int $index): void {
    $this->removeCollectionItem($pa, 'booking[parts]', $index);
    $this->dispatchBrowserEvent('finance:focus', ['id' => 'add-part']);
}
```
```js
go(event) { const a = document.activeElement;
  if (a && a !== document.body && a.tagName !== 'BUTTON') { return; }   // the user is typing elsewhere
  const e = document.getElementById(event.detail.id); e?.focus(); e?.select?.(); }
```

Pitfalls:
- Without the check of `activeElement`, a late answer moved the focus away while the user was typing in another part.
- With own actions, set the button attributes by hand: `data-live-action-param="removePart" data-live-index-param="{{ part.vars.name }}"`.
- `Core:Button` defaults to the variant `primary`; set `secondary` or `link` here.
- `assets/tabler/icons` has `plus.svg` but no trash icon.
- `EuroType` already shows "50,00 €", so the "€" suffix box of the mock-up would show the sign twice.
- `setRendered()` is needed, or `form_end` prints the collection a second time.

## E76 Live sum while typing: `on(input)|debounce(300)` works and never rewrites the amount; half-typed amounts need a quiet rule

- Result: confirmed; the flashing error is avoidable
- Checked on: 2026-12-20, by experiment (PostgreSQL and Chromium only)
- Status: valid

Observed:
- **No rewriting:** "1", "12", "12,", "12,5", "12,50" stay as typed, and so does the cursor, even in the middle. This also holds when a late answer arrives during typing. `EuroType` is a model transformer, so the text of the field is returned unchanged; "12" becomes "12,00 €" only when the page loads stored data.
- **Default `on(change)`:** the sum changes only when the field is left.
- **Unreadable amount ("12x"):** the text stays, the error shows at the right part, the request answers 422 (a console error, see E45), and the component stays live. It disappears once corrected.
- **Problem:** with `on(input)`, a pause after "12,", "-" or "1.2" shows the error in the middle of typing.

Only the amounts, the rest stays on `on(change)`:
```php
// PartType
public function finishView(FormView $view, FormInterface $form, array $options): void {
    $a = $view->children['amount'];
    $a->vars['attr']['data-model'] = 'on(input)|debounce(300)|' . $a->vars['full_name'];
}
```
The sum reads `$this->formValues['parts']`: raw strings, `Euro::parse()` in a `try`, empty counts as 0, unreadable ones are counted separately.

Quiet rule (tested; put it at the end of the E74 hook). Half-typed amounts then answer 200 without an error, while "12x" still shows one:
```php
$this->validatedFields = array_values(array_filter($this->validatedFields, fn($f) => !(
    preg_match('/^booking\.parts\.(\d+)\.amount$/', $f, $m)
    && preg_match('/^-?[\d.]*,?$/', $t = trim((string) ($this->formValues['parts'][$m[1]]['amount'] ?? '')))
    && $t !== '' && !self::readable($t))));   // readable(): Euro::parse() does not throw
```

Pitfalls:
- With the quiet rule, "12," stays without an error after leaving the field, until it is saved. An unreadable amount counts as 0 in the sum, so show a hint next to the sum while one is unreadable.
- The part after the last `|` must be the full field name. `*` works only on the `<form>`.
- Copy `this.totals` to a variable at the top of the template (E68: `this` inside `Core:Card` is the card).

## E77 Saving as a normal POST with gaps in the indices binds the right parts; a 422 page stays live

- Result: confirmed, with two pitfalls (saving during a removal; index reuse after a 422)
- Checked on: 2026-12-20, by experiment (PostgreSQL and Chromium only)
- Status: valid

Observed:
- **Binding:** after removing 1 and adding 3, the POST with 0, 2, 3 gives 303. Parts 0 and 2 kept a value of their stored entry that is not in the form, and 3 is new. `getData()['parts']` has the keys 0, 2, 3.
- **422:** the page shows "12," with its error at part 3 and nowhere else. Afterwards remove, correct and save work, and the live error disappears. The sum error (a `Callback` on the collection) goes to `form.parts.vars.errors`.
- **Back** after saving shows a clean, live form.

Pitfalls:
- **Saving during a removal:** "Speichern" while a removal is running posts the removed part as well (seen: 422 and the part was back). Tested cure on the submit button: `data-loading="action(removePart)|addAttribute(disabled) action(addPart)|addAttribute(disabled)"`.
- **Index reuse after a 422:** the component is new and no longer knows the removed indices. Remove the last stored part, get a 422, add one: the new part gets index 2 and binds to the stored entry 2, hidden values included. So never carry a part id through the form data. Give `split()` a plain list (`array_values`) and replace all parts of the booking.
- After a 422 everything counts as validated, so a newly added empty part shows its error at once. Pre-filling it with the rest avoids that (proposal, not run after a 422).
- `error_bubbling: false` was set explicitly on the collection so that the sum error stays there. An empty collection answered 422 with both errors (`Count`, sum).
- Leave the collection option `keep_as_list` off: it renumbers the parts (read in the source, not run).

## E78 Enter in an amount field saves and never adds or removes a part

- Result: confirmed
- Checked on: 2026-12-20, by experiment (PostgreSQL and Chromium only)
- Status: valid

Observed:
- Enter sends the form once through "Speichern", also right after typing, with the new amount. No add or remove action runs.
- Counter-check: with the first remove button set to `type="submit"`, Enter triggered the removal.
- With "Speichern" disabled, Enter does nothing (0 POSTs).

Consequence: keep all other buttons in the form at `type="button"`. The mock-up disables "Speichern" while something is not distributed. That works only together with `on(input)`: with `on(change)` the button would stay disabled until the field is left. Proposal: leave it enabled, let the 422 explain, and disable it only while adding or removing.

## E79 PHPUnit drives the parts (extends E47)

- Result: confirmed
- Checked on: 2026-12-20, by experiment (PostgreSQL and Chromium only)
- Status: valid

```php
$c = $this->createLiveComponent('Splitx:Split', [], $this->client);
$this->client->catchExceptions(true);
$c->set('booking.parts.1.amount', '12,5');                                        // one value inside a row
$c->set('booking.parts.3', ['area' => '3', 'category' => '', 'amount' => '138']);  // a whole row
$c->call('addCollectionItem', ['name' => 'booking[parts]']);
$c->call('removeCollectionItem', ['name' => 'booking[parts]', 'index' => 1]);
$c->call('removePart', ['index' => 1]); $this->assertComponentDispatchBrowserEvent($c, 'splitx:focus');
// save what the component shows
$values = $this->client->getCrawler()->selectButton('Speichern')->form()->getPhpValues();
$this->client->request('POST', '/splitx/edit', $values, [], ['HTTP_ORIGIN' => 'http://localhost']);  // 303
```

Pitfalls:
- `set()` on an index that does not exist silently creates that part. A wrong index in a test stays unnoticed, so assert the list of parts.
- `set()` does not mark a field as validated: an unreadable amount answers 200 without an error. Follow it with `$c->set('validatedFields', ['booking.parts.1.amount'])`, which gives 422 and the message. `submitForm()` without an action also showed no error.
- `$c->render()->crawler()->selectButton()->form()` throws because it has no base address; use `$this->client->getCrawler()`. Its form points to `/_components/...`, so post the values to the page yourself.
- The browser side (focus, late answers, `data-loading`) is invisible here.

Setup of E80 to E84 (finance tables, phase 07, 2026-12-20):
- Versions: PHP 8.5.14, ORM 3.8.0, DBAL 4.6.0, Migrations 3.10.0, PHPUnit 13.5.4, images `postgres:19` and `mariadb:12.3`.
- Application: `git archive HEAD` plus `vendor/`, an empty `.env`, and a throwaway core module `core-modules/finance` with account, category, booking and booking_part.
- The tests extend `SchemaContractTestCase` with `#[SkipDatabaseRollback]` and run in the image `vereinshafen-tools-php` with `DATABASE_URL` set per database.

## E80 A foreign key to the own table is created, guarded and repeated like any other

- Result: confirmed on both
- Checked on: 2026-12-20
- Status: valid
- By: experiment

```php
// inside ensureTable('finance__booking'), after the primary key
$this->ensureColumn($t, 'transfer_partner_id', Types::INTEGER, ['notnull' => false]);
$this->ensureIndex($t, ['transfer_partner_id'], 'uniq_finance__booking_partner', true);
$this->ensureForeignKey($t, 'finance__booking', ['transfer_partner_id'], ['id'], 'fk_finance__booking_partner');
// entity
#[ORM\UniqueConstraint(name: 'uniq_finance__booking_partner', columns: ['transfer_partner_id'])]
#[ORM\ManyToOne(targetEntity: self::class)] #[ORM\JoinColumn(name: 'transfer_partner_id', nullable: true)]
```

Observed:
- One migration creates table, unique key and foreign key, and passes the owner guard. `assertMigrationsMatchEntities('finance')` reports no difference.
- Repeating works:
  - A second run does nothing.
  - With the version row deleted, the migration runs again and changes nothing.
  - With the foreign key and the table `finance__booking_part` dropped as well, it restores both.
- The unique key accepts many NULLs.
- `OneToOne` instead of `ManyToOne`, and `onDelete: 'SET NULL'` on both sides, also leave no difference.
- The cleanup of `ModuleTestCase` handles the self-reference.

Consequence:
- Without `onDelete`, removing a paired booking throws `ForeignKeyConstraintViolationException`. Setting the other side to null and removing the booking in one flush works. With `SET NULL` the removal alone works.
- No service deletes bookings today, so keep the key without `onDelete`.

## E81 The ORM updates in the order of the ids as text: re-pairing in one flush can violate the unique key

- Result: refuted for one flush; confirmed for two flushes in one transaction. Same on both databases.
- Checked on: 2026-12-20
- Status: valid
- By: experiment (every order of ids) and ORM source (`UnitOfWork::computeUpdateExecutionOrder`)

| In one flush | Outcome |
|---|---|
| Pair two free bookings, existing or new | always works |
| Release a pair | always works |
| A from B to the free C | works only if B is updated before C; 3 of 6 id orders fail |
| A from B to C, while C was paired with D | 18 of 24 id orders fail |
| A-B, C-D to A-C, B-D | all 24 id orders fail |

The failure is `UniqueConstraintViolationException` (23505 / 1062). The order in which entities are loaded or changed has no influence.

Pitfall: ids are compared as text, so `10` comes before `9`. Changing 8-9 to 8-10 failed although the ids ascend. A test with ids 1 to 3 can pass by luck.

```php
$em->wrapInTransaction(function () use (...) {
    // lock first, see E82
    // set partner = null on every booking involved, on both sides
    $em->flush();
    $a->partner = $b; $b->partner = $a;      // flushed by wrapInTransaction
});
```

Consequence: `markTransfer` always releases, flushes, then pairs. Test it with a former partner whose id is higher than that of the new one.

## E82 One locking query over all bookings involved, in id order and with refresh, lets exactly one pairing through

- Result: confirmed for the row lock; refuted for the conditional update
- Checked on: 2026-12-20
- Status: valid
- By: experiment. Two PHP processes started each round at the same moment, 100 to 150 rounds per case. Cases: the same pair, the pair reversed, and one common booking (the lower id, the higher id, crossed).

```php
$rows = $em->createQuery('SELECT b FROM '.Booking::class.' b INDEX BY b.id WHERE b.id IN (:ids) ORDER BY b.id')
    ->setParameter('ids', $ids)
    ->setLockMode(LockMode::PESSIMISTIC_WRITE)->setHint(Query::HINT_REFRESH, true)->getResult();
if ($rows[$a]->partner || $rows[$b]->partner) { return false; }   // the loser ends here
```

| First statement | PostgreSQL | MariaDB |
|---|---|---|
| The query above | one winner, no exception | one winner, no exception |
| The query above, entities loaded before the transaction | the same | the same |
| Without `HINT_REFRESH`, entities loaded before | same pair: both "win"; common booking: unique violation | the same |
| A plain SELECT before the lock, inside the transaction | one winner | the loser always gets `DeadlockException` 1020 |
| `find(..., PESSIMISTIC_WRITE)` one by one, in request order | deadlock 40P01 for the reversed pair (4 of 150) | deadlock for the reversed pair (146 of 150) |
| `UPDATE ... CASE ... WHERE id IN (a,b) AND transfer_partner_id IS NULL`, count must be 2 | same pair fine; common booking: unique violation every time | the same, with a `DeadlockException` instead in up to 94 of 150 rounds |
| No lock | same pair: both "win"; common booking: unique violation | the loser gets a `DriverException` |

Re-pairing a booking that already has a partner, no exception on either database:
1. Read the former partner ids with a plain query before the transaction.
2. Lock the requested bookings and the former partners together with the query above.
3. If a locked booking now has a partner outside that set, refuse ("changed meanwhile").
4. Continue as in E81.

Tested with 1-2 to 1-3 against 1-2 to 2-4. Both succeeded and no one-sided pair was left.

Pitfalls:
- **No join in the locking query.** With `LEFT JOIN b.account`, PostgreSQL answers `FOR UPDATE cannot be applied to the nullable side of an outer join`; MariaDB accepts it.
- **On MariaDB a conflict in a `flush()` inside `wrapInTransaction()` hides its cause.** The server has already rolled back, so the `ROLLBACK TO SAVEPOINT` fails with 1305 and arrives as a plain `DriverException`. Catching `DeadlockException` does not help there.
- **Do not reuse the connection after that error.** When the test process did, later rounds left one-sided pairs; closing it prevented that. Cause inferred: the nesting level stays wrong. This matters for long-running processes such as cron.
- **The pairing check must come after the lock.** Right and closed-year checks that need queries go before the transaction. Anything that must not change meanwhile is checked again on the locked rows.

## E83 `SUM` over `bigint` returns a string or NULL on both databases

- Result: confirmed
- Checked on: 2026-12-20
- Status: valid
- By: experiment

```php
SELECT a.id, a.opening, COALESCE(SUM(b.amount), 0) AS total FROM Account a
LEFT JOIN Booking b WITH b.account = a AND b.bookedOn <= :day GROUP BY a.id, a.opening ORDER BY a.id
->setParameter('day', $day, Types::DATE_IMMUTABLE)
```

| Expression | Type, the same on both |
|---|---|
| `SUM(b.amount)`, also with `CASE`, also through DBAL | string, e.g. `'-1050'` |
| `SUM` without rows | NULL |
| `COALESCE(SUM(...), 0)` and `a.opening + COALESCE(SUM(...), 0)` | string, `'0'` |
| `MAX(b.amount)`, `COUNT`, a plain `bigint` field | int |
| `AVG` | string with differing decimals; do not use |

Observed:
- 9007199254740993 + 1 came back exactly, so no float is involved.
- Accounts without bookings, or with later ones only, appear with `'0'`.
- `SELECT a, SUM(...) ... GROUP BY a.id` with the whole entity works on both.

Consequence (pitfalls):
- Use `(int)` on the value of `COALESCE(SUM(...), 0)`. `(int)` silently caps beyond 64 bits, while `filter_var(..., FILTER_VALIDATE_INT)` returns false; amounts of a club never get there.
- The date condition belongs in `WITH`. In `WHERE` the accounts without matching bookings disappear.
- Pass dates with `Types::DATE_IMMUTABLE`. Without the type, `bookedOn >= 2027-01-31 23:30` found 2 bookings on PostgreSQL and 1 on MariaDB, which compares the time of day. `<=` gave the same on both.
- Never join the parts when summing `booking.amount`: a booking of 250 with two parts gave 500. Sum the parts' own amounts instead.

## E84 `EXISTS` filters on parts give one row per booking and correct totals through `ListQuery`

- Result: confirmed, with one limit on combined filters
- Checked on: 2026-12-20
- Status: valid
- By: experiment. 200 bookings with 1 to 4 parts, 20 of them `area_transfer`. 60 combinations of area, category, "without category" and sort, all pages, were compared with a model computed in PHP.

```php
$qb->select('b')->from(Booking::class, 'b')->leftJoin('b.account', 'a');     // LEFT: area_transfer has no account
$qb->andWhere("EXISTS (SELECT 1 FROM $part pa WHERE pa.booking = b AND pa.area = :f_area)");
// without category
$qb->andWhere("b.kind = 'regular' AND EXISTS (SELECT 1 FROM $part pc WHERE pc.booking = b AND pc.category IS NULL)");
```

Observed on both:
- Rows and totals matched in all 60 combinations. Search and export (`all()`) work too.
- Sorting by account name puts `area_transfer` last.
- `pa.area IN (:areas)` with an integer list works for the area-scoped rights. An empty list gives 0 rows and no error.
- An inner join on the account lost the 20 `area_transfer` bookings (180 of 200).
- A join on the parts showed total 200, but the pages held 86 rows with only 80 different bookings.

Consequence (pitfalls):
- **Area and category as two filters match different parts of one booking:** 48 bookings, but only 27 have one part with both. EUR-07 (a statement line leads to exactly its bookings) needs the 27. A `ListFilter` sees only its own value, so put one combined `EXISTS (... px.area IN (:areas) AND px.category = :c)` into the base query builder; that gave 27. The same holds for rights on areas combined with a category.
- "Without category" needs `b.kind = 'regular'`, because parts of transfers never have a category.
- Every subquery needs its own alias. The same alias twice gives `QueryException: 'p' is already defined`, even in separate `EXISTS`.
- Speed with 50,000 more bookings: 18 to 250 ms per page. On PostgreSQL, directly after the bulk insert, two combined `EXISTS` took 27 s; after `ANALYZE` 44 ms. The server normally analyses by itself shortly afterwards, and a club's amounts are far smaller, so nothing needs to be built.

## E85 The fast tests pass unchanged on MariaDB 11.8

- Result: confirmed
- Checked on: 2026-12-20
- Status: valid
- By: experiment. All 550 tests (14261 assertions) passed against `mariadb:11.8` (11.8.10).

To repeat: a Compose project with `db` (`mariadb:11.8`, user, password and database as in the tools file, database `vereinshafen_test`, data on tmpfs) and the tools image `php` with the repository at `/app`; set `DATABASE_URL=mysql://vereinshafen:vereinshafen@db:3306/vereinshafen?serverVersion=11.8.0-MariaDB&charset=utf8mb4` in the container environment (the test environment appends `_test`); `php -d memory_limit=1G bin/phpunit`.

Observed:
- `@@innodb_snapshot_isolation` is 1 and the default collation `utf8mb4_uca1400_ai_ci`, as on 12.3; all tables were created with it.

Consequence:
- The CI job for 11.8 needs only the image and `serverVersion=11.8.0-MariaDB`.
- The database user needs rights on `<name>_test`, not on `<name>`.

## E86 A plain installer before the Symfony runtime, and `.env.local.php` in place of environment variables

- Result: confirmed, with two conditions
- Checked on: 2026-12-20
- Status: valid
- By: experiment. The installation image unpacked into `php:8.5-apache`, without `.env`.

Observed:
- Today's `public/index.php` answers 500 without `.env`: `Dotenv PathException`, thrown in `SymfonyRuntime` before the closure of the front controller runs. `Dotenv::bootEnv` reads `.env.local.php` first and falls back to `.env`, which must exist then. The Docker image only works because it creates an empty `.env`.
- A front controller that checks for `.env.local.php` or a real `DATABASE_URL` before it requires `vendor/autoload_runtime.php`, and otherwise requires only `vendor/autoload.php` and runs plain PHP, answers every address; PHP could write `.env.local.php` into the application folder.
- With that file the kernel boots from it alone (`APP_DEBUG=0` for prod), and the start check of OPS-03 passes unchanged.
- The next request was a 500, `TableNotFoundException ... core__setting`: a listener or the error page reads tables before a schema exists.

Consequence:
- The release archive has no `.env`; the check comes before the runtime.
- While the core tables are missing, the front controller hands every request to the schema step of `/setup`; a redirect is not enough.

## E87 The work of the module process and the assets run inside a web request without `proc_open`

- Result: confirmed; more than the trial start needs it
- Checked on: 2026-12-20
- Status: valid
- By: experiment in `php:8.5-apache` with `disable_functions = exec,passthru,shell_exec,system,proc_open,popen,proc_close,proc_get_status,proc_terminate,proc_nice,pcntl_exec,dl` and `memory_limit=128M`, and by reading `src/`.

Read:
- Processes are started in two classes only: `src/Schema/UpdateCommand.php` (`bin/console asset-map:compile`) and `src/Module/ModuleProcess.php` (`bin/module-process`, called by `ModuleManager` for check, migrate, assets and trial, by `ModuleUpdater` for migrate, check and trial, by `ModuleIntake` for describe). No `exec`, `shell_exec`, `system`, `passthru` or `popen` in `src/` or `core-modules/`.
- `ModuleProcessMain` writes to `STDERR` and reads standard input; `STDERR` is not defined under Apache's PHP module.

Observed:
- A script under `public/` that boots `new Kernel('prod', false, ModuleState::fromJson(...))` and runs `asset-map:compile` through a console `Application` (`setAutoExit(false)`, `BufferedOutput`) compiled 45 assets in 0.03 s.
- `(new ModuleStartCheck())->run($kernel)` passes in a request: 0.6 s with a warm cache, 1.7 s without, within 128 MB.
- A request that writes a start mark and registers a shutdown function recording `error_get_last()` recorded, each with HTTP 500: an uncaught exception, an undefined function, a parse error in an included file, "Cannot redeclare class", exhausted memory, the execution time limit.
- A process killed with signal 9 records nothing; only the start mark remains and the client gets no status. A hoster's wall-clock cut behaves like that.

Consequence:
- Five operations need the request of their own, not only the trial start.
- A run with a start mark and no result counts as failed.

## E88 The backup archive is written and read in steps with bounded memory

- Result: confirmed, with conditions on the format
- Checked on: 2026-12-20
- Status: valid
- By: experiment. PHP 8.5.14, zlib 1.3.1, `memory_limit=64M`, a script of about 200 lines; 1.6 GB in 3005 files (1 GiB random, 512 MiB zeros, 3000 small files, a 380-byte path, an umlaut name, an empty file, an empty folder).

```php
$z = deflate_init(ZLIB_ENCODING_GZIP);
fwrite($out, deflate_add($z, $tarBytes, ZLIB_NO_FLUSH));
// after 16 MiB of tar data: end the member, flush, then save the state
fwrite($out, deflate_add($z, '', ZLIB_FINISH)); fflush($out); fsync($out);
// reader, per step, from a member boundary
$z = inflate_init(ZLIB_ENCODING_GZIP);
$data = inflate_add($z, $piece, ZLIB_SYNC_FLUSH);
if (inflate_get_status($z) === ZLIB_STREAM_END) { $pos += inflate_get_read_len($z); }
```

Observed:
- Writing: 10 steps of 3 s, archive 1.1 GB, peak memory 6 MB; a step killed with signal 9 continued correctly after `ftruncate` to the saved length.
- `tar -tzf` and `tar -xzf` (Debian trixie) read the archive of many members; all 3005 SHA-256 sums matched.
- Reading: a step killed inside the 1 GiB file continued; all sums matched; peak memory 52 to 54 MB with 16 MiB members and 1 MiB input pieces.
- `inflate_add` stops at the end of a member also when the input holds the next one, and reports the read length of that member only.

Consequence (pitfalls):
- Members must stay small: one `inflate_add` returns everything a piece expands to up to the end of the member. A foreign archive of one member exhausted 64 MB in the first step and cannot be continued in the middle. So the reader accepts only archives of the writer.
- The tar parser walks a buffer with an offset; cutting the buffer per entry took 100 s for 3000 small files.
- Names over 100 bytes and non-ASCII names need pax headers; GNU's `L` entries are not read.

## E89 A file lock on shared hosting storage, and a lock in the database in its place

- Result: file lock unclear; database lock confirmed
- Checked on: 2026-12-20
- Status: valid
- By: documentation and experiment. `flock` on NFS was not tested: it needs a privileged container, and the result would depend on the hoster's mount options.

Read:
- Symfony 7.4 Lock: "some file systems (such as some types of NFS) do not support locking"; `FlockStore` is reliable only when all processes run on the same machine and use the same absolute path.
- A file lock ends with the request that took it, so it cannot keep a step run exclusive across requests.

Observed (MariaDB 11.8.10, `new DoctrineDbalStore($conn, ['db_table' => 'core__lock'])`, `createLock('vereinshafen-cron', 3.0, false)`):
- Process A acquired, B got `false`; after `kill -9` of A, B got `false` and 3 s later `true`.
- The store creates the table itself on the first save: `key_id varchar(64)` primary key, `key_token varchar(44)`, `key_expiration int unsigned`.

Consequence:
- Background work and step runs lock in the database; the table comes from a core migration so the schema comparison knows it.
- DBAL 4 has no `url` connection option; pass the connection.

## E90 The domain on the application folder with one rewrite rule

- Result: confirmed, with one pitfall
- Checked on: 2026-12-20
- Status: valid
- By: experiment. `php:8.5-apache` (PHP 8.5.14, Apache 2.4.72), extensions through `install-php-extensions pdo_mysql intl zip bcmath gd`, `a2enmod rewrite`, `AllowOverride All`, the `disable_functions` of E87; Playwright 1.66 and fetch probes.

```apache
# application folder
RewriteEngine On
RewriteRule ^(.*)$ public/$1 [L]
# public/.htaccess: the file of symfony/apache-pack
```

Observed:
- Setup, login and dashboard work; all assets load as `/assets/...`; Turbo keeps the window; the Live Component of the member list posts to `/_components/Core:DataList` and renders again. The base URL is empty, so no setting is needed.
- 24 probes returned no file content (`/.env.local.php`, `/var/data/modules.json`, `/vendor/autoload.php`, `/composer.json`, `/src/Kernel.php`, `/bin/console`, `%2e%2e` variants): each a 404 of the application or a 403.

Consequence (pitfalls):
- A refusing `.htaccess` in a top-level folder also blocks public addresses whose first segment has that name, because Apache checks the folder before the rewrite: one in the source folder `assets/` made every `/assets/...` a 403. The rewrite alone already keeps everything outside `public/` unreachable.
- Chromium in the Playwright container refused the host name `web`; an alias with a dot works, as the end-to-end setup uses.

## E91 Time limits and disabled functions against the slice of background work

- Result: partly refuted
- Checked on: 2026-12-20
- Status: valid
- By: experiment. PHP 8.5.14 with `-d disable_functions=set_time_limit,ignore_user_abort`.

Observed:
- Calling a disabled function throws `Error: Call to undefined function`; `function_exists` is false; `ini_set('max_execution_time', ...)` still works.
- `src/File/FileDownload.php`, `src/Mail/MailSettingsController.php` and `src/Module/ModuleProcess.php` call `set_time_limit` unguarded.
- `max_execution_time` counts CPU time on Linux: `sleep(3)` under a limit of 1 s kept running. Waiting for SMTP or the database meets only the hoster's wall-clock cut, which runs no shutdown function.
- The time limit of the Messenger worker is checked between messages only.
- `vereinshafen:cron` through a console `Application` inside an Apache request ended with 0 without `pcntl` (empty queue).

Consequence:
- Both functions are called through a helper that does nothing where they are disabled.
- A handler works in parts of a few seconds; a killed request leaves its message to be handled again after the redelivery time (E31).

## E92 One firewall and one login form for two account kinds

- Result: confirmed
- Checked on: 2026-12-20
- Status: valid
- By: reading the Symfony 7.4 source in `vendor/` and the security code in `src/`; no experiment.

Read:
- Today the firewall `main` uses `form_login` and `login_throttling` with the `entity` provider for `Admin`. Seven places check `ROLE_ADMIN` (`MailSettingsController`, `MailTemplateController`, `AreaController`, `MailList`, `FailedMailList`, `AreaList`, `CoreMenu`); `MailSettingsController` and `PasswordController` assert an `Admin`.
- `ContextListener::refreshUser` drops the token when the provider throws `UserNotFoundException`; `hasUserChanged` compares password, identifier and roles, and any change ends the session.
- `CheckCredentialsListener` refuses a user whose `getPassword()` is null. Throttling uses the name typed into the form.

Consequence:
- Only the user provider is replaced: one provider that asks the account providers by priority and reloads by key. `form_login`, CSRF, throttling and logout stay.
- The identifier is the key (`admin`, `member:<id>`), so a changed e-mail address does not end the session; principals carry the password hash, so the account providers need no password check of their own. The provider implements `PasswordUpgraderInterface`.
- The `Compose` component of `mass_mail` stores `getUserIdentifier()`, which becomes the key in place of the user name.

## E93 One guard row, locked shared by writers and exclusively by closing, keeps a closed year closed; a second check after the write does not

- Result: confirmed for the guard row; refuted for the second check
- Checked on: 2026-12-20
- Status: valid
- By: experiment. PHP 8.5, ORM 3.8.0, DBAL 4.6.0 with the entities `Booking`, `BookingPart`, `Account`, `Area` of the product and a copy of the write pattern of `BookingService`; PostgreSQL 19.0 (READ COMMITTED), MariaDB 12.3.4 and 11.8.10 (REPEATABLE READ, `innodb_snapshot_isolation=ON`). Two to five PHP processes start within 2 ms of each other, with random pauses of 0 to 2.5 ms after the locks and before the commit. A write counts as "after close" when it takes `hrtime()` as the last line inside its transaction and that is later than the moment the commit of the closing returned.

Cases, 100 rounds each per database: create; area transfer; attach and remove a receipt; split and move of one booking; two crossed moves between 2025 and 2026 with both years closing; a pair across the two years marked from both sides with both years closing; two moves and a pair on the same two rows with both years closing.

| How the year is protected | PostgreSQL | MariaDB |
|---|---|---|
| Check before the write only | written after close in every case (10 to 71 of 100 rounds' writes) | the same (11 to 85) |
| Plain second check after the write | still up to 37 | still up to 38 |
| Second check as a locking read | still up to 23: there is no row to lock | 0, because the gap is locked; but `DeadlockException` 1020 in 39 to 42 of 100 rounds of split and move |
| A row per year, locked one by one | 0 | 0, but can deadlock, see E95 |
| **One guard row** | **0, no exception** | **0, no exception** |

The guard row again with closing spread over 25 ms, so that most writes get through and meet each other: 300 rounds per case and database, 0 written after close, 0 exceptions, slowest round 54 ms.

The hole of the second check, step by step: the writer inserts and checks (nothing closed), the closing inserts its row and commits, the writer commits. Both succeed.

```php
#[ORM\Entity] #[ORM\Table(name: 'finance__year_guard')]   // one column: id, not generated
// writer, first statement of the transaction
$ids = $em->createQuery('SELECT g.id FROM '.YearGuard::class.' g WHERE g.id = 1')
    ->setLockMode(LockMode::PESSIMISTIC_READ)->getSingleColumnResult();   // [] => LogicException, never go on
// closing: the same with PESSIMISTIC_WRITE, then check, then persist(new ClosedYear(...))
```

Pitfalls:
- **A missing guard row locks nothing and says nothing.** Treat an empty result as a programming error.
- The row is written in `postUp()` (`addSql()` is forbidden), guarded: insert only when the table is empty, as `Version20261225000000` does for the categories. The table needs an entity, or `SchemaContractTestCase` reports it.
- The shared lock is `FOR SHARE` on PostgreSQL and `LOCK IN SHARE MODE` on MariaDB; the ORM lock mode writes the right one, hand-written SQL has to tell them apart.
- **Closing must never run inside a transaction that already holds the guard shared.** Two transactions going from shared to exclusive deadlock on both databases (40P01 / 1213).
- A writer that arrives while a closing waits passes it on PostgreSQL and queues behind it on MariaDB. The closing waits for running writes only; a long import in one transaction delays it, and on MariaDB delays every new writer too while a closing waits.
- Two closings of the same year: the second waits for the guard, then sees the year as closed. It must check after the lock; an insert without the check is a `UniqueConstraintViolationException`.

## E94 The order is guard, bookings, closed years; the check then sees a year closed a moment ago

- Result: confirmed
- Checked on: 2026-12-20
- Status: valid
- By: experiment, step by step with two connections; databases as in E93

| Order inside the transaction | PostgreSQL | MariaDB |
|---|---|---|
| Guard shared (waits for a running closing), then closed years, plain or locking | sees the year | sees the year |
| Guard, **plain** closed-year check, then the booking lock, while the booking was changed in between | works | the booking lock fails with `DeadlockException` 1020 |
| Guard, **locking** closed-year check, then the booking lock, same situation | works | works |
| Plain SELECT on any table, then a year is closed, then guard, then **plain** check | sees the year | **sees nothing: the year counts as open** |
| The same with a **locking** check | sees the year | `DeadlockException` 1020, nothing is written |

Reason: on MariaDB a locking read takes no snapshot, so the guard does not violate E82; the first plain SELECT does. That the guard lock succeeds does not prove that the snapshot is fresh.

```php
$em->wrapInTransaction(function () use (...) {
    $guard->shared();                              // 1. first statement
    $rows = $bookings->lock($ids);                 // 2. E82; left out by create() and createAreaTransfer()
    $closed = $em->createQuery('SELECT c.year FROM '.ClosedYear::class.' c WHERE c.year IN (:years) ORDER BY c.year')
        ->setParameter('years', $years)            // years of all locked rows plus the new date
        ->setLockMode(LockMode::PESSIMISTIC_READ)->getSingleColumnResult();   // 3.
    if ($closed !== []) { throw new BookingRefusedException(BookingRefusal::YearClosed); }
    // 4. only now lazy loads, right checks that query, and the write
});
```

Consequence:
- `create()` and `createAreaTransfer()` need steps 1 and 3 as well: without them they wrote into the closed year in 38 to 55 of 100 rounds.
- The same step goes into `update`, `split`, `markTransfer`, `unmarkTransfer`, `attachReceipt`, `removeReceipt` and `BookingIntake::commit`. The receipt methods have to lock the booking too.
- The years come from the locked rows, never from entities loaded before: the date may have changed while waiting.
- A check outside the transaction may serve for a friendly page (hide the button), never as the protection.
- An outer transaction (import) takes the guard as its own first statement, before any plain SELECT. Taking it again inside is harmless on both databases, also while a closing waits and inside a savepoint.
- On PostgreSQL rolling back to a savepoint gives up a lock taken after it, so every call takes the guard again and does not rely on an earlier one.

## E95 Moves between years and pairs across years do not deadlock with one guard row; a lock per year can

- Result: confirmed for the guard row; refuted for a row per year
- Checked on: 2026-12-20
- Status: valid
- By: experiment; the random cases are those of E93, the deadlock was produced step by step

With one guard row there is no order of years to keep: writers share it, all bookings are locked in one query in id order, the closed years are read in one query. Over 400 rounds per database each for crossed moves, for the reversed pair across the years, and for both together on the same rows, with both years closing: no deadlock, no exception.

With an always existing row per year, locked one after another:
1. Writer A holds 2025 shared, writer B holds 2026 shared.
2. One closing waits for 2025, another for 2026, both exclusively.
3. A asks for 2026, B asks for 2025.

On MariaDB a new shared request queues behind the waiting closing, so this is a circle: one closing got `DeadlockException` 1213. On PostgreSQL both writers pass the waiting closings and nothing fails. The random rounds did not hit it, so a test would not find it. A row per year would also have to be created for every new year.

Consequence for a pair whose sides lie in different years: marking, unmarking and re-pairing check the years of all locked rows, the former partner included, and refuse when one of them is closed.

## E96 The loser gets the normal refusal; only a conflict inside `flush()` on MariaDB breaks the connection

- Result: confirmed
- Checked on: 2026-12-20
- Status: valid
- By: experiment with ORM and DBAL as in E93

| Situation | PostgreSQL | MariaDB |
|---|---|---|
| Year closed meanwhile, guard row | `BookingRefusedException` (own check) | the same |
| Guard not free within the lock timeout | waits without limit; with `lock_timeout` a plain `DriverException` 55P03, not a `RetryableException` | `LockWaitTimeoutException` 1205 after 50 s by default; nesting level 0, connection usable |
| Stale snapshot (plain SELECT first) | does not happen | `DeadlockException` 1020 |
| Deadlock in a `flush()` inside `wrapInTransaction()` | `DeadlockException` 40P01, level 0, next transaction works | `DriverException` 1305 whose `getPrevious()` chain ends in `DeadlockException` 1213; level stays 2, the next transaction fails with 1305 again |

State after a refusal thrown inside `wrapInTransaction()`, all three databases:
- The transaction is rolled back, the nesting level is 0, the connection works.
- The entity manager is closed: `find()` still works, so the form page can be shown again; `persist()` throws `EntityManagerClosed`. A new manager on the same connection (in the application `ManagerRegistry::resetManager()`) writes normally.
- Inside an outer transaction the level goes back to that of the outer one, whose own SQL commits; but the entity manager is closed for the caller too.

Turning a broken connection back into a working one, if ever needed: look through `getPrevious()` for `DeadlockException` instead of catching it, then `$connection->close()` (level 0, reconnects by itself). The next write succeeded after that.

Consequence: no conversion code is needed for closing a year; with the guard row no database exception occurred. The existing `catch (BookingRefusedException)` of the controllers suffices, with a new reason such as `YearClosed`. An import that wants to go on after a refused booking checks first instead of catching the refusal.

## E97 The image recognises HEIC and HEIF; a PDF with bytes before its header mostly stays a PDF

- Result: confirmed, with exceptions for PDFs (extends E66)
- Checked on: 2026-12-20
- Status: valid
- By: experiment. `git archive HEAD` unpacked, one admin controller and one template added, built with the project's `Dockerfile` (target `app`), PostgreSQL 19, network alias `vereinshafen.test`; PHP 8.5.14, libmagic 5.46, Turbo 8.0.23; Playwright 1.66.1 with Chromium 161, Firefox 162, WebKit 27.2 (the end-to-end tests of the project run Chromium only).

Observed with `MimeTypes::getDefault()->guessMimeType($path)` in the installation image:

| File | Type |
|---|---|
| JPEG, PNG, WebP (lossy and lossless), made with gd | `image/jpeg`, `image/png`, `image/webp` |
| Original photos of an iPhone 8 and an iPhone 11 Pro (brand `heic`) | `image/heic` |
| Sony camera `.heif` (brand `heix`) | `image/heic` |
| HEIF with brand `mif1`, `heim` or `heis` | `image/heif` |
| Brand `hevc` / `hevx`, and `msf1` | `image/heic-sequence`, `image/heif-sequence` |
| AVIF, GIF, BMP | `image/avif`, `image/gif`, `image/bmp` |
| PDF; PDF after a line break, a UTF-8 BOM, 16 to 1000 bytes of text, or a printer (PJL) header | `application/pdf` |
| PDF after 2000 bytes of text, or after mail headers (`Content-Type: ...`) | `text/plain` |
| PDF after control characters or NUL bytes | `application/octet-stream` |
| PDF after HTML; an HTML file named `.pdf` | `text/html` |
| JPEG named `.pdf` | `image/jpeg` |

Repeat: the real photos are `heic/IMG_1034.heic`, `heic/IMG_2927.HEIC`, `heic/cheers_1440x960.heic` and the Sony file under `heif/` in the GitHub repository `drewnoakes/metadata-extractor-images`. The other brands are `IMG_2927.HEIC` with bytes 8 to 11 replaced. The PDFs are a minimal PDF with bytes put in front.

Consequence:
- Receipts accept `application/pdf`, `image/jpeg`, `image/png`, `image/webp`, `image/heic`, `image/heif`. Without `image/heif`, files with the brand `mif1` would be refused.
- `Assert\File(mimeTypes: [...])` uses the same detection as `FileStorage`, so the check and the stored type agree.
- The few PDFs that are not recognised get the normal "wrong type" message. No detection of our own.
- Not checked: whether iPhone Safari converts a HEIC photo to JPEG before the upload. Both types are accepted, so it does not matter.

## E98 A plain form with a file field works through Turbo: 303 after success, 422 with the message at the field

- Result: confirmed in Chromium, Firefox and WebKit (extends E64)
- Checked on: 2026-12-20
- Status: valid
- By: experiment, setup as in E97

```php
$form = $this->createFormBuilder()->add('file', FileType::class, ['required' => false, 'constraints' => [
    new Assert\NotNull(message: '...'),
    new Assert\File(mimeTypes: [/* E97 */], mimeTypesMessage: '...')]])->getForm();
$form->handleRequest($request);
if ($form->isSubmitted() && $form->isValid()) {
    $storage->store('finance', $form->get('file')->getData());
    return $this->redirectToRoute('...', [], 303);
}
return $this->render('...', ['form' => $form], new Response(null, $form->isSubmitted() ? 422 : 200));
```

Template: `form_start(form, {attr: {novalidate: 'novalidate'}})`, a loop over `form.vars.errors`, `<twig:Core:FormRow :field="form.file" />`, `form_rest(form)`, `Core:Button type="submit"`.

Observed (every POST was a `fetch` by Turbo, and the page was never reloaded):
- PDF, HEIC and a 5 MB file: 303, the new page shows the flash message.
- No file, or a text file: 422, message at the field.
- 26 MB (over `upload_max_filesize`): 422, at the field "Die Datei ist zu groß. Die maximal zulässige Größe beträgt 25 MiB." This is Symfony's own text.
- A second attempt on the 422 page works, CSRF token included.

Consequence:
- `Core:FormRow` renders the file field as it is. `Core:FileUpload` has no error text and is not needed here.
- Set `mimeTypesMessage`: the default text lists the technical type names.
- Pitfall: a controller method named `file` collides with `AbstractController::file()`, a fatal error when the cache is built.

## E99 Over `post_max_size`, Firefox and WebKit show nothing: the size has to be checked in the browser

- Result: refuted that the 422 page of E64 always arrives
- Checked on: 2026-12-20
- Status: valid
- By: experiment, setup as in E97

Observed with a 31 MB file (`post_max_size` 30M), sent directly to FrankenPHP over HTTP/1.1:
- Chromium, 5 of 5: 422, "Die hochgeladene Datei ist zu groß. Versuchen Sie bitte eine kleinere Datei hochzuladen."
- Firefox, 4 of 4 (`NS_ERROR_NET_RESET`), and WebKit, 4 of 4 (`Broken pipe`): no response. The spinner disappears, the button is free again, and there is no message. Turbo fires `turbo:fetch-request-error` on the form.
- Cause: PHP does not read a body that is too large. The server answers and closes the connection while the browser is still sending. `curl` and Chromium still read the answer. Not checked behind a reverse proxy.
- A check in the browser works in all three: message at the field, no POST, and a smaller file chosen afterwards is saved.
- Reading the body to the end in PHP (`fread` on `php://input` before the form) also cures it, 6 of 6. It makes the server accept any amount of data, though, and falls under the 30 s limit of E63.

```js
document.addEventListener('change', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || input.type !== 'file' || !input.dataset.maxSize) return;
    // remove an old message; then:
    if ([...input.files].some((file) => file.size > Number(input.dataset.maxSize))) {
        input.value = '';   // plus class is-invalid and a div.invalid-feedback.d-block with input.dataset.maxSizeMessage
    }
});
```

Consequence:
- The file field carries `data-max-size` (`UploadedFile::getMaxFilesize()`, E65) and the translated message. One small script in the core shows it, so the file import can use it too.
- The 422 page with `form.vars.errors` stays for browsers without the script. No reading of the body in PHP.
- An end-to-end test in Chromium does not notice this problem.

## E100 A double click stores a file once; only a click between the answer and the new page gets through

- Result: confirmed for a double click, with a small gap
- Checked on: 2026-12-20
- Status: valid
- By: experiment, setup as in E97

Observed (all three browsers unless noted):
- Turbo disables the submit button while it sends. `dblclick()` gives 1 POST and 1 file, also with a slow server (1.5 s) and a slow page after the redirect (1.5 s). The button followed by Enter in a text field also gives 1.
- Turbo enables the button again when the answer is there, some 15 to 60 ms before the new page shows. Two mouse clicks 20 to 400 ms apart (20 tries per browser): 0 extra files in Chromium and Firefox, 1 in WebKit. A click every 5 ms for 4 s: up to 11 files.
- With the following lines, every one of these cases gives exactly 1 file:

```js
document.addEventListener('turbo:submit-end', (event) => {
    const { success, formSubmission } = event.detail;
    if (success && formSubmission.submitter) formSubmission.submitter.disabled = true;
});
```

- The button is enabled on the next page and after going back, also when the redirect leads to another page.

Consequence:
- Add these lines to the existing `turbo:submit-end` listener in `assets/button_loading.js`. They help every form of the application.
- No token or duplicate check on the server.
- The lines were tested with HTML answers only. A form answered with a Turbo Stream or a download would keep its button disabled.

## E101 A download link needs `data-turbo="false"`; Playwright then sees one download event

- Result: confirmed
- Checked on: 2026-12-20
- Status: valid
- By: experiment, setup as in E97

Observed with `FileDownload::response()` behind a link, the same in all three browsers:

| Link | Requests per click | Download events | Page afterwards |
|---|---|---|---|
| plain | 2 (`fetch`, then `document`) | 1 | still works, but the progress bar and `aria-busy="true"` stay |
| `data-turbo="false"` | 1 (`document`) | 1 | unchanged and usable, no reload |
| `target="_blank"` | not recorded | 1 | usable; a tab stays open in headless Chromium and WebKit |

- Turbo also sends prefetch requests for a plain link when the mouse is over it (`X-Sec-Purpose: prefetch` in the server log), so a receipt can be delivered without a click.
- Two separate clicks on the link with `data-turbo="false"` (50 to 700 ms apart) give two downloads.
- After `dblclick()` on it, Chromium gives one download, but every later Playwright locator call hangs at "waiting for navigation to finish". The link to another page still worked when clicked by script. Firefox and WebKit are not affected.

Consequence:
- `<twig:Core:Button data-turbo="false" href="...">`, or the same attribute on an `<a>`, for every link to a receipt, as the export button has it.
- For FIN-15:

```ts
const download = page.waitForEvent('download', { timeout: STEP_TIMEOUT });
await page.getByRole('link', { name: '...' }).click({ timeout: STEP_TIMEOUT });
expect((await download).suggestedFilename()).toBe('...');
```

- One click, no `dblclick()`. A receipt with a missing file or without the right answers with a normal full error page, because Turbo is not involved (follows from the attribute, not tested).

## E102 genkgo/camt 2.x installs cleanly on PHP 8.5 and reads the bank's camt.052.001.08 files

- Result: confirmed
- Checked on: 2026-12-20
- Status: valid
- By: experiment in the tools container (PHP 8.5.14) on a copy of composer.json/lock, with three real camt.052.001.08 ZIPs of the club's bank (53 XML files)

- `composer require genkgo/camt:^2` gave 2.11.0 and added jschaedl/iban-validation 3.2 and moneyphp/money 4.10; no locked package changed.
- The library picks `Camt052\MessageFormat\V08` and returns `Camt052\DTO\Report`; camt.053 returns `Camt053\DTO\Statement`; both extend `RecordWithBalances`, so one code path serves both.
- XSD validation passes on all bank files (about 3.7 ms per file, 0.4 ms without); `disableXsdValidation()` is not needed.

## E103 Field mapping of a camt record and entry through genkgo/camt

- Result: confirmed, with pitfalls
- Checked on: 2026-12-20
- Status: valid
- By: experiment, setup as in E102

- Own IBAN: `getAccount()->getIban()`. Balances: type strings `'opening'` (OPBD) and `'closing'` (CLBD), signed `Money`, date from `Bal/Dt/Dt`.
- Entry: `AcctSvcrRef` present in every entry and unique across all files; status `'BOOK'`; amount a signed `Money`; `BookgDt` and `ValDt` are plain dates (`format('Y-m-d')` is timezone-safe). `BookgDt` is optional in the XSD and comes back null when missing: such an entry is unreadable.
- Counterparty: both Creditor and Debtor are always returned; take the Debtor for credits and the Creditor for debits, chosen with `instanceof`, not by position. Fee and card debits can have no party at all.
- Purpose: `getUnstructuredBlocks()` gives every `Ustrd` line (up to 17 seen) and they must be joined; the deprecated `getMessage()` gives only the first. `AddtlNtryInf` is a booking-type label (e.g. GUTSCHRIFT ÜBERWEISUNG), only a fallback.
- Several `TxDtls` stay one `Entry` with several `EntryTransactionDetail`; the bank files never had more than one.

## E104 genkgo/camt cannot tell an unrecognised file from a broken one

- Result: confirmed
- Checked on: 2026-12-20
- Status: valid
- By: experiment, setup as in E102

- One `ReaderException` covers an unknown namespace, XML without namespace and broken XML; broken XML first raises PHP warnings, which Symfony turns into `ErrorException`. An empty string throws `ValueError`, a counterparty IBAN with a bad checksum throws `InvalidArgumentException` (the whole file fails), an unknown currency throws a Money exception.
- Without XSD validation, a missing `CdtDbtInd` yields a positive amount and a missing `Amt` yields 0, silently.
- Consequence: decide recognition by the camt namespace in the file head; load the DOM ourselves (`libxml_use_internal_errors(true)`, `LIBXML_NONET`) and pass it to `Reader::readDom()`; after recognition any `\Throwable` means "recognised but unreadable"; an entry without credit/debit indicator, amount or booking date is unreadable.

## E105 Synthetic camt.052/053 V08 fixtures read like the bank's files

- Result: confirmed
- Checked on: 2026-12-20
- Status: valid
- By: experiment, setup as in E102, with invented documents

- Smallest set the library reads: `Document@xmlns`, `GrpHdr/CreDtTm`, `Rpt|Stmt/CreDtTm`, `Acct/Id/IBAN`, per entry `Amt@Ccy`, `CdtDbtInd`, `Sts/Cd`, `BookgDt/Dt`. To pass the XSD add `GrpHdr/MsgId`, `Rpt|Stmt/Id`, `Ntry/BkTxCd` (may be empty); camt.053 also needs one `Bal`.
- IBANs in fixtures need valid check digits, or the library throws.

## E106 The bank's CAMT ZIPs are flat lists of one file per day; read them in memory

- Result: confirmed, with a correction
- Checked on: 2026-12-20
- Status: valid
- By: experiment, setup as in E102

- ZIP names: `YYYYMMDD-YYYYMMDD-<8 digits>-camt52v8Booked.ZIP` (upper-case extension, so compare case-insensitively). Entries: `YYYY.MM.DD.xml` with dots, flat, ascending by name; 3 to 28 entries, at most about 103 KB unpacked per ZIP.
- The entry-name date equals the closing-balance date and every booking date in the file; `CreDtTm` is the export time and differs per file, so it must not decide which file is latest. Latest is the greatest closing-balance date, ties broken by entry name.
- `ZipArchive::getFromIndex()`/`getStream()` give the same bytes as `extractTo()`. Reading in memory needs no temporary folder and avoids path tricks in entry names; limit the number of entries, accept only flat `*.xml` names without `/` or `..`, and cap the size per entry and in total while reading through `getStream()` + `fread` (the declared size can lie).

## E107 The PayPal activity download (German) is the English default report with translated headers

- Result: confirmed
- Checked on: 2026-12-20
- Status: valid
- By: experiment on one real German PayPal activity download (41 columns, 23 rows) and PayPal's developer documentation (activity download, changed fields, T-codes)

- UTF-8 with BOM, comma separated, every field quoted, CRLF. The 41 columns are the English default header in the same order, e.g. Datum = Date, Uhrzeit = Time, Zeitzone = TimeZone, Brutto = Gross, Gebühr = Fee, Netto = Net, Guthaben = Balance, Transaktionscode = Transaction ID, Zugehöriger Transaktionscode = Reference Txn ID, Auswirkung auf Guthaben = Balance Impact, Zollnummer = Custom Number. Only 15 columns are mandatory (Balance, Subject, Note and Balance Impact can be removed), so read columns by header name.
- Balance Impact: Haben = Credit, Soll = Debit; the German word for Memo was not observed. Status: Abgeschlossen = Completed, Wird bearbeitet = Pending; a pending withdrawal already reduces the balance.
- Gross and Net are signed; Fee is negative or 0,00; Net = Gross + Fee in every row; Balance is the running balance after the row (documented as possibly "...").
- German format: `DD.MM.YYYY`, `HH:MM:SS`, decimal comma, leading minus (thousands separator not observed); English per documentation `M/D/YYYY` with decimal point. The time zone column mixes `CEST` and `GMT+01:00`: a display string.
- Row order is not reliable (the sample is oldest first, older documentation says newest first): sort by date and time, file position as tie-breaker. Refunds point to the original through Reference Txn ID; currency conversion gives one row per currency.

## E108 league/csv 9 reads the PayPal file; a non-CSV file raises no error

- Result: confirmed
- Checked on: 2026-12-20
- Status: valid
- By: experiment, setup as in E102, league/csv 9.31.1 (installs without changing locked packages), with invented German and English CSVs

- `Reader::from($path, 'r')` with `setHeaderOffset(0)`; the input BOM is skipped by default (never call `includeInputBOM()`, the first key then keeps the BOM). Quoted commas, doubled quotes and embedded newlines read correctly.
- Duplicate headers and an empty file raise `SyntaxError`, a missing file `UnavailableStream`. Binary, semicolon-separated, unclosed-quote and Latin-1 files read silently; short rows are padded with null, long rows truncated.
- Consequence: catch `League\Csv\Exception`, check the header for the required columns and valid UTF-8, treat null in a required field as an unreadable row. German and English files give the same records after mapping headers and parsing amounts and dates.

## E109 Dompdf 3.1 renders German statements from a read-only vendor/, safely, with page numbers

- Result: confirmed (one table of 1000 rows needs more than 128 MB)
- Checked on: 2026-12-20
- Status: valid
- By: experiment on the tools image (PHP 8.5.14), Composer 2.11.4, dompdf v3.1.6, run with `docker run --rm --user $(id -u):$(id -g) -v "$PWD":/app --entrypoint php vereinshafen-tools-php:latest <script>` in a copy of composer.json/lock

- Install: `composer require dompdf/dompdf:^3.1` adds dompdf 3.1.6, php-font-lib 1.0.2, php-svg-lib 1.0.2, sabberworm/php-css-parser 9.5.0 without updates; masterminds/html5 moves from dev to normal packages.
- Text: option `defaultFont => 'DejaVu Sans'` plus CSS `font-family: "DejaVu Sans"` renders €, umlauts, ß, U+2212, U+00A0, – and „“; the default `serif` (core Times, not embedded) lacks U+2212. Subsetting is on by default.
- Folders: default fontDir/fontCache is `vendor/dompdf/dompdf/lib/fonts`, tempDir `sys_get_temp_dir()`. With vendor/ mounted read-only rendering works both with defaults (the metrics cache write fails silently, metrics parsed each run) and with fontDir, fontCache, tempDir under `var/dompdf/` (only `DejaVuSans*.ufm.json` is written there).
- Page numbers: a `page_script` closure `(int $pageNumber, int $pageCount, Canvas, FontMetrics)` set after `render()` and before `output()` writes "Seite X von Y" without `isPhpEnabled`; `page_text` with `{PAGE_NUM}`/`{PAGE_COUNT}` is simpler. `<thead>` repeats on every page.
- Safety: `isRemoteEnabled` and `isPhpEnabled` default to false (no request reached a local HTTP server); default chroot is `vendor/dompdf/dompdf`; with chroot set to the template folder, files outside are refused. Warnings go to the global `$_dompdf_warnings`, not exceptions.
- Cost: 100 rows (3 pages) 0.25 s / 36 MB; 500 rows 1.1 s / 76 MB; 1000 rows in one table 3.0 s / 148 MB (fatal in `Cellmap.php` at 128M); the same rows as 10 tables of 100 1.7 s / 84 MB. Consequence: split long statements into several tables (per section or block of rows).
- Tests: content streams are FlateDecode (inflate with `gzuncompress`, not `gzinflate`); text is UTF-16BE (Identity-H) inside `( ) Tj` / `[ ] TJ` with PDF escapes, so a plain `strpos` fails even with `compress => 0`. A ~30 line helper extracts it: match `/<<(.*?)>>\s*stream\r?\n(.*?)\r?\nendstream/s`, inflate if `/FlateDecode`, collect Tj/TJ strings, unescape `\ooo` and others, `mb_convert_encoding(..., 'UTF-8', 'UTF-16BE')`.

## E110 OpenSpout 5.16 writes euro amounts as exact number cells, bold rows and column widths

- Result: confirmed (not looked at in Excel or LibreOffice; widths checked in the XML)
- Checked on: 2026-12-20
- Status: valid
- By: experiment with openspout v5.16.0 in the `php` service of `compose.tools.yaml`

- Amounts: `Cell::fromValue($cents / 100, (new Style())->withFormat('#,##0.00 "€"'))` with `ini_set('precision', '-1')` (as `SpreadsheetWriter` does) stores exact two-decimal numbers for 18 values up to 1234567890123 cents; at precision 14, 999999999999999 cents is written as `10000000000000`. `#,##0.00 €` and a `[Red]` variant work too.
- Styles are told apart by object identity: create each style once per file and reuse it (a new Style per cell gave 59 style entries for 57 cells).
- Reader: cells via the public `$row->cells` (no `getCells()` in 5.x); the cell is a `NumericCell` with the float value, int for whole euros (compare `(int) round($v * 100)`); the euro format is not taken for a date. The format string is only visible in `xl/styles.xml` of the zip.
- Rows: `Row::fromValuesWithStyle([...], $bold, detectFormulas: false)`; a cell style replaces the row style, so a bold sum cell needs one style with bold and format. `addRow(new Row([]))` leaves a blank row; the reader skips it unless `new Reader(new \OpenSpout\Reader\XLSX\Options(SHOULD_PRESERVE_EMPTY_ROWS: true))`.
- Widths: `$writer->getCurrentSheet()->setColumnWidth(40, 1)` and `setColumnWidthForRange(16, 2, 4)` (columns from 1, width in characters) work even after rows were added; avoid `Options(DEFAULT_COLUMN_WIDTH: ...)`, it adds `defaultRowHeight="0"`. "-12.345.678,90 €" needs 16 characters.

## Common setup of the experiments of phase 19 (2026-12-21)

The release tree is the `build` stage of the `Dockerfile` (`docker build --target build`), copied into `php:8.5-apache` (PHP 8.5.14 `apache2handler`, Apache 2.4.72) at another path than `/app`, then `rm -rf var/cache .env var/data/*`. Extensions through `install-php-extensions pdo_pgsql pdo_mysql intl zip bcmath gd`, OPcache on, `DocumentRoot public/` with `FallbackResource /index.php`. `php.ini`: `memory_limit = 128M`, `max_execution_time = 60`, `disable_functions = exec,passthru,shell_exec,system,proc_open,popen,proc_close,proc_get_status,proc_terminate,proc_nice,pcntl_exec,dl,set_time_limit,ignore_user_abort`. Databases `postgres:19` and `mariadb:11.8`. Browser checks with Playwright 1.66.1 (`mcr.microsoft.com/playwright:v1.66.1-noble`), host name `web.test` via `--add-host` (Chromium refuses `web`).

## E111 Migrations and the module start check run inside web requests without ModuleProcess

- Result: confirmed
- Checked on: 2026-12-21
- Status: valid
- By: experiment, common setup of phase 19; each step a probe script that boots its own kernel in the request and runs the migrations of one owner, the start check or a trial.

Observed (PostgreSQL / MariaDB):
- core migrations incl. building the bare kernel's cache: 1.34 s, 18 MB / 0.95 s, 16 MB; members 0.16 / 0.36 s; login 0.06 / 0.07 s; finance 0.34 / 0.82 s; mass_mail 0.16 / 0.29 s (2 to 8 MB each).
- Start check cold 2.0 s, 32 MB / 1.84 s, 30 MB; warm about 0.65 s, 28 MB; trial of a single core module about 1.3 s, 24 to 26 MB.
- Today `ModuleProcess::run()` calls `set_time_limit` and `proc_open` unguarded, and `ModuleIntake::takeCore()` reads the core manifests through `ModuleProcess::describe()`.

Consequence:
- Setup runs each owner's migrations, the start check and trials as steps of their own, in a kernel booted in the request; both `ModuleProcess` paths need an in-request alternative where `proc_open` is disabled.

## E112 The archive build compiles the assets of the core modules; install compiles nothing

- Result: confirmed
- Checked on: 2026-12-21
- Status: valid
- By: experiment, common setup of phase 19; Chromium ran setup and login and opened `/finance`, `/finance/import`, `/finance/accounts`, `/members`, `/mass-mail`, `/mass-mail/new`.

Observed:
- The build stage without `modules.json` puts the scripts of `finance`, `login`, `mass_mail` and the finance styles into `public/assets`; every `/assets/` request answered 200, no failed request, no console error.
- `md5sum` over the 51 files of `public/assets` was the same before and after setup.

Consequence:
- The archive ships `public/assets` compiled at build time; a module added later still needs its assets compiled (not covered).
- Pitfall: the setup and login forms use stateless CSRF (double-submit cookie); a plain `curl` POST gets 422, test with a browser.

## E113 The first request on the unpacked tree builds the kernel cache by itself in about 1.6 s

- Result: confirmed
- Checked on: 2026-12-21
- Status: valid
- By: experiment, common setup of phase 19, real `public/index.php`, `.env.local.php` in the tree, `var/cache` removed, Apache restarted (cold OPcache), core tables present.

Observed:
- First `GET /setup` 1.47 to 1.58 s and 24 MB, later 0.04 s; with and without `modules.json` the same cache directory (an empty intake hashes like the absent file).
- Six parallel first requests: all 200 in about 1.57 s, one cache directory (Symfony's `.lock` file next to the container serialises them; on storage without working `flock`, E89, untested).
- Far below the lowest request limit in `research/shared-hosting.md` (20 s).

Consequence:
- No separate cache warm-up step is needed. A readiness probe through `index.php` already builds the cache; time only static files before a measured request.

## E114 serverVersion from the server's own version string, and URL encoding in DATABASE_URL

- Result: partly refuted
- Checked on: 2026-12-21
- Status: valid
- By: experiment, DBAL 4.6 in the common setup of phase 19, a `DATABASE_URL` in `.env.local.php` read through `%env(resolve:DATABASE_URL)%`.

Observed:
- DBAL accepts `serverVersion=11.8.10-MariaDB-ubu2404` and `19.0 (Debian 19.0-2.pgdg13+1)` and picks the right platform.
- A MariaDB version without `MariaDB` in it silently selects the MySQL 8.4 platform; an empty value gives MySQL on MariaDB and an exception on PostgreSQL.
- `resolve:` reads `%...%` as a parameter reference: any URL-encoded character in the URL (a password with special characters, the encoded PostgreSQL version string) fails with `ParameterNotFoundException`.

Consequence:
- The installer writes the credentials with `rawurlencode()` and then doubles every `%` to `%%` (tested with a password with special characters).
- `serverVersion` is a short form of the reported string (`11.8.10-MariaDB`, `19.0`); leaving it out (auto-detection) works too.

## E115 A lease on core__lock can be taken before the core migrations have run

- Result: confirmed, with two pitfalls
- Checked on: 2026-12-21
- Status: valid
- By: experiment, common setup of phase 19: `(new LockFactory(new DoctrineDbalStore($conn, ['db_table' => 'core__lock'])))->createLock('vereinshafen-setup', $ttl, false)->acquire(false)` on an empty database, then a core migration that creates `core__lock` with `ensureTable`/`ensureColumn` (`key_id` string 64, `key_token` string 44, `key_expiration` unsigned integer), and the reverse order.

Observed:
- The store creates the table itself; the lease holds across requests; the migration then runs without conflict and keeps the lease row; both orders give the same columns; TTL expiry works.
- Six parallel first acquires on an empty database: exactly one wins; the losers get `false` or `LockAcquiringException` (the ones that lost the race to create the table).
- On a MariaDB database with `latin1` default the store-created table gets `latin1_swedish_ci` (its `createTable()` ignores the default table options), and the migration leaves it so; `core__migration_versions` already behaves the same, content is ASCII, nothing breaks.

Consequence:
- Setup takes the lease first, then runs the core migrations; `LockAcquiringException` from `acquire()` counts as "busy"; `autoRelease=false` and a TTL above the longest step.

## E116 An organisation Pages repository publishes whatever branch is pushed first

- Result: unclear, very likely (documentation and community reports; a push was not allowed)
- Checked on: 2026-12-21
- Status: valid
- By: read-only `gh api repos/vereinshafen/vereinshafen.github.io` (`default_branch: main`, `size: 0`, `has_pages: false`, no branches, `.../pages` 404, organisation plan free), GitHub Pages docs (publishing source, Jekyll), older docs and community reports on the first pushed branch.

Observed:
- Older docs say the first push to the default branch of `<owner>.github.io` switches Pages on (source: default branch, folder `/`, Jekyll); current docs only describe switching it on by hand.
- The first branch pushed into an empty repository becomes its default branch (community reports, no official sentence).
- A `main` holding only README/LICENSE publishes a page too (Jekyll renders README.md).
- An empty `.nojekyll` in the root of the source `/` turns Jekyll off for every folder; files starting with `_` are then served. Source "/docs" would serve `docs/` at `/` instead.

Consequence:
- Nothing is pushed to the Pages repository before the release; the first push there is `main`, then check `gh api repos/vereinshafen/vereinshafen.github.io/pages` (expect source `main`, `/`), else `POST .../pages` with `source[branch]=main`, `source[path]=/`.
- Keep `.nojekyll` in the root; the source must be `main`, folder `/`.

## E117 VitePress 1.6 builds the documentation for /docs/ by a command-line base

- Result: confirmed
- Checked on: 2026-12-21
- Status: valid
- By: experiment on a copy of `docs/`, `node:24-trixie-slim`, VitePress 1.6.4 from the lockfile: `CI=true NO_COLOR=1 npm run build -- --base /docs/`, then a small Node server serving `dist/` only below `/docs/` that requests every `href`, `src` and CSS `url()`; a dead link added as negative control.

Observed:
- Exit 0, no line matching the DOC_04 warning filter; output in `docs/.vitepress/dist/`; every absolute URL starts with `/docs/`; Markdown links stay relative; 41 URLs checked, 0 broken.
- The 404 page's "zur Startseite" link is rendered client-side as `withBase('/')` = `/docs/` (site data `"base":"/docs/"`); not clicked in a browser.
- The dead link fails the build under the base as well.
- Without `base` in `config.mts`, `npm run build`, `npm test` (DOC_04) and `vitepress dev` (`http://localhost:5173/`) are unchanged.

Consequence:
- Put `--base /docs/` only in the publishing workflow, never in `config.mts`; write it with both slashes.
- GitHub Pages probably serves only the root `404.html` (untested), so the homepage keeps its own root `404.html` linking to `/` and `/docs/`.
- `npx vitepress --version` starts the dev server; read the version from `node_modules/vitepress/package.json`.

## E118 Renaming the Composer packages to the vendor vereinshafen

- Result: confirmed, with conditions
- Checked on: 2026-12-21
- Status: valid
- By: experiment in a scratch clone at d18348d and a clone of `vereinshafen/module-example` v1.0.0, image `vereinshafen-tools-php` (PHP 8.5.14, Composer 2.11.4, PHPUnit 13.5.4), a throwaway `postgres:19`: rename the root and the four core modules, `composer validate --strict`, `composer update --lock`, `ModuleUpdater::update()` with a delivered module renamed, the whole `tests/Module` suite, and the module's tests, php-cs-fixer, phpstan and release version check.

Observed:
- Renaming the root package makes `composer validate --strict` fail ("lock file is not up to date") until `composer update --lock`, which changes only `content-hash`. Core modules are autoloaded by path, not locked.
- `vereinshafen/module-mass_mail` is a valid name.
- An installation takes renamed core modules on the next `vereinshafen:update`: state entries are keyed by id, `takeCore` finds no entry under the new name and replaces the old one (`{"gamma":["vereinshafen/module-gamma",true,null,false]}`, nothing rejected); `tests/Module` passed (124 tests).
- A copied (non-core) module renamed with the same id is rejected ("The id ... is already used by another module") and the old entry is marked missing.
- The GitHub transfer redirects `webcodingcat/vereinshafen` to `vereinshafen/vereinshafen`; the example module's tests, php-cs-fixer and phpstan pass against the renamed app (page tests need the app's `assets/vendor`, made by `importmap:install` in CI).
- The example module's release check compares the tag only with the versions in composer.json and ExampleModule.php; the archive name `vereinshafen-example-<version>.zip` is fixed in its release.yml.

Consequence:
- Rename and `composer update --lock` go in one commit.
- Installations from before need no new setup for core modules; whoever installed example v1.0.0 removes it before installing a renamed v1.0.1 (say so in its release notes and the developer guide).
- In the module repository set `APP_REPOSITORY: vereinshafen/vereinshafen`; tag v1.0.1 (annotated) only after the rename is merged into the app's milestone branch.

## E119 VitePress 1.6 logo and favicon under the command-line base /docs/

- Result: confirmed, with conditions
- Checked on: 2026-12-21
- Status: valid
- By: experiment in a scratch copy of `docs/` with VitePress 1.6.4 in `node:24-trixie-slim` (via `compose.tools.yaml`), each variant built with `CI=true NO_COLOR=1 npx vitepress build` with and without `--base /docs/`, then a script checking that every `href`/`src` of every page resolves and no output line matches the DOC_04 warning filter.

Observed:
- `themeConfig.logo: '/logo.svg'` gets the command-line base (`/docs/logo.svg`); nothing is needed in `config.mts`.
- A plain `head` icon link is copied unchanged (broken under /docs/); a relative href breaks on pages below the root.
- `transformHead` returning `['link', {rel:'icon', type:'image/svg+xml', href: siteConfig.site.base + 'favicon.svg'}]` resolves in both builds; it runs only in a build, so `vitepress dev` shows no icon.
- All builds exit 0 without warnings; files from `docs/public/` referenced in Markdown pass the dead-link check; `npm test` (DOC_04) passes.

Consequence:
- Logo and favicon lie in `docs/public/`; the favicon is added only through `transformHead` with `siteConfig.site.base`, never as a plain `head` entry.

## E120 The Playwright image renders fixed-size PNGs from HTML/SVG

- Result: confirmed, with conditions
- Checked on: 2026-12-21
- Status: valid
- By: experiment with `mcr.microsoft.com/playwright:v1.66.1-noble` started by `docker run --rm`, a Node script using `playwright` 1.66.1 (headless Chromium): `newPage({viewport, deviceScaleFactor: 1})`, `setContent` of HTML with an inline SVG, `document.fonts.ready`, `screenshot({omitBackground, type: 'png'})`, checked with `file` and by decoding a corner pixel.

Observed:
- Exact sizes (1200x300 RGBA, 512x512, 1280x640); `omitBackground` gives transparency only with `html,body {background: transparent}`; the HTML needs `<meta charset="utf-8">`.
- `sans-serif` is Liberation Sans; umlauts, ß and the en dash render without fallback fonts. No DejaVu, Noto Sans or Inter in the image.
- As root the PNGs on the mounted host folder belong to 0:0; with `--user "$(id -u):$(id -g)" -e HOME=/tmp` they belong to the host user. `@playwright/test` from `e2e/` re-exports `chromium`.

Consequence:
- Generate images with `docker run --rm --user "$(id -u):$(id -g)" -e HOME=/tmp -v "$PWD":/work -w /work mcr.microsoft.com/playwright:v1.66.1-noble node <script>`, `deviceScaleFactor: 1`, `font-family: "Liberation Sans", sans-serif`.

## E121 Taking a replaced module folder over without a click

- Result: confirmed, with conditions
- Checked on: 2026-12-21
- Status: valid
- By: reading `src/Kernel.php`, `src/Module/*`, `src/Install/{FrontDoor,UpdatePage,UpdateRun}.php`; two experiments on PHP 8.5.14 in the tools image (an autoloader with `require_once` and `class_exists()` inside a catch of `Throwable`; timing `stat()` and `hash_file('sha256')` over folders).

Observed:
- `Kernel::effectiveState()` runs before the compiled container on every request and already marks an entry missing in memory; a held module fits that state and its cache directory. The manifest of every running module is instantiated on every request anyway.
- A truncated class file throws a catchable `ParseError`; a zero-byte file gives `class_exists() === false`; after a `ParseError` `require_once` counts the file as loaded for the rest of the request. "Cannot redeclare class" and an incompatible method declaration are fatal and cannot be caught. Today nothing in the kernel catches a broken manifest or bundle file.
- OPcache in the product image: `validate_timestamps=On`, `revalidate_freq=2`; a file with an unchanged modification time is not seen as changed; `opcache_invalidate($file, true)` works at once (E23).
- The update notice comes from the front door only when the installed version differs; the update page shows a login form to visitors; the lock of `modules.json` lasts one request.
- Existence check / full SHA-256: 104 files 0.4 ms / 1.2 ms; 1338 files 7.7 ms / 501 ms; 6023 files (43 MB) 30 ms / 2120 ms.

Consequence:
- Decide "held" once per request in the kernel's constructor, before the module's libraries and bundle class are touched, inside a catch of `Throwable`; also compare `version` of `composer.json` with the stored reference. Manifest classes stay self-contained.
- Run the take-over as a step run of its own with a run file the front door checks, one kernel per step, advanced by any request and by cron; invalidate OPcache for the folder first.
- Check digests only for a held module, one request at a time, only after the fingerprint changed; keep the result in a file.

## E122 A take-over process started from a web request outlives the request without delaying the response

- Result: confirmed, with conditions
- Checked on: 2026-12-21, FrankenPHP 1.14.2 classic mode (PHP 8.5.14 ZTS, product image) and PHP-FPM 8.5.14 behind nginx
- Status: valid
- By: experiment: a web page starts `php child.php <id>` (writes a line, works 6 s, writes an end line) in several ways; response time with `curl -w '%{time_total}'`, process states from `/proc/*/stat`.

Observed:
- Symfony Process `start()` without waiting: `Process::__destruct()` calls `stop(0)` and kills the child at the end of the request, on both servers.
- `proc_open(['setsid','sh','-c','exec "$0" "$@" </dev/null >/dev/null 2>&1 &', $php, $script, ...], <all three to /dev/null>)` then `proc_close()`, `nohup sh -c '... &'`, and `Process::fromShellCommandline('setsid ... </dev/null >/dev/null 2>&1 &')->run()`: response 3-8 ms, child runs to its end. Without redirecting output the shell form took 0.2 s on FPM.
- `create_new_console` on Linux keeps the child alive, but without `disableOutput()` it dies at its first output (SIGPIPE).
- In the product image `frankenphp` is PID 1 and collects no foreign children: every finished child stays a zombie. With `init: true`, shell-`&` children are collected; direct children stay zombies of `frankenphp`. On FPM the master collects shell-`&` children.
- `frankenphp_finish_request()` and `fastcgi_finish_request()` exist in FrankenPHP classic mode. After them `max_execution_time` (30 s by default) still applies: FrankenPHP counts wall-clock time, FPM CPU time. On FPM output after the finish ends the script unless `ignore_user_abort(true)`; the work occupies the worker, so other visitors wait on small pools.

Consequence:
- Start the take-over through a backgrounding shell (`setsid sh -c '... &'`) with all output to `/dev/null`; never Symfony Process `start()` without waiting.
- `init: true` in the Compose services would let finished take-over processes be collected; without it each leaves one harmless zombie entry until the container restarts.
- `*_finish_request()` is only a fallback: `ignore_user_abort(true)` before, `set_time_limit()` after, and it keeps the worker busy.

## E123 A child process runs as the web server's user and inherits the server's environment, not the request's

- Result: confirmed, with conditions
- Checked on: 2026-12-21, setup of E122, plus FPM with `clear_env = yes`
- Status: valid
- By: experiment: the child records `posix_geteuid()` and `getenv()` of `APP_ENV`, `DATABASE_URL`, `VEREINSHAFEN_DATA_DIR`, `HTTP_HOST` and a variable set only in `$_ENV`/`$_SERVER`.

Observed:
- Every child ran as www-data (uid 33) and could write the data directory; `getmyuid()` reports the script owner, use `posix_geteuid()`.
- FrankenPHP and FPM with `clear_env = no`: container variables reach the child; request variables do not. Only Symfony Process also passes variables that exist only in `$_ENV`.
- FPM with `clear_env = yes` (upstream default, common on shared hosting): no container variable reaches the child.

Consequence:
- Pass the child its settings explicitly (`APP_ENV`, `APP_DEBUG`, `VEREINSHAFEN_DATA_DIR`, and `DATABASE_URL` as resolved in the request), as `ModuleProcess::run()` does; never rely on a null environment.

## E124 A PHP command-line child sees changed module files at once but cannot clear the web server's OPcache

- Result: confirmed
- Checked on: 2026-12-21, setup of E122; `opcache.enable_cli=0` in both images, web `revalidate_freq=2`
- Status: valid
- By: experiment: `inc.php` returning 1 read on the web, replaced by one returning 2 with the same size and modification time, then read on the web, by a started child, after `opcache_invalidate()` from the CLI, and after `opcache_invalidate($file, true)` in a web request.

Observed:
- The web kept returning 1; the child returned 2; `opcache_invalidate()` from the CLI returned `false` and changed nothing; after invalidation in a web request the web returned 2.

Consequence:
- The web request that starts the take-over invalidates the module folder's PHP files (`opcache_invalidate($file, true)`) before it starts the child (as E23/E26 require); the child itself always uses the current files.

## E125 PHP's built-in web server shows process environment variables only under `variables_order=EGPCS`

- Result: confirmed
- Checked on: 2026-12-22, tools container PHP 8.5.14 and `php:8.5-cli`, `variables_order=GPCS` set through an ini file on `PHP_INI_SCAN_DIR` (as setup-php's production `php.ini` in CI)
- Status: valid
- By: experiment: a `php -S` child started by Symfony Process with `DATABASE_URL` only in the process environment and an empty one in `.env`; dumped `$_SERVER`, `$_ENV` and `getenv()` in a request, and ran `ModuleTakeOverWithoutProcessesTest` with and without `-d variables_order=EGPCS` on the child.

Observed:
- Under `GPCS` the child inherits the variables, but a cli-server request has them only in `getenv()`, not in `$_SERVER`/`$_ENV`; Symfony's runtime and Dotenv then fall back to `.env` (`APP_ENV=prod`, empty `DATABASE_URL`) and answer 500. Passing the variables explicitly into the Process env changes nothing.
- With `-d variables_order=EGPCS` on the child command the test passes; the tools image has no main `php.ini`, so locally the default `EGPCS` hides the problem.

Consequence:
- A test that starts `php -S` and relies on environment variables passes `-d variables_order=EGPCS` to the child.
- Checked again on 2026-12-23 with `PlainResponseTest` (SEC_02): 500 under `GPCS`, 503 with the flag on the child.

## E126 A calendar for the date fields: air-datepicker 3.6.0 through the importmap

- Result: confirmed (the statement needs a server change)
- Checked on: 2026-12-22, the app image built from a copy of HEAD under its own Compose project, Playwright 1.66.1 at 360x780, locale de-DE; compared with flatpickr 4.6.13, vanilla-calendar-pro 3.4.3 and Litepicker 2.0.12 on a static page with Tabler 1.8 CSS
- Status: valid
- By: experiment: `bin/console importmap:require air-datepicker@3.6.0 air-datepicker/locale/de@3.6.0 air-datepicker/air-datepicker.css@3.6.0`; `import 'air-datepicker/air-datepicker.css';` in `assets/app.js` before `./styles/core.css`; a Stimulus controller `date-picker` with `new AirDatepicker(input, {locale, dateFormat: 'dd.MM.yyyy', autoClose: true, keyboardNav: false, onSelect: dispatch 'input' and 'change'})` and `destroy()` in `disconnect`, attached by `CalendarDateType::buildView()`; `--adp-*` mapped to `--tblr-*` in `core.css`. Playwright opens with `expect(async () => { await field.click(); await expect(page.locator('.air-datepicker.-active-')).toBeVisible({timeout: 1000}); }).toPass({timeout: 15000})` and picks `.air-datepicker.-active- .air-datepicker-cell.-day-:not(.-other-month-)` with `hasText: /^15$/`.

Observed:
- German labels, Monday first; a pick writes `15.12.2026`; typed values stay unchanged, `31.02.2026` included, and the server refuses it; it reopens after a Turbo visit and inside a Live Component form; 248 px wide, no sideways scrolling at 360 px; in dark mode its background equals the card; no requests to other hosts. MIT licence.
- flatpickr with `allowInput` rewrites typed text on blur (`31.02.2026` becomes `03.03.2026`); Litepicker empties unreadable input; vanilla-calendar-pro stays open after Tab and covers the next field.
- The statement's from/to work as TT.MM.JJJJ text fields when `StatementController::day()` accepts both `Y-m-d` and `j.n.Y`; its PDF, table and booking links stay ISO.

Consequence:
- Use air-datepicker. The German locale module is CommonJS: use `localeModule.default ?? localeModule`. The library CSS loads before `core.css`; its arrow has a hard-coded white background and is hidden by CSS.
- The calendar shows on focus only: add a click listener so a focused field reopens, and an Escape handler. Use `setViewDate()`, not `selectDate()`, to show a typed date's month.
- Tests open the calendar with a retry; screenshots wait for `getAnimations().length === 0` (0.3 s fade).
- `compose.yaml` fixes the image name `ghcr.io/vereinshafen/vereinshafen:latest`: an experiment that builds the app overrides `image:`, or it re-tags the local installation's image.

## E127 A writable array LiveProp holds the ticked rows of `Core:DataList`, but only without `onUpdated` reset hooks

- Result: confirmed with a change; clearing the selection in the existing `resetPage` hook is refuted
- Checked on: 2026-12-22, ux-live-component and ux-turbo 3.9.1, Symfony 7.4, PHP 8.5.14, FrankenPHP (APP_ENV=prod), PostgreSQL 19, Playwright 1.66.1 Chromium
- By: experiment (exported copy, list `core.areas` with 31 rows, answers delayed 700-1000 ms by `page.route`)
- Status: valid

```twig
<input type="checkbox" data-model="selected" value="{{ row.id }}" {{ (row.id ~ '') in selected ? ' checked' }}>
```

Consequence:
- Ids come back as strings; cast to int on the server.
- The live controller sends every `data-model` select whose value differs from its prop (the mobile sort select, every filter select after `dropEmptyFilters`), so `onUpdated: resetPage` runs on nearly every request and would clear the selection and jump back to page 1.
- Instead: a non-writable LiveProp `scope` (search, effective sort, active filters, page) written in `#[PreDehydrate]`, compared in `#[PostHydrate]`: search/sort/filters changed → page 1 and clear; only page changed → clear. `sortBy` and `goToPage` clear too.
- Row checkboxes are re-set by morphing; no stale ticks. The selection never enters the address.
- To repeat: tick 3 rows, untick 1, search, page and sort with delayed answers; read `selected` from the payload.

## E128 The head checkbox of a list needs a Stimulus controller; a LiveAction alone shows a wrong state

- Result: confirmed
- Checked on: 2026-12-22, versions as E127
- By: experiment
- Status: valid

```js
import { getComponent } from '@symfony/ux-live-component';
component.set('selected', ids, true);           // ticks at once, one request
head.checked = rows.every(r => r.checked);      // on connect, row change and component.on('render:finished')
```

Consequence: a LiveAction `toggleAll` ticks the rows only when the answer arrives, and the head box (no model) keeps the clicked state after a re-render. Same pattern for a submit button disabled while both selects are empty: server render as truth plus a Stimulus `update()` on change. A Stimulus value on the component root must come from a LiveProp, not `app.request` (a live request in a re-render).
To repeat: click the head box with a delayed answer, count checked rows after 100 ms; untick one row and check the head box.

## E129 A bulk action of a live list is a normal POST with 303, not a LiveAction

- Result: confirmed; a LiveAction is refuted (a second click during a late answer ran it twice)
- Checked on: 2026-12-22, versions as E127, PHPUnit 13.5.4
- By: experiment
- Status: valid

```twig
<form id="bulk-form-{{ list }}" method="post" action="/system/lists/{{ list }}/bulk">…</form>
<input type="checkbox" name="ids[]" form="bulk-form-{{ list }}" data-model="selected" value="{{ row.id }}">
```

Consequence:
- The route checks the list's right and CSRF token `list-bulk-<name>`, answers 303 to a `return` path that starts with `/` and not `//`; Turbo disables the button, so double and late clicks run once; the flash shows under the header, q and sort stay.
- "All hits" goes as `all=1` plus hidden q, sort and filter fields.
- The component cannot see the page address in a live request: store it in a non-writable LiveProp `returnPath` in `#[PostMount]`; a test mount passes it in.
- Tests (E47): `createLiveComponent('Core:DataList', ['list' => …, 'returnPath' => …], $client)->actingAs(…)`, `set('selected', [...])`, `call(...)`. `$c->component()` throws AccessDenied (rebuilt outside a request): read props from `data-live-props-value` of `render()->crawler()`. The POST route is driven with the ordinary client; the token comes from the rendered page; a wrong token is 403.
- To repeat: double-click and late second click on the submit with a delayed POST; count handler runs.

## E130 `APP_ENV=dev` fails on the product image; the dev bundles must be optional

- Result: refuted as it stands (`ClassNotFoundError: "WebProfilerBundle"`, the image has no require-dev packages); `APP_DEBUG=1` with `APP_ENV=prod` runs, `app` and `cron` healthy, `vereinshafen:update` at start
- Checked on: 2026-12-23, Docker 29.10.2, Compose v5.8.1 on WSL2, image built from the head of `wcc/milestone-1`
- By: experiment
- Status: valid

Consequence: a dev environment on the product image needs `WebProfilerBundle` registered only when its class exists, and `config/packages/web_profiler.yaml` and `config/routes/web_profiler.yaml` for dev left without effect when it is missing. Target `base` with the checkout and a dev `vendor/` runs as root, writes root-owned `var/` into the checkout and has no entrypoint.
To repeat: override `compose.yaml` with `APP_ENV: dev` for `app` and `cron`, `docker compose -p <name> up -d --build --wait`, read the log of `app`.

## E131 A module folder bind-mounted into `<data dir>/modules/<id>` of the local installation works; edits show on reload

- Result: confirmed, with two bugs found
- Checked on: 2026-12-23, versions as E130
- By: experiment
- Status: valid

```yaml
services:
  app:
    volumes:
      - type: bind
        source: ../module-example          # relative to the folder of the FIRST -f file
        target: /app/var/data/modules/example
        read_only: true
```

Consequence:
- www-data (uid 33) reads files of uid 1000; nothing (intake, assets, cache) writes into the mounted folder or changes its mtimes.
- Bug: in a fresh volume Docker creates `/app/var/data/modules` owned by root, so other modules cannot be uploaded; creating the folder in the image's build stage fixes it. The short syntax creates a missing host folder as an empty root-owned one; use the long syntax.
- A Twig edit shows on the next request; a PHP edit after up to 2 s with `revalidate_freq=2`, at once with `opcache.revalidate_freq=0` from a mounted ini; a changed constructor rebuilds the container on the next request (1 to 1.6 s). An edit in the same second as a container rebuild is not noticed (whole-second mtimes in Symfony); the next save fixes it.
- A changed CSS file of the module shows only after a take-over or restart (`public/assets` is compiled).
To repeat: mount a copy of `module-example`, switch it on, edit a template, a controller and a service constructor, reload.

## E132 Without a change, the hold of a mounted module turns small edits into 404s and take-overs

- Result: confirmed (current code); a patch was checked
- Checked on: 2026-12-23, versions as E130
- By: experiment
- Status: valid

Consequence (current code):
- Template and class edits (not the manifest) start no take-over and no hold.
- Opening the module page after any edit starts a take-over and holds the module (404 for 3 to 4 s), on every visit.
- An editor save that briefly removes `composer.json` gave 404 on 33 of 78 requests in that moment; opening the module page then stores the module as missing until the page is opened again.
- A syntax error in the manifest class holds the module within about 0.9 s, a take-over runs and the module ends faulty with the failure mail; each further save starts one more take-over (at most every 5 s), no further mail (once per version); a restart's update resets the mail mark when the folder changed.
- A syntax error in an ordinary class gives 500 with the error, no take-over, no mail.
- Patch checked: `ModuleHold::reason(..., bool $live)` skips the "being taken over" queue check and rethrows a manifest load error instead of returning a hold reason when the switch is on; `Kernel::registerLoaders` passes it. Then a broken manifest gives an error page, no take-over, no mail; the module page's take-over runs with the module at 200 throughout; a changed version is still held about 1.5 s and taken over by itself. Returning "no hold" instead of rethrowing hid the manifest error.
- The switch must not be `kernel.debug`: it is true in the PHPUnit runs, whose MOD-20/22 tests check the hold.
To repeat: mount a module, open its page in a loop while saving a template, the manifest with a syntax error, and `composer.json` by temp file and rename.

## E133 A module folder bind-mounted into the tools container behaves like a clone in `modules/<id>`

- Result: confirmed
- Checked on: 2026-12-23, versions as E130
- By: experiment
- Status: valid

```yaml
# compose.module.yaml, used as second -f after compose.tools.yaml
services:
  php:
    volumes:
      - ${VEREINSHAFEN_MODULE_DIR:?set VEREINSHAFEN_MODULE_DIR}:/app/modules/${VEREINSHAFEN_MODULE_ID:?set VEREINSHAFEN_MODULE_ID}
```

Consequence:
- `bin/phpunit modules/example/tests`, `php-cs-fixer check --diff modules/example` and `phpstan analyse modules/example` give the same results as with a copy; `ModuleTestCase::install()` and `phpstan.bootstrap.php` find the module; none writes into it, a read-only mount also passes.
- A missing `modules/<id>` is created by Docker owned by root and stays (removable only from a container); `mkdir -p modules/<id>` first keeps it the user's.
- `COMPOSE_FILE` in `.env` is refuted: it turns every plain `docker compose` call into a tools call, is read only from the current folder, and `-f` overrides it. Variables in `.env` are read for interpolation even with `-f`.
- One committed file cannot hold an optional second module (an empty spec fails); mount one at a time, or a folder of checkouts at `/app/modules`.
To repeat: as the block, with `VEREINSHAFEN_MODULE_DIR=../module-example VEREINSHAFEN_MODULE_ID=example`, run the three commands with and without the mount.

## E134 Jodit 4.22.3 loads through AssetMapper without a bundler and calls no other server

- Result: confirmed
- Checked on: 2026-12-23, Chromium in the e2e Playwright image against a static page compiled by a minimal Symfony 7.4 kernel (`asset-map:compile`, `missing_import_mode: strict`)
- By: experiment
- Status: valid

How it was checked: `npm pack jodit@4.22.3` in the node tools container; `es2021/jodit.min.js` as `'jodit' => ['path' => './assets/jodit/jodit.min.js']` in `importmap.php`, `import './jodit/jodit.min.css'` in the JS, a Stimulus controller doing `import 'jodit'; const { Jodit } = window;`; all network requests of the page recorded.

Consequence:
- The build is UMD: `import 'jodit'` sets `window.Jodit`, there is no named export. Copy `es2021/jodit.min.js` (878 KB, German included), `es2021/jodit.min.css` and `LICENSE.txt` (MIT); the version is only in the header comment of `jodit.min.js` and in `package.json`.
- Only the page's own server was contacted. The CDN URLs in the build (ace, js-beautify, Google Fonts) are used only with `sourceEditor: 'ace'`, `beautifyHTML: true` or a font URL, so `sourceEditor: 'area'`, `beautifyHTML: false` never calls them.
- Imported from `app.js` it loads on every page; not tested whether the CSS still loads when imported only from a lazily loaded module.
To repeat: as above, open the page, check the request log for other hosts.

## E135 Jodit keeps placeholders and the HTML source unchanged; what its toolbar produces

- Result: confirmed
- Checked on: 2026-12-23, same setup as E134
- By: experiment
- Status: valid

Consequence:
- HTML with `{{name}}` and `href="{{link}}"` came back byte-identical after one and three source toggles, after typing around the placeholder, inserting it from a dropdown, setting the link through the link dialog and `getValue`. Typing next to an element produces `&nbsp;`.
- The toolbar produces `<strong>`, `<em>`, `<h2>`, `<ul>`/`<ol>`, `<a href>`, `style="text-align: center;"`, `style="color: rgb(…)"` and `style="background-color: rgb(…)"`, never `<font>` or classes. Pasted HTML is kept as it is (`<font>`, `class`, `style`), and the link dialog offers class, target and rel: the sanitizer must strip what is not allowed.
- Configuration that gave a restricted German toolbar with a placeholder dropdown:
```js
Jodit.make(textarea, {
  language: 'de', sourceEditor: 'area', beautifyHTML: false, toolbarAdaptive: false, statusbar: false,
  buttons: ['bold','italic','|','paragraph','ul','ol','|','link','align','brush','|','mergeField','|','source','undo','redo'],
  controls: { mergeField: { text: 'Platzhalter', tooltip: 'Platzhalter einfügen',
    list: { '{{name}}': 'Name', '{{link}}': 'Link' },             // key inserted, value shown
    childExec: (editor, current, { control }) => {
      editor.s.insertNode(editor.createInside.text(control.args[0]), true, true); editor.synchronizeValues(); } } },
});
```
- Pitfalls: do not call the control `placeholder` (Jodit has a plugin and option of that name); the second argument of `insertNode` must be `true`, else typed text lands before the placeholder; without `toolbarAdaptive: false` Jodit swaps the buttons on narrow widths.
To repeat: as E134 with this configuration, toggle `source` and compare `editor.value`.

## E136 Jodit writes its value into the textarea late; a `formdata` hook and a change event fix forms and Live Components

- Result: confirmed (with required design points)
- Checked on: 2026-12-23, same setup as E134, with the real `live_controller.js` 3.9.1 against a mocked component endpoint (not the PHP `MassMail:Compose`)
- By: experiment
- Status: valid

Consequence:
- Jodit copies its value into the textarea about 100 ms late, also from the source view; a preview request built with `new FormData(form)` right after typing sent the old text.
- Fix: `form.addEventListener('formdata', e => e.formData.set(textarea.name, current()))`, where `current()` is `editor.getRealMode() === Jodit.constants.MODE_SOURCE ? editor.container.querySelector('.jodit-source textarea').value : editor.value` (in source mode `editor.value` lags too). It fires for every submit, Turbo's included, and every `new FormData(form)`. Remove it in `disconnect()`.
- Live Component: the value reaches the model when the controller forwards `editor.events.on('change', () => textarea.dispatchEvent(new Event('change', {bubbles: true})))`; the form's `data-model="on(change)|*"` does the rest.
- The editor survived re-renders with and without `data-live-ignore`; a re-render that inserts elements above it destroys and recreates it (content kept, undo and cursor lost). `data-live-ignore` and a stable `id` on the wrapper are recommended. Turbo navigation away, back and a link back each left exactly one editor with the right content when `disconnect()` calls `destruct()`.
To repeat: type, then at once build `new FormData(form)` with and without the hook; watch the live request body.

## E137 Jodit follows Tabler's dark mode only through CSS variables

- Result: confirmed
- Checked on: 2026-12-23, screenshot in the setup of E134
- By: experiment
- Status: valid

Consequence: `theme: 'dark'` is a foreign grey and is read only at creation. Keeping `theme: 'default'` and mapping the variables follows `data-bs-theme` without JavaScript:
```css
.jodit { --jd-color-background-default: var(--tblr-bg-forms); --jd-color-panel: var(--tblr-bg-surface-secondary);
  --jd-color-text: var(--tblr-body-color); --jd-color-border: var(--tblr-border-color); --jd-color-separator: var(--tblr-border-color);
  --jd-color-icon: var(--tblr-body-color); --jd-color-default: var(--tblr-body-color); --jd-color-dark: var(--tblr-body-color);
  --jd-color-text-icons: var(--tblr-body-color); --jd-color-background-button-hover: var(--tblr-active-bg);
  --jd-color-button-background-hover: var(--tblr-active-bg); --jd-color-background-active: var(--tblr-active-bg);
  --jd-color-source-area: var(--tblr-bg-forms); --jd-color-background-light-gray: var(--tblr-bg-surface); }
.jodit .jodit-wysiwyg, .jodit .jodit-source__mirror { color: var(--tblr-body-color); background: var(--tblr-bg-forms); }
.jodit-popup, .jodit-toolbar-button__text { color: var(--tblr-body-color); }
```
The hovered dropdown button stays light grey (`--jd-color-background-button-hover-opacity` not yet tried).
To repeat: switch `data-bs-theme="dark"` with the editor open and take a screenshot.

## E138 symfony/html-sanitizer 7.4.27 filters mail HTML with two custom attribute sanitizers

- Result: confirmed (with required design points)
- Checked on: 2026-12-23, PHP 8.5.14 in the php tools container, `composer require 'symfony/html-sanitizer:^7.4'` in a scratch copy of `composer.json`/`composer.lock`
- By: experiment
- Status: valid

Consequence:
- Installs v7.4.27 without changing existing packages; adds league/uri and league/uri-interfaces 7.10.1, psr/http-factory 1.1.0, psr/http-message 2.0; uses PHP's own HTML parser on 8.4+.
- `allowSafeElements()` keeps text, structure, list and table elements, and also img, video, audio, picture, source; it removes forms, script, iframe, object, embed, svg; `style` and `class` are not allowed, `id`, `title`, `target` are kept (`rel="noopener"` is not added). Images need `dropElement('img')` and `allowMediaSchemes([])`.
- The default maximum input of 20000 bytes cuts silently; `withMaxInputLength(-1)` switches it off (0 cuts everything).
- The library does no CSS filtering; a `style` sanitizer is needed. A `href="{{link}}"` is dropped; `allowRelativeLinks(true)` would also keep `//evil.example`, so a wrapper of `UrlAttributeSanitizer` accepts exactly one placeholder. Configuration that worked:
```php
$config = (new HtmlSanitizerConfig())->allowSafeElements()
    ->allowLinkSchemes(['http', 'https', 'mailto'])->allowMediaSchemes([])->dropElement('img')
    ->dropAttribute('class', '*')->allowAttribute('style', '*')
    ->withAttributeSanitizer(new StyleAttributeSanitizer())->withMaxInputLength(-1);
// swap: take the built-in UrlAttributeSanitizer instance from $config->getAttributeSanitizers(),
// ->withoutAttributeSanitizer($thatInstance)->withAttributeSanitizer(new UrlOrPlaceholderSanitizer())
// (identity comparison; with both chained the placeholder is dropped again)

// StyleAttributeSanitizer::sanitizeAttribute (supported attribute 'style', all elements):
if (preg_match('/[\\\\"\'<>{}@]|\/\*|url\s*\(|expression|image-set|var\s*\(/i', $value)) return null;
// keep declarations whose property is one of color, background-color, text-align, font-weight,
// font-style, text-decoration and whose value, after removing rgb()/rgba(), matches /^[a-z0-9#%.,\s-]*$/i;
// join as "prop: value; ...;", null if none is left.

// UrlOrPlaceholderSanitizer::sanitizeAttribute: for 'a'/'href' matching /^\{\{[a-z][a-z0-9_.]*\}\}$/i
// return the trimmed value, else delegate to new UrlAttributeSanitizer().
```
- Placeholders `{{name}}`, `{{ name }}`, `{{a.b}}` stay byte-for-byte in text and attributes, but other characters in attribute values are encoded (`=`→`&#61;`, `@`→`&#64;`, `+`→`&#43;`, quotes): placeholder names use letters, digits, `.` and `_` only, and replacing them works on the sanitized HTML and escapes the inserted values itself. The value put in for `{{link}}` is not sanitized and must be an application URL.
- Observed: `javascript:` (any case, with `&#x09;`), `data:`, `ftp:`, `/path`, `//evil.example`, `url(...)`, `expression()`, `} body {` and `\72 ed` in styles all removed; the editor sample of E135 comes out unchanged and a second pass changes nothing.
To repeat: as above, run a script with this configuration over the editor sample and hostile variants.

## E139 A Composer update within the constraints clears the known library advisories

- Result: confirmed
- Checked on: 2026-12-23, Composer 2.11.4 in the tools container
- By: experiment
- Status: valid

`composer audit` found five advisories in two packages: four for twig/twig 3.31.1 and one for openspout/openspout 5.16.0 (a crafted spreadsheet can exhaust memory). `composer update twig/twig openspout/openspout --with-dependencies --dry-run` moves twig/twig to 3.32.1 and openspout/openspout to 5.16.2 and nothing else; `bump-after-update: true` also rewrites composer.json, so both files are committed.
To repeat: `T php composer audit`, then the dry run above.

## E140 `composer audit` fails on abandoned packages by default

- Result: confirmed
- Checked on: 2026-12-23, Composer 2.11.4
- By: experiment
- Status: valid

`composer config audit.abandoned` prints `fail` (the default, nothing set in composer.json); an abandoned package gives exit 1 like an advisory, without a separate exit code. `config.audit.abandoned` (`ignore`, `report`, `fail`) or `--abandoned=` change it. No package is abandoned today.
To repeat: `T php composer config audit.abandoned` and `T php composer audit --format=json`.

## E141 `importmap:audit` exits 1 on a finding and asks GitHub's advisory API

- Result: confirmed
- Checked on: 2026-12-23, Symfony AssetMapper 7.4
- By: experiment
- Status: valid

Clean today ("No vulnerabilities found.", exit 0). It checks only pins with a version; local files such as the copied Jodit are not checked. A test pin of lodash 4.17.15 through the command class gave 6 findings and exit 1. It makes one unauthenticated GET to `https://api.github.com/advisories?affects=...` (60 anonymous requests per hour per IP). Withdrawn advisories still count, a pin whose version cannot be read fails the run, and there is no severity threshold.
To repeat: `T php bin/console importmap:audit; echo $?`.

## E142 `npm audit` in docs/ is clean only with a vite override

- Result: refuted (not fixable within VitePress 1.x alone)
- Checked on: 2026-12-23, VitePress 1.6.4
- By: experiment
- Status: valid

Three findings (two moderate, one critical: remote code execution through a network-exposed vite dev server, fixed in vite 6.4.6), all in the dev server, none in the published static build. VitePress 1.6.4 is the last 1.x and needs vite 5 (last 5.4.21). With `"overrides": {"vite": "^6.4.6"}` in docs/package.json `npm audit` reports 0 and `npm run build` succeeds; the dev server was not tried. `--omit=dev` checks nothing there (only dev dependencies); `--audit-level=high` or `critical` still fails.
To repeat: `T -w /app/docs node npm audit`, then the same in a copy of docs/ with the override after `npm install`.

## E143 Dependabot covers Composer, npm in docs/ and GitHub Actions, not the import map

- Result: confirmed (documentation)
- Checked on: 2026-12-23, Dependabot options reference on docs.github.com
- By: documentation
- Status: valid

`.github/dependabot.yml`: `version: 2`, `updates` with one entry per `package-ecosystem` (`composer` at `/`, `npm` at `/docs`, `github-actions` at `/`, which searches `.github/workflows`), each with `schedule.interval: weekly` (Mondays, at most 5 open pull requests by default). There is no importmap ecosystem, so `importmap.php` is not touched. Dependabot alerts were off on the repository (`GET repos/vereinshafen/vereinshafen/vulnerability-alerts` gives 404).
To repeat: the options reference; the GET above.

## E144 The `gh` login can switch on private vulnerability reporting

- Result: confirmed as far as reading shows
- Checked on: 2026-12-23
- By: experiment (read only)
- Status: valid

`gh api repos/vereinshafen/vereinshafen/private-vulnerability-reporting` returns `{"enabled":false}`; the login has the `repo` scope and admin rights on the repository. `gh api -X PUT` on the same endpoint switches it on; an organisation policy could still refuse it.
To repeat: the GET above and `gh api repos/vereinshafen/vereinshafen --jq .permissions`.

## E145 Every shipped Composer package has an allowed licence and its own licence file

- Result: confirmed
- Checked on: 2026-12-23, Composer 2.11.4
- By: experiment
- Status: valid

101 production packages: 97 MIT, twig/twig BSD-3-Clause, dompdf/dompdf `LGPL-2.1` (the deprecated SPDX name, neither `-only` nor `-or-later`: the allow-list must match it exactly), dompdf/php-font-lib `LGPL-2.1-or-later`, dompdf/php-svg-lib `LGPL-3.0-or-later`. All 151 installed packages have a top-level `LICENSE*|LICENCE*|COPYING*|NOTICE*`, and the release archive holds `vendor/`. Gap: dompdf bundles 12 DejaVu font files (used by the finance statement PDF) whose Bitstream Vera licence notice sits only inside each font file (name table entry 13). `composer.lock` holds the same licence data as `composer licenses`.
To repeat: `docker compose -f compose.tools.yaml run --rm -T php composer licenses --no-dev --format=json > licenses.json 2> err.txt` (stderr carries Compose and git warnings; stdout is complete).

## E146 Import map packages and copied libraries: licences and where their texts are

- Result: confirmed, except a single Tabler Icons version
- Checked on: 2026-12-23
- By: experiment (npm registry, jsDelivr, GitHub)
- Status: valid

All MIT. Stimulus 3.2.2 has `LICENSE.md` in the npm package; Turbo 8.0.23 only at github hotwired/turbo tag v8.0.23 `MIT-LICENSE`; air-datepicker 3.6.0 only at github t1m0n/air-datepicker tag v3.6.0 `LICENSE.md`. `importmap:install` fetches no licence text and `assets/vendor/` is ignored, so the texts have to be committed once. Tabler 1.8.4: text at github tabler/tabler tag `@tabler/core@1.8.4` `LICENSE` (no `v1.8.4` tag). Jodit 4.22.3 has `assets/jodit/LICENSE.txt`. Tabler Icons (github tabler/tabler-icons `LICENSE`): the 24 copied icons come from no single release; 22 match 3.37.0 to 3.61.0, `cash.svg` and `users.svg` only 3.36.0 or older. `docker/hosting/public.htaccess` comes from symfony/apache-pack (MIT, notice in `docker/hosting/NOTICE`).
To repeat: `curl -s https://registry.npmjs.org/<pkg>/<ver>` (field `license`); compare the `d=` attributes of each local icon with `https://cdn.jsdelivr.net/npm/@tabler/icons@<v>/icons/outline/<name>.svg`.

## E147 On MariaDB a module migration inside a rolled-back test ends the test bundle's transaction for every later test

- Result: confirmed
- Checked on: 2026-12-23, tools container PHP 8.5, `mariadb:12.3`, full `bin/phpunit` at commit 363b6c3 in a separate worktree (recipe of E85; the worktree's test database has a `_wt_` suffix, so the database user needs ``GRANT ALL ON `vereinshafen\_test%`.*``, and `composer install` needs `APP_SECRET` in the environment)
- Status: valid
- By: experiment: full runs at HEAD, with `#[SkipDatabaseRollback]` added to `MailPagesTest::MAIL_18_LoginMailsHideTheirText`, and with it added to `RolePagesTest::MEM_17_EditingMembersCarriesTheWarning` as well.

Observed:
- At HEAD: 1105 tests, 365 errors, 5 failures; the first error is MAIL_18 ("SAVEPOINT DAMA_TEST does not exist" at `AdminFixture.php:35`), because its `MigrationRunner::migrate` DDL commits implicitly; every later test runs without rollback.
- With the attribute on MAIL_18 only: 39 errors, MEM_17 does the same. With it on both: green (1105 tests, 12 min, cold cache).
- PostgreSQL runs DDL inside the transaction and stays green.

Consequence:
- Every test that runs a module migration carries `#[SkipDatabaseRollback]` (the rule in the `ModuleTestCase` docblock); a missing one shows only on MariaDB.

## E148 Two test runs on the same checkout's test database break each other; a cold cache alone does not

- Result: confirmed
- Checked on: 2026-12-23, tools container PHP 8.5, PostgreSQL, main checkout
- Status: valid
- By: experiment: full runs after deleting `var/cache/test*`, `.phpunit.cache` and both; then a full run with a second run of `tests/Background tests/Module tests/Setup` started 20 s later in another container on the same checkout.

Observed:
- Every solo run was green (1105 tests, about 15 min), whatever cache was deleted; the order is the same in all runs.
- The overlapping run reproduced the reported 12 errors (`WebCronTest.php:174` → `AdminFixture.php:35`, unique violation on `core__admin_pkey`): the other run's `#[SkipDatabaseRollback]` tests commit rows, its `cleanDatabase()` drops module tables, and `ModuleTestCase::tearDown` deletes the other run's `var/cache/test*`. It depends on timing.

Consequence:
- Only one test run at a time per checkout; a worktree has its own database and is not affected.

## E149 The second-factor libraries resolve on PHP 8.4.1 to 8.6 with licences the third-party list allows

- Result: confirmed
- Checked on: 2026-12-23, tools container PHP 8.5.14, Composer 2, on copies of `composer.json` and `composer.lock`
- Status: valid
- By: experiment: per PHP version `composer config platform.php <v>` (8.4.1, 8.5.0, 8.6.0), then `composer require --no-install --no-scripts --no-plugins --no-interaction spomky-labs/otphp:^11.6 bacon/bacon-qr-code:^3.1`.

Observed:
- Identical for all three versions: 4 installs, 0 updates, nothing already locked changes: spomky-labs/otphp 11.6.0 (MIT), bacon/bacon-qr-code 3.1.1 (BSD-2-Clause), dasprid/enum 1.0.7 (BSD-2-Clause), paragonie/constant_time_encoding 3.1.5 (MIT); psr/clock 1.0.0 and symfony/deprecation-contracts are already locked.
- All four licences are on the allowed list of `bin/third-party`.
- platform.php 8.4.0 fails because of the existing lock (phpunit 13.5.4 needs 8.4.1), not because of the new packages.

Consequence:
- Use otphp 11.6.0 or later (11.5.2 fixed GHSA-69fx-fc4h-wm83); regenerate `THIRD-PARTY.md` after the require.

## E150 xmlwriter, openssl and iconv are loaded in every PHP image of the project

- Result: confirmed
- Checked on: 2026-12-23
- Status: valid
- By: experiment: `docker run --rm --entrypoint php <image> -m | grep -x -E "xmlwriter|openssl|iconv"` for the tools image (`vereinshafen-tools-php`, PHP 8.5.14), the product image (`ghcr.io/vereinshafen/vereinshafen:latest`, FrankenPHP), the Apache hosting build (`vereinshafen-e2e-app`) and plain `php:8.5-apache`.

Observed:
- All three extensions are listed in every image; they are built into the official PHP images. The hosting `php.ini` disables only process and exec functions, which the libraries do not use.
- bacon-qr-code's SVG back end needs `XMLWriter` and throws without it, but its `composer.json` requires only `ext-iconv`, so Composer does not warn.

Consequence:
- No `install-php-extensions` change; the installer's check of `xmlwriter` is the only guard on foreign hosts.

## E151 webauthn-lib 5.3 resolves on PHP 8.4.1 to 8.6 without changing the lock, with allowed licences

- Result: confirmed
- Checked on: 2026-12-24, tools container PHP 8.5.14, Composer 2, on copies of `composer.json`, `composer.lock` and `symfony.lock`
- Status: valid
- By: experiment: per PHP version `composer config platform.php <v>` (8.4.1, 8.5.0, 8.6.0), then `composer require --no-install --no-scripts --no-interaction web-auth/webauthn-lib:^5.3` with the Flex plugin active (a copy of `vendor/` next to the copied files); then `composer install --no-scripts` and `php bin/third-party --check` in the copy; advisories from Composer's audit and Packagist's security-advisories API.

Observed:
- Identical for all three versions: 14 installs, 0 updates, 0 removals; symfony/polyfill-php84 1.43.0 moves from dev to runtime packages at the same version.
- New packages, all MIT: web-auth/webauthn-lib 5.3.19, web-auth/cose-lib 4.9.0, spomky-labs/cbor-php 3.5.0, spomky-labs/pki-framework 1.6.5, spomky-labs/aes-key-wrap 7.0.1, brick/math 1.0.0, phpdocumentor/reflection-common 2.2.1, phpdocumentor/reflection-docblock 6.0.3, phpdocumentor/type-resolver 2.1.0, phpstan/phpdoc-parser 2.6.1, symfony/serializer 7.4.27, symfony/uid 7.4.26, symfony/polyfill-uuid 1.43.0, webmozart/assert 2.6.0.
- `bin/third-party --check` passes; no advisory hits a locked version (webauthn-lib's latest ends below 5.3.18).
- Pitfall: with `--no-plugins` Flex's `extra.symfony.require: 7.4.*` is skipped and symfony/uid 8.1.14 is locked.

Consequence:
- Require `web-auth/webauthn-lib:^5.3.18` with Flex active, then regenerate `THIRD-PARTY.md`.

## E152 webauthn-lib options and responses round-trip through the browser's own WebAuthn JSON functions

- Result: confirmed (Chromium, Firefox); refuted for Playwright's WebKit
- Checked on: 2026-12-24, webauthn-lib 5.3.19, Playwright 1.66.1 image (Chromium 161.0.8219.4, Firefox 162.0.1, WebKit 27.2)
- Status: valid
- By: experiment: `php -S 0.0.0.0:8000 server.php` in the tools image, the Playwright container with `--network container:<php>` on `http://localhost:8000` (a secure context); Chromium CDP `WebAuthn.addVirtualAuthenticator` (ctap2, usb, `hasResidentKey:false`, user verification, `automaticPresenceSimulation`); page flow fetch options, `parseCreationOptionsFromJSON`/`parseRequestOptionsFromJSON`, `create`/`get`, POST `cred.toJSON()`. Options: `PublicKeyCredentialCreationOptions::create(PublicKeyCredentialRpEntity::create('', $rpId), PublicKeyCredentialUserEntity::create(...), random_bytes(32), pubKeyCredParams: [-7, -257], authenticatorSelection: AuthenticatorSelectionCriteria::create(userVerification: 'preferred', residentKey: 'discouraged'), attestation: 'none', excludeCredentials: ...)` and `PublicKeyCredentialRequestOptions::create(random_bytes(32), $rpId, allowCredentials: [...], userVerification: 'preferred')`; serializer `(new WebauthnSerializerFactory(AttestationStatementSupportManager::create([NoneAttestationStatementSupport::create()])))->create()` with `SKIP_NULL_VALUES`.

Observed:
- Chromium registered two keys (the second excluding the first) and logged in twice; a tampered signature was refused. Firefox parses the same JSON. Playwright's WebKit has neither parse function nor `toJSON`.
- Pitfalls: a non-empty rp name triggers a 5.3 deprecation (PHPUnit fails on deprecations): use `''`. Deserializing creation options triggers the same: keep only the challenge in the session and rebuild the options at the check. Pass the account's own user handle to the assertion `check()`: non-resident keys send `userHandle: null`, which fails with "Invalid user handle".

Consequence:
- Keys are not offered where the functions are missing (WebKit in the tests); the key tests run in Chromium.

## E153 webauthn-lib origin rules: setAllowedOrigins is needed and does not require HTTPS

- Result: confirmed
- Checked on: 2026-12-24, webauthn-lib 5.3.19, PHP 8.5.14
- Status: valid
- By: experiment: a hand-built "none" registration per case, checked by `AuthenticatorAttestationResponseValidator::create($factory->creationCeremony())->check($response, $options, $rpId)`, with `CeremonyStepManagerFactory::setAllowedOrigins(...)`, `setSecuredRelyingPartyId(...)` or neither.

Observed:
- With `setAllowedOrigins(['https://vereinshafen.test:8443'])` and rp id `vereinshafen.test`: port 8443 accepted, 9443 refused, a subdomain refused, `:443` equals no port, and a listed `http://` origin is accepted (no HTTPS check).
- Without it: the port is ignored, any subdomain accepted, `http://` refused (also `localhost`) unless `setSecuredRelyingPartyId(['localhost'])`.
- The rp id hash in authenticatorData is always checked.

Consequence:
- rp id = host of `APP_URL`; allowed origins always scheme://host:port of `APP_URL`; the server itself refuses keys when `APP_URL` is not HTTPS.

## E154 A CredentialRecord is stored as JSON without the kernel; counter 0 passes; hand-built test data passes the validators

- Result: confirmed
- Checked on: 2026-12-24, webauthn-lib 5.3.19, PHP 8.5.14, plain `php script.php` with Composer's autoloader only
- Status: valid
- By: experiment: EC key `openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'])`; COSE key in hand-written CBOR `A5 01 02 03 26 20 01 21 58 20 <x> 22 58 20 <y>`; registration authData `sha256(rpId) . chr(0x40|flags) . pack('N', counter) . 16×"\0" . pack('n', len) . credId . cose` (flags UP 0x01, UV 0x04, BE 0x08, BS 0x10); attestationObject CBOR `{"fmt":"none","attStmt":{},"authData":...}`; clientDataJSON `{"type":"webauthn.create|get","challenge":b64url,"origin":...,"crossOrigin":false}`; signature `openssl_sign($authData . hash('sha256', $clientDataJSON, true), $sig, $key, OPENSSL_ALGO_SHA256)`; wrapped in the `toJSON()` shape and deserialized to `PublicKeyCredential`; record stored with `serialize($record, 'json', [SKIP_NULL_VALUES => true])` and loaded with `deserialize($json, CredentialRecord::class, 'json')`.

Observed:
- `check()` returns and updates a `Webauthn\CredentialRecord` (counter, backupStatus, uvInitialized); passing `PublicKeyCredentialSource` is deprecated in 5.3. The stored JSON is about 430 bytes and reloads to an equal record.
- Three logins with counter 0 pass; 5→6 passes; 6→6 and 6→0 are refused with `CounterException`.
- Refused: wrong key, wrong challenge, another port, a credential id not allowed, another account's user handle. User id at most 64 bytes.

Consequence:
- The `data` column holds the serialized `CredentialRecord`, rewritten from the returned record after every login; no counter check of our own. Works on the update page with DBAL only. PHPUnit tests can prove login with a key, counter 0 and a refused wrong signature without a browser.

## E155 A Caddy service with a throwaway certificate gives the end-to-end tests HTTPS, and Playwright's Chromium accepts it with ignoreHTTPSErrors alone

- Result: confirmed
- Checked on: 2026-12-24, Docker 29.10.2, Compose v5.8.1, `caddy:2.11` (v2.11.9), `mcr.microsoft.com/playwright:v1.66.1-noble` (Chromium 161.0.8219.4, Firefox 162.0.1, WebKit 27.2), product and hosting images built from 9c74baf
- Status: valid
- By: experiment: a Caddyfile with `{ local_certs; skip_install_trust }` and `sicher.vereinshafen.test:8443 { tls internal; reverse_proxy app:8080 }`; service `tls` with the network alias `sicher.vereinshafen.test`, no published port, healthcheck `wget --no-check-certificate -q -O /dev/null https://sicher.vereinshafen.test:8443/assets/manifest.json`. In the Playwright container `page.goto` with and without `ignoreHTTPSErrors`, then the CDP authenticator (`WebAuthn.enable`, `WebAuthn.addVirtualAuthenticator {protocol: 'ctap2', transport: 'internal', hasUserVerification: true, isUserVerified: true, automaticPresenceSimulation: true}`) registers and logs in through the browser's JSON functions against webauthn-lib 5.3.19.

Observed:
- Chromium: without the option `ERR_CERT_AUTHORITY_INVALID`; with `ignoreHTTPSErrors: true` the page is a secure context and registration and login pass.
- Firefox with `ignoreHTTPSErrors`: WebAuthn rejects with `SecurityError`; with `PLAYWRIGHT_FIREFOX_POLICIES_JSON` pointing to `{"policies":{"Certificates":{"Install":["/work/ca.crt"]}}}` it runs.
- A fresh `up -d --wait db app tls` takes 38 s; the CA is new after every `down -v` (`docker compose cp tls:/data/caddy/pki/authorities/local/root.crt`).
- HSTS from `sicher.vereinshafen.test` was not applied by Chromium afterwards.

Consequence:
- Key tests run in Chromium with `ignoreHTTPSErrors: true`; host name `sicher.vereinshafen.test` (needs a dot, differs from the alias of `app`), port 8443, no host port.

## E156 Behind the HTTPS service the application is secure with TRUSTED_PROXIES; the hosting installer needs HTTPS=on from Apache

- Result: confirmed (with a required change to the hosting stand-in)
- Checked on: 2026-12-24, same setup as E155, FrankenPHP installation with `APP_URL=https://sicher.vereinshafen.test:8443`, hosting image with MariaDB 11.8
- Status: valid
- By: experiment: `curl --cacert ca.crt -D - https://sicher.vereinshafen.test:8443/setup` with `TRUSTED_PROXIES` set to `PRIVATE_SUBNETS`, `REMOTE_ADDR` and empty (in Compose `${TRUSTED_PROXIES-default}`, because `:-` replaces an empty value); the hosting installer filled in Chromium through `https://hosting.vereinshafen.test:8443/`, then `grep -o "'APP_URL' => '[^']*'" /var/www/html/.env.local.php`; then `installed.json` set to 0.0.1 and the update page fetched; once as built, once with `SetEnvIf X-Forwarded-Proto "^https$" HTTPS=on` mounted into `/etc/apache2/conf-enabled/`.

Observed:
- `PRIVATE_SUBNETS` or `REMOTE_ADDR`: session cookie `secure`, HSTS sent, form actions `https://…:8443`. Empty: neither.
- Hosting as built: `APP_URL` is `http://hosting.vereinshafen.test:8443`, no HSTS; with the `SetEnvIf` line `https://…` and HSTS on both pages.
- Plain pages (the update page) send `script-src 'none'`.
- Application pages: `<link rel="modulepreload">` tags carry no nonce and are blocked (one console error per module), but the modules still load because imports inherit the nonce.

Consequence:
- The key tests' FrankenPHP installation sets `TRUSTED_PROXIES: PRIVATE_SUBNETS`; the hosting key installation mounts the `SetEnvIf` line and is installed through the service; the update page needs a script source for the administrator's key.

## E157 Playwright 1.66.1 brings its own virtual authenticator, a JavaScript stand-in; Chromium's CDP authenticator is native; neither keeps a signature counter of 0

- Result: confirmed (Chromium only for native keys; counter 0 only provable by a unit test)
- Checked on: 2026-12-24, same setup as E155, relying party with webauthn-lib 5.3.19
- Status: valid
- By: experiment in all three browsers: `context.credentials.install()` with two registrations and a login with each; counter 0 through `create(rpId, {...key, signCount: 4294967295})` before each login; CDP with two authenticators attached one at a time (`getCredentials`, `removeVirtualAuthenticator`, `addCredential`), `defaultBackupEligibility`/`defaultBackupState: true`, `addCredential` with `signCount: 0`; a page that calls `get()` right after loading, with and without a click.

Observed:
- `context.credentials` replaces `navigator.credentials.create/get` with injected script, sets only UP|UV, checks no user activation; works in Chromium and Firefox; WebKit has no JSON functions and no `navigator.credentials`. Over plain HTTP `PublicKeyCredential` is not defined.
- CDP: both keys work; with both attached the last added answers; counter 1 at registration, then +2 per login; `addCredential` with signCount 0 makes the next login report 1, which webauthn-lib refuses. Backup flags appear true.
- Without a click Chromium answers; Firefox starts the call and waits for a device; WebKit not testable (documented gesture limits in Safari).

Consequence:
- Key tests run in Chromium only with the CDP authenticator, one authenticator attached per key, no exact counters asserted; the counter-0 passkey (IAM-22) is proven by a unit test; the button stays for Safari and after a cancelled dialog.

## E158 A translation key passed as a constraint message or `invalid_message` is looked up only in the domain `validators` and reaches the page raw

- Result: confirmed
- Checked on: 2026-12-24, symfony/form, validator, framework-bundle and translation 7.4.27, PHP 8.5.14, PHPUnit 13.5.4 in the tools container
- Status: valid
- By: experiment: a `ModuleTestCase` test logged in with `AdminFixture::logIn`, `$client->enableProfiler()`, posted the module upload form without a file (`POST /system/modules/upload`, `NotNull(message: 'module.upload.missing')`), and a throwaway module `probe` (written with `writePackage('probe')`, domain `probe`, form with `translation_domain: 'probe'`, fields rendered with `<twig:Core:FormRow>`) with `NotBlank(message: 'refused.empty')`, `IntegerType` with `invalid_message: 'refused.number'`, a Callback with `buildViolation('refused.callback')->setTranslationDomain('probe')`, a finished text `NotBlank(message: $translator->trans('refused.finished', ['%limit%' => '10 %'], 'probe'))` and `Length(max: 2)`; then `$profile->getCollector('translation')->getMessages()` as `tests/Support/GermanTexts.php` reads it.

Observed:
- Upload form: status 422, `.invalid-feedback` shows `module.upload.missing`; collector `module.upload.missing | validators | missing | de`; the key has its German text in `translations/core.de.yaml` (domain `core`), which the validator never asks.
- Module key and `invalid_message` key: shown raw, recorded `validators | missing`. Callback with `setTranslationDomain('probe')`: German text, `probe | defined`. Symfony's own Length message: German, `validators | defined`.
- A finished text translated beforehand (as finance ImportType and BookingType do): shown right, but recorded a second time as `<the German text> | validators | missing`, so `GermanTexts` fails on any page that shows such an error; the texts tests do not catch it because they only GET.
- Collector state constants: `MESSAGE_DEFINED=0`, `MESSAGE_MISSING=1`, `MESSAGE_EQUALS_FALLBACK=2`.

Consequence:
- Keys work today only through `buildViolation()->setTranslationDomain()`; constraint messages, `invalid_message` and finished texts need an addition in the core.

## E159 Symfony 7.4 has no translation domain per constraint, form or form type for violation messages; the validator goes through the collecting translator

- Result: confirmed
- Checked on: 2026-12-24, source of 7.4.27
- Status: valid
- By: documentation (source code): `framework-bundle/Resources/config/validator.php` (`validator.builder` calls `setTranslator(service('translator'))` and `setTranslationDomain(param('validator.translation_domain'))`, default `validators`, FrameworkExtension.php line 1891); with the profiler on `translator.data_collector` decorates `translator` (line 1075); `ExecutionContext::addViolation()` and `ConstraintViolationBuilder::addViolation()` call `trans($message, $params, $domain)`; `ViolationMapper` builds `new FormError($violation->getMessage(), $messageTemplate, $parameters, $plural, $violation)` and uses the form's `translation_domain` only for `{{ label }}`; the validator and form CHANGELOGs of 7.x.

Observed:
- `Constraint` has no domain option; a `TranslatableMessage` as message is cast to its id; form `TranslatableInterface` support covers only help, labels and choice labels.
- The only per-message domain is `buildViolation()->setTranslationDomain()` in a Callback or custom validator; `disableTranslation()` makes it `strtr` only.
- `FormError` keeps `messageTemplate`, `messageParameters` and `messagePluralization`, enough to translate later.

Consequence:
- A domain for refused input has to be added by the application itself, after validation.

## E160 A quiet validator translator plus a form type extension shows keys of the form's domain in German and leaves the collector without missing entries

- Result: confirmed (in a module bundle; proposed, not tried in the core)
- Checked on: 2026-12-24, same setup as E158
- Status: valid
- By: experiment with the probe module of E158, candidates as compiler-pass or service variants in its bundle:
  - quiet translator (TranslatorInterface + LocaleAwareInterface) replacing the `setTranslator` argument of `validator.builder`: forwards to `translator` when `getCatalogue($locale)->has($id, $domain)`, else to `translator.default` (not recording);
  - form type extension on `FormType`: POST_SUBMIT listener, priority -10, on the root (after ValidationListener), walks the tree; an error whose `messageTemplate` `validators` lacks but the field's domain (or nearest parent's) defines is rebuilt as `new FormError($translator->trans($template, $params, $domain), $template, $params, $error->getMessagePluralization(), $error->getCause())`, after `$form->clearErrors()` the errors are added back.

Observed:
- Quiet alone: no missing entries, keys still raw. Extension alone: German texts, but the validator's `validators | missing` entries remain.
- Both: key, Callback, `invalid_message`, finished text and Symfony message all right; collector only `defined` entries (`refused.empty | probe`, `refused.number | probe`, `refused.finished | probe`, `refused.callback | probe`, Length `| validators`).
- Because it changes `FormError::message`, it also covers templates that print `error.message` directly (`templates/module/index.html.twig` line 21, finance `booking/split.html.twig`, mass_mail `compose.html.twig`).
- Registered from a bundle compiler pass the extension was silently ignored (FormPass had already collected the tags); it worked with `addCompilerPass($this, PassConfig::TYPE_BEFORE_OPTIMIZATION, 100)`. An autoconfigured service in the core needs no priority (proposed, not tried).
- Not checked: a mistyped key that is in neither domain shows raw and is recorded nowhere; passing `messagePluralization` as `%count%` (proposed, not tried).

Consequence:
- The core adds both pieces; modules then write `NotBlank(message: 'key')`, `invalid_message: 'key'` or `buildViolation('key')->setTranslationDomain('<module>')`, and finished texts keep working.

## E161 Other ways to translate keys of refused input fail a condition

- Result: refuted
- Checked on: 2026-12-24, same setup as E158
- Status: valid
- By: experiment with the probe module of E158.

Observed:
- A validator translator that searches every catalogue domain for the id: German texts and no missing entries, but keys are not unique across domains (`name`, `save` in alpha and core), so the first domain wins and another module's text can appear.
- FormRow translating `messageTemplate` when `error.message == error.messageTemplate|replace(error.messageParameters)`: covers only FormRow (not `form_rest`/`form_errors`, which alpha uses, nor the templates of E160), the validator's missing entries remain, and the finished text is recorded `probe | missing`.
- A module's own `translations/validators.de.yaml`: German texts, but recorded in `validators`, keys collide between modules, and the finished text stays `validators | missing`.
- `disableTranslation()` on `validator.builder` with the extension translating in `validators` then the form's domain: proposed, not tried; it changes every other use of the validator.

Consequence:
- E160 is the way.

## E162 Translating an already translated German text a second time replaces placeholders left in it and splits it at `|` when `%count%` is given

- Result: confirmed (partly safe)
- Checked on: 2026-12-24, same setup as E158, Translator without ICU (the modules' yaml files)
- Status: valid
- By: experiment: `translator->trans($text, $params, 'alpha')` on texts not in the catalogue.

Observed:
- `Höchstens 10 % erlaubt, 100% sicher.` with `{{ value }}`: unchanged (a lone `%` is safe).
- `Der Wert "{{ limit }}" ist zu lang.` with `{{ limit }}=2`: `Der Wert "2" ist zu lang.`; `Mindestens %count% Zeichen.` with `%count%=2`: replaced; `Rabatt %percent% bleibt` with `%percent%=5`: replaced.
- `Wahl A|Wahl B` with `%count%=2`: `Wahl B`; without parameters unchanged. ICU domains not tried.

Consequence:
- Only a template the form's domain defines is translated again, never `error.message`.

## E163 A page or Live Component without a named right can be refused centrally; what the tests of phase 42 need

- Result: confirmed (with required design points)
- Checked on: 2026-12-24, PHP 8.5.14, http-kernel 7.4.27, ux-live-component and ux-twig-component 3.9.1, in a full copy of the source with its own database (`-e TEST_TOKEN=_sec42`)
- By: experiment (the rule built in the copy, parts of the suite run against it) and reading of vendor code
- Status: valid

Observed:
- Rule for routes: listener on `kernel.controller`, priority 20, main requests only, `$event->getAttributes()`, throws `AccessDeniedException`. It runs after the firewall (`kernel.request` 8) and `SecondStepGuard` (6), before the Live Component listener (`kernel.controller` 10) and `IsGrantedAttributeListener` (`kernel.controller_arguments` 20). 403 for administrator and member on a page without a right, an invokable controller, YAML routes to `TemplateController` and `RedirectController`; a visitor still gets 302 to `/login`. Route options are not on the request (read from the router in the experiment; a cache file like `PublicRoutesCacheWarmer` was not tried).
- Must pass: `_controller === 'Symfony\Bundle\FrameworkBundle\Controller\RedirectController::urlRedirectAction'` (the redirect for a surplus slash keeps the target's route name; otherwise `/system/roles/` gives 403 instead of 301). `#[IsGranted(X, methods: ['POST'])]` counts only for that method. An attribute on an abstract base class is ignored by Symfony and by `getAttributes()`. Sub-requests (error pages, `forward()`) have no `_route`; the logout is answered in the firewall; pages before the kernel never arrive.
- Dev tools turn 403 in dev unless `config/routes/web_profiler.php` (both imports) and the `/_error` route of `config/routes/framework.yaml` carry `login_only`.
- With the 20 attribute-less routes marked, 348 tests of Security, SecondFactor, Login, Listing, Dashboard, Settings, Members, Role were green; of 716 further tests 14 failed, all in `tests/Module`, from two generated controllers without a right (`tests/Support/ModuleTestCase.php:273`, `tests/Module/ModulePagesTest.php:494`). Not run with the rule: Backup, Install, Documentation, Environment, Schema, Calendar, Money, Spreadsheet, Step, Validation, linter, end-to-end.
- Live Components: for `/_components/...` the same listener works when it takes the class from `ux.twig_component.component_factory`->`metadataFor($name)->getClass()` (marked `@internal`); for `_batch` the controller is `BatchActionController`, and the hydration hook runs once before the refusal. First render: listener on `Symfony\UX\TwigComponent\Event\PreMountEvent`, limited to `getMetadata()->get('live', false)`; it must throw `AccessDeniedException` (Twig wraps it; the firewall finds only that one in the chain). `PreCreateForRenderEvent` is not dispatched for embedded use. Without it a member without the right got 200 with the content of a component guarded by `#[IsGranted]` inside a `login_only` page. `Core:DataList` needs a marker (`#[LoginOnly]` on the class was tried, list tests green).
- Firewall: a `dev` firewall under `when@dev:` fails (`You are not allowed to define new elements for path "security.firewalls"`). Works: the key `dev` stays first in the base file with `pattern: '(?!)'`, `security: false`, and only `pattern` is overridden under `when@dev`.
- Walk over the router: 131 routes, 174 requests per pass; visitor 1.0 s, member 13.4 s with `disableReboot()`. A refusal by right is an `AccessDeniedException` whose `getAttributes()` names the right (caught on `kernel.exception`, priority 1000); a missing form token gives an empty list or `AccessDeniedHttpException`. Path parameters: a few values per requirement (`999999`, `x`, `abc`, 64 x `a`, 32 x `0`) reached every route; none answered 404 before its right. The fixture module `foreign` stops the setup and the `broken_*` modules cannot run; only `alpha` among the others has pages. A member logs in only with `login.login`.
- Settings cards: the core rendered the form with `_card` and `_token` (id `settings-<key>`), checked the token before the loop and called `handle()` of that card only; a card without a check was not reached without or with a wrong token; the members switch works without its own form tags and check. `docs/dev/modules.md:314` says "mit eigenem Formular".
- Session: `HttpOnly` and `SameSite=Lax` show in a kernel test; `Secure` never does with the mock session. Observable with `(new NativeSessionStorageFactory($container->getParameter('session.storage.options'), null, null, true))->createStorage(Request::create('https://localhost/'))` and `session_get_cookie_params()`. In prod with `APP_URL=https://...` and no `TRUSTED_PROXIES` the cookie has no `secure`, even with `X-Forwarded-Proto: https`. Idle end: `ClockMock::register()` for `MetadataBag` and `IdleSessionListener` in `tests/bootstrap.php`; a request 7201 s after the last one gave 302 to `/login`.
- By reading only: `StoredFile` holds the owner; the two callers of `FileDownload` turn `FileUnavailableException` into 404. Records of an area-scoped right outside the address: `partner` in the body (`TransferController.php:61`), `account` in the query (`ImportController.php:41`), the area transfer form, the `bookingId` of `Finance:Split`, `core_list_export`, `core_list_bulk`, `login_grant`, `login_revoke`.

Consequence:
- The convention "Closed by default" in ARCHITECTURE.md and SEC-06, SEC-07, SEC-08, SEC-09, SEC-14 are worded by these results; the plan of phase 42 lists the two generated test controllers under what it adjusts.

## E164 What the checks against injected code, the refusal of foreign account providers and the measure of DOC-03 need

- Result: confirmed (with required design points); refuted for phpstan-doctrine's `literalString` alone
- Checked on: 2026-12-24, PHP 8.5.14, PHPStan 2.4.0, phpstan-doctrine 2.1.9, PHPUnit 13.5.4, Twig 3.32.1, ux-twig-component 3.9.1, DBAL 4.6.0, ORM 3.8.0, in the tools container
- By: experiment (a rule, a template walk, a compiler pass and a measuring test, each on fixtures and on the real code)
- Status: valid

Observed, SEC-15:
- `parameters: doctrine: literalString: true` reported 5 of 14 planted faults (`andWhere('..' . $v)`, `executeStatement` glued, through `sprintf`, with `mixed`); missed `createQuery`, ORM `orderBy($v)` and its direction, `orWhere`, `select($v)`, `andWhere($mixed)`, `fetchOne('..' . $v)`, `iterateAssociative`, the DBAL query builder. A project stub for `EntityManagerInterface::createQuery` works but gives "declared multiple times", because phpstan-doctrine ships a stub for that class.
- A rule of about 80 lines (`PHPStan\Rules\Rule` on `PhpParser\Node\Expr\CallLike`, receiver by `(new ObjectType($class))->isSuperTypeOf($type)->yes()`, an argument passes if `isLiteralString()->yes()`, null, bool, int, an object or an array of those; for `Connection::insert/update/delete` the array keys, `getIterableKeyType()`) over all `Connection` query methods incl. `fetch*`/`iterate*`, `createQuery`, `createNativeQuery`, `setDQL`, `setSQL`, both query builders, `AbstractMigration::addSql`, `PDO::query/exec/prepare` reported all 14 and none of 3 correct queries. Leave `literalString` off (else one place needs two ignores). Findings: 26 in 12 files of `src` and `core-modules`, 14 in `tests`; whole analysis 6.5 s.
- Rewritable: BookingHints 1, FinanceAccess 1, MemberRepository 2, MailingTracker 1, MailService 1. To except: BackupReader 5, BackupWriter 1, BackupManifest 1 (names from the schema), ModuleUninstall 2, ScheduledTasks 3 (constants through `quoteSingleIdentifier`), MemberList 2 (field number), ListQuery 6 (columns of the list definition). `sprintf()` with a fixed-text variable and a glued integer do not count as fixed; concatenation, `"$alias.id"`, `implode()` and `@param literal-string` do. Exception form: `// @phpstan-ignore vereinshafen.queryText (reason)`; `reportIgnoresWithoutComments: true` makes a missing reason an error; a stale ignore is reported.
- Planted fault in a test: PHPStan as a child process with the project's `phpstan.dist.neon` on a fixture copied to the system temp folder, `--error-format=json`, exit code 1, 2.2 s cold (shows the rule is switched on); `RuleTestCase` 2.5 s, needs `memory_limit=1G`. The fixture must not lie where the linter reads it; the rule excludes `tests/` and `e2e/` rather than requiring a path under `src/`. Not run in a worktree, in the CI or on PHP 8.6.
- Unseen: text inside expression objects (`Orx::add(sprintf(...))`, `expr()->eq('a.n', $v)`), a false `literal-string` annotation, modules from outside.

Observed, SEC-16:
- `$twig->parse($twig->tokenize(new Source($code, $name, $path)))` on all 132 templates and a walk over the tree: boot 1.6 s, parsing twice 0.6 s, no query. Finds `raw` as `RawFilter` (25 uses, also in conditions, `set`, `apply`, macros, includes, component attributes), `AutoEscapeNode` other than `html`, project functions and filters declared safe through the attribute `twig_callable` and `getSafe()` (`slot` 7 uses, `mail_html` 1). The walk must also go through `$module->getAttribute('embedded_templates')` (`embed`, `<twig:...>` content, `{% component %}`), or the `mail_html` of `mass_mail/show.html.twig:19` is missed. A template named `*.txt.twig` is not escaped; there is none.
- 17 of the 25 `raw` uses are `source('@Icons/...')|raw`; the other 8: dashboard 2, mail frame 3, settings card, login page, QR code. Key the list by template and expression, not by line.
- Out of reach: `templates/install/*.php`, HTML built in PHP (`SelfServiceLink.php:31`, `PasswordLink.php:32`, the output of slots, widgets and cards), Symfony's own safe functions, modules from outside.
- Place: a class and a script under `tests/` (left out by `.dockerignore` and `docker/release-archive.php`), one more linter command and one more step of the job `checks` in `ci.yml`, with `VEREINSHAFEN_DATA_DIR` set to an empty folder.

Observed, SEC-17:
- Autowiring a fixed first provider and `#[AutowireIterator]` for the others gave "admin, login" (stand-in classes); `AdminAccountProvider` builds without a database. A compiler pass (`TYPE_BEFORE_OPTIMIZATION`, priority -1000) over every definition with the tag or whose class implements `AccountProviderInterface`, comparing the `realpath` of the class file with `src/` and the delivered folders from `moduleSource()->packages(...)`: 15 to 102 ms per build. Through `ModuleManager::enable()` the module became faulty with a `[boot]` message and stayed off; at an update `ModuleUpdater` switched off only that module. Throw only in a trial (`$candidate !== null`); in a normal start remove the tag. Pitfall: a container already built for that set in a normal start is reused by the update, which then reports nothing. A module registering the core's own `AdminAccountProvider` under another name is not refused.

Observed, DOC-03:
- Tags: a fresh `ContainerBuilder` from the test kernel (`initializeBundles()`, `buildContainer()`, `getCompilerPassConfig()->setRemovingPasses([])`, `compile()`, 0.3 s); `getAutoconfiguredInstanceof()` filtered to `Vereinshafen\` gives all 9 tags with their interfaces; tagged iterators alone miss `vereinshafen.list` (a locator). All 9 interface names are in `docs/dev/`, four tag names are not in `modules.md`: compare by interface name. `vereinshafen.right_provider` is for the core only (`docs/dev/index.md:606`).
- Per module: sources by `$kernel->moduleSource()->packages($kernel->registeredModules())[$package]->sources()`; style sheets by the Twig function `module_styles` (`/assets/<id>/`); stored files by `SELECT DISTINCT f.owner` on `StoredFile` after storing one; public pages by the route option `public`, attributed by the route name `<id>_`, longest id first (by path `core_login` would go to the module `login`). These four and the manifest methods `rights()` and `mailTemplates()` are named in the test.
- Not in the measure: Stimulus controllers (`assets/controllers`, collected in `Kernel::build()`), migrations, Live Components, pages that are not public, the events of the core, form extensions, messages.

Consequence:
- SEC-15, SEC-16 and DOC-03 are worded by these results; SEC-17 stays as worded.

## E165 The settings of the test and development environments can leave the `when@` blocks for files of their own; prod and dev build without them

- Result: confirmed (with required design points)
- Checked on: 2026-12-24, Docker 29.10.2 with Compose v5.8.1 on Linux (WSL2), tools container `php` of `compose.tools.yaml` (PHP 8.5.14), symfony/framework-bundle 7.4.27, in full copies of the source (without `.git`, `var`, `.env*` files; an empty `.env` created in the copy)
- By: experiment (the move done in a copy, container, parameters, configuration and routes dumped before and after and compared) and reading of `vendor/symfony/framework-bundle/Kernel/MicroKernelTrait.php`
- Status: valid

How it was checked:

```
MicroKernelTrait::configureContainer():  import {packages}/*.{php,yaml}; import {packages}/<env>/*.{php,yaml};
                                         import services.yaml; import {services}_<env>.yaml
MicroKernelTrait::configureRoutes():     import {routes}/<env>/*.{php,yaml}; import {routes}/*.{php,yaml}; import routes.yaml
```

`src/Kernel.php` overrides neither `configureContainer` nor the loading part of `configureRoutes` (it calls the trait's `coreRoutes()` first, then adds the module routes), so both lists apply as they are.

Moves made in the copy (tried):
- `when@test` of `config/packages/{framework,doctrine,security,translation,twig,validator}.yaml` became `config/packages/test/<same name>.yaml`, the content one level up (no `when@test:` key, indentation reduced by 4).
- `config/packages/web_profiler.yaml`: `when@dev` became `config/packages/dev/web_profiler.yaml`, `when@test` became `config/packages/test/web_profiler.yaml`; the file was deleted.
- `config/packages/web_profiler.php` moved unchanged (with its `class_exists(WebProfilerBundle::class)` check) to `config/packages/dev/web_profiler.php`; `config/routes/web_profiler.php` moved unchanged to `config/routes/dev/web_profiler.php`.
- `when@dev` of `config/routes/framework.yaml` became `config/routes/dev/framework.yaml` (`_errors: {resource: '@FrameworkBundle/Resources/config/routing/errors.php', prefix: /_error}`); the file was deleted.
- `when@test` of `config/services.yaml` became `config/services_test.yaml` (its `parameters:` and `services:` with `_defaults` at the top level).

Comparison (tried), for each of `test`, `dev`, `prod`, after `cache:clear --no-warmup` and `lint:container`:

```
bin/console --env=<env> debug:container --show-hidden --format=json
bin/console --env=<env> debug:container --parameters --format=json
bin/console --env=<env> debug:router --format=json
bin/console --env=<env> debug:config <framework|security|doctrine|twig|web_profiler> --format=yaml
```

compared after replacing the copy's path and the 12-character cache hash (two dumps of the unchanged copy were byte-identical, so the dump is stable).

Observed:
- Container (every service with its public flag, arguments, tags) and parameters identical in all three environments; `lint:container` exit 0 in all three.
- `debug:config` identical except the position of the key `framework.test: true` in the output of `test` (the key is merged later); its value is the same.
- Routes in `dev`: the same 144 routes with the same content, but in another order: the files of `config/routes/dev/` are imported before `config/routes/*.yaml`, so `_preview_error`, `_wdt*` and `_profiler*` now come before `ux_live_component`. The paths do not overlap (`/_error`, `/_wdt`, `/_profiler` against `/_components`), so matching is unchanged. `test` and `prod` routes identical.
- Without development packages (`composer install --no-dev --no-interaction --no-progress --optimize-autoloader --no-scripts` in a copy, as `Dockerfile` does) and without `config/packages/dev`, `config/packages/test`, `config/routes/dev`, `config/services_test.yaml` and the deleted `web_profiler.*` files: `APP_ENV=prod` and `APP_ENV=dev` both build (`bin/console cache:clear` with warm-up exit 0, `lint:container` "[OK] The container was linted successfully"). The prod container, its routes and configuration are identical to the current ones on the same vendor folder; only the parameter `.container.known_envs` lacks `dev`.
- Behaviour change on the product image in `dev` (MOD-28): today the profiler of FrameworkBundle is switched on there (`when@dev: framework.profiler.collect_serializer_data` in `web_profiler.yaml` enables `framework.profiler`) although the WebProfilerBundle that shows its data is not installed, and the route `/_error/{code}.{_format}` (error page preview) exists. With the files left out of the image, the profiler is off (`framework.profiler.enabled: false`, its data collectors and the traceable HTTP client are gone) and the route `/_error` is missing. On a development checkout with all packages, `dev` is unchanged.

Pitfalls:
- With `APP_ENV=prod` (debug off) a built container is not checked for freshness: after changing a configuration file, clear the cache (`bin/console cache:clear --env=prod`) or the old container answers; this hid a change once in the experiment.
- A file in `config/packages/<env>/` is loaded after all of `config/packages/*.yaml`, and `services_<env>.yaml` after `services.yaml`; both still before the configuration of the module bundles, whose own definitions lose against those of the application as before.
- The glob of a missing folder (`config/packages/dev` in the image) is no error.
- The `dev` firewall must stay in `config/packages/security.yaml` (E163: a firewall cannot be added under `when@dev`; not tried for a file in `config/packages/dev/`).
- `config/packages/dev/web_profiler.php` must keep its `class_exists(WebProfilerBundle::class)` check: a checkout installed with `--no-dev` still has the folder `config/packages/dev`. Its check of `env() === 'dev'` is redundant there but harmless (tried with it).
- Comments name the old place: `tests/Login/MemberLoginTest.php:28`, `tests/Security/LoginThrottlingTest.php:22` ("config/packages/security.yaml, when@test"), `tests/SecondFactor/SecondStepTest.php:30` ("when@test").

Consequence:
- The move as listed above can be done with the same result in `test`, `dev` and `prod` (tried).
- The plan names the visible change for the product image in `dev` (MOD-28): no profiler collection and no `/_error` preview there. This is a consequence of leaving the files out of the image as the user decided; if the preview is wanted in module development, `config/routes/dev/framework.yaml` alone could stay in image and archive (proposed, not tried).

## E166 A service in `config/services_test.yaml` replaces the script path of ModuleProcess and of the take-over start, so the two parameters can go

- Result: confirmed (with required design points)
- Checked on: 2026-12-24, same setup as the entry above, PHPUnit 13.5.4, own test database (`-e TEST_TOKEN=_b3g1`, dropped afterwards)
- By: experiment (the change made in the copy, compiled arguments read, the tests of the module process and the take-over run)
- Status: valid

How it was checked (all tried, in the copy that already had the move of the entry above):

```php
// src/Module/ModuleProcess.php, constructor parameter $script (was #[Autowire(param: 'vereinshafen.module_process_script')])
#[Autowire('%kernel.project_dir%/bin/module-process')]
private readonly string $script,
// src/Module/ModuleTakeOverStart.php, likewise
#[Autowire('%kernel.project_dir%/bin/module-takeover')]
private readonly string $script,
```

`parameters:` with both entries removed from `config/services.yaml`. `config/services_test.yaml`:

```yaml
services:
    _defaults:
        autowire: true
        autoconfigure: true
    Vereinshafen\Core\Module\ModuleProcess:
        arguments:
            $script: '%kernel.project_dir%/tests/Support/module-process.php'
    Vereinshafen\Core\Module\ModuleTakeOverStart:
        arguments:
            $script: '%kernel.project_dir%/tests/Support/module-takeover.php'
```

```
bin/console --env=<env> debug:container 'Vereinshafen\Core\Module\ModuleProcess' --show-arguments
bin/phpunit tests/Module/ModuleProcessTest.php   (and the other files below)
```

Observed:
- Compiled argument: `test` gives `<project>/tests/Support/module-process.php` and `<project>/tests/Support/module-takeover.php`; `dev` and `prod` give `<project>/bin/module-process` and `<project>/bin/module-takeover`, also in the copy without development packages and without the files of `test` and `dev`. Both services stay private.
- Green: `tests/Module/ModuleProcessTest.php` (9 tests), `ModuleManagerTest.php` (3), `ModuleUpdaterTest.php` (13), `ModuleFolderTest.php` (14), `ModuleTakeOverTest.php` (4), `ModuleTakeOverRunTest.php` (2), `ModuleTakeOverWithoutProcessesTest.php` (2).
- The definition in `services_test.yaml` replaces the scanned one entirely; an argument given there by name wins over the `#[Autowire]` attribute.

Pitfalls:
- Without the `_defaults` block in `services_test.yaml` the definition is not autowired: `bin/console lint:container --env=test` reports `Invalid definition for service "Vereinshafen\Core\Module\ModuleProcess": "...ModuleProcess::__construct()" requires 4 arguments, 1 passed.`, while `cache:clear --env=test` still succeeds. The CI runs `bin/console lint:container` only with `APP_ENV=prod` (from `.env.example`), so a mistake in `services_test.yaml` shows only when the tests run.
- Untested: the tests of `tests/Install` and `tests/Documentation`, which also name the take-over.

Consequence:
- The two parameters can go; the product wiring names `bin/module-process` and `bin/module-takeover` in the `#[Autowire]` attribute, and `config/services_test.yaml` sets `$script` as above (tried).

## E167 Which product services a kernel test still reaches without `public: true`

- Result: confirmed for five services, refuted for the limiter `limiter.login_reset`
- Checked on: 2026-12-24, same setup as the entries above
- By: experiment (the `public: true` entries removed in the copy, a probe script, the tests that read the services)
- Status: valid

How it was checked: in `config/services_test.yaml` the entries `public: true` of `ModuleProcess`, `ModuleUpdater`, `ModuleIntake`, `ModuleManager`, `PayPalCsvFormat` and the alias `test.limiter.login_reset` were removed, and `public: true` of `Vereinshafen\Finance\Import\CamtFormat` in `core-modules/finance/config/services.yaml` (with its comment). A probe boots `new Vereinshafen\Core\Kernel('test', true)` (the core modules on) and calls `$kernel->getContainer()->get('test.service_container')->get($id)` per id; then the tests that read the services ran.

Observed:
- `ModuleProcess`, `ModuleUpdater`, `ModuleManager`, `PayPalCsvFormat`, `CamtFormat`: private, reached through `test.service_container`; green: `tests/Finance/PayPalCsvFormatTest.php` (4), `tests/Finance/CamtFormatTest.php` (13) and the module tests of the entry above.
- `ModuleIntake` is public in the product itself (`#[Autoconfigure(public: true)]` on the class, `src/Module/ModuleIntake.php:18`), because `SchemaRun.php:77`, `UpdateRun.php:86` and `ModuleTakeOver.php:124` take it from the container; its entry under `when@test` is redundant and can go. It must not lose the attribute.
- `limiter.login_reset`: reached by the probe with the core kernel, but in the test run (`TestKernel`, `tests/Security/LoginThrottlingTest.php` `SEC_02_LimitersTakeALock`, which asks for `limiter.login_reset`): `ServiceNotFoundException: The "limiter.login_reset" service or alias has been removed or inlined when the container was compiled.` A private alias `test.limiter.login_reset: {alias: limiter.login_reset}` did not help (an unused private alias is removed); with `public: true` on the alias `tests/Security` was green again (23 tests).
- With the final `services_test.yaml` (the test classes `TestRightProvider`, `BulkTestList`, `RecordingTransportFactory` and the mail transport alias as before, the two `$script` arguments, the public limiter alias) green: `tests/Access` (19), `tests/Listing` (24), `tests/Mail` (95), `tests/Role` (42), `tests/Security` (23), `tests/Validation` (4), `tests/KernelTest.php` (1). Not run: the rest of the suite, the linter, the end-to-end tests.

Consequence:
- `public: true` goes for `ModuleProcess`, `ModuleUpdater`, `ModuleIntake`, `ModuleManager`, `PayPalCsvFormat` and `CamtFormat` (tried).
- The alias `test.limiter.login_reset` with `public: true` stays, in `config/services_test.yaml` (tried); it is no longer product configuration.

## E168 The import-map audit gets the CI token from a file of the dev environment when the CI runs it with `--env=dev`

- Result: confirmed (with required design points)
- Checked on: 2026-12-24, same setup as the entries above, symfony/asset-mapper and symfony/http-client of the lock file
- By: experiment (the scoped client and the alias moved in the copy, the HTTP client of the command inspected per environment, the audit run once) and reading of `.github/workflows/*.yml`
- Status: valid

Which environment the CI audit runs in today: `prod`. Every job copies `.env.example` to `.env` (`APP_ENV=prod`) and runs `bin/console importmap:audit` with `GITHUB_TOKEN: ${{ github.token }}`: `.github/workflows/ci.yml:46` (job `checks`) and `.github/workflows/release.yml:43` (corrected in phase B3: there is no third step). Both install with `composer install` (development packages included).

How it was checked: in the copy, the block `http_client: scoped_clients: github_advisories.client` (with its comment) was removed from `config/packages/framework.yaml`, the alias `asset_mapper.http_client: '@github_advisories.client'` from `config/services.yaml`, and both put in one new file `config/packages/dev/importmap_audit.yaml` (tried; a `services:` key works in a file of `config/packages/`):

```yaml
framework:
    http_client:
        scoped_clients:
            github_advisories.client:
                scope: 'https://api\.github\.com/'
                auth_bearer: '%env(default::GITHUB_TOKEN)%'

services:
    asset_mapper.http_client: '@github_advisories.client'
```

A probe (`GITHUB_TOKEN=<dummy> php probe.php <copy> <env>`) builds `Symfony\Bundle\FrameworkBundle\Console\Application` on `new Vereinshafen\Core\Kernel($env, $env !== 'prod')`, takes `find('importmap:audit')` (unwrapping `LazyCommand`), reads by reflection `importMapAuditor` → `httpClient`, follows the property `client` down the chain, and for a `ScopingHttpClient` matches `defaultOptionsByRegexp` against `https://api.github.com/advisories` and compares `auth_bearer` with `GITHUB_TOKEN`.

Observed:

```
before  prod  UriTemplateHttpClient > ScopingHttpClient > CurlHttpClient                        bearer=GITHUB_TOKEN
before  dev   UriTemplateHttpClient > ScopingHttpClient > TraceableHttpClient > CurlHttpClient  bearer=GITHUB_TOKEN
after   prod  UriTemplateHttpClient > CurlHttpClient                                            bearer=none
after   dev   UriTemplateHttpClient > ScopingHttpClient > TraceableHttpClient > CurlHttpClient  bearer=GITHUB_TOKEN
after   test  UriTemplateHttpClient > TraceableHttpClient > CurlHttpClient                      bearer=none
```

- With `.env` containing `APP_ENV=prod` (as in the CI), `bin/console importmap:audit --env=dev` runs in `dev` (`bin/console about --env=dev`: Environment dev, Debug true) and gave `[INFO] No vulnerabilities found.`, exit 0 (run without a token, anonymously against GitHub).
- In the copy without development packages and without `config/packages/dev`, prod and dev have no scoped client (bearer none) and build.
- `asset_mapper.http_client` is also used by the jsDelivr resolver (`importmap:install`, `importmap:require`) and the update checker. After the move these use the plain `http_client` in `prod`, also in the `Dockerfile` build; the scoped client changed only requests to `api.github.com`, so nothing changes for them.

Pitfalls:
- In `prod` the probe first showed the old client: the container built before was reused (debug off); clear the cache after the change.
- `--env=dev` boots the full dev kernel: it needs the development packages (the WebProfilerBundle of `config/bundles.php`), `APP_SECRET` of at least 16 characters and `APP_URL` (EnvironmentCheck); the three CI jobs have them.

Consequence:
- The scoped client and the alias move to `config/packages/dev/importmap_audit.yaml` (tried locally), and the three CI steps become `bin/console importmap:audit --env=dev` with the same `GITHUB_TOKEN` (proposed, not tried in the CI). Without `--env=dev` the audit in the CI runs without the token again and fails at GitHub's shared limit, which is why the client was added.
- A file of the test environment instead was not tried; it would need `--env=test` and gives `framework.test`, the `_test` database suffix and the test services to the audit, so the dev environment is the simpler place.

## E169 The environment variables the container uses come from a fresh ContainerBuilder; Symfony's own can be subtracted by what Symfony itself declares

- Result: confirmed (with required design points)
- Checked on: 2026-12-24, Docker 29.10.2, Compose 5.8.1 on WSL2, tools container PHP 8.5.14 (ZTS), symfony/dependency-injection 7.4.27, framework-bundle 7.4.27, http-kernel 7.4.27
- By: experiment (a script building the product kernel `Vereinshafen\Core\Kernel` for `prod`, `test` and `dev` with an empty data directory, so the core modules run)
- Status: valid

How it was checked (tried; run as `docker compose -f compose.tools.yaml run --rm -T php php <script> <env>`):

```php
$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = $env;
(new Dotenv())->bootEnv('/app/.env.test');
$_SERVER['VEREINSHAFEN_DATA_DIR'] = $_ENV['VEREINSHAFEN_DATA_DIR'] = <new empty temp folder>;
$kernel = new Kernel($env, false);
$call = fn(string $m) => (new ReflectionMethod(Kernel::class, $m))->invoke($kernel);
$call('initializeBundles');
$builder = $call('buildContainer');
$builder->getCompilerPassConfig()->setRemovingPasses([]);   // makes no difference here
$builder->compile();
$bareOf = fn(string $key): string => substr($key, (int) strrpos(':' . $key, ':'));
$names = array_filter(array_unique(array_map($bareOf, array_keys($builder->getEnvCounters()))));

// Symfony's own: %env(...)% in the kernel parameters and in the defaults of every bundle's configuration
$own = refs($call('getKernelParameters'));
foreach ($kernel->getBundles() as $bundle) {
    $ext = $bundle->getContainerExtension();             // skip null
    $conf = $ext instanceof ConfigurationInterface ? $ext : $ext->getConfiguration([], new ContainerBuilder($builder->getParameterBag()));
    $own = [...$own, ...refs((new Processor())->processConfiguration($conf, [[]]))];   // in try/catch
}
// refs(): walk arrays, preg_match_all('/%env\(([^)%]+)\)%/', ...) and $bareOf on each match
```

Observed:
- Raw keys of `getEnvCounters()` in `test`: `APP_SECRET`, `APP_URL`, `TRUSTED_PROXIES`, `resolve:DATABASE_URL`, `default::GITHUB_TOKEN`, `default::TEST_TOKEN`, `default::SYMFONY_TRUSTED_HEADERS`, `default::SYMFONY_TRUSTED_HOSTS`, `bool:default::SYMFONY_TRUST_X_SENDFILE_TYPE_HEADER`, `default:kernel.environment:APP_RUNTIME_ENV`, `query_string:default:container.runtime_mode:APP_RUNTIME_MODE`, and three nested forms without a variable (`bool:default::key:web:default:kernel.runtime_mode:`, `bool:default::key:worker:...`, `not:default:kernel.runtime_mode.web:`). Compile 0.6 to 0.7 s.
- `prod`: the same without `TEST_TOKEN` (it is used only under `when@test` of `config/packages/doctrine.yaml`). `dev`: same as `prod`. `GITHUB_TOKEN` is in all three today, because the scoped client is in the base `framework.yaml`.
- Symfony's own, computed as above: `APP_RUNTIME_ENV APP_RUNTIME_MODE SYMFONY_TRUSTED_HEADERS SYMFONY_TRUSTED_HOSTS SYMFONY_TRUSTED_PROXIES SYMFONY_TRUST_X_SENDFILE_TYPE_HEADER`. Left over in `prod`: `APP_SECRET APP_URL DATABASE_URL GITHUB_TOKEN TRUSTED_PROXIES`; in `test` also `TEST_TOKEN`.
- Pitfalls: the counts are 0 after `compile()` (they only rise when placeholders are resolved); use the keys. The keys hold every `%env()%` placeholder created while the configuration of that environment was loaded, also those of unused or removed services (with and without the removing passes the list was the same). Take the part after the last `:` and drop empty ones. `getExtensionConfig()` is empty after compile. `buildContainer()` creates the empty folder `var/cache/<env>-<hash>` (from `getCacheDir()`), also when `APP_BUILD_DIR` is set; for `prod` that is a new folder in `var/cache` (removed by hand after the experiment). The configurations of `security` and `twig_component` cannot be processed with an empty configuration ("The child config ... must be configured") and were skipped; neither declares a variable today, but a bundle that needs required configuration and has `%env()%` defaults would be missed. The protected kernel methods work through `ReflectionMethod::invoke()`, so neither a subclass (`TestKernel`) nor a non-final `Kernel` is needed.

Consequence:
- DOC-02 can take the container's variables from a fresh `prod` build of `Kernel` (proposed, not tried inside PHPUnit; the script ran outside it), minus Symfony's own computed as above (tried). Building `prod` loads no `config/packages/test/`, `config/packages/dev/` or `services_test.yaml` (MicroKernelTrait imports `{packages}/<env>/*` and `{services}_<env>`), so once `TEST_TOKEN` and `GITHUB_TOKEN` move to those files they drop out by themselves (proposed, not tried; the effect was tried for `when@test` by `TEST_TOKEN`).
- Out of reach of this source: everything read outside the container (next entry), and `APP_ENV`/`APP_DEBUG` (read by the Symfony runtime) and `APP_BUILD_DIR` (read by `Kernel::getBuildDir()`), which are Symfony conventions.

## E170 The variables read outside the container cannot be recorded at run time; they need one place in the product to pass through

- Result: refuted for recording at run time; unclear for the single place (a design proposal, not tried)
- Checked on: 2026-12-24, PHP 8.5.14 in the tools container
- By: experiment (a recording `ArrayAccess` object put in place of `$_SERVER` and `$_ENV`) and reading of the product code
- Status: valid

How it was checked (tried):

```php
final class Rec implements ArrayAccess { public array $seen = []; /* offsetExists/offsetGet record the key */ }
$_SERVER = new Rec(['VEREINSHAFEN_DATA_DIR' => '/tmp/x']); $_ENV = new Rec([]);
$k = new Kernel('prod', false, withoutModules: true); $k->isSafeMode(); $k->dataDir();
FrontDoor::route('/app', $_SERVER + $_ENV, '/');
FrontDoor::route('/app', $_SERVER, '/');
```

Observed:
- `Kernel::isSafeMode()` and `dataDir()` were recorded: `VEREINSHAFEN_DATA_DIR VEREINSHAFEN_SAFE_MODE`.
- `$_SERVER + $_ENV` (public/index.php, `Kernel::boot()`) throws `TypeError: Unsupported operand types: Rec + Rec`; `FrontDoor::route()` refuses it (`Argument #2 ($env) must be of type array`). `getenv()` (WebInstaller.php:140, PlainResponse.php:38, ModuleTakeOverStart.php:202) cannot be recorded at all, and only reads on the paths a test happens to run would be seen.
- The reads outside the container found in the product today: `VEREINSHAFEN_DATA_DIR` (Kernel::dataDir, FrontDoor::dataDir from the environment or `.env.local.php`, WebInstaller:140, UpdatePage:44), `VEREINSHAFEN_SAFE_MODE` (Kernel::isSafeMode; set by public/index.php from the emergency file), `APP_URL` (PlainResponse:38, UpdatePage:190/209), `APP_SECRET` (UpdatePage:267), `TRUSTED_PROXIES` (UpdatePage:334), `DATABASE_URL` (FrontDoor:21/65, ModuleTakeOverStart:202), `TEST_TOKEN` and `APP_ENV` (FrontDoor:67-68), `APP_BUILD_DIR` (Kernel::getBuildDir). Of these only `VEREINSHAFEN_DATA_DIR` and `VEREINSHAFEN_SAFE_MODE` are not already found in the container (previous entry). `EnvironmentCheck::check()` reads all six product variables at every boot, but from a plain array.

Consequence (proposed, not tried):
- One place: a string-backed enum in `src/Environment/` (one case per product variable, e.g. `DATABASE_URL`, `APP_SECRET`, `APP_URL`, `TRUSTED_PROXIES`, `VEREINSHAFEN_DATA_DIR`, `VEREINSHAFEN_SAFE_MODE`) with a method that reads the value from a given environment array or `.env.local.php` values; every read outside the container (Kernel, FrontDoor, WebInstaller, UpdatePage, PlainResponse, ModuleTakeOverStart) goes through it, and `EnvironmentCheck::check()` goes over its `cases()` with a `match`, so a new case without a check is reported by PHPStan. The front door loads it before the autoloader (one more name in the `require_once` list of public/index.php). DOC-02 takes the container's variables (previous entry) together with the enum's `cases()`. The product uses the enum, so it is no list only a test reads; whether it counts as "a list kept by hand" in the sense of the rule is for the main session or the user to decide.
- Stays out of reach: a new direct read of `$_SERVER`/`$_ENV`/`getenv()` that bypasses the enum (a PHPStan rule against such reads outside the enum would catch it, proposed, not tried), `TEST_TOKEN` in FrontDoor (goes with the FrontDoor item of B3), the Symfony conventions `APP_ENV`, `APP_DEBUG`, `APP_BUILD_DIR`, and server variables such as `HTTPS`, `HTTP_HOST`, `REQUEST_URI`.

## E171 The script controllers of each module can be enumerated from the running application

- Result: confirmed
- Checked on: 2026-12-24, PHP 8.5.14, symfony/stimulus-bundle 3.9.0, asset-mapper 7.4.26, in the tools container
- By: experiment (product kernel in `test` with a temp data directory holding a copy of the fixture module `alpha` with a planted `assets/controllers/alpha/hello_controller.js`, registered in `modules.json` like `ModuleTestCase::entry()`; the core modules run as delivered)
- Status: valid

How it was checked (tried):

```php
// a) fresh ContainerBuilder (as in the first entry), no boot
$paths = $b->getParameterBag()->resolveValue($b->getDefinition('stimulus.asset_mapper.controllers_map_generator')->getArgument(2));
$packages = $kernel->moduleSource()->packages($kernel->registeredModules());
// per module: the paths that start with rtrim($packages[$entry->package]->path, '/') . '/'

// b) booted kernel (test environment)
$gen = $kernel->getContainer()->get('test.service_container')->get('stimulus.asset_mapper.controllers_map_generator');
foreach ($gen->getControllersMap() as $name => $c) { $c->asset->logicalPath; $c->asset->sourcePath; }
// c) the generated loader
$kernel->getContainer()->get('test.service_container')->get('asset_mapper')->getAsset('@symfony/stimulus-bundle/controllers.js')->content;
```

Observed:
- a) `["/app/assets/controllers", "<data>/modules/alpha/assets/controllers", "/app/core-modules/finance/assets/controllers", "/app/core-modules/login/assets/controllers", "/app/core-modules/mass_mail/assets/controllers"]`; by folder: alpha 1, finance 1, login 1, mass_mail 1, members none.
- b) 15 controllers; the module ones are named `<folder>--<name>` and their logical path starts with the module id, the asset-mapper namespace that `Kernel::build()` gives `<path>/assets`: `alpha--hello => alpha/controllers/alpha/hello_controller.js`, `finance--split => finance/controllers/finance/split_controller.js`, `login--area`, `mass-mail--compose`, `mass-mail--upload` (logical path `mass_mail/controllers/...`). The core's own have `controllers/...`, the UX packages `@symfony/...`. Boot and map 0.84 s.
- c) the loader imports `../../alpha/controllers/alpha/hello_controller.js` and lists `alpha--hello` in `eagerControllers`.
- Pitfalls: none of the fixture modules in `tests/Fixtures/modules` has `assets/controllers`; a test must plant one (as here, or by `ModuleTestCase::writePackage()` with a file `assets/controllers/...`) or rely on the core modules. `test.service_container` exists only in the test environment. After `compile()` the prepended `stimulus` configuration is gone (`getExtensionConfig('stimulus')` is `[]`); read the definition argument instead. The booted kernel compiled a container into a new `var/cache/test-<hash>` (the hash covers the module folder in the temp data directory); the script removed it.

Consequence:
- DOC-03 can take "script controllers" per module from the running application: in a booted test kernel, the controllers map entries whose `asset->logicalPath` starts with `<module id>/` (tried), or without booting the paths of the controllers map generator under the module's folder (tried). Neither needs a list kept by hand nor reads a source file.

## E172 Who reads each developer file in the image `app` and the release archive

- Result: confirmed (with required design points)
- Checked on: 2026-12-24, Docker 29.10.2, buildx 0.39.0 (Dockerfile frontend `docker/dockerfile:1`), WSL2 Linux, Symfony 7.4.27, Composer 2, symfony/flex 2.12.0, on the committed state of branch `wcc/phase-b3` (f1287e0) plus the untracked local files of the checkout
- By: experiment (both targets built, contents listed) and reading of the code that could read the files
- Status: valid

How it was checked:

```
docker build --progress=plain --target app -t vh-b3-exp-app .                      # in the checkout
docker run --rm --entrypoint sh vh-b3-exp-app -c 'cd /app && find . -path ./vendor -prune -o -path ./var/cache -prune -o -path ./public/assets -prune -o -print | sort'
docker build --target archive-export --output type=local,dest=out .
python3 -I -c "import zipfile; print('\n'.join(sorted(zipfile.ZipFile('out/vereinshafen-0.1.0-dev.zip').namelist())))"
grep -rn over src core-modules config templates bin public docker/*.sh for file names; vendor/symfony/framework-bundle/FrameworkBundle.php, Kernel/MicroKernelTrait.php, http-kernel/Kernel.php
```

Observed, contents today:
- Image `app` (`/app`) holds at the top: `.dockerignore`, `.editorconfig`, `.env` (0 bytes, the `touch` of the build), `.env.example`, `.env.test`, `.gitattributes`, `.gitignore`, `.php-cs-fixer.cache` and `.phpunit.cache/` (local caches of the checkout), `.php-cs-fixer.dist.php`, `CLAUDE.md`, `Dockerfile`, `phpstan.bootstrap.php`, `phpstan.dist.neon`, `phpunit.dist.xml`, `symfony.lock`, `bin/phpunit`, `bin/third-party`, `licenses/libraries.php`, `config/reference.php`, `config/preload.php`, `config/packages/web_profiler.{php,yaml}`, `config/routes/web_profiler.php` and all of `docker/` (cron.sh, entrypoint.sh, php.ini, php-dev.ini, tools-entrypoint.sh, release-archive.php, hosting/{NOTICE,deny.htaccess,php.ini,public.htaccess,root.htaccess}).
- Zip (12467 entries) holds, besides the product: `bin/third-party`, `licenses/libraries.php`, `symfony.lock`, `config/reference.php`, `config/packages/web_profiler.{php,yaml}`, `config/routes/web_profiler.php`. `#^\.#` already drops every top-level dot file (`.env*`, caches, `.editorconfig` and so on); the only nested dot files are the added `.htaccess` files and `migrations/.gitkeep`.

Observed, readers (running installation, cache warmup in the build, hosting image, release workflow):
- `.env` (empty): read at runtime. The Symfony runtime stops without `.env` or `.env.local.php`, and `src/Install/FrontDoor.php:22` sends to the application when `.env` exists. The `touch /app/.env` of the build stays; the `.env` of the checkout is already ignored.
- `.env.example`: read only by the CI in the checkout (`ci.yml:39,101` `cp .env.example .env`). `.env.test`: read by Dotenv only with `APP_ENV=test`. Neither is read in the image.
- `composer.json`: read at runtime. `Kernel::getProjectDir()` walks up to the first folder with `composer.json` (`vendor/symfony/http-kernel/Kernel.php:291`). It stays. `composer.lock` is needed by `composer install` in the build, and no product code reads it. It stays, because the items do not name it.
- `symfony.lock`: read by symfony/flex only. A `composer install --no-dev --no-interaction --no-progress --optimize-autoloader --no-scripts` without it ran no recipe and created no file (see the next entry).
- `config/reference.php`: written, not read. `FrameworkBundle::build()` adds `PhpConfigReferenceDumpPass(<config dir>/reference.php)` only when `kernel.debug` is true (FrameworkBundle.php:215-217), and `MicroKernelTrait` imports only `packages/*.{php,yaml}`, `packages/<env>/*.{php,yaml}`, `services.yaml`, `services_<env>.yaml`, `routes/<env>/*`, `routes/*` and `routes.yaml`. Prod never reads it, and dev and test write it again.
- `config/packages/web_profiler.*`, `config/routes/web_profiler.php`: they do something only in `dev` (guarded by `$container->env() === 'dev'`, `when@dev`, `when@test`).
- `docker/`: the build stages read it from the build context, not from `/app`. `runtime` reads `docker/php.ini`, `app` reads `entrypoint.sh` and `cron.sh`, and `hosting` reads `hosting/php.ini`. Only the `archive` stage reads it inside `/app`: `php docker/release-archive.php /app /release` and `docker/hosting/{root,public,deny}.htaccess`. `docker/php-dev.ini` and `docker/tools-entrypoint.sh` are mounted from the checkout by `compose.tools.yaml` and `e2e/compose.e2e.yaml`. Nobody reads `docker/hosting/NOTICE`; `diff` shows it is identical to `licenses/symfony-apache-pack.txt`, which `licenses/libraries.php` names as the text for `public.htaccess`.
- `bin/third-party` and `licenses/libraries.php`: run in the checkout by the CI and the release workflow (`ci.yml:49`, `release.yml:46` `php bin/third-party --check`), never in the image.
- Licence texts (REL-12): `THIRD-PARTY.md`, `LICENSE`, `licenses/*.txt`, `assets/jodit/LICENSE.txt` and the files in `vendor/*/` stay.
- `phpunit.dist.xml`, `bin/phpunit`, `phpstan*`, `.php-cs-fixer.*`, `.editorconfig`, `.gitattributes`, `.gitignore`, `CLAUDE.md`, `Dockerfile`, `.dockerignore`: none of the four readers reads them. All CI checks run in the checkout or the tools container (repository mounted), never in the image.

Consequence:
- `docker/` cannot go into `.dockerignore`, because build stages copy from it. The image leaves it out with `COPY --exclude=docker . /app` in the `build` stage, while the `archive` stage keeps `COPY . /app`.
- Everything else named in the items can go into `.dockerignore`. That also removes it from the `archive` stage, whose `COPY . /app` is filtered by the same file.

## E173 A `.dockerignore` with the developer files and `COPY --exclude=docker` give an image that builds, warms its cache and runs

- Result: confirmed
- Checked on: 2026-12-24, same setup; image run against `postgres:19` on an own network
- By: experiment, in a copy of the repository (`git archive HEAD | tar -x`) with two dummy local caches and simulated split files: `config/packages/test/probe.yaml`, `config/packages/dev/probe.yaml`, `config/services_test.yaml`, `config/routes/dev/framework.yaml` (the `/_error` import)
- Status: valid

How it was checked (tried, exactly as written). Lines appended to `.dockerignore`:

```
.dockerignore
.editorconfig
.env.example
.env.test
.gitattributes
.gitignore
.php-cs-fixer.*
.phpunit.cache
CLAUDE.md
Dockerfile
phpunit.dist.xml
phpstan.*
bin/phpunit
bin/third-party
symfony.lock
licenses/libraries.php
config/reference.php
config/packages/test
config/packages/dev
config/packages/web_profiler.*
config/routes/dev
config/routes/web_profiler.php
config/services_test.yaml
config/services_dev.yaml
docker/hosting/NOTICE
docker/php-dev.ini
docker/tools-entrypoint.sh
```

Dockerfile, `build` stage only: `COPY . /app` becomes `COPY --exclude=docker . /app`.

```
docker build --progress=plain --target app -t vh-b3-exp-app2 src
docker run -d --name vh-b3-exp-app --network vh-b3-exp-net -e APP_ENV=prod -e APP_SECRET=... -e APP_URL=http://localhost:8080 \
  -e "DATABASE_URL=postgresql://v:v@vh-b3-exp-db:5432/v?serverVersion=19&charset=utf8" vh-b3-exp-app2
docker exec vh-b3-exp-app sh -c 'rm -rf /app/var/cache/prod-* && php bin/console cache:warmup && php bin/console lint:container && php bin/console vereinshafen:cron'
```

Observed:
- The build passed: `composer install`, `importmap:install`, `asset-map:compile` and `cache:warmup` all succeeded. Flex printed only "Run composer recipes at any time…", with no "Symfony operations", and no file appeared.
- Compared with today's image, the file list lacks exactly the paths above and all of `docker/`. None of the simulated test and dev files is in the image. `.env` (empty), `composer.json`, `composer.lock`, `THIRD-PARTY.md`, `LICENSE` and `licenses/*.txt` are still there.
- The entrypoint (`vereinshafen:update`) passed, and the server answered after 7 s. `/` and `/login` gave 302 to `/setup`, `/setup` gave 200 (11688 bytes), and `/assets/manifest.json` gave 200.
- After the prod cache was deleted, the container was compiled again from the slimmer `config/`: `cache:warmup` OK, `lint:container` OK, `debug:router` 134 lines with no `_wdt`, `_profiler` or `_error`, and `vereinshafen:cron` exit 0. This is what a module switch does at runtime.

Pitfalls:
- A `RUN rm` in a later stage or layer does not shrink the image. The exclusion has to happen at the `COPY` into the stage that `app` copies from.
- `COPY --exclude` needs the Dockerfile frontend 1.7 or newer. `# syntax=docker/dockerfile:1` provided it here; the CI uses buildx through `docker/build-push-action@v7` with the same syntax line (proposed, not tried in the CI).
- Not tried: the dev and test environments with the files actually moved into `config/packages/test/`, `config/packages/dev/`, `config/services_test.yaml`, `config/routes/dev/`. MicroKernelTrait does load `routes/<env>/*` and `services_<env>.yaml`, but the move itself is proposed, not tried. `modules/`, a module upload and a module switch with a real module were not run in this image.

## E174 The EXCLUDED list of `docker/release-archive.php` leaves out the same files, and the unpacked archive installs on the hosting stand-in

- Result: confirmed
- Checked on: 2026-12-24, same setup; hosting target run against `mariadb:11.8`
- By: experiment, in the same copy
- Status: valid

How it was checked (tried, exactly as written):

```php
const EXCLUDED = [
    '#^\.#',
    '#^(Dockerfile|docker|compose[^/]*\.yaml|CLAUDE\.md|phpunit\.dist\.xml|phpstan[^/]*|bin/(phpunit|third-party)|symfony\.lock|licenses/libraries\.php)(/|$)#',
    '#^config/(reference\.php|services_(test|dev)\.yaml|packages/(test|dev|web_profiler\.[^/]+)|routes/(dev|web_profiler\.php))(/|$)#',
    '#^var/#',
    '#^(tests|docs|e2e|samples|node_modules)(/|$)#',
];
```

```
docker build --target archive-export --output type=local,dest=out2 src                  # new .dockerignore and new EXCLUDED
docker build -f src/Dockerfile.orig --target archive-export --output type=local,dest=out3 src   # EXCLUDED alone: src/Dockerfile.orig.dockerignore = the committed .dockerignore
docker build --target hosting -t vh-b3-exp-hosting2 src
```

The hosting container ran on its own network with MariaDB. A PHP script inside it did a GET of `/`, a POST of `/` with `driver=mariadb, host, name, user, password`, then GETs of `/` until the schema step ended, then `/setup`.

Observed:
- Zip with both changes: 12460 entries. Compared with today's zip, it lacks exactly `bin/third-party`, `config/packages/web_profiler.{php,yaml}`, `config/reference.php`, `config/routes/web_profiler.php`, `licenses/libraries.php` and `symfony.lock`. `THIRD-PARTY.md`, `LICENSE`, the 7 `licenses/*.txt`, `assets/jodit/LICENSE.txt` and `vendor/` licence files stay (REL-12).
- With the committed `.dockerignore`, the new EXCLUDED alone also kept every simulated `config/packages/test|dev`, `config/services_test.yaml` and `config/routes/dev` file out. It let through only the experiment's own `Dockerfile.orig*`, because the pattern requires `Dockerfile` followed by `/` or the end of the name.
- Hosting stand-in: GET `/` 200 (installer, drivers mariadb and postgresql), and `/vendor/autoload.php` and `/config/services.yaml` 403. The POST gave 303 to `/`, the schema step went through steps 2 to 7 on further GETs, then 303 to `/setup`; `/setup` gave 200 and `/login` 302. Two `prod-*` cache folders were compiled at runtime from the archive.

Pitfalls:
- `.dockerignore` already filters what the `archive` stage copies. EXCLUDED is the second guard and must keep `docker` (the archive stage needs `/app/docker`) and `#^\.#` (the touched `.env`, `.env.local.php`).
- `/composer.json` and `/README.md` answer 200 on the stand-in, but the body is the application's HTML page (front door), not the file.

## E175 How long one build of the image and the archive takes here

- Result: confirmed
- Checked on: 2026-12-24, Docker 29.10.2 on WSL2, shared build cache (other experiments ran at the same time)
- By: experiment (`time docker build --progress=plain ...`)
- Status: valid

Observed:
- Target `app` with the `runtime` layer not cached: 2 min 22 s. Of that, `install-php-extensions` took 103 s, apt in `base` 6.4 s, `composer install` 6.7 s, importmap, assets and warmup 3.3 s, and `COPY --from=build` 3.9 s.
- Target `app` after a change in the sources, with `runtime` and `base` cached: 28 s.
- Target `archive-export`: 9 s with the cache, 17 s after a change in the sources.
- Target `hosting` with the `php:8.5-apache` layers not cached: 1 min 51 s, mostly apt and `install-php-extensions`.

Consequence:
- A test that builds the image (for example one that lists its files) costs about 30 s with a warm cache and about 2.5 min cold. The archive is cheaper (10 to 20 s).

## E176 A child PHP process without `intl` lets HOST_01_RequirementsMissing plant a missing extension without the `?array $extensions` parameter

- Result: confirmed (with required design points)
- Checked on: 2026-12-24, PHP 8.5.14 ZTS in the tools container (`vereinshafen-tools-php`, docker-php extensions), Symfony Process from the project's `vendor/`
- By: experiment (a probe script run as a child process, started from a parent PHP the way a test would)
- Status: valid

How it was checked:

The probe (tried), run as the child; `$argv[1]` is a fresh project folder as `WebInstallerTest::projectDir()` makes it (`var/data`, symlinks to `templates`, `translations`, `public`):

```php
require '/app/vendor/autoload.php';
$r = (new Vereinshafen\Core\Install\WebInstaller($argv[1]))->handle('GET', ['HTTPS' => 'on', 'HTTP_HOST' => 'verein.example', 'SERVER_PORT' => '443', 'REQUEST_URI' => '/'], []);
echo $r->status, "\n", $r->body;
```

The parent (tried) derives the child's extension set from the running PHP only, so nothing is kept by hand:

```php
$builtIn = new Process([PHP_BINARY, '-n', '-r', 'echo implode("\n", get_loaded_extensions());']);
$builtIn->mustRun();
$builtIn = array_map(strtolower(...), explode("\n", trim($builtIn->getOutput())));
$args = [PHP_BINARY, '-n'];
foreach (get_loaded_extensions() as $name) {
    $lower = strtolower($name);
    if ($lower !== 'intl' && !in_array($lower, $builtIn, true)) { $args[] = '-d'; $args[] = 'extension=' . $lower; }
}
$child = new Process([...$args, $probe, $projectDir]); $child->run();
```

Observed:
- In the container no `php.ini` is loaded (`php_ini_loaded_file()` false); the shared extensions come from `/usr/local/etc/php/conf.d/docker-php-ext-{bcmath,gd,intl,pcntl,pdo_mysql,pdo_pgsql,sodium,zip}.ini`, plus `zz-vereinshafen.ini` (upload limits, `display_errors`).
- `php -n -m` keeps everything compiled in: ctype, dom, fileinfo, iconv, libxml, mbstring, openssl, xmlwriter, PDO, Zend OPcache and others; it drops bcmath, gd, intl, pcntl, pdo_mysql, pdo_pgsql, sodium, zip.
- Derived arguments: `-n -d extension=bcmath -d extension=gd -d extension=pcntl -d extension=pdo_mysql -d extension=pdo_pgsql -d extension=sodium -d extension=zip`. Child exit 0 in 0.06 s; the page listed exactly one problem, "Die PHP-Erweiterung intl fehlt.", and no `<form`. Autoload, the YAML texts and the template all work in the child.
- Plain `php -n` (no `-d`) also runs, but names sodium, zip, bcmath, intl, gd and the database driver as missing: the test still passes its two asserts, but proves less.
- Variant (tried): `PHP_INI_SCAN_DIR` set to a temporary folder holding copies of `php_ini_scanned_files()` except the file whose content matches `~^\s*extension\s*=\s*"?intl(\.so)?"?\s*$~m`; the child, without `-n`, gave the same single problem and no form. It misses an `intl` loaded from the main `php.ini`.
- Normal `php` with the same probe: status 200, one `<form`, no problem.

Pitfalls:
- If `intl` is compiled into a PHP (it is in neither `php -n -m` here), no child can drop it; the test should check that `intl` is missing in the child's `get_loaded_extensions()` and fail with that message otherwise, not pass silently.
- A shared Zend extension (Xdebug, PCOV) would need `zend_extension=`, not `extension=`; with `-n` it is simply left out, which is harmless here. The CI runs with `coverage: none`.
- `-n` also drops `zz-vereinshafen.ini`; irrelevant for the installer page.
- Not run: on the CI runner (`shivammathur/setup-php`, Ubuntu packages, where shared extensions live in `/etc/php/<v>/cli/conf.d/` and a main `php.ini` exists). The derived `-n` approach does not depend on where the ini lines are and is the one to use; on the runner it is proposed, not tried.

Consequence:
- `?array $extensions` can go: HOST_01_RequirementsMissing case `extension` starts the child as above (`tried` in the container) and asserts "intl" in the body and no `<form`. The script the child runs is written to the system temp folder by the test, as `FrontDoorTest::frontController()` already does with its prepend file.
- `$this->extensions` then comes from `get_loaded_extensions()` alone (proposed, not tried as a code change).

## E177 No outside way lets the WebInstaller see a PHP version below 8.4; its version check cannot be reached in the product

- Result: refuted (no outside way to plant the version for the installer); the check itself turned out unreachable
- Checked on: 2026-12-24, PHP 8.5.14 (tools container) and `php:8.3-cli` (PHP 8.3.38 NTS, pulled for the experiment and removed again)
- By: experiment
- Status: valid

How it was checked:

```sh
# in the tools container (tried)
php -d PHP_VERSION=8.3.0 -r 'echo PHP_VERSION, "\n";'                 # 8.5.14
php -r 'var_dump(ini_get("PHP_VERSION"));'                              # bool(false)
php -d disable_functions=version_compare -r 'echo version_compare(PHP_VERSION, "8.4", "<");'   # Fatal: undefined function
php -r 'var_dump(extension_loaded("uopz"), extension_loaded("runkit7"));'                     # false, false
ls /usr/local/bin/php*        # php, php-cgi, php-config, phpdbg, phpize: all 8.5.14

# with an older PHP image, project mounted read-only (tried)
docker run --rm -v "$PWD:/app:ro" php:8.3-cli sh -c 'REQUEST_URI=/ REQUEST_METHOD=GET php /app/public/index.php'
docker run --rm -v "$PWD:/app:ro" php:8.3-cli php <probe of the entry above> <projectDir>
```

Observed:
- `PHP_VERSION` is a constant; no ini setting, environment variable or CLI option changes it; `disable_functions` only breaks `version_compare()`; no extension that redefines constants (uopz, runkit7) is installed, and installing one would be a new test dependency. The tools container has one PHP version only.
- Under PHP 8.3.38, `public/index.php` answers before anything else with its own page: "PHP 8.4 oder neuer ist nötig, hier läuft PHP 8.3.38." (the block at the top of `public/index.php`, marked `@phpstan-ignore if.alwaysFalse`).
- Under PHP 8.3.38, calling the WebInstaller directly fails already in `vendor/autoload.php`: `RuntimeException: Composer detected issues in your platform: Your Composer dependencies require a PHP version ">= 8.4.0". You are running 8.3.38.` (`vendor/composer/platform_check.php:22`). `public/index.php` is the only caller of `WebInstaller`.
- So the branch `version_compare($this->phpVersion, self::MINIMUM_PHP, '<')` in `WebInstaller::problems()` can only ever be true through the `$phpVersion` parameter, i.e. only in the test.

Pitfalls:
- Whether the release archive keeps `vendor/composer/platform_check.php` was not checked (`docker/release-archive.php` and `composer.json` do not mention `platform-check`, so Composer's default applies; not tried). Even without it, `public/index.php` stops first.
- The PHP 8.3 page of `public/index.php` cannot be reached by the fast tests on PHP 8.5 either; only a run on an older PHP image (as above) shows it.

Consequence (for the user to decide, since it removes a row of the test map of HOST-01):
- Proposal A (proposed, not tried as a change): drop the version check, `MINIMUM_PHP`, the `$phpVersion` parameter and the text use of `php_version` from `WebInstaller`, and the `version` row of HOST_01_RequirementsMissing; the version is guarded by `public/index.php` and Composer's platform check. Unchecked with it: the version page of `public/index.php` in any automated test.
- Proposal B (proposed, not tried as a test): as A, and an end-to-end or CI step runs `public/index.php` under `php:8.3-cli` as in the `docker run` line above (`tried` by hand) and asserts the text "PHP 8.4 oder neuer ist nötig".
- Keeping the parameter contradicts the rule "nothing that only a test sets" and is not proposed.

## E178 `framework.session.cookie_secure` follows `APP_URL` through a custom env processor, also behind a front without `TRUSTED_PROXIES`

- Result: confirmed (a plain `%env(APP_URL)%` is refused; a typed env processor works)
- Checked on: 2026-12-25, PHP 8.5.14 (tools container), Symfony 7.4.27, in a full copy of the source (own `.env` with dummy values, own database `vh_sc43`, dropped afterwards)
- By: experiment (config variants compiled in prod, a request through `Kernel::handle()` read for `Set-Cookie`) and reading of vendor code
- Status: valid

How it was checked (all tried, exactly as written):

```php
// src/Session/HttpsUrlEnvVarProcessor.php (autoconfigured by the src/ scan, tag container.env_var_processor)
final class HttpsUrlEnvVarProcessor implements \Symfony\Component\DependencyInjection\EnvVarProcessorInterface
{
    public function getEnv(string $prefix, string $name, \Closure $getEnv): bool
    {
        return str_starts_with(strtolower((string) $getEnv($name)), 'https://');
    }

    public static function getProvidedTypes(): array
    {
        return ['https_url' => 'bool'];
    }
}
```

```yaml
# config/packages/framework.yaml
framework:
    session:
        cookie_secure: '%env(https_url:APP_URL)%'
        cookie_lifetime: 0
        gc_maxlifetime: 7200
```

Probe (`php probe.php prod <APP_URL> <request URL> [X-Forwarded-Proto]`): sets `$_SERVER/$_ENV['APP_URL']` and `APP_ENV`, `(new Dotenv())->bootEnv('.env')`, `new Kernel('prod', false)`, `boot()`, prints `getParameter('session.storage.options')['cookie_secure']`, handles `Request::create($url, 'GET', [], [], [], ['HTTP_X_FORWARDED_PROTO' => 'https', 'REMOTE_ADDR' => '172.18.0.5'])` for `/setup` (the first page that starts a session in an installation without an administrator; `/login` answers 302 to `/setup` there) and prints the response's `Set-Cookie`. The whole script runs inside `ob_start()`.

Observed:

| Config | APP_URL | Request | `Set-Cookie` |
|---|---|---|---|
| unchanged (`auto`) | `http://localhost` | http | `path=/; httponly; samesite=lax` |
| unchanged (`auto`) | `https://club.example` | https | `path=/; secure; httponly; samesite=lax` |
| unchanged (`auto`) | `https://club.example` | http + `X-Forwarded-Proto: https`, no `TRUSTED_PROXIES` | no `secure` |
| `%env(https_url:APP_URL)%` | `http://localhost` | http | no `secure` |
| `%env(https_url:APP_URL)%` | `https://club.example` | https | `secure` |
| `%env(https_url:APP_URL)%` | `https://club.example` | http + `X-Forwarded-Proto: https`, no `TRUSTED_PROXIES` | `secure; httponly; samesite=lax` |
| `%env(https_url:APP_URL)%` | `http://localhost` | https | no `secure` (only `APP_URL` decides) |

- `cookie_secure: '%env(APP_URL)%'` fails at compile time: `InvalidConfigurationException: The value "" is not allowed for path "framework.session.cookie_secure". Permissible values: true, false, "auto".` The enum node checks the placeholder's typed sample value: a string env gives `""`, a bool env gives `false`, which is allowed.
- `cookie_secure: '%env(bool:SESSION_SECURE)%'` also compiles and works (`SESSION_SECURE=1` gave `secure` on http, `0` none on https); it needs a second variable, so it does not meet "follows `APP_URL`".
- The value is read at runtime: the four rows with the processor ran against one prod cache compiled in the first run with `APP_URL=http://localhost`.
- The response cookie and the PHP setting agree: `session_get_cookie_params()['secure']` was the same as the `secure` flag of the header in every row (`AbstractSessionListener` takes the bool from the options, since it is no longer `'auto'`).
- `APP_ENV=prod bin/console lint:container` is green with the processor.
- With a value other than `'auto'`, `FrameworkExtension` no longer sets the `secure` argument of `session.storage.factory.native`, so `Request::isSecure()` plays no part any more (the last row of the table).

Pitfalls:
- The container caches a resolved env value per container instance: a kernel test must set `APP_URL` before `bootKernel()`, and boot again for another value (see E180).
- In the copy, a changed `config/packages/*.yaml` is not picked up by a prod kernel with `debug=false`; the cache folder `var/cache/` was deleted from the host between variants.
- Without `ob_start()`, the probe's own output stops `SecurityHeadersListener` from sending its headers (`headers already sent`).
- Not tried: decorating `session.storage.factory` or a service that sets `session.storage.options`; they were not needed.

Consequence:
- `cookie_secure: '%env(https_url:APP_URL)%'` plus the processor class above (tried) gives `Secure` exactly when `APP_URL` starts with `https://`, independent of `TRUSTED_PROXIES` and of the forwarded scheme. Cost: one small class in `src/` and one config line. The processor name `https_url` is the experiment's; any other prefix that does not clash with a built-in one works the same (proposed, not tried).

## E179 Symfony 7.4 sets `HttpOnly` and `SameSite=Lax` by default, and Lax keeps the session cookie off a cross-site POST

- Result: confirmed
- Checked on: 2026-12-25, Symfony 7.4.27; browsers Chromium 161.0.8219.4 and Firefox 162.0.1 in `mcr.microsoft.com/playwright:v1.66.1-noble` (already present), with the `playwright` package of `e2e/node_modules` (1.66.1)
- By: reading of vendor code, the probe of E178, and a browser experiment
- Status: valid

Observed, defaults:
- `vendor/symfony/framework-bundle/DependencyInjection/Configuration.php:793-794`: `cookie_httponly` default `true`, `cookie_samesite` default `'lax'`; `cookie_secure` default `'auto'` (line 792). `config/packages/framework.yaml` sets none of them.
- Every `Set-Cookie` of E178 in prod had `httponly; samesite=lax`.

How the browser check was done (tried): one Node HTTP server on port 9000 inside the Playwright container, reached as `localhost:9000` (the product's site) and `127.0.0.1:9000` (a foreign site; a different host is a different site). `GET localhost:9000/set` answers `Set-Cookie: PHPSESSID=abc123; path=/; httponly; samesite=lax`, the exact form the product sends. Then: a page on `127.0.0.1:9000` with `<form method="post" action="http://localhost:9000/echo">` and a clicked button; a link from `127.0.0.1:9000` to `http://localhost:9000/echo`; a form on `localhost:9000` posting to `/echo`. `/echo` logs the `Cookie` header.

```sh
docker run --rm -v <exp>/samesite:/exp:ro -v "$PWD/e2e/node_modules:/exp-modules:ro" -e NODE_PATH=/exp-modules \
  -w /exp --user pwuser mcr.microsoft.com/playwright:v1.66.1-noble node run.cjs
```

Observed, both browsers alike:
- cross-site POST: `POST localhost:9000/echo cookie=(none)`
- cross-site link (top-level GET): `GET localhost:9000/echo cookie=PHPSESSID=abc123`
- same-site POST: `POST localhost:9000/echo cookie=PHPSESSID=abc123`

Pitfalls:
- Answers without `Content-Type: text/html` were not rendered as HTML by Chromium: the form could not be clicked and the wait timed out. Every answer must set the type.
- A first try with the names `target.test` and `evil.test` through `--add-host` failed for the reason above, before the type was fixed; whether those names work was not tried again.
- Chromium's two-minute "Lax+POST" exception applies only to cookies without a `SameSite` attribute; with the explicit `samesite=lax` the cross-site POST had no cookie at once.
- Not covered: the `Secure` flag in the browser (the check ran over http), and cross-site requests made by `fetch()` or a subresource (Lax keeps the cookie off them too, by the standard; not tried).

Consequence:
- The defaults are enough for `HttpOnly` and `SameSite=Lax`; nothing needs to be added for them to `framework.yaml`. A kernel test can show them (E180).

## E180 A kernel test sees `Secure` for an https and not for an http `APP_URL`

- Result: confirmed
- Checked on: 2026-12-25, PHP 8.5.14, PHPUnit 13.5.4, Symfony 7.4.27, in the copy of E178 with the processor, own test database (`-e TEST_TOKEN=_sc43`, dropped afterwards)
- By: experiment
- Status: valid

How it was checked (tried, exactly as written, `tests/SessionExp/SessionCookieTest.php` of the copy):

```php
final class SessionCookieTest extends KernelTestCase
{
    public static function urls(): iterable
    {
        yield 'https' => ['https://club.example', true];
        yield 'http' => ['http://localhost', false];
        yield 'https again' => ['https://club.example:8443', true];
    }

    #[DataProvider('urls')]
    public function testSecureFollowsAppUrl(string $appUrl, bool $secure): void
    {
        $before = [$_SERVER['APP_URL'] ?? null, $_ENV['APP_URL'] ?? null];
        $_SERVER['APP_URL'] = $_ENV['APP_URL'] = $appUrl;
        try {
            self::bootKernel();
            $options = self::getContainer()->getParameter('session.storage.options');
            self::assertIsArray($options);
            // The request arrives over http, as behind a front without TRUSTED_PROXIES.
            (new NativeSessionStorageFactory($options, null, null, true))->createStorage(Request::create('http://club.example/'));
            $params = session_get_cookie_params();
            self::assertSame($secure, $params['secure']);
            self::assertTrue($params['httponly']);
            self::assertSame('lax', $params['samesite']);
        } finally {
            [$_SERVER['APP_URL'], $_ENV['APP_URL']] = $before;
        }
    }
}
```

```sh
docker compose -f compose.tools.yaml run --rm -T -e TEST_TOKEN=_sc43 -w /app/<copy> php php bin/phpunit tests/SessionExp
```

Observed:
- With the processor: `OK (3 tests, 12 assertions)`, 1.0 s.
- With the unchanged `framework.yaml` (`auto`): `https` and `https again` fail with `Failed asserting that false is identical to true.`; `http` passes. So the test tells the two configurations apart.
- The test environment's `storage_factory_id: session.storage.factory.mock_file` does not matter: the test builds the native factory itself from the compiled options.
- PHPUnit's output before the test did not stop `ini_set()` of the session settings in the CLI (no warning, values changed).

Pitfalls:
- `APP_URL` must be set in `$_SERVER` and `$_ENV` before `bootKernel()`; `KernelTestCase` shuts the kernel down between data sets, so each boot reads it again. Restore the old value, or later tests see the wrong address.
- The fourth argument `true` of `NativeSessionStorageFactory` and an http request are deliberate: with an https request and `true`, the factory sets `secure` on its own and the test would pass without the processor.
- The test reads PHP's session settings of the process; they stay changed after the test (each data set sets them anew).

Consequence:
- The way of E163 works as a kernel test of the requirement (tried as above). The cross-site POST of E179 is browser behaviour and is not shown by a kernel test; only the `samesite=lax` value is.

## E181 On the hosting stand-in, `APP_URL` from `.env.local.php` drives `Secure` the same way

- Result: confirmed
- Checked on: 2026-12-25, Docker 29.10.2, image target `hosting` (php:8.5-apache) built from the copy of E178 with the processor and with the workaround of E182, `mariadb:11.8`, on a network of its own; all removed afterwards
- By: experiment
- Status: valid

How it was checked (tried):

```sh
docker build --target hosting -t vh-sc43-hosting <copy>
docker network create vh-sc43
docker run -d --name vh-sc43-db --network vh-sc43 --network-alias db -e MARIADB_USER=vereinshafen -e MARIADB_PASSWORD=vereinshafen \
  -e MARIADB_ROOT_PASSWORD=vereinshafen -e MARIADB_DATABASE=vereinshafen --health-cmd "healthcheck.sh --connect --innodb_initialized" mariadb:11.8
docker run -d --name vh-sc43-app --network vh-sc43 vh-sc43-hosting
```

A PHP script inside the app container (`file_get_contents('http://localhost:8080/...')`, `Host: localhost:8080`, no redirects followed) ran the web installer: GET `/`, POST `/` with `driver=mariadb, host=db, port=, name/user/password=vereinshafen` (303), GETs of `/` until 303 to `/setup`. Then GET `/setup` with and without `X-Forwarded-Proto: https`. After that, `.env.local.php` was rewritten as `www-data` with `APP_URL => 'https://club.example'` (the rest kept) and the two GETs repeated.

Observed:
- The installer wrote `APP_URL=http://localhost:8080`, `APP_ENV=prod`, no `TRUSTED_PROXIES`. `/setup`: `httponly; samesite=lax`, no `secure`, with and without the header.
- After the rewrite to `https://club.example` (and more than 2 s): `secure; httponly; samesite=lax` with and without `X-Forwarded-Proto: https`.
- The prod cache is compiled at runtime there; a changed `APP_URL` needs no cache clear.

Pitfalls:
- Requests at once after rewriting `.env.local.php` still saw the old value: the stand-in has `opcache.validate_timestamps=1`, `opcache.revalidate_freq=2`, so Apache's OPcache keeps the old file for up to 2 s. A test that changes the file must wait for the new value with a deadline, not right away.
- `$http_response_header` is deprecated in PHP 8.5; `http_get_last_response_headers()` works.
- The https route of the end-to-end run (`e2e/compose.https-hosting.yaml`, Apache gets `HTTPS=on` from `X-Forwarded-Proto`) makes `Request::isSecure()` true, so there the unchanged `auto` would already give `Secure`. It does not show the gap; the stand-in above without that file does. Not tried through Caddy.

Consequence:
- No extra work for the hosting variant: the processor reads `APP_URL` wherever Dotenv put it (`.env.local.php` included).

## E182 The image and the release archive of HEAD do not build: `ForeignAccountProviderPass` loads a class whose interface the `--no-dev` install lacks

- Result: refuted (that HEAD builds; `archive`, `hosting` and `app` targets fail); found while building the hosting stand-in for E181
- Checked on: 2026-12-25, commit 9268e3f (branch `wcc/phase-43`, unchanged repository), Docker 29.10.2
- By: experiment
- Status: valid

How it was checked (tried):

```sh
docker build --progress=plain --target archive -t vh-sc43-archive-head .    # in the repository root; exit 1
```

Observed:
- The step `bin/console importmap:install && bin/console asset-map:compile` of the `archive` stage stops with `Uncaught Error: Interface "PhpParser\NodeVisitor" not found` in `vendor/symfony/translation/Extractor/Visitor/TransMethodVisitor.php:20`, called from `src/Security/ForeignAccountProviderPass.php:30` (`!class_exists($class)` on the definition of `TransMethodVisitor`). `nikic/php-parser` is not installed with `composer install --no-dev` (Dockerfile lines 33 and 53), so `class_exists()` throws an `Error` instead of returning false. The `build` stage of the image runs the same `--no-dev` install and compiles the container, and `docker build --target app .` fails the same way (exit 1, same `NodeVisitor` error).
- The fast tests and the tools container do not see it, because they have the dev packages.
- Workaround in the copy only (tried; with it the archive and hosting targets built in 37 s): wrap the check in `try { if ($class === null || !class_exists($class)) { continue; } } catch (\Error) { continue; }`.

Consequence (for the main session; this is a fault of phase 42, outside this group):
- The pass must not fail on a class that cannot be loaded, for example the `try`/`catch (\Error)` above (tried as a workaround, not as the fix), or skip abstract and excluded definitions first (proposed, not tried). Unchecked with the `catch`: a class that cannot load is never checked as a provider, which is harmless, since the container could not build it anyway.
- A build of the archive or the image belongs in the checks of a phase that adds a compiler pass; the end-to-end run builds both and would have failed.

## E185 A PHPStan rule on `Expr` catches every keyed read of `$_SERVER`, `$_ENV` and `getenv('X')` and leaves out writes and whole-array uses

- Result: confirmed (with one extra case for `??=` and known blind spots)
- Checked on: 2026-12-25, PHP 8.5.14, PHPStan 2.4.0, nikic/php-parser 5.10.0, in the tools container
- By: experiment (a rule of about 50 lines on a planted fixture)
- Status: valid

How it was checked (tried):

```php
/** @implements Rule<Node\Expr> */
final class EnvironmentReadRule implements Rule
{
    public function getNodeType(): string { return Node\Expr::class; }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($scope->isInClass() && $scope->getClassReflection()->getName() === Setting::class) { return []; }
        $readByAssign = false;
        if ($node instanceof Node\Expr\AssignOp) {   // `??=`, `.=`: written and read
            $node = $node->var;
            $readByAssign = true;
        }
        if ($node instanceof ArrayDimFetch && $node->var instanceof Variable && in_array($node->var->name, ['_SERVER', '_ENV'], true)) {
            if ($node->dim === null || (!$readByAssign && $scope->isInExpressionAssign($node))) { return []; }
            $names = array_map(static fn($s) => $s->getValue(), $scope->getType($node->dim)->getConstantStrings());
            // report with identifier 'vereinshafen.environmentRead', message names $names or "a computed name"
        }
        if ($node instanceof FuncCall && $node->name instanceof Name && $node->name->toLowerString() === 'getenv' && $node->getArgs() !== []) {
            // report, name from the constant strings of the first argument
        }
        return [];
    }
}
```

```sh
# config: includes the project's phpstan.dist.neon, adds `rules: - <class>`
T php vendor/bin/phpstan analyse -c <exp>/rule.neon -a <exp>/rule/EnvironmentReadRule.php --no-progress --error-format=raw --memory-limit=1G <exp>/fixture
```

Observed on the fixture:
- Reported: `$_SERVER['A']`, `$_ENV['B']`, `isset($_SERVER['C'])`, `$_ENV['D'] ?? 'x'`, `empty($_ENV['H'])`, `getenv('E')`, `\getenv('F', true)`, `$_SERVER[$name] ?? null` (as "a computed name"), the inner fetch of `$_SERVER['M']['x']`, `$_SERVER['K'] ??= 'v'` (only through the `AssignOp` branch), and `unset($_ENV['L'])`.
- Not reported: `$_SERVER['I'] = '1'` and the chain `$_SERVER['J1'] = $_ENV['J2'] = '1'` (PHPStan does call the rule for the assigned `ArrayDimFetch`, `$scope->isInExpressionAssign($node)` is true there; without that check all three are reported); `$_SERVER + $_ENV + getenv()` and `[...getenv(), 'APP_ENV' => 'x']` (a bare `Variable` and a `getenv()` without arguments are no keyed read).
- `Setting` itself needs no exception today: its read is `$env[$this->value]` on its parameter, not a superglobal; the class check above found nothing to leave out (proposed to keep it, not tried with a planted read in `Setting`).

Pitfalls:
- Without the `AssignOp` branch, `$_SERVER[$name] ??= …` is a write only and its read is missed.
- `unset($_ENV['L'])` is reported as a read; PHPStan gives no parent node and `isUndefinedExpressionAllowed()` is also true in `isset`/`??`. No `unset` of a superglobal exists in the product.
- A rule class in `rules:` must be loadable when the container is built: `bootstrapFiles` is too late ("Class … not found"); the experiment used `-a`. The real rule needs a Composer autoload entry (the `tests/` autoload-dev namespace serves, proposed, not tried).
- Unseen: `$GLOBALS['_SERVER']['N']`, a copy (`$copy = $_SERVER; $copy['O']`), `filter_input(INPUT_SERVER|INPUT_ENV, …)`, `apache_getenv()`, Symfony's `Request::$server` and `%env()%` (inside the container, outside SEC-18).

## E186 Today's findings of the environment-read rule in the product, and `bin/module-process`

- Result: confirmed (findings as expected plus `PlainResponse`, the fill-in loops with a computed name and `argv`); `bin/module-process` is not read today
- Checked on: 2026-12-25, PHP 8.5.14, PHPStan 2.4.0, tools container
- By: experiment (the rule of E185 over the real code)
- Status: valid

How it was checked (tried):

```sh
T php vendor/bin/phpstan analyse -c <exp>/rule.neon -a <rule> --no-progress --error-format=raw --memory-limit=1G src core-modules public bin/console config   # 7.1 s incl. container start, 36 findings
T php vendor/bin/phpstan analyse -c <exp>/rule.neon -a <rule> ... bin/module-process bin/module-takeover bin/third-party
T php vendor/bin/phpstan analyse -c <exp>/rule.neon -a <rule> ... bin            # [ERROR] No files found to analyse.
```

Observed, 36 findings on 20 lines in 7 files (a line with `is_string($_SERVER['X'] ?? null) ? $_SERVER['X'] : …` gives two):
- Symfony's own variables, 15: `Kernel.php:242` `APP_BUILD_DIR`; `SchemaRun.php:44,45`, `UpdateRun.php:52,53`, `ModuleRunRequest.php:59,60` `APP_ENV`/`APP_DEBUG`; `ModuleTakeOver.php:47,60` `APP_ENV`/`APP_DEBUG`.
- Server variables of the request, 11: `public/index.php:29,35` `REQUEST_URI`, `:31,60,62` `REQUEST_METHOD`; `src/Install/PlainResponse.php:35` `HTTPS` (not in the expected list).
- Computed names, 10: the loops that copy `.env.local.php` into the environment, `SchemaRun.php:39`, `UpdateRun.php:47`, `ModuleRunRequest.php:25` (`isset($_SERVER[$name]) && !isset($_ENV[$name])`), `ModuleTakeOver.php:42,43` (`??=` and `??`) (not in the expected list).
- Not reported, as intended: `public/index.php:47` (write of `VEREINSHAFEN_SAFE_MODE`), every `$_SERVER + $_ENV (+ getenv())` passed to `Setting::…->in()`, `EnvironmentCheck`, `FrontDoor` (`Kernel.php:141,183,188`, `WebInstaller.php:130`, `PlainResponse.php:40`, `ModuleTakeOverStart.php:136,203`, `ModuleTakeOverMain.php:35`), `UpdatePage` (`$_SERVER` whole), and `ModuleTakeOverStart.php:162` `[...getenv(), 'APP_ENV' => …]`: a `getenv()` without argument forwards the whole environment to the child process and is no read. `core-modules` and `config` have none.
- `bin/module-process` and `bin/module-takeover`: PHPStan analyses a file without `.php` when it is named in `paths` (as `bin/console` is), but skips it in a directory scan (`fileExtensions` is `php`). Named explicitly they gave `bin/module-process:15` `APP_ENV`/`APP_DEBUG`, `:18` `argv`, `bin/module-takeover:13` `argv`, and no other level-8 error; `bin/third-party` (a developer tool left out by `.dockerignore`) has one (`$argv might not be defined`).
- `tests/` and `e2e/fixtures/modules` give 41 findings in 12 files (`TestDatabase` 9, `ModuleTestCase` 9, `EnvironmentCheckTest` 4, `FrontDoorTest` 4, …).

Variant B (tried, switched by an environment variable in the experiment rule): leave out the names `APP_ENV`, `APP_DEBUG`, `APP_BUILD_DIR` (ARCHITECTURE.md: "Symfony's own … stay outside it") and files under `/tests/` or `/e2e/` (`preg_match('~/(tests|e2e)/~', $scope->getFile())`): over `src core-modules public bin/console bin/module-process bin/module-takeover config tests e2e/fixtures/modules` 23 findings remain: `index.php` 10, `PlainResponse` 1, the four fill-in loops 10, `argv` 2.

Consequence (proposed, not tried as a change):
- Add `bin/module-process` and `bin/module-takeover` to `paths` of `phpstan.dist.neon`; without that neither the rule nor level 8 sees them.
- The rule leaves out `tests/` and `e2e/` by path, as `vereinshafen.queryText` does (E164), and the three Symfony names by name, following ARCHITECTURE.md. Unchecked with the name list: a read of `APP_ENV`/`APP_DEBUG`/`APP_BUILD_DIR` anywhere.
- The rest is excepted at its place with a reason: request variables (`REQUEST_URI`, `REQUEST_METHOD`, `HTTPS`, `argv`) are not settings, and the fill-in loops write `.env.local.php` into the environment and read only to keep a value already set. A name list for the request variables in the rule instead (proposed, not tried) would leave their reads unchecked as settings, which they are not.
- Rewriting `is_string($_SERVER['X'] ?? null) ? $_SERVER['X'] : …` into one read (`$x = $_SERVER['X'] ?? null; is_string($x) ? $x : …`) halves the ignores per line (proposed, not tried).

## E187 The environment-read rule beside `vereinshafen.queryText`: identifiers, ignores and the planted-fault run as a child process

- Result: confirmed
- Checked on: 2026-12-25, PHP 8.5.14, PHPStan 2.4.0, symfony/process from `vendor`, tools container
- By: experiment
- Status: valid

How it was checked (tried):

```neon
# rule-ignore.neon
includes:
    - rule.neon            # phpstan.dist.neon + rules: - <EnvironmentReadRule>
parameters:
    reportIgnoresWithoutComments: true
```

```php
// child process, fixture written to sys_get_temp_dir(), namespace Vereinshafen\CoreModules\Members
$p = new Process(['php', 'vendor/bin/phpstan', 'analyse', '-c', $config, '-a', $rule, '--no-progress', '--error-format=json', '--memory-limit=1G', $dir], '/app');
$p->run();   // exit 1, both planted reads (getenv('PLANTED'), $_SERVER['DATABASE_URL'] ?? null) with identifier vereinshafen.environmentRead
```

Observed:
- One `// @phpstan-ignore vereinshafen.environmentRead (reason)` removes only one error of that identifier on the line; a line with two reads keeps the second.
- `// @phpstan-ignore vereinshafen.environmentRead (first), vereinshafen.environmentRead (second)` removes both.
- `vereinshafen.environmentRead, vereinshafen.environmentRead (reason)` removes none: the first entry has no comment, gives `ignore.noComment`, and both errors stay. An ignore without a reason likewise gives `ignore.noComment` and does not ignore.
- A stale ignore gives `ignore.unmatchedIdentifier` ("No error with identifier … is reported on line 22.").
- Child-process run on the planted fixture: 2.49 s cold, 1.32 s warm (result cache in the system temp folder), exit code 1; a namespace of a core module does not matter to the rule, so one fixture covers "core" and "core module" only if the test plants one file of each namespace (proposed, not tried with two files).
- The whole analysis of the product paths with the rule took 7.1 s including the container start (E164: 6.5 s for the whole analysis with `queryText`).

Pitfalls:
- The two rules go side by side under `rules:` with their own identifiers (`vereinshafen.queryText`, `vereinshafen.environmentRead`); `reportIgnoresWithoutComments: true` is one parameter for both (proposed, not tried together, `queryText` is not built yet). An ignore naming both on one line uses the same comma form with a reason each (proposed, not tried).
- The fixture must lie outside the paths of `phpstan.dist.neon` (system temp folder), as in E164, or the normal linter run reports it.
- Not run in a worktree, in the CI or on PHP 8.6.

## E192 `CamtFormat` and genkgo/camt load no external entity, no external DTD and nothing over the network; a DOCTYPE with internal entities is accepted and its entities are substituted

- Result: confirmed (no external content, no network); a DOCTYPE is accepted silently
- Checked on: 2026-12-25, PHP 8.5.14, libxml 2.9.14 (`LIBXML_DOTTED_VERSION`), genkgo/camt 2.11.0, in the tools container
- By: experiment (planted camt.052.001.08 documents through `CamtFormat::parse()` and through genkgo's own `Reader::readString()`)
- Status: valid

How it was checked (tried):

```sh
docker compose -f compose.tools.yaml run --rm --no-deps php sh -c \
  'php -S 127.0.0.1:8765 router.php >/dev/null 2>&1 & sleep 1; php camt.php; cat /tmp/e3-hits.log'
```

- `router.php` logs every request URI to `/tmp/e3-hits.log` and answers an entity text; a final `file_get_contents("http://127.0.0.1:8765/probe")` proves the listener worked (one hit `/probe`, nothing else).
- `camt.php` writes the minimal fixture `tests/Fixtures/import/camt052-v08-minimal.xml` with `<AddtlNtryInf>` (which `CamtFormat` turns into purpose and name) after `<BkTxCd/>`, and a DOCTYPE in front of `<Document>`; it calls `(new CamtFormat())->parse($path)` and prints `bookings[0]->purpose`.

Observed (purpose for `<AddtlNtryInf>X&e;Y</AddtlNtryInf>` etc.):

| DOCTYPE | `CamtFormat::parse()` | `Reader::readString()` |
|---|---|---|
| none | `PLAIN` | same |
| `<!DOCTYPE Document>` | read normally | same |
| `[<!ENTITY i "INTERNAL-VALUE">]` | `XINTERNAL-VALUEY` (substituted) | same |
| `[<!ENTITY e SYSTEM "file:///…/secret.txt">]` | `XY` (file not read) | same |
| `[<!ENTITY h SYSTEM "http://127.0.0.1:8765/entity">]` | `XY`, no HTTP hit | same |
| `SYSTEM "http://127.0.0.1:8765/dtd"` (external DTD) | read, no HTTP hit | same |
| `SYSTEM "file:///…/ext.dtd"` defining `dtdent` | `XY`, DTD not loaded | same, warning "Entity 'dtdent' not defined" |
| `[<!ENTITY % p SYSTEM "file:///…/param.ent"> %p;]` | `UnreadableFileException` broken_file (load fails: "Entity 'paraminner' not defined") | `ReaderException: Empty document` |
| `[<!ENTITY % p SYSTEM "http://…/param"> %p;]` | read, no HTTP hit | same |

Pitfalls:
- The protection comes from libxml 2.9+ defaults (no `LIBXML_NOENT`, no `LIBXML_DTDLOAD`), not from `LIBXML_NONET` alone; `readString()` without any option behaves the same. Adding `LIBXML_NOENT` or `LIBXML_DTDLOAD` to `loadXML` would open external entities (proposed, not tried).
- genkgo's `Decoder::validate()` runs `schemaValidate()` only against its own XSD under `vendor/genkgo/camt/assets/`; `xsi:schemaLocation` of the document is not followed (code reading, not tried).
- genkgo's `readString()` prints PHP warnings for libxml errors (it does not call `libxml_use_internal_errors`); `CamtFormat` does, so the product shows none.

Consequence: none for external entities. The internal entities lead to E193.

## E193 An internal entity "quadratic blowup" in a camt file is not bounded: a 52 KB file gives a 50 MB purpose, a 110 KB file runs for minutes at 1 GB outside PHP's memory limit; "billion laughs" is refused by libxml

- Result: refuted (internal entity expansion is not bounded; weakness found); nested expansion ("billion laughs") is refused
- Checked on: 2026-12-25, PHP 8.5.14, libxml 2.9.14, genkgo/camt 2.11.0, in the tools container
- By: experiment
- Status: valid

How it was checked (tried):

```sh
docker compose -f compose.tools.yaml run --rm --no-deps --name e3-quad php sh -c \
  'for r in 250 500 1000 2000; do timeout 40 php -d memory_limit=512M quad.php $r 50000; done'
```

`quad.php <refs> <bytes>` builds a camt.052.001.08 document with `<!DOCTYPE Document [<!ENTITY q "xxx…(bytes)">]>` and `<AddtlNtryInf>` holding `&q;` `<refs>` times, then times `DOMDocument::loadXML($xml, LIBXML_NONET)`, `schemaValidate()`, genkgo `readDom()` and `CamtFormat::parse()`, and prints `getrusage()['ru_maxrss']`.

Observed:

```
refs=250  file=50KB load=0.00s validate=0.00s(false) readDom=0.06s CamtFormat::parse=0.28s purpose=12500000B maxrss 125 MB
refs=500  file=50KB load=0.00s readDom=0.16s parse=0.60s purpose=25000000B maxrss 211 MB
refs=1000 file=52KB load=0.00s readDom=0.61s parse=1.50s purpose=50000000B maxrss 334 MB (PHP itself 99 MB)
refs=2000 PHP Fatal error: Allowed memory size of 536870912 bytes exhausted ... ExternalId.php line 20 implode('|', ...)
refs=20000 (110 KB file, first run of camt.php): >4 minutes at 100 % CPU, ~1 GB resident, stopped by hand
billion laughs (10 levels of 10 references): loadXML fails, "Detected an entity reference loop"; CamtFormat throws UnreadableFileException broken_file in 0.00 s
```

- `loadXML` stays fast (entities are kept as references); the expansion happens when genkgo's SimpleXML reads the text, and again in `ExternalId` / the purpose string.
- `schemaValidate()` fails (the expanded `AddtlNtryInf` exceeds the XSD length), so `CamtFormat` falls back to reading without the XSD and accepts the document.
- The memory libxml uses is outside PHP's `memory_limit` (334 MB resident against 99 MB of PHP).
- `StatementReader` limits a ZIP entry to 5 MB (`MAX_ENTRY_BYTES`); a 5 MB file can declare a far larger blowup than the 110 KB one above.

Pitfalls:
- `timeout` around `docker compose run` ends only the client; the container went on at 100 % CPU and had to be removed with `docker rm -f`. Put `timeout` inside the container, as above.
- With XSD validation the expanded value fails validation, but the fallback without XSD in `CamtFormat::read()` takes it anyway; XSD validation is no guard.

Consequence (proposal): `CamtFormat::read()` refuses a document with a DOCTYPE right after `loadXML`, before genkgo touches it, e.g. `if ($document->doctype !== null) { throw new UnreadableFileException('import.unreadable.broken_file'); }` (proposed, not tried as a change in `CamtFormat`). Tried in isolation (`doctype.php`): `loadXML` of the 20000-reference document with `LIBXML_NONET` returns true in 0.004 s with `$document->doctype !== null` true, and the fixture `camt052-v08-minimal.xml` has `doctype === null`. camt messages of ISO 20022 are defined by XSD and carry no DOCTYPE (domain knowledge, not checked against bank files); unchecked with it: any bank file that does carry a DOCTYPE would be refused as broken.

## E194 `TarReader` refuses `..`, absolute names, NUL bytes and every entry type except file and folder, also through pax and the ustar prefix

- Result: confirmed
- Checked on: 2026-12-25, PHP 8.5.14, in the tools container, against `src/Backup/TarReader.php` of commit 9268e3f
- By: experiment (hand-built ustar headers with a correct checksum, each archive one `gzencode()` member, read with `(new TarReader($path))->read($callback, PHP_INT_MAX)`)
- Status: valid

How it was checked (tried):

```sh
docker compose -f compose.tools.yaml run --rm --no-deps php php -d memory_limit=1G tar.php
```

`tar.php` builds a 512-byte header (name 0..99, mode, uid, gid, size at 124 as `%011o\0`, mtime, checksum at 148 computed with the field as spaces and written `%06o\0 `, type flag at 156, linkname, `ustar\0` `00`, prefix at 345), puts `manifest.json` first and two zero blocks last.

Observed:
- `UnsafeArchiveException: The archive holds an unsafe name.` for `../evil`, `files/../../evil`, prefix `..` + name `evil`, `/etc/evil`, prefix `/etc` + name `evil`, pax `path=../evil`, pax `path=/etc/evil`, pax `path` with a NUL byte.
- `…neither a file nor a folder.` for type `2` (symbolic link), `1` (hard link), `L` (GNU long name), `3` (character device), `6` (FIFO), `7` (contiguous), `g` (global pax).
- `A tar header has a wrong checksum.` for a wrong and for an all-space checksum.
- `A pax header of the archive is too large.` for a pax header over 64 KB; `A pax header is malformed.` for a record without a length.
- `A gzip member of the archive inflates beyond the size of a member.` for 20 MB of zeros in one member (after two chunks of about 4 MB were delivered).
- Accepted and harmless on Linux: `files//a`, a folder `.` (from `./`), `..\evil` (a literal file name with a backslash), type NUL (old v7 file), pax `linkpath` (ignored), pax `size=5` on a 2-byte entry (ignored: the ustar size is used, GNU tar would use the pax size).
- Accepted and odd: a pax record whose length exceeds the header (`999999 path=x\n`) gives the name `"x\n"` (with the newline), which passes the name check.
- `BackupReader`'s step "check" additionally refuses a first path part out of `BackupWriter::LEFT_OUT` (`run`, `restore`, …), also after `./` (code reading of `BackupReader::work()`, not tried).

Pitfalls:
- Links cannot come from an archive, but `BackupReader::files()` writes with `Filesystem::mkdir()` and `fopen()` below the data directory, which follow a symbolic link already present there (code reading, not tried).

Consequence: none required. Optional (proposed, not tried): refuse a pax record whose length runs past the header, and names with control characters, in `TarReader::finishEntry()` / `checkName()`.

## E195 `TarReader` takes an archive cut at a gzip member boundary, or an entry whose size exceeds the archive, as complete; a restore then reports success with data missing

- Result: refuted (truncation is detected only inside a gzip member; weakness found)
- Checked on: 2026-12-25, PHP 8.5.14, zlib of the image, in the tools container
- By: experiment
- Status: valid

How it was checked (tried):

```sh
docker compose -f compose.tools.yaml run --rm --no-deps --name e3-trunc php sh -c 'timeout 120 php -d memory_limit=1G trunc.php'
```

`trunc.php` writes a real archive with `TarWriter`: `addString('manifest.json', '{}')`, `endMember()`, `addFile('files/rand.bin', <12 MB random>)`, `addString('db/core__x.jsonl', "{}\n")`, `endMember()`; finds the member ends by inflating member by member (`inflate_get_read_len`); cuts copies of it and reads each with `TarReader::read(…, PHP_INT_MAX)`.

Observed:

```
size 12587131 member ends [96,8390887,12587131]
full               returned -1, all three entries complete
minus-4-bytes      EXC The archive ends inside a gzip member.
middle             EXC The archive ends inside a gzip member.
member-boundary-0  returned -1, open entry=null           only manifest.json (rand.bin and db entry missing)
member-boundary-1  returned -1, open entry="files/rand.bin" rand.bin 8388096 of 12582912 bytes, last chunk had $last=false; db entry missing
```

From the hand-built archives of E194 (same run):
- A header with size `77777777777` (8 GB) or `777777777777` on a 1-byte entry: `returned -1`, state `remaining` 8589933055 / 68719475199; the following zero blocks were delivered as file content.
- A header claiming 100000 bytes followed by 5: `returned -1`, `remaining` 99995.
- 300 bytes of a header at the end: `returned -1`, the partial header silently ignored.
- No end-of-archive zero blocks: accepted (`TarWriter` writes none, so the reader cannot require them).
- A size with non-octal characters (`00000000x01`, `-0000000001`): `octdec()` raises E_DEPRECATED "Invalid characters passed for attempted conversion, these have been ignored" and reads 1; a base-256 size (`\x80…\x01`) reads as 0 and the data block then fails the checksum.

Why it matters: `read()` returns -1 when the file ends, whatever the parser state; `BackupReader::walk()` then returns null, the step "check" passes, the step "files" closes the open handle in `finally` and the restore goes on to "database", which empties the tables and loads only the spooled ones (code reading of `BackupReader`, not tried end to end). `BackupWriter` writes into `<archive>.part` and renames at the end, so an interrupted backup does not produce such a file; a copy or upload cut exactly at a member boundary, or a crafted archive, does.

Pitfalls:
- A cut at an arbitrary byte almost always falls inside a member and is refused; only boundaries (one per 8 MB of tar data) pass.
- `gzencode()` output of compressible test data is small: a "cut" at byte 200 may not cut anything. Use random data, as above.

Consequence (proposal):
- A (proposed, not tried): at the end of the file `TarReader::read()` throws `UnsafeArchiveException('The archive ends inside an entry.')` when `$this->entry !== null` or `strlen($this->buffer) - $this->position > 0` with non-zero bytes. Catches member-boundary-1, the oversized sizes and the partial header; not the cut between entries (member-boundary-0).
- B (proposed, not tried; changes the archive format, so the user's decision): the manifest, or a last entry, records the number of entries or the tar length, and the step "check" compares. Catches every cut; archives written before it lack the record.
- Size field (proposed, not tried): refuse a size that is not 11 octal digits (`preg_match('/^[0-7]{1,11}[\0 ]*$/', …)`) instead of passing it to `octdec()`.

## E196 `RestoreFolder::archives()` lists only regular `*.tar.gz` files without a leading dot, but follows a symbolic link

- Result: confirmed (with one note)
- Checked on: 2026-12-25, PHP 8.5.14, in the tools container
- By: experiment (`RestoreFolder` with an anonymous subclass of `Kernel` whose `dataDir()` returns a temp folder)
- Status: valid

How it was checked (tried):

```php
$k = new class ($data) extends \Vereinshafen\Core\Kernel { public function __construct(private string $d) {} public function dataDir(): string { return $this->d; } };
// restore/ holds: good.tar.gz, .hidden.tar.gz, link-to-passwd.tar.gz -> /etc/passwd, dangling.tar.gz -> /nonexistent, folder dir.tar.gz, "a b;$(id).tar.gz"
var_dump((new RestoreFolder($k))->archives());
```

Observed: `["a b;$(id).tar.gz", "good.tar.gz", "link-to-passwd.tar.gz"]`; the hidden file, the dangling link and the folder are left out.

- `archives()` returns base names only, and `RestoreController::start()` accepts only a name out of that list, so a name with `/` or `..` cannot be chosen. An upload is renamed to `[A-Za-z0-9._-]`, must end in `.tar.gz` and not start with a dot (code reading of `RestoreController::upload()`, not tried).
- A symbolic link in the folder is listed and its target restored; only someone with file access to the data directory can place it, and the content still passes `TarReader` (E194). Names with spaces or shell characters placed by file access are listed as they are; they are never passed to a shell (code reading, not tried).

Consequence: none required. Optional (proposed, not tried): `is_file($path) && !is_link($path)` in `archives()`.

## E197 The serial full run spends about three quarters of its time on setup every test pays again

- Result: confirmed
- Checked on: 2026-12-25, tools container PHP 8.5.14, PHPUnit 13.5.4, PostgreSQL, full `bin/phpunit` at 358a99f in a separate worktree
- Status: valid
- By: experiment: one cold and one warm run with `--log-junit`; one instrumented cold run with a temporary extension passed as `--extension 'Vereinshafen\Core\Tests\Support\MeasureExtension'` (no change to `phpunit.dist.xml`) and timers writing JSON lines to `MEASURE_LOG` in the bootstrap, TestKernel, ModuleTestCase, MembersTestCase, `MigrationRunner::migrate`, Symfony `Process::close`, `KernelBrowser::doRequest`, the password hashers and dompdf `render`. The nested phpunit does not get the extension and loses `putenv()` values; the main process is PID 1 in the container. Some tests call setUp/tearDown inside the test, so timers are summed by kind, not by test phase.

Observed:
- 1297 tests, 0 skipped: cold 15:38, warm 15:30 (only 36 to 42 cache folders survive a run); the timers add about 8 %.
- Of 1015 s test time: module migrations in `MembersTestCase::setUp` 22 % (713 tests, about 10 distinct module sets), nested processes waited for 21 % (`module-process check` 72× 105 s), requests through the test client 19 % (3367), `cleanDatabase` in setUp and tearDown 11 %, container compiles in the test process 6 % (74 for 72 folders, 0.87 s each), background take-over 4 %, password hashing 0.1 %, bootstrap core migration 0.1 %, PDF ≈ 0.
- Child processes compile 133 containers themselves (125 s); that is product behaviour.
- Top 20 classes are 47 % of the time; slowest class `ModuleUpdaterTest` 51.8 s, slowest test `PageWalkTest` SEC_07 17.2 s.

Consequence:
- No single cause dominates; running processes side by side (E199) pays more than any per-test saving. Migrating once per module set instead of per test (proposed, not tried; seed rows would need a snapshot) could save up to about 200 s serially, one `cleanDatabase` per test instead of two about 45 to 60 s.

## E198 A sampling profiler with pcntl SIGPROF inside the test process crashes PHP 8.5 ZTS

- Result: refuted
- Checked on: 2026-12-25, tools container PHP 8.5.14 ZTS
- Status: valid
- By: experiment: a SIGPROF handler calling `debug_backtrace()` during two full runs.

Observed:
- Both runs ended with a segmentation fault (exit 139). No profiler extension is in the image.

Consequence:
- Measure with timers in an extension and wrappers (E197), not with a signal-based sampler.

## E199 The full suite runs green under ParaTest with a database, a cache root and a share folder per worker and a lock around the tests that write `public/assets`

- Result: confirmed
- Checked on: 2026-12-25, ParaTest 7.31.0 (MIT, PHP ~8.4||~8.5||~8.6, phpunit ^13.5.1), PHPUnit 13.5.4, PHP 8.5.14, PostgreSQL and MariaDB 12.3, in a separate worktree, 32 cores, 58 GB
- Status: valid
- By: experiment: `vendor/bin/paratest -p <n>` (one path only) after temporary changes under `tests/` only; `composer require --dev` let Symfony Flex rewrite `assets/controllers.json`, which has to be reverted.

Observed:
- Out of the box 773 errors: ParaTest's main process runs the bootstrap too and sets `TEST_DATABASE_SCOPED`, so no worker gets its `_p<n>` database. Fixed by skipping the database scope in the main process (`PARATEST` unset and `ParaTest\ParaTestCommand` loaded).
- `TEST_TOKEN` is 1..N and stays per worker slot. One worker's `ModuleTestCase::tearDown` deletes another's `var/cache/test*`: fixed by `APP_CACHE_DIR=var/cache/p<n>` in the bootstrap and `cacheDirs()` globbing `<root>/test*`; `MicroKernelTrait` reads it and `Kernel::cacheDirOf` appends the hash, no product change. `APP_SHARE_DIR=var/share/p<n>` (login-throttling counters) and `VEREINSHAFEN_DATA_DIR=var/data-test-p<n>` were set too; all three into `$_SERVER`, `$_ENV` and `putenv`, and removed from `SYMFONY_DOTENV_VARS`.
- `public/assets` is fixed in the product; 10 tests in 6 classes write it (BackupReader, UpdateRun, ModuleRun, SetupDefaults, SetupRestore, SetupRoles). An `flock` on `var/public-assets.lock` around them fixed it; the lock marker must be in `$_SERVER`/`$_ENV` as well as `putenv`, because Symfony Process passes on only `getenv()` values also in `$_SERVER` (otherwise a nested phpunit deadlocks).
- The recording `password_verify()` functions of `LoginTest.php` and `UpdatePageTest.php` must exist before the first call from their namespace: moved into a file the bootstrap requires (else SEC_02 fails in a worker).
- A killed run leaves rows in the worker databases (duplicate `core__admin_pkey` next time); cleaning each worker database once in the bootstrap fixed it.
- Times (serial 931.8 s): `-p 4` 326/310 s cold/warm, `-p 8` 210/200 s, `-p 16` 157/150 s; MariaDB `-p 8` 181 s; two worktrees with `-p 8` each at the same time 223 s and 234 s, both green. Peak memory per worker 275 to 414 MB. Test and skipped counts merge correctly. Floor about 150 s: the `public/assets` lock (about 110 s serial) and `ModuleUpdaterTest` in one worker.
- No problem: `.phpunit.cache`, nested phpunit and child scripts (inherit the worker's values), documentation tests (own database per worker), ports (all port 0). `var/dompdf` is shared, untested on an empty checkout.

Consequence:
- A parallel run needs only test-side changes: per-worker database, cache root, share and data folder, the assets lock, the bootstrap-loaded function overrides, and a database clean per worker at the start. Nothing removes worker databases from the shared tools server.

## E200 On MariaDB the test database user needs rights on every `vereinshafen_test%` database for parallel workers

- Result: confirmed (locally); CI step proposed, not tried
- Checked on: 2026-12-25, `mariadb:12.3`, ParaTest `-p 8`
- Status: valid
- By: experiment: full run with the CI's grants, then after ``GRANT ALL PRIVILEGES ON `vereinshafen\_test%`.* TO 'vereinshafen'@'%'``.

Observed:
- Without the grant: `Access denied ... to database 'vereinshafen_test_..._p1'`; with it green in 181 s.
- The image's `MARIADB_USER`/`MARIADB_DATABASE` cover one database only, and a service container starts before checkout, so no init script from the repository can be mounted. A GitHub-hosted `ubuntu-latest` runner of a public repository has 4 vCPU and 16 GB.

Consequence:
- CI with MariaDB needs a step after checkout that grants the pattern as root (client on the runner or `docker exec` into the service; not tried). About 3 workers fit the runner (not measured).

## E201 A documentation test can check that classes and methods named in the developer handbook exist

- Result: confirmed, with conditions
- Checked on: 2026-12-25
- Status: valid
- By: reading `tests/Documentation/DocumentationTest.php` and `composer.json`, and a text scan (no PHP run) of the spans `Class::name` in `docs/dev/*.md` against `src/` and `core-modules/*/src/`

Observed:
- The existing tests check only that what the application has is named in the handbook; no test goes from the handbook to the code.
- `autoload-dev` maps the four core modules, so `class_exists()` and `method_exists()` need no kernel.
- 37 spans `Class::name` in the whole handbook; 10 did not resolve in the scan (test classes, placeholders, classes of libraries), 3 are constants or enum cases.
- Three short class names exist twice: `Account`, `PasswordController`, `SetupRoleListener`.

Consequence (proposed, not tried):
- Check the new chapter only, cut out by its heading; spans outside it stay unchecked.
- Write names that resolve to one class, or let the test refuse an ambiguous name.
- Also assert a fixed list of the services of DOC-10 and DOC-11, or an empty chapter passes.

## E202 A console command can act as an account through the token storage, without a change to the core

- Result: confirmed by reading; not run inside a console command
- Checked on: 2026-12-25
- Status: valid
- By: reading the finance services, the Symfony code in `vendor/` and the existing tests

Observed:
- `FinanceAccess`, `YearClosing::close()`, `BookingLog`, `BookingIntake` and `ImportService` ask only for `Security::getUser()` being a `PrincipalInterface`; without one `FinanceAccess` allows no area and the others throw `LogicException('Nobody is logged in.')`.
- `Security` reads the token storage, which touches the session only inside a main request, so not in a command.
- `FinanceTestCase::actAs()` and `YearClosingTest` set a `UsernamePasswordToken` this way outside a request.
- `PrincipalUserProvider::loadUserByIdentifier($email)` or `AccountProviders::all()` with `loadByKey('admin'|'member:<id>')` finds the account.

Consequence (proposed, not tried):
- A command keeps the token it found, sets a `UsernamePasswordToken` for the account, calls the service and puts the old token back in `finally`.
- The handbook limits this to console commands: a scheduled task can run inside a web request (`CronController`), where the token must not be replaced.
- No helper in the core is needed.

## E203 The services of DOC-10 and DOC-11 exist and can be called by a module

- Result: confirmed, with conditions the handbook has to name
- Checked on: 2026-12-25
- Status: valid
- By: reading the 15 services

Observed:
- All exist: AreaService, RoleService, MemberService, StatusService, RankService, FieldService, AccountService, CategoryService, BookingService, YearClosing, MailingService, ImportService, AdminSetup, AdminPassword, MemberPasswords. Some are private services: inject them, do not fetch them from the container.
- Only BookingService and ImportService check a right (`finance.book`). `YearClosing::close()` needs somebody logged in but not `finance.close`, which the page checks. The others check no right.
- `BookingService::attachReceipt()` takes an `UploadedFile` and moves it; the caller checks the type. In a command it is valid only when built with `test: true`.
- `ImportService::upload($accountId, $path, $fileName)` copies the file and returns a token; `commit($token)` by the same account stores the bookings. Bank and PayPal accounts only.
- `AdminSetup::run()` takes a password hash and checks neither its length nor an earlier setup. `AdminPassword::reset()` requires 12 characters and throws `NoAdministratorException` before the setup. `MemberPasswords::set()` checks neither length nor the member, and its table has no foreign key.
- `MemberService::create()/update()` take the author; without one and without a login the log says `system`.
- `MailingService` handles no attachments; `MailingAttachments::attach()` does.

Consequence:
- The handbook says per service what is not checked. A module using a service of a core module names that module in `requires()`.

## E204 Who acts can be decided in one service: open system scope, then the account, then the command line

- Result: confirmed with a condition, by reading; not run
- Checked on: 2026-12-25
- Status: valid
- By: reading src/Background, src/Setup, core-modules/login, core-modules/members and Symfony 7.4.27 in vendor/

Observed:
- Services read the user in 7 places: FinanceAccess:131, BookingLog:107, BookingIntake:93, ImportService:124, YearClosing:71, MemberService:140, SelfServiceAccess:29. RoleGranting, MemberService, MailingService, SecondFactor and DashboardLayout get actor, author or key from the caller.
- CronRunner::run() is the one entry of background work for the command and the web address.
- The worker resets services after every message, which empties the token storage. The system must not be a token, and the scope must not implement ResetInterface.
- CommandTester (11 test files) fires no console events; bin/module-takeover is no console application.
- The restore in the browser creates the administrator before its last step, so "no administrator yet" does not identify it.
- At login the token is set before LoginSuccessEvent, so the password rehash runs as the own account.
- ModuleIntake and TakeOverMail also run in separate kernels without a request.

Consequence (proposed, not tried):
- `Actor::principal()`: open SystemScope -> system; a logged-in PrincipalInterface -> the account; no main request and PHP_SAPI cli or phpdbg -> system; else nobody.
- The system is a PrincipalInterface with key `system`, name `System`, isAdministrator() true, and no UserInterface. RoleGranting:29 (`instanceof Admin`) and PrincipalNames have to know it.
- Scopes: CronRunner::run, AdminSetup::run, RestoreController::advance, LoginTokens::redeem, issuing a reset token, SelfService::confirmEmail, LoginListener.
- SystemScope gets a service id without a class alias, so a module cannot autowire it by type.

## E205 Services that call each other need three rules once each one checks rights

- Result: confirmed with a condition, by reading; not run
- Checked on: 2026-12-25
- Status: valid
- By: reading the calls between the writing services

Observed:
- These calls would be refused or logged wrongly: SelfService::save and confirmEmail -> MemberService::update; LoginListener::memberDeleted -> RoleGranting, DashboardLayout and SecondFactor::forget; LoginListener::memberSaved -> LoginTokens::endAllOf; the setup listeners; LoginTokens::redeem -> AdminPassword and MemberPasswords.
- MemberService:122 mails "changed by someone else" to the old address when the author is not the member.
- LoginTokens::issue() is public and returns the plain token, also for the purpose AdminReset; SecondFactor::forget() takes any account key.
- SetupCompleted, and MemberSaved from confirmEmail, are dispatched while the system acts, so listeners of modules run as the system there.

Consequence (proposed, not tried):
- Public writing methods ask Actor. Clean-ups without an author ask for the system, and the calling core listener opens the scope. MemberService and SelfService share an unchecked MemberWriter that modules cannot autowire.
- Without a right, with a stated reason: Settings::set, FileStorage, BookingLog, MailingTracker, MailSender, MailQuota, and MailService::send*, forget, forgetAddress, cancel.
- Issuing a reset token asks for the system.

## E206 A PHPStan rule can report a writing service that does not ask who acts

- Result: unclear until the rule has run; reading and a text scan support it
- Checked on: 2026-12-25
- Status: valid
- By: reading tests/Linter and tests/Support/PhpStanRun.php; a text scan of src and core-modules/*/src

Observed:
- 48 classes have 119 public methods that reach a write in their own class. No controller writes directly.
- Custom rules, ignores with a reason and planted files (PhpStanRun::over) exist. Planted files lie in the system temp folder, so the rule goes by namespace.

Consequence (proposed, not tried):
- A rule reports a public method that reaches a Doctrine write or a listed unchecked helper, also through its own methods, without reaching Actor::require*, unless it carries an ignore with a reason.
- Not seen: a wrong right, a check in one branch or after the write, files written without Doctrine (BackupWriter, ModuleUpload, PendingUploads), an unlisted new helper, an entity flushed elsewhere, modules from outside. Direct-call tests cover the first two.
- Switch it on per namespace: core in phase 47, members and login in 48, finance and mass mail in 49.

## E207 Direct service calls in tests get an actor without a change to each class

- Result: confirmed by reading; not run
- Checked on: 2026-12-25
- Status: valid
- By: reading tests/Support and text scans of tests/

Observed:
- 204 test classes; 80 name a writing service, 88 with those using AccessFixture; 17 use FinanceTestCase::actAs, whose token comes before the command-line rule of E204.
- The test client replaces the container between requests; the command-line rule keeps no state.

Consequence (proposed, not tried):
- AccessFixture runs in the system scope. Individual edits are estimated at 6 to 12 files (RoleGrantingTest, MemberRolesTest, MemberChangeLogTest, DashboardLayoutTest among them). Tests that store input the new validity rules refuse are not counted.
- A direct call in a test acts as the system and hides a missing scope: setup, invitation, reset and e-mail confirmation are tested through their pages, once also with another account logged in.

## E208 Phases 46 to 49 can be built in their order when four items move

- Result: confirmed with a condition, by reading
- Checked on: 2026-12-25
- Status: valid
- By: comparing ROADMAP.md with the calls between the services

Observed:
- BookingService, BookingIntake and ImportService already check finance.book, so phase 46 is observable with bookings.
- Phase 47 changes core services that the login module calls.

Consequence:
- 46: all scope openings, and a test that records who acts in the setup, redeeming and confirming.
- 47: the callers in the login module and the rule of E206 for the core. 48: MemberWriter. 49: the rule covers the last modules and SEC-29 is met.


## E209 A fixture module can record who acts at every write through a Doctrine listener

- Result: confirmed
- Checked on: 2026-12-25, PHP 8.5.14, Symfony 7.4.27, doctrine-bundle 3.4.2, ORM 3.8.0, PostgreSQL 19
- Status: valid
- By: experiment (tried)

How it was checked: a module `tests/Fixtures/modules/probe` with the usual `_defaults` (autowire, autoconfigure) and `resource: '../src/'`, one class with `#[AsDoctrineListener(event: Events::onFlush)]` and `#[AsDoctrineListener(event: Events::postFlush)]` that appends the changed tables and the token storage's user to a static list; page tests of the setup, redeeming an invitation, asking for and redeeming a reset, and confirming an e-mail address, run with `bin/phpunit` against a test database of its own (`-e TEST_TOKEN=_exp46`).

Observed:
- `ModuleProcess::check` passes, the event manager lists the listener for both events, and it fires for every one of these writes.
- With a fresh browser the token storage holds nobody; with the administrator logged in, redeeming an invitation in the same browser runs as `admin` (the case SEC-20 changes).
- `PageWalkTest` stays green with the probe present.

Pitfalls: empty the static list right before the step under test (the test's own setup writes are recorded too); an instance property does not survive the kernel reboot between requests of the test client.

## E210 A module service asking by type for a core class registered only under a string id is refused

- Result: confirmed
- Checked on: 2026-12-25, same versions as E209
- Status: valid
- By: experiment (tried)

How it was checked: a core class registered only as `vereinshafen.system_door`, excluded from the `resource:` import of `config/services.yaml`, no alias; a fixture module command asking for it by type.

Observed:
- A used service (public, a command; a listener or controller by the same mechanism) makes the start check refuse the module with `[boot] Cannot autowire service ...: argument "$door" ... has been excluded in "config/services.yaml"`; without the check the kernel fails at boot with the same `RuntimeException`.
- A private service nothing uses raises no error, so a test of the refusal must make the service used.

## E211 A string service id does not keep a module from the service

- Result: refuted
- Checked on: 2026-12-25, same versions as E209
- Status: valid
- By: experiment (tried); the remedy proposed, not tried

Observed: a module command with `#[Autowire(service: 'vereinshafen.system_door')]` passed the start check, booted and used the service.

Consequence (proposed, not tried): a compiler pass like `ForeignAccountProviderPass` refuses any reference to the system service from a definition whose class file lies outside `src/` and the delivered modules (in the trial the module is refused). It does not cover a module handed the container or a public core service that passes the service on, so the service stays private.

## E212 The core's own wiring of a string-id service works in the kernels of the step runners

- Result: confirmed
- Checked on: 2026-12-25, same versions as E209
- Status: valid
- By: experiment (tried)

How it was checked: `ModuleIntake` received the service through `#[Autowire(service: 'vereinshafen.system_door')]`; ModuleRunTest, ModuleTakeOverRunTest, ModuleTakeOverTest and UpdateRunTest run, with marker files written at each use; `bin/console lint:container`.

Observed:
- All four tests green, `lint:container` OK; the service was used in the take-over, the update without a command line and the module work.
- A step runner fetching the private id from the container fails with `ServiceNotFoundException`; fetching a public core service that has it injected works and keeps the id private.

## E213 PHPStan collectors let a rule follow a write through the class's own methods

- Result: confirmed (checks E206)
- Checked on: 2026-12-25, PHP 8.5.14 ZTS, PHPStan 2.4.0 in the php container of compose.tools.yaml
- Status: valid
- By: experiment (tried), a throwaway rule over planted classes

How it was checked: a `MethodCollector` on `PHPStan\Node\InClassMethodNode` collects `[class, name, isPublic, line of the name]`; a `WriteCallCollector` on `PhpParser\Node\Expr\CallLike` collects per call `[class, method, kind, detail, line]` with kind `call` (`$this->x()`, `self::`/`static::`), `actor` (receiver `Vereinshafen\Core\Access\Actor`, methods `require`, `requireOwn`, `requireSystem`, `principal`) or `write`; only classes under `Vereinshafen\Core\`, anonymous ones skipped. A `Rule<CollectedDataNode>` builds a call graph per class and, per public method except `__construct`, searches the own callees breadth first; it reports (identifier `vereinshafen.unaskedWrite`, at the line of the method name) when a write is reached and no actor call. Planted public methods: write in a private helper, actor call in one helper and write in another, `require()` then `flush()`, `persist` inside a `wrapInTransaction` closure, `self::raw()` reaching `executeStatement`, a public method calling another, `Settings::set`, a read only.

Observed:
- Reported: the helper write, the closure write, the static call, the public-to-public call, `Settings::set`. Not reported: the asked cases and the read. A class in `Vereinshafen\Finance\` was not reported.
- Collectors go in the neon as services tagged `phpstan.collector`; a `collectors:` section fails with "corresponding extension is missing". A rule class loaded only through `bootstrapFiles` is not found; autoloaded classes (tests/Linter) are.

## E214 The writes of the core resolve by receiver type

- Result: confirmed
- Checked on: 2026-12-25, same versions as E213
- Status: valid
- By: experiment (tried)

Observed:
- With `ObjectType::isSuperTypeOf()->yes()` these resolve: `Doctrine\Persistence\ObjectManager` persist/remove/flush; `Doctrine\DBAL\Connection` executeStatement/insert/update/delete; `Doctrine\ORM\AbstractQuery` execute; `Doctrine\DBAL\Query\QueryBuilder` executeStatement; `Vereinshafen\Core\Settings\Settings::set`; `Vereinshafen\Core\File\FileStorage` store/delete (the helper classes themselves skipped). `FileStorage::delete` and `Filesystem::remove` are told apart from `ObjectManager::remove`.
- `transactional`/`wrapInTransaction` need not be counted: their closures count. Not counted: `executeQuery` (only the `setval` in `BackupReader::continueSequence`), `beginTransaction` (read snapshot in `BackupWriter`).
- Counting file writes (Symfony `Filesystem`, `File::move`, `ModuleStateFile::write`, `file_put_contents`, `unlink` and the like) adds 56 findings, mostly technical (caches, markers, tar writer, kernel).

Consequence (proposed, not tried): keep the Doctrine list and add `ModuleStateFile::write` as a listed helper so `ModuleManager` is seen; file-only writers (BackupWriter, ModuleUpload, take-over and intake, Install/Update runs, StepRun, RestoreController) and writes in another class (`PrincipalUserProvider::upgradePassword`, `SendMailHandler`, `CronRunner`) stay unseen by the rule.

## E215 A method-level ignore with a reason silences the collector rule, and planted files in the temp folder are found

- Result: confirmed
- Checked on: 2026-12-25, same versions as E213
- Status: valid
- By: experiment (tried)

Observed:
- `// @phpstan-ignore vereinshafen.unaskedWrite (reason)` works on the line before `public function`, after a docblock, inside the docblock, at the end of the `public function` line and between a `#[Route]` attribute and the method. Above the attribute it gives `ignore.unmatchedIdentifier` and the finding stays; without a reason `ignore.noComment`.
- Files copied to `mktemp -d /tmp/vereinshafen-linter-XXXXXX` and passed by `realpath`, as `tests/Support/PhpStanRun.php` does, were found; the filter goes by namespace. `PhpStanRun::over` can stay unchanged once rule and collectors are in `phpstan.dist.neon` (proposed, not tried).

## E216 The write rule finds 56 public methods in src/ today

- Result: confirmed
- Checked on: 2026-12-25, same versions as E213, with the Doctrine and listed-helper writes of E214
- Status: valid
- By: experiment (tried): `phpstan analyse` with the rule over src/

Observed:
- AreaService create/rename/archive/restore; RoleService create/createIfAbsent/delete/update/grant/revoke; RoleGranting grant/revoke/forget; DashboardLayout add/remove/move/forget; MailSettingsStore save/saveLimit/saveKeepSentDays; MailFrameStore save/saveLogo/removeLogo; MailTemplates edit/reset; MailService sendTemplate/sendHtml/sendTest/send/forget/cancel/forgetAddress/retry/retryFailed; MailSender::deliver; MailQuota take/give; MailExpiryTask::run; ModuleUninstall::run; BackupReader::work; SecondFactor addTotp/removeTotp/addKey/removeKey/newRecoveryCodes/resetFor/forget; FactorCheck checkCode/useRecoveryCode; SecurityKeys::checkAssertion; AdminPassword change/reset; AdminSetup::run; AdminAccountProvider::upgradePassword; CronToken::get; ScheduledTasks::runDue.
- Methods that write during a login or a background run and need a reason or the system: CronToken::get, FactorCheck, SecurityKeys::checkAssertion, MailQuota, MailSender::deliver, the scheduled tasks, upgradePassword. Queuing mail (`MailService::send*`) is not named in SEC-23.

## E217 The write rule adds no measurable time to the linter

- Result: confirmed
- Checked on: 2026-12-25, same versions as E213, 32 CPUs
- Status: valid
- By: experiment (tried)

Observed: PHPStan over all configured paths, parallel, cold cache: 5.92 s and 5.83 s without the rule, 5.82 s and 5.84 s with it; single process with `--debug` 34 s both.
