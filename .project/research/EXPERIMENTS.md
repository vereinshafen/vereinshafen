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

Numbers up to E221 are used.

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

## E124 A PHP command-line child sees changed module files at once but cannot clear the web server's OPcache

- Result: confirmed
- Checked on: 2026-12-21, setup of E122; `opcache.enable_cli=0` in both images, web `revalidate_freq=2`
- Status: valid
- By: experiment: `inc.php` returning 1 read on the web, replaced by one returning 2 with the same size and modification time, then read on the web, by a started child, after `opcache_invalidate()` from the CLI, and after `opcache_invalidate($file, true)` in a web request.

Observed:
- The web kept returning 1; the child returned 2; `opcache_invalidate()` from the CLI returned `false` and changed nothing; after invalidation in a web request the web returned 2.

Consequence:
- The web request that starts the take-over invalidates the module folder's PHP files (`opcache_invalidate($file, true)`) before it starts the child (as E23/E26 require); the child itself always uses the current files.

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

## E142 `npm audit` in docs/ is clean only with a vite override

- Result: refuted (not fixable within VitePress 1.x alone)
- Checked on: 2026-12-23, VitePress 1.6.4
- By: experiment
- Status: valid

Three findings (two moderate, one critical: remote code execution through a network-exposed vite dev server, fixed in vite 6.4.6), all in the dev server, none in the published static build. VitePress 1.6.4 is the last 1.x and needs vite 5 (last 5.4.21). With `"overrides": {"vite": "^6.4.6"}` in docs/package.json `npm audit` reports 0 and `npm run build` succeeds; the dev server was not tried. `--omit=dev` checks nothing there (only dev dependencies); `--audit-level=high` or `critical` still fails.
To repeat: `T -w /app/docs node npm audit`, then the same in a copy of docs/ with the override after `npm install`.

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

## E218 The write rule can tell a core-module class by its file under `core-modules/<id>/src/`

- Result: confirmed
- Checked on: 2026-12-26, PHPStan as pinned in composer.lock, image `vereinshafen-tools-php`
- Status: valid
- By: experiment (tried): both collectors call one `WriteCallCollector::checked($className, $scope->getFile())` that accepts a file matching `#(^|/)core-modules/[^/]+/src/#` or a class under `Vereinshafen\Core\` (not `...\Tests\`)

Observed:
- A file planted by `tests/Support/PhpStanRun.php` in `core-modules/members/src/Planted/` (copied to `/tmp/vereinshafen-linter-<hex>/core-modules/...`) is reported at the marked line; the same namespace under `elsewhere/Planted/` is not; `src/Planted/` is still reported.
- Pitfall: the pattern must not be anchored to the project folder, the harness plants into the system temp folder.
- Pitfall: the existing case "not reported: a class of a core module" in `UnaskedWriteRuleTest` contradicts the extended rule.

## E219 Over the core modules the write rule reports 30 public methods today, 20 after naming FinanceAccess and the helpers

- Result: confirmed
- Checked on: 2026-12-26, same setup as E218; full `phpstan analyse` 7.4 s with the change, 7.7 s without (cold cache)
- Status: valid
- By: experiment (tried): `phpstan analyse --error-format=json` over a copy with E218, E220 and E221

Observed:
- With E218 alone, 30 findings, all `vereinshafen.unaskedWrite`: AccountService create/update; BookingService create/update/changeMany/split/attachReceipt/removeReceipt/createAreaTransfer/markTransfer; CategoryService create/update/archive/restore; TaxSpheres::save; LoginListener::memberDeleted; MemberAccountProvider::upgradePassword; MailingAttachments attach/detach; MailingService deleteDraft/send/stop/delete; MailingSettings::saveKeepDays; MailingTracker follow/clearDeleted/align; MemberWriter create/update; SelfServiceSwitch::handle.
- With E220 and E221 the BookingService and MemberWriter findings go away, 20 remain.

## E220 A call of `FinanceAccess::assertMayBook` counts as asking who acts when the collector lists it

- Result: confirmed
- Checked on: 2026-12-26, same setup as E218
- Status: valid
- By: experiment (tried): the collector's list of asking calls became `[Actor::class => ['require','requireOwn','requireSystem','principal'], FinanceAccess::class => ['assertMayBook']]`, matched by type like the writes

Observed: all 8 BookingService findings go away; a planted method calling `assertMayBook` directly or in a private helper is not reported; one that writes without it, or guarded only by `mayBook()`, is reported. Only `assertMayBook` counts, not `mayBook()` or `readable()`.

## E221 BookingLog and MemberWriter as listed writing helpers make their callers count as writing

- Result: confirmed
- Checked on: 2026-12-26, same setup as E218
- Status: valid
- By: experiment (tried): `BookingLog::record`/`recordReceipt` and `MemberWriter::create`/`update` added to the collector's writes and to `UnaskedWriteRule::HELPERS`

Observed: MemberWriter's own 2 findings go away and no new finding appears, since every caller today asks (BookingService, BookingIntake, MemberService, SelfService); planted callers that do not ask are reported, one with `Actor::require` first is not. BookingLog would stay unreported even without the HELPERS entry, because its private `persist()` calls `Actor::principal()`; MemberWriter needs the entry.

## E222 Account kinds from modules need no change of the stored data

- Result: confirmed
- Checked on: 2026-12-26, by reading the code at commit 6fe304b
- By: documentation
- Status: valid

How it was checked:

```
core-modules/finance: Account/Account.php (enumType), AccountType.php,
AccountService.php, Import/ImportService.php:114, ImportController.php:37,
Import/FileFormatInterface.php, CamtFormat.php, Statement/StatementAccount.php,
Account/SetupAccountListener.php, config/services.yaml:10,
templates/account/_kind, _dashboard_box, _actions;
tests/Support/FinanceTestCase.php:64, tests/Fixtures/modules/import_format
```

Observed: `finance__account.kind` is a string of 20 characters without a constraint, so no migration is needed. The kind is bound to the enum `AccountKind` in the places above; removing a case while rows hold its value makes loading those accounts fail. The account templates translate `account.kinds.*` in the fixed domain `finance`, the form has one identifier label for all kinds, and `_actions` shows the import button for everything but `cash`. Services and translations of a switched-off module are not loaded, its rows stay.

Consequence: phase 50 replaces the enum by keys in all these places before phase 51 removes `paypal`, gives the templates the domain of the kind and a fallback name, and treats an unknown kind like one without import. `StatementReader::domainOf()` already derives the domain of import texts from the namespace of a format.

