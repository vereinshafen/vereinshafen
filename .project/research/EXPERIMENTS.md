# Experiments

Checked technical assumptions. Status: `valid`, `refuted` or `superseded`.
Marks inside an entry: `tried` (run and observed) or `proposed, not tried`.

## E1 AssetMapper's dev server delivers module scripts and styles in prod without a command

- Status: valid (phase 01)
- Setup: FrankenPHP 1.14.3 classic mode, PHP 8.5, Symfony 7.4, APP_ENV=prod, APP_DEBUG=0; `framework.asset_mapper.server: true`, `importmap_polyfill: false`; kernel with cache dir `var/cache/prod/<xxh128 of module ids + path, size, mtime of module files>`.
- Result (tried): versioned URLs answer 200, unknown digest 404, `Cache-Control: immutable`; after a module edit the first request (332 ms) builds a new cache dir and the page carries new URLs, the old URL answers 404.
- Result (tried): with a fixed cache dir the URL stays the same while the content changes (browsers keep the old immutable file) - the cache-dir hash is required, and must also change with the core's `assets/`.
- Result (tried): an existing `public/assets/` (after `asset-map:compile`) takes precedence and freezes module assets; it must never exist in the image or volume.
- Result (tried): the default polyfill loads from ga.jspm.io; `importmap_polyfill: false` removes it. `importmap('app', {nonce: ...})` puts the nonce on both inline scripts.
- Proposed, not tried: CSS imported from JavaScript becomes a `data:` importmap entry that a strict CSP blocks; link CSS with `asset()` in templates instead (links tried, browser effect not tried).
- Repeat: `docker run` of the tools image with the env above, `-p 127.0.0.1:18080:8080 -e SERVER_NAME=:8080`; curl the page and asset URLs before and after editing a module file.

## E2 A bundle's `assets/` folder is not registered with AssetMapper by itself

- Status: valid (phase 01)
- Result (tried): only `<bundle>/public` or `Resources/public` is registered on its own. A module prepends `framework.asset_mapper.paths: {<path>/assets: modules/<id>}` and `stimulus.controller_paths: [<path>/assets/controllers]` in `prependExtension`; `debug:asset-map` then lists it.
- Result (tried): controllers under `assets/controllers/<id>/x_controller.js` are named `<id>--x` in the generated `controllers.js`; `controllers.json` is not usable for modules (StimulusBundle 3.9 reads only `vendor/`).
- Result (tried): once a module prepends `controller_paths`, the default path is lost; the core sets `stimulus.controller_paths: ['%kernel.project_dir%/assets/controllers']` in `config/packages/stimulus.yaml`.
- Limit (read): a module cannot add importmap entries; it uses the core's packages and relative imports of its own files.
- Repeat: `bin/console debug:asset-map` and `debug:config stimulus` with and without the prepend.

## E3 Tabler 1.8 and Stimulus 3.2 install through importmap into `assets/vendor` and load nothing from a foreign server

- Status: valid (phase 01)
- Result (tried): `importmap:require @hotwired/stimulus@^3.2` and `importmap:require @tabler/core@^1.8 @tabler/core/dist/css/tabler.min.css` pin 3.2.2 and 1.8.8, about 1 MB in `assets/vendor`; no foreign `url()`, `@import` or source map in the files.
- Result (tried): `importmap:install` downloads them again from jsDelivr byte-identical today; jsDelivr's `+esm` files are generated, so identity later is not guaranteed.
- Proposed, not tried: commit `assets/vendor/` (files came out with mode 666, fix before committing).
- Repeat: the two commands above in the tools container, then `sha256sum assets/vendor/**`.

## E4 The AssetMapper dev server is fast enough per asset request in prod

- Status: valid (phase 01)
- Result (tried, WSL2, warm cache, 50 requests): page 8.4 ms median; asset through the dev server 5.6-9.8 ms median against 1.5-2.9 ms for a static file; all 11 assets of a page in parallel 38-52 ms. `If-None-Match` still gets 200, harmless for immutable URLs.
- Not measured: many simultaneous users, cold OPcache.
- Repeat: `curl -w '%{time_total}'` 50 times per URL against the prod container of E1.

## E5 Pending migrations of the core and the enabled modules run from code with one metadata table

- Status: valid (phase 01)
- Setup: doctrine/migrations 3.10, doctrine-migrations-bundle 4.0.1, PostgreSQL 19; `migrations_paths` from two config files (core and one module namespace) merge into one list.
- Result (tried): `DependencyFactory` -> `getMetadataStorage()->ensureInitialized()`, plan until alias `latest`, `getMigrator()->migrate()` runs core and module migrations into one `doctrine_migration_versions`; a switched-off module's rows count as "executed unavailable" and are ignored by the Migrator (the console command would ask about them).
- Result (tried): order across namespaces is alphabetical by class name (`Core\...` before `Module\...`), not by date.
- Read (http-kernel 7.4.28): cache warmers run after the container is dumped and the build lock released, and not again after a failure - not a place for migrations. Proposed, not tried: a listener on the main `kernel.request` and `console.command` that returns on a marker file in the cache dir, else takes the lock, checks again, migrates, writes the marker.
- `doctrine.migrations.dependency_factory` is private; inject it with `#[Autowire(service: ...)]` (proposed, not tried).
- Repeat: `.project/research/experiments/migrations-lock` was scratch; recreate with three core test migrations that `sleep(2)` and insert into a `run_log` table, and one module migration.

## E6 A flock lock on a folder both containers share holds across them; DoctrineDbalStore works but expires

- Status: valid (phase 01)
- Result (tried): `FlockStore` on a shared host folder serialises processes in two containers; a holder killed with `kill -9` frees the lock at once.
- Result (tried): `DoctrineDbalStore` needs no own retry loop (`acquire(true)` polls), but its TTL (default 300 s) always applies: a run past the TTL let a second process in, and a crashed holder blocked others until the TTL ran out. It also makes `doctrine:migrations:diff` add a `lock_keys` table.
- Result (tried): a Docker named volume is owned by root, so `FlockStore` as uid 1000 fails with "directory is not writable"; the folder must be created with the app user as owner in the image (proposed, not tried). flock holds only on one host with a local file system.
- Not tried: MariaDB (no image, no pdo_mysql); not needed with flock.
- Repeat: `new FlockStore('/shared')` and `new DoctrineDbalStore($conn, [], 0.01, $ttl)`, `createLock('migrations', $ttl)->acquire(true)` from processes in two containers sharing `/shared`.

## E7 Migrations run exactly once when several requests and the scheduled command start at once

- Status: valid (phase 01)
- Result (tried): 8 processes (4 per container) started together: without a lock 7 died with unique violations; with flock (or DoctrineDbalStore within its TTL) each migration ran once, 7 processes found the marker or an empty plan, no errors.
- Not tried: inside a real HTTP request, MariaDB, two hosts.
- Repeat: start the migrate script of E5 eight times in the background in two containers, then `SELECT version, count(*) FROM run_log GROUP BY version`.

## E8 A changed module is in use from the next request only with `opcache.revalidate_freq=0`

- Status: valid (phase 01)
- Setup: FrankenPHP 1.14.3 classic mode, image without php.ini: opcache on, `validate_timestamps=1`, `revalidate_freq=2`.
- Result (tried): with the default, 2-3 of 5 module edits gave the old route on the next request, and the stale state was cached under the new hash for good; with `opcache.revalidate_freq=0` in a conf.d file, 5 of 5 were right.
- Limit: mtime has second resolution; two same-size edits within one second are not noticed.
- Proposed, not tried: `opcache.revalidate_freq=0` in `$PHP_INI_DIR/conf.d/` of the image's base stage.
- Repeat: edit a module controller's `#[Route]` path with `sed -i`, request old and new path at once, five rounds, with and without the ini file.

## E9 Module namespaces need an own Composer ClassLoader under `--classmap-authoritative`

- Status: valid (phase 01)
- Result (tried): `addPsr4` on Composer's main loader fails under `--classmap-authoritative` (class not found); a `new \Composer\Autoload\ClassLoader()` with `addPsr4()` and `register()` works; with `--optimize` (not authoritative) the main loader works too.
- Repeat: `composer dump-autoload --no-dev --classmap-authoritative`, then `bin/console debug:router example_notes`.

## E10 A module bundle's routes, Twig namespace, translations and Doctrine mapping need no core config entry

- Status: valid (phase 01)
- Result (tried): with `routing.controllers`, Doctrine `auto_mapping: true` and an `AbstractBundle` at the module root, `debug:router`, `debug:twig` (`@ExampleModule`), `debug:translation` and `doctrine:mapping:info` list the module's parts; `cache:clear` works with the hashed cache dir.
- Repeat: the debug commands above in the tools container with one module in `modules/enabled.json`.

## E11 Several requests on a new, empty cache dir are safe; hashing the module files is cheap

- Status: valid (phase 01)
- Result (tried): 40 parallel requests on an empty cache, five rounds, and three rounds right after a module edit: all 200, one container build (Symfony's flock in `initializeContainer`). First request 0.22-0.29 s, warm 10-13 ms.
- Result (tried): hashing path, size and mtime costs about 6 µs per file (9 files 0.23 ms, 1082 files 7.9 ms median); a module shipping its own `vendor/` would cost much more.
- Repeat: 40 parallel curls after `rm -rf var/cache`; time the hash function over 60 requests.

## E12 Old cache dirs can be removed by the web kernel once they are old enough

- Status: valid (phase 01)
- Result (tried): removing a cache dir while a request still runs on it gives 500 (services and templates load lazily). Removing the others on `boot()` once the current dir's container is older than a limit worked under load (40 parallel requests, all 200).
- Result (tried): flaw: when an old dir becomes current again (module switched back), others removed it while in use. Proposed, not tried: remove a dir only when both it and the current dir are older than the limit (3600 s); a CLI run longer than the limit on an old cache stays unchecked.
- Repeat: a 4 s request on the old dir while the cleanup runs; the v1/v2 swap of E13.

## E13 Replacing a module while requests come in heals itself, but some requests fail

- Status: valid (phase 01)
- Result (tried): copying file by file gave 500 for about 2 s, then the new version, no stale state. A copy that stops part-way gives 500 on the module's pages (all pages if the bundle class is missing) until the file is complete.
- Result (tried): replacing the folder by two renames, 50 times under four parallel request loops: 2288 × 200, 75 × 500, about 1.5 failed requests per replacement (requests that began before the swap load files lazily from the moved path).
- Proposed, not tried: one folder per version and an atomic switch of `enabled.json` or a link, old folders removed later like old caches.
- Repeat: `mv example .example-old && mv .example-new example` in a loop while four curl loops run.

## E14 An update of the application itself gets a new cache

- Status: valid (phase 01)
- Result (observed): `COPY` keeps the source mtimes, `vendor/composer/autoload_classmap.php` gets the build time; `var/` is not in the image, so a new container starts with an empty cache unless `var/cache` is a volume.
- Proposed, not tried: where `var/cache` is shared, add path, size and mtime of `vendor/composer/autoload_classmap.php` to the hash.

## E15 A Playwright container reaches the compose stack at `https://localhost` by sharing the app's network

- Status: valid (phase 01)
- Result (tried, curl stand-in in the frankenphp image): an overlay `compose.e2e.yaml` with `network_mode: service:app` reaches the app at `https://localhost` (200, with `-k` for Caddy's internal CA); by service name `https://app` the TLS handshake fails and `http://app` redirects to the `SERVER_NAME`. `ports: !reset []` in the overlay removes host ports; files written as `${UID}:${GID}` belong to the user.
- Read: `@playwright/test` must be pinned to the image version exactly; tags v1.66.0-noble and v1.66.1-noble exist (npm latest 1.66.1).
- Proposed, not tried: the Playwright run itself (image not present: `docker pull mcr.microsoft.com/playwright:v1.66.1-noble`), Chromium under a non-root UID, `baseURL: 'https://localhost'` with `ignoreHTTPSErrors: true`, a separate `bin/e2e` outside `bin/ci`, `depends_on: service_healthy` with a healthcheck on the app.
- Repeat: `docker compose -p <name> -f compose.app.yaml -f compose.e2e.yaml run --rm e2e 'curl -sk https://localhost/'`.

## E16 compose.yaml with FrankenPHP in classic mode serves plain HTTP on 127.0.0.1 with PostgreSQL 19 and named volumes

- Status: valid (phase 01)
- Result (tried): the image's default Caddyfile is classic mode; `SERVER_NAME: ':80'` serves plain HTTP (`isSecure()` false, so `cookie_secure: auto` sets no Secure flag); port `127.0.0.1:<port>:80`; volumes `modules`, `var`, and `database` at `/var/lib/postgresql`; files in the volumes survive `--force-recreate`.
- Result (tried): local automatic HTTPS does not fit (untrusted CA, certificate for `localhost` only, redirect drops a remapped port).
- Result (tried): with one image shared by web and scheduler, `pull_policy: build` on web and `pull_policy: never` on the scheduler stop Compose from trying to pull the image.
- Result (tried): the image runs as root; named volumes are owned by root; no cron or `ps`, `sleep` is there; the clock is UTC.
- Repeat: `docker compose -p <name> up -d --wait`, `curl http://127.0.0.1:<port>/`.

## E17 A second container of the same image runs `app:run-scheduled` every minute and shares the cache through the `var` volume

- Status: valid (phase 01)
- Result (tried): `command: ["sh", "-c", "trap 'exit 0' TERM INT; while true; do php bin/console app:run-scheduled; sleep 60 & wait $$!; done"]` ran each minute and stopped in 0.5 s with exit 0; without the trap the shell ignored SIGTERM and was killed (137). A running command finishes before the trap exits; `stop_grace_period` must be longer than a job (proposed, not tried).
- Result (tried, once): web and scheduler built an empty shared cache at the same time without error.
- Result (tried): with `var` a volume, a rebuilt image kept the old `var/cache/prod` and ignored the new config - the cache dir name must change with every build of the application (see E14).
- Repeat: `docker compose logs scheduler` with a stand-in command that prints the time.

## E18 `docker compose up` needs a `.env` copied from `.env.example`, and stops with the variable's name without it

- Status: valid (phase 01)
- Result (tried): `${APP_SECRET:?...}` and `${POSTGRES_PASSWORD:?...}` in compose.yaml make every compose command stop with a message naming the variable, also for empty values; after `cp .env.example .env` with two values, `up -d --wait` started all three containers in 40 s, the first request built the cache in 0.24-0.67 s.
- Result (tried): without `framework.asset_mapper.server: true` the logo is 404 in prod (see E1).
- Result (tried): the current `.dockerignore` does not exclude `.env`, so `COPY . .` puts it into the image.
- Limit: a password with `@ : / ? #` breaks the `DATABASE_URL` built from it (proposed, not tried).
- Repeat: `docker compose up` without `.env`, then with one copied from `.env.example`; `ls -a /app` in the container.

## E19 Symfony trusts a proxy through `SYMFONY_TRUSTED_PROXIES` alone, and the session cookie follows

- Status: valid (phase F1)
- Setup: image of the Dockerfile target `app` (FrankenPHP 1.14.3 classic mode, PHP 8.5.14, Symfony 7.4.28), own compose project, no host port, PostgreSQL 19 beside it; a probe in `public/` boots the real kernel in prod and writes to the session.
- Result (tried): FrameworkBundle reads `SYMFONY_TRUSTED_PROXIES` and `SYMFONY_TRUSTED_HEADERS` without any configuration; unset headers mean X-Forwarded-For, -Port and -Proto (not -Host, not `Forwarded`); `private_ranges` and `REMOTE_ADDR` are accepted; unset and empty both trust no proxy.
- Result (tried): a request with `X-Forwarded-Proto: https` from another container reaches PHP unchanged with REMOTE_ADDR the network address; `isSecure()` is true and the session cookie carries `secure` (with `cookie_secure: auto`) only with `private_ranges`, not without the setting.
- Limit (read): `private_ranges` trusts every private address, the docker host included.
- Repeat: run the image with and without `SYMFONY_TRUSTED_PROXIES=private_ranges`, curl it from a second container with `-H 'X-Forwarded-Proto: https'`, compare `Set-Cookie`.

## E20 Relative paths in a second compose file resolve against the folder of the first

- Status: valid (phase F1)
- Result (tried): with `docker compose -f compose.yaml -f e2e/compose.yaml config`, `./e2e` in `e2e/compose.yaml` becomes `<root>/e2e`, and the project name defaults to the root folder's name.
- Repeat: `docker compose -f compose.yaml -f e2e/compose.yaml config`.

## E21 PHP-CS-Fixer 3.95 sets the agreed style except removing trailing commas; grep checks the line length

- Status: valid (phase F1)
- Result (tried): after `@Symfony`, the rules `concat_space: {spacing: one}`, `yoda_style` with `equal`, `identical`, `less_and_greater` false, `native_function_invocation: {include: []}`, `native_constant_invocation: {fix_built_in: false, include: []}`, `method_argument_space: {on_multiline: ensure_fully_multiline}` and `trailing_comma_in_multiline: false` turn Yoda comparisons around and remove backslashes; they are risky and need `setRiskyAllowed(true)`.
- Result (tried, and the vendor source): no fixer removes trailing commas in multiline lists; they are removed once by hand and nothing enforces it afterwards.
- Result (tried): `! LC_ALL=C.UTF-8 grep -rnE --include='*.php' --exclude=reference.php '.{121,}' src tests migrations public config` as a composer script prints `file:line:` and fails on a long line; without the locale grep counts bytes. A missing named folder makes grep exit 2, which `!` turns into a pass, so each folder must exist.
- Repeat: a copy of `.php-cs-fixer.dist.php` with these rules and `fix --dry-run --diff` in the tools container; the grep line on a file with a 121-character line.

## E22 Upload limits of the image and how Symfony 7.4 reports a too large upload

- Status: valid (phase 02)
- Result (tried): `dunglas/frankenphp:1.14.3-php8.5` without a php.ini of its own has `upload_max_filesize=2M`, `post_max_size=8M`; Caddy/FrankenPHP sets no body limit (60 MB reached PHP).
- Result (tried): a file over `upload_max_filesize` arrives as `UploadedFile` with `UPLOAD_ERR_INI_SIZE`, other fields still arrive; the Form `FileType` puts a German error on the field.
- Result (tried): a body over `post_max_size` arrives with empty POST and files; the Form request handler compares `CONTENT_LENGTH` with `post_max_size` and adds one error on the root form, so the template shows `form_errors(form)`.
- Result (tried): the image has `display_errors=1`, `log_errors=0`; above `post_max_size` PHP prints its startup warning into the body and all headers Symfony sets are lost. A `conf.d` ini with `display_errors = Off` fixed it; `log_errors = On` beside it is proposed, not tried.
- Result (tried): in a WebTestCase `new UploadedFile('/does/not/exist', 'modul.zip', 'application/zip', UPLOAD_ERR_INI_SIZE, true)` keeps its error; `request('POST', $url, [], [], ['CONTENT_LENGTH' => 9 * 1024 * 1024])` gives the root error (`HTTP_CONTENT_LENGTH` does not).
- Repeat: `docker run` of the image with a small Symfony 7.4 form controller; `php -i | grep -E 'upload_max|post_max|display_errors'`; curl uploads of 3 MB and 9 MB.

## E23 ZipArchive in the image refuses non-ZIP files and reports dangerous entry names unchanged

- Status: valid (phase 02)
- Setup: PHP 8.5.14, zip extension 1.22.8, libzip 1.11.3 in the delivery image.
- Result (tried): `open($f, ZipArchive::RDONLY)` returns an error number for a text or empty file (19 `ER_NOZIP`), a half ZIP (35), a ZIP missing its last bytes (21); without `RDONLY` an empty file opens as a new archive and libzip removes it on destruct, so uploads are always opened `RDONLY`.
- Result (tried): `getNameIndex()`/`statIndex()` give raw names; `extractTo` silently rewrites `../x` and `/tmp/x` into the target, keeps `\` as a character and makes a folder `C:`. Refusing names with a leading `/`, a `\`, a `..` segment or a drive letter before unpacking is proposed, not tried.
- Result (tried): symlink entries become regular files holding the target text; recognisable by `getExternalAttributesIndex()` with opsys 3 and `(attr >> 16) & 0xF000 === 0xA000`. Refusing them is proposed, not tried.
- Result (tried): folder entries end in `/`; a ZIP without folder entries unpacks with implicit folders; GitHub source ZIPs have the top folder entry. Top-level folders are counted from the part of each name before the first `/`.
- Result (tried): unpacked files are 644, folders 755; the web process runs as root, a fresh `/app/modules` volume is root 755.
- Result (tried): `rename()` within the volume works; onto a non-empty folder it fails ("Directory not empty"), from `/tmp` into the volume it fails ("Invalid cross-device link"). Unpack into a dot-folder inside `/app/modules`; module discovery skipping names starting with `.` is proposed, not tried.
- Repeat: PHP scripts in the delivery image with ZIPs built by `ZipArchive::addFromString` and patched external attributes, run against a named volume mounted at `/app/modules`.

## E24 The end-to-end run builds module ZIPs with jszip, copies modules with docker compose cp and restarts the app container

- Status: valid (phase 02)
- Result (tried): the Playwright image has neither `zip` nor `python3`; `jszip` 3.10.2 as devDependency builds the buffer (`generateAsync({type: 'nodebuffer', compression: 'DEFLATE'})`) passed to `setInputFiles({name, mimeType: 'application/zip', buffer})`; jszip adds an entry for every folder. The fixtures need a mount such as `./tests/Module/fixtures:/fixtures:ro`.
- Result (tried): `docker compose cp` from `scripts/e2e` copies into the `modules` volume (owner 1000, 644/755, mtime in whole seconds); the root app reads and replaces them. Writing through a mounted volume from the e2e container fails with `EACCES`.
- Result (tried): onto an existing folder `compose cp <dir>` nests the folder; `<dir>/.` overlays and leaves removed files. The cache hash sees path, size and mtime to the second.
- Result (tried): `compose.yaml` has `pull_policy: build`; `up --detach --force-recreate --no-deps --no-build --wait --wait-timeout 120 app` gives a fresh container of the same image in 7.4 s, volumes and `enabled.json` kept, the module still answers.
- Result (tried): a second Playwright run reaches the new container through `network_mode: service:app`; 9.2 s, mostly `npm ci`. Skipping `npm ci` in the second run and splitting the runs by a tag with `--grep` is proposed, not tried.
- Repeat: `scripts/e2e` with its own compose project name; restart the app between two Playwright runs as above.

## E25 A module folder beside the application, bind-mounted into the app container, is used without copying and edits show at the next reload

- Status: valid (phase 03)
- Setup: Docker Desktop on WSL2, Engine 29.10.2, Compose v5.8.1; delivery image (FrankenPHP 1.14.3, PHP 8.5) under an own project name and tag; override `services.app.volumes: ["./devmod:/app/modules/devmod"]` over the named `modules` and `var` volumes.
- Result (tried): `/modules` lists the mounted module like a copied one; enabling it works; the host mtime arrives with nanoseconds.
- Result (tried): an edited Twig template or PHP controller shows at the next request (about 0.4 s), with `sed -i` and with an in-place write; OPcache runs with `validate_timestamps=1`, `revalidate_freq=0`, `file_update_protection=2`.
- Result (tried): a template saved twice within one second with the same size keeps the first edit until a later save, because the cache-dir hash uses `filesize` and `filemtime` in whole seconds; the handbook says "save again if a change does not show".
- Result (tried): every edit leaves a new `var/cache/prod/<hash>` behind (11 after 10 edits); the daily cleanup removes them.
- Result (tried): without the override an empty root-owned folder stays in the volume and `enabled.json` still names it; the page loads, the module's pages answer 404, `/modules` no longer lists it.
- Repeat: copy a fixture module under a new id beside a compose override as above, enable it by POST with a matching `Origin`, edit files on the host and curl the page.

## E26 The scheduler container lets a running job finish on `docker compose stop` with `stop_grace_period: 1m`

- Status: valid (phase 03)
- Setup: stand-in PHP script sleeping 20 s in place of `app:run-scheduled`; service `command: ["sh", "-c", "trap 'exit 0' TERM INT; while true; do php /app/standin.php; sleep 60 & wait $$!; done"]`.
- Result (tried): with `stop_grace_period: 1m` the stop waits 17 s, the job writes its end, exit 0; with the default 10 s it is killed (137); `up --force-recreate` behaves like stop.
- Result (tried): SIGTERM reaches only the shell as PID 1, which runs its trap after the foreground job ends; compose needs `$$!`; a job longer than the grace period is killed.
- Proposed, not tried: `docker compose down` honours the same grace period.
- Repeat: start the service, wait 3 s, `docker compose stop`, read the exit code with `docker inspect` and the job's log.

## E27 Mailpit v1.35.1 serves as test mail server with any login

- Status: valid (phase 04)
- Result (tried): image `axllent/mailpit:v1.35.1`, SMTP on 1025 and API on 8025 by default; health check `["CMD", "/mailpit", "readyz"]` healthy after about a second.
- Result (tried): with `MP_SMTP_AUTH_ACCEPT_ANY=true` and `MP_SMTP_AUTH_ALLOW_INSECURE=true` mails with any login and with none arrive; the API shows the login in `Username`. `MP_SMTP_AUTH_ACCEPT_ANY` without TLS and without `MP_SMTP_AUTH_ALLOW_INSECURE` makes Mailpit exit at start.
- Proposed, not tried: the service blocks for `compose.tools.yaml` and `e2e/compose.yaml`.
- Repeat: compose service with the image and both variables; send with symfony/mailer 7.4.28 `EsmtpTransport` from the tools PHP image under another compose project name; read `GET /api/v1/messages`.

## E28 Symfony Mailer's certificate check fails against Mailpit's self-signed STARTTLS certificate and can be switched off per transport

- Status: valid (phase 04)
- Result (tried): with `MP_SMTP_TLS_CERT` and `MP_SMTP_TLS_KEY` both set to `sans:<hostname>` Mailpit offers STARTTLS, and `EsmtpTransport` uses it on its own.
- Result (tried): with the check on, sending fails with `TransportException: Unable to connect with STARTTLS: ... certificate verify failed`; with stream options `verify_peer` and `verify_peer_name` false (or `?verify_peer=0` in a DSN) the mail arrives.
- Proposed, not tried: `sans:mailpit` for the project's service name; implicit TLS on port 465 with the same options (read in the code only).
- Repeat: as E27 with both TLS variables, sending once with and once without the stream options.

## E29 Mailpit's REST API lists, reads and clears mails from the PHP and the Playwright container

- Status: valid (phase 04)
- Result (tried): `http://mailpit:8025` is reachable from a container on the compose network and from one with `network_mode: service:<other>`.
- Result (tried): `GET /api/v1/messages` lists newest first with `ID`, `To` (list of `{Name, Address}`), `Subject`, `Snippet`, `Username`; `GET /api/v1/message/{ID}` adds `Text` and `HTML`; `DELETE /api/v1/messages` clears; `GET /api/v1/search?query=to:<address>` finds by recipient.
- Result (tried): `Text` has CRLF line ends and a trailing CRLF; compare with `str_contains` or normalise.
- Repeat: curl the endpoints after sending as in E27.

## E30 One time limit on the SMTP stream ends a sending to a silent server after that time

- Status: valid (phase 04)
- Result (tried): with `$transport->getStream()->setTimeout(n)`, a server that never accepts and one that accepts but never greets both fail after n seconds (3 s and 1 s measured) with `TransportException: Connection to "host:port" timed out.`; an unroutable address fails after n seconds with `(Connection timed out)`.
- Result (tried): a refused port fails at once with `Connection could not be established ... (Connection refused)`; `mail.example.invalid` fails in 0.03 to 2.5 s with `getaddrinfo ... failed`. Messages span several lines.
- Result (tried): a DSN in 7.4 has no timeout option; the limit is set on the stream in code. Without it the limit is `default_socket_timeout` (60 s, read in code).
- Proposed, not tried: the limit holds for each connect and read, not the whole sending; a slow server could take longer, and name lookup is not bounded by it.
- Repeat: `stream_socket_server` in a PHP script that never accepts or never writes; time `EsmtpTransport::send` with `setTimeout(1)`.

## E31 A container on the compose network delivers to `mailpit:1025` and the API shows the mail

- Status: valid (phase 04)
- Result (tried): from the tools PHP container with a login, the mail is listed with recipient, subject and `Username`, read from a container sharing the network of another.
- Result (tried): a container with `network_mode: service:X` needs X running; the tools image's default command exits as user 1000 (in e2e X is the running app).
- Proposed, not tried: the same with the real app image.
- Repeat: as E27, sending to `mailpit:1025`.

All of E32 to E37: a copy of the application with symfony/security-bundle and
symfony/rate-limiter 7.4.28, PHP 8.5, PostgreSQL 19; WebTestCase, and curl against
FrankenPHP in prod for E34 and E37.

## E32 LoginLinkHandler works as a service of our own, without `login_link` in the firewall

- Status: valid (milestone 2)
- Result (tried): `createLoginLink($user, Request::create($appUrl), $ttl)` gives a link with APP_URL while the request has another host, and without a request too. `consumeLoginLink` works on repeated GETs and on the POST to the same address, for a user without a password too, and logs nobody in.
- Result (tried): refused after a new password, a new e-mail address, expiry and tampering. Signed over `password` alone, an invitation to an address later given to another user without a password opened that user's page; over `[id, password]` it is refused.
- Configuration: service `LoginLinkHandler` with `$signatureHasher` (inline `SignatureHasher`, autowired, `$signatureProperties: [id, password]`, `$secret: '%kernel.secret%'`, `$purpose: password_link`) and `$options: {route_name: password_new}`. Catch `InvalidLoginLinkExceptionInterface`; a lifetime of 0 means 600 s.
- Repeat: two hosts in WebTestCase, form with an empty action.

## E33 A listener closes controllers without `#[IsGranted]`, without any `access_control`

- Status: valid (milestone 2)
- Result (tried): on `kernel.controller`, `ControllerEvent::getAttributes(IsGranted::class)` gives those of class and method. Without one: 302 to the login logged out, 403 for everybody else. `PUBLIC_ACCESS` works logged out; error pages are sub-requests and still show.
- Result (tried): `/settings/` runs Symfony's `RedirectController` and is refused with 403 unless it is excepted. An attribute with `methods: 'POST'` leaves GET open when only its presence is checked.
- Repeat: a controller of each kind, logged out and in.

## E34 Sessions in the database end exactly after `gc_maxlifetime`

- Status: valid (milestone 2)
- Result (tried): `handler_id: '%env(resolve:DATABASE_URL)%'` is enough, no service. With a lifetime of 4 s and garbage collection off an unused session was refused while its row was still there; each request counts as use. `GET /login` stores no session, a closed page does.
- Read, not tried: the row is locked until the request ends, so requests of one session wait for each other. It opens a second connection.
- Repeat: curl with a cookie jar and a short lifetime.

## E35 The table `sessions` comes from a migration with the schema API and stays clean in the comparison

- Status: valid (milestone 2)
- Result (tried): `sess_id` string 128 (primary key), `sess_data` blob, `sess_lifetime` and `sess_time` integer, index `sess_lifetime_idx`; `doctrine:schema:validate` and `migrations:diff` are clean in dev and test, as long as `handler_id` is set in test too.
- Repeat: both commands after the migration.

## E36 EquatableInterface ends sessions, and `subject` hands the record to the voter

- Status: valid (milestone 2)
- Result (tried): `isEqualTo` comparing locked and password ends the session of a locked user with the next request, and the other sessions after a changed password, not the one it was changed in.
- Result (tried): `#[IsGranted('example.notes', subject: 'note')]` gets the entity of `{id}`; an unknown right is refused for everybody. The entity is loaded first, so a missing one is 404 even logged out.
- Repeat: two clients in WebTestCase.

## E37 `login_throttling: ~` works with the cache folder of the project

- Status: valid (milestone 2)
- Result (tried): the sixth attempt within a minute is refused, also with the right password. The counters lie in the cache folder and start anew with a new one. Between tests clear `cache.rate_limiter`.
- Read, not tried: 25 attempts per minute per IP address; behind a proxy `TRUSTED_PROXIES` does not name, all users share one.
- Repeat: curl six times, then change `enabled.json`.

## E38 The test storage `mock_file` never calls the database session handler

- Status: valid (phase 05)
- Result (tried): with `session.storage.factory.mock_file` under `when@test` the `sessions` table stays empty after a login, `ini_get('session.gc_maxlifetime')` stays 1440, and a session aged 7201 s still opens a protected page.
- Repeat: Symfony 7.4.28, PHP 8.5, security-bundle 7.4; log in through a WebTestCase, select from `sessions`, age it, request a page with `#[IsGranted]`.

## E39 `gc_maxlifetime: 7200` reaches `PdoSessionHandler` only under native storage

- Status: valid (phase 05)
- Result (tried): only `NativeSessionStorage::setOptions()` sets the ini value (skipped when `headers_sent()`); the handler writes `sess_lifetime = time() + ini_get('session.gc_maxlifetime')` and refuses an expired row on read. Under native storage a row has `sess_lifetime - sess_time = 7200`.
- Result (tried): calling the `session.handler` service directly in a KernelTestCase without a request writes a lifetime of 1440, so it proves PHP's default, not the setting.
- Repeat: `framework.session.handler_id: '%env(resolve:DATABASE_URL)%'`, `gc_maxlifetime: 7200`, no `storage_factory_id` override in test; compare `sess_lifetime - sess_time` after a login.

## E40 SEC-03 is proven by a WebTestCase on the real database session storage

- Status: valid (phase 05)
- Result (tried): with the `when@test` override `session.storage.factory.mock_file` removed, a logged-in page answers 200; after `UPDATE sessions SET sess_time = sess_time - 7201, sess_lifetime = sess_lifetime - 7201` it answers 302 to `/login`; with 7190 s it answers 200. No product code for tests.
- Result (tried): under native storage in PHPUnit `headers_sent()` stays false and `session_start()` raises no warning; the existing suite stays green (111 tests incl. experiments).
- Result (tried): `login_throttling` (clearing `cache.rate_limiter` between tests), `Security::login($user, 'form_login', 'main')` and `KernelBrowser::loginUser()` all work under native storage.
- Result (tried): `loginUser()` after a logout on the same client fails: the jar keeps the old session ID while PHP writes under a new one. `$client->getCookieJar()->expire('PHPSESSID')` before it fixes it; a fresh client should too (proposed, not tried).
- Result (tried): rows accumulate in the shared `sessions` table of the test database; a test that counts rows deletes them first. Native storage sets PHP's session ini values process-wide after the first request.
- Proposed, not tried: with the entity user provider, autowiring `UserProviderInterface` may need `#[Autowire(service: 'security.user.provider.concrete.<name>')]`.
- Repeat: as E39, plus `form_login`, `login_throttling: ~`, `logout`; the ageing UPDATE through `Connection::executeStatement`.

## E41 `image: !reset null` in an overlay drops an image set through a merge key

- Status: valid (phase T1)
- Result (tried): with `image: !reset null` on `app` and `cron` in the overlay, Compose 5.8.1 builds `<project>-app` and `<project>-cron`; `pull_policy: build` and a later `up --no-build --force-recreate app` still work, and `down --volumes --rmi local` removes both images and nothing else (postgres, Mailpit and Playwright images stay).
- Repeat: dummy copies of `compose.yaml` and `e2e/compose.yaml`, `-p wccexp-a`, compare `docker images` before and after.

## E42 `down --rmi local` removes every image the project built, whatever its tag

- Status: valid (phase T1)
- Result (tried): in Compose 5.8.1 `--rmi local` also removes custom-tagged images (even `ghcr.io/...:dev`) when they carry the label `com.docker.compose.project=<project>` of their build; a project that only ran an image with `--no-build` leaves it alone. A build under another project that writes an existing tag takes that tag over.
- Repeat: build a tagged image under `-p wccexp-b`, then `down --rmi local`; inspect the label with `docker image inspect`.

## E43 Without `name:` the tools image is `<project>-php`, and checkouts stay apart

- Status: valid (phase T1)
- Result (tried): `compose.tools.yaml` without `name:` and with `-p <name>` builds `<name>-php`; two parallel `build php` under different names both succeed; `down --volumes --rmi local` of one removes only its containers, network, volumes and image. `run --rm php` leaves test-database, mailpit and the network running until `down`.
- Repeat: `-p wccexp-t1` and `-p wccexp-t2`, build at once, down one, list the other.

## E44 Compose refuses an invalid project name given with `-p`

- Status: valid (phase T1)
- Result (tried): allowed are `[a-z0-9_-]`, starting with a letter or digit; `-p` or `COMPOSE_PROJECT_NAME` outside that exits 1 with `invalid project name` and creates nothing; only `name:` and the folder name are lowercased and cleaned silently.
- Result (tried, T1-01): `scripts/name` lowercases the folder name and replaces every other character with `-`; names from `06-01`, `Ab.C`, `x y`, `ä_b` and `vereinshafen` are all accepted.
- Result (tried): an image with a `VOLUME` leaves one anonymous volume after `up`, `--force-recreate` and `down --volumes`; the app image declares none.
- Repeat: `docker compose -p 'Ab.c' config`, and the same with a leading `_`, a space, `ä`.

## E45 With the database down, the error page still renders with status 500

- Status: valid (phase F2)
- Result (tried): a WebTestCase client with `debug: false` and DATABASE_URL on a closed port gets the project's error page (status 500, its heading and text) whether LoginController, PendingMigrationRunner, the session handler or the firewall fails first.
- Result (tried): for a logged-in user the response skips the main request's kernel.response listeners below priority 1 (likely Security's ContextListener at 0 touching the session again), so the Content-Security-Policy header is missing; logged out it is present.
- Repeat: first a normal `administratorClient()` request to `/`, `ensureKernelShutdown()`, set `$_SERVER`, `$_ENV` and `putenv` DATABASE_URL to `postgresql://test:test@127.0.0.1:1/test?serverVersion=19&charset=utf8`, `createClient(['debug' => false])`, request `/login`, `/` and `/settings`, restore in `finally`.

## E46 The error page renders without the request's CSP nonce, and `'self'` still loads theme.js

- Status: valid (phase F2)
- Result (tried): `app.request.attributes.get('csp_nonce')` is null in the error template, because ErrorListener renders it in a duplicated sub-request; `strict_variables` does not complain.
- Result (tried): under `script-src 'self' 'nonce-…'` a same-origin `<script src="/theme.js">` loads in Chromium, Firefox and WebKit with no nonce, an empty one or a wrong one; only inline scripts (as `importmap()` writes) need the real nonce.
- Proposed, not tried: copying the main request's nonce into sub-requests in ContentSecurityPolicyListener; a separate kernel.request listener at 256 doing so was tried and worked.
- Repeat: print the attribute into a meta tag of `error.html.twig`; a node server in the Playwright image with `--network none` sending the policy and the three script variants.

## E47 `#[AsTaggedItem(priority: …)]` orders both autowired lists, core before module at equal priority

- Status: valid (phase F2)
- Result (tried): for `#[AutowireIterator]` of MenuProviderInterface and SettingsCardInterface a higher priority comes first, negative values work for core and module services, no priority equals 0, and at equal priority core services precede module services (core `services.yaml` is loaded first); within the core equal priorities come in alphabetical order of class.
- Repeat: a KernelTestCase with ModulesDirectory and a module `prio` whose classes carry none, -1000, 0, 5 (menus) and none, -1000, 10, 20 (cards); read `Menu::$providers` and `SettingsController::$cards` by reflection.

## E48 Without our `form_widget_compound`, `form_widget(form)` prints the root errors once, inside the form's own div

- Status: valid (phase F4)
- Setup: symfony/form and twig-bridge 7.4.28, twig 3.32.1, strict variables; theme extends `bootstrap_5_layout.html.twig`, `form_start` is `parent()` plus `form.refused` only when the root form is submitted, invalid and has no error of its own.
- Result (tried): root error alone: one `.alert-danger`, no `form.refused`; root and field error: one each; field error alone: `form.refused` once; `form_end` prints no copy; a save button rendered by the page after `form_widget(form)` changes nothing. `form_row` plus `form_rest` shows a root error zero times.
- Result (tried): the root error stands in `<form><div id="<name>"><div class="alert alert-danger d-block">`, so `form > .alert-danger:first-child` no longer finds it; `form > div > .alert-danger:first-child` does. A form with a method other than GET or POST puts a hidden `_method` input before that div.
- Result (tried): the settings page uses `form(card.form)` and shows a root error of one card once, in that card only.
- Repeat: standalone script with `Forms::createFormFactory()` and `TwigRendererEngine` over vendor's form views, `$form->submit([]); $form->addError(new FormError('x'))`, checked with DomCrawler, in the tools image.

## E49 `checkbox_radio_label` as `parent()` plus `form_help(form)` puts the hint of an expanded choice inside its `form-check`

- Status: valid (phase F4)
- Result (tried): for an expanded multiple ChoiceType whose `finishView` sets `vars.help` and `vars.attr['aria-describedby'] = id ~ '_help'` on each child, every checkbox gets `aria-describedby="<id>_help"` and its `form-check` holds the help with that id. Symfony adds this link only in `form_row`, which expanded options never pass, so `finishView` has to set it.
- Result (tried): the condition must be `form.parent.vars.expanded|default(false)`; without the default every checkbox whose parent is no ChoiceType throws under strict variables. Switches, single checkboxes, radios and a checkbox as root form keep exactly one help.
- Repeat: as E48, with a form of two expanded multiple choice fields and a mixed form of a switch, a CheckboxType with help and an expanded radio.

## E50 A compose overlay takes the Mailpit of `compose.tools.yaml` with `extends`, resolved against the project folder

- Status: valid (phase F4)
- Setup: Docker Compose 5.8.1, Docker Engine 29.10.2.
- Result (tried): `mailpit: {extends: {file: compose.tools.yaml, service: mailpit}}` in `e2e/compose.yaml` or a demo overlay keeps environment and healthcheck; `depends_on: {mailpit: {condition: service_healthy}}` waits for it and merges with the database dependency of `compose.yaml`; keys beside `extends` (ports, `pull_policy`) are added.
- Result (tried): `file:` is resolved against the project folder (folder of the first `-f` or `--project-directory`), not the overlay's folder and not the current folder; so it is `file: compose.tools.yaml` while `compose.yaml` is the first `-f`.
- Result (tried): ports of app added in an overlay are added to `127.0.0.1:8080:80`, replaced only with `!override`. App and cron need `image: !reset null` in the overlay, or `--build` tags `ghcr.io/vereinshafen/vereinshafen:dev`.
- Repeat: copy of the three compose files in a scratch folder, `docker compose -p <name> -f compose.yaml -f <overlay> config` and `up --build --detach --wait`.

## E51 `COMPOSE_DISABLE_ENV_FILE=1` keeps Compose from reading `.env`

- Status: valid (phase F4)
- Result (tried): with a dummy `.env`, `COMPOSE_DISABLE_ENV_FILE=1` (or `true`) and the global option `--env-file /dev/null` both stop its interpolation; `0` reads it again. Without them, exported values win, but whatever is not exported leaks in (also `COMPOSE_PROJECT_NAME` unless `-p` is given). `scripts/e2e` today does not set it.
- Proposed, not tried: one `export COMPOSE_DISABLE_ENV_FILE=1` at the top of a script covers all its compose calls.
- Repeat: scratch copy with `.env` holding `TRUSTED_PROXIES=proxies-from-dotenv`, then `docker compose config` with and without the variable.

## E52 A rebuild keeps the named volumes and Mailpit's mails; `down --volumes` removes only that project's data

- Status: valid (phase F4)
- Result (tried): `up --build --detach --wait` with a changed image recreates app and cron only; database and Mailpit keep their containers, a table row, a file in `/app/var` and a mail stay. `down --volumes` without `--rmi` removes that project's containers, network and its volumes, not other projects' and not its images; after the next `up` data and mails are gone. Mails live in the Mailpit container only, so recreating it loses them. The app healthcheck accepts the 302 of a fresh database.
- Repeat: as E50, insert a row and send a mail, change a build arg, `up --build` again, compare `docker volume ls` and the message count.

## E53 Doctrine Migrations orders pending migrations by full class name, not by timestamp

- Status: valid (phase 08)
- Result (tried): Doctrine Migrations 3.10.0 through `PendingMigrationRunner` runs `Vereinshafen\Fixture\Migrations\…` before every `Vereinshafen\Migrations\…`, even with a later timestamp; a module table with a foreign key to `area` fails on an empty database with `relation "area" does not exist`. The order in `migrations_paths` has no effect.
- Result (tried): a comparator of our own set as `doctrine_migrations.services.'Doctrine\Migrations\Version\Comparator'`, ordering by the class name without namespace, then by the full name, runs the module migration after the core's; a module timestamp earlier than the core table still fails. Open decision Q11.
- Repeat: two migrations in a test module and the core on a fresh database, one with a foreign key to a core table; run the pending migrations and read the order in `doctrine_migration_versions`.

## E54 `CreateArea` before an edited `CreateRoleGrant` with a nullable `area_id` validates clean

- Status: valid (phase 08)
- Result (tried): `Version20270102100050_CreateArea` (id, name with unique index, archived boolean default false) and `CreateRoleGrant` with a nullable `area_id` and a foreign key to `area` without onDelete, mapped as `#[ORM\ManyToOne] ?Area $area = null`: all core migrations run on a fresh database, `doctrine:schema:validate` is OK, `doctrine:migrations:diff` reports "No changes detected" (exits non-zero).
- Repeat: fresh test database, run the migrations, then `doctrine:schema:validate` and `doctrine:migrations:diff`.

## E55 `UniqueEntity` with `ignoreNull: false` refuses a second grant everywhere, at the field "Gilt für"

- Status: valid (phase 08)
- Result (tried): `UniqueEntity(fields: ['user', 'role', 'area'], ignoreNull: false, errorPath: 'area')` on `RoleGrant` refuses a second grant everywhere and a second grant for the same area, allows another area; the message stands only at the area field; works on a new entity built by `empty_data` with the user preset; no setters needed. The default message is English, so it needs a translation key (proposed, not tried).
- Result (tried): a unique index on (user, role, area) in PostgreSQL does not refuse a second row with area NULL; only the form check guards "everywhere" (`NULLS NOT DISTINCT` is PostgreSQL's own).
- Proposed, not tried: a request without a role passes null to the constructor through `empty_data` and ends in a TypeError before validation.
- Repeat: standalone script with the checkout's `vendor/`, a PostgreSQL container of its own, a form on `RoleGrant` posted twice.

## E56 `EntityType` with placeholder "Überall" maps to null and refuses an id outside its choices

- Status: valid (phase 08)
- Result (tried): `EntityType` with `placeholder: 'Überall'`, `required: false` and `choices` of the active areas: posting `''` or leaving the field out gives null and a valid form; the id of an archived or unknown area is refused with "The selected choice is invalid.".
- Proposed, not tried: an edit form for a grant on an archived area would not show its value, since that area is not among the choices.
- Repeat: as E55.

## E57 The test container's `doctrine.debug_data_holder` counts the queries of the last request

- Status: valid (phase 08)
- Result (tried): `profiling` follows `kernel.debug`, so in the test environment `self::getContainer()->get('doctrine.debug_data_holder')->getData()['default']` after `$client->request()` holds the SQL of that request only (a new kernel per request); match the table name `role_grant`, not the aliases. Before phase 08, `GET /` as a user with one role read `role_grant` 40 times; a per-user memo made it 1.
- Result (tried): `$client->enableProfiler()` has no `profiler` service without `framework.profiler` in the test config; not usable.
- Result (tried): with `disableReboot()` a memo in a service keeps the first request's grants; whatever holds them per request implements `ResetInterface` (proposed, not tried).
- Repeat: a WebTestCase requesting `/` as a user with a role, counting statements that name `role_grant`.

## E58 A PHP script piped into the app container boots the kernel and stores data through Doctrine

- Status: valid (phase 08)
- Result (tried): `docker compose exec -T app php < file` with `require '/app/vendor/autoload.php'; new Kernel('prod', false)` works and reuses the compiled cache; any other kernel argument compiles a second container. Reachable: public services only (`doctrine`, `translator`, `http_kernel`, `router`, `event_dispatcher`); not the password hashers, `Settings`, `Rights`, `validator` or the migration services.
- Result (tried): a hash from `NativePasswordHasher` or `password_hash(PASSWORD_DEFAULT)` logs in under the `auto` hasher. Once `up --wait` returns, the healthcheck has run the migrations.
- Result (tried): the setup runs inside the script through `http_kernel` (GET then POST `/setup`) with `ob_start()` first and an `Origin` server parameter (stateless CSRF); "Vorstand" then gets every right without a list in the script. Without `ob_start()` 500, without Origin a CSRF error.
- Repeat: `git archive HEAD` copy without `.env`, compose project of its own on another port, pipe the script in after `up --build --detach --wait`, then log in.

## E59 dama/doctrine-test-bundle 8.8 rolls back each test, module migrations included, as savepoints

- Status: valid (phase F6)
- Result (tried): v8.8.0 fits PHPUnit 13.5, Symfony 7.4, DBAL 4.6, ORM 3.8; its Flex recipe is ignored (`allow-contrib: false`), so bundle (`['test' => true]`), config and the `PHPUnitExtension` in `phpunit.dist.xml` are set up by hand.
- Result (tried): migrations of test modules run inside the test, each as `SAVEPOINT DAMA_TEST`, and the rollback removes their tables and rows in `doctrine_migration_versions`; several kernels and clients in one test share the one connection and see each other's data.
- Result (tried): the suite is not faster (about 2:45 with, 2:35 to 2:46 without, 270 tests); `scripts/check-module ../module-example` stays green.
- Repeat: copy of the checkout with compose project of its own, set up as above, `time scripts/php composer test`, twice, once on the same database again.

## E60 With the bundle, the core migrations have to be committed before the first test

- Status: valid (phase F6)
- Result (tried): migrating inside the first test's transaction rolls the tables back while the marker `migrations-done` stays; `PdoSessionHandler`, with a connection of its own, cannot see uncommitted tables. One request to `/login` on a kernel with an empty modules folder in `tests/bootstrap.php` commits them; through `test.service_container` it works too but PHPStan refuses it.
- Result (tried): a marker `migrations-done` can outlive rolled-back module migrations when two test classes give a module the same modification times; removing `var/cache/test/*/migrations-done` before each test avoids it.
- Repeat: bundle without the bootstrap request, fresh test database, `scripts/php composer test`; for the marker two classes copying the same module with equal mtimes.

## E61 Tests with processes, another DATABASE_URL or row locks cannot run in the bundle's transaction

- Status: valid (phase F6)
- Result (tried): child processes (`run-cron.php`, `request.php`) and `doctrine:schema:drop` wait on the test's locks or miss its data; the static connection is keyed by name and ignores a changed `DATABASE_URL`. `#[SkipDatabaseRollback]` on the test or class helps, but such a test commits what it creates and has to remove unique data (users) itself.
- Result (tried): updating the `sessions` row through the static connection holds a row lock on which the session handler waits forever; a connection of its own via `DriverManager::getConnection($connection->getParams())` avoids it.
- Repeat: suite with the bundle and no exclusions; read the last `Test Preparation Started` of `--log-events-text` under `timeout`.

## E62 PHP-CS-Fixer with a module path skips the module's `vendor/` by itself

- Status: valid (phase F7)
- Result (tried): with a path on the command line PHP CS Fixer 3.95 builds a new Finder and ignores the config's; its built-in `exclude('vendor')` still holds and skips `vendor` at any depth of the module (`src/Deep/vendor` too). `--path-mode=intersection` finds nothing, because the config excludes `modules`.
- Repeat: copy of the checkout with a module whose `vendor/` holds a style fault, `scripts/lint modules/<x>` in the tools image with `--network none`.

## E63 PHPStan skips a module's `vendor/` with `excludePaths.analyse` and still knows its classes

- Status: valid (phase F7)
- Result (tried): `- modules/*/vendor` under `excludePaths.analyse` in `phpstan.dist.neon` holds for a path given on the command line; the classes there are still scanned, so the module's code that uses them passes (under `analyseAndScan` they are `class.notFound`). The core run without modules reports no missing path. PHPStan 2.4.1.
- Repeat: as E62, with a level-8 error in the module's `vendor/` and a class of the module that calls a class there.

## E64 `lint:yaml` cannot exclude a folder; `lint:twig --excludes=vendor` can

- Status: valid (phase F7)
- Result (tried): `lint:yaml --exclude` compares whole file paths only; `find <paths> -name vendor -prune -o \( -name '*.yaml' -o -name '*.yml' \) -print0 | xargs -0 -r bin/console lint:yaml` skips the folder, reports faults (exit 123) and passes with no YAML at all; without `-r` an empty list fails with "Please provide a filename". `lint:twig --excludes=vendor` skips `vendor` at any depth (Symfony 7.4.28).
- Repeat: as E62, with an invalid YAML file and Twig template in the module's `vendor/` and a fault in its own translations.

## E65 The line-length grep skips a module's `vendor/` with `--exclude-dir=vendor`

- Status: valid (phase F7)
- Result (tried): GNU grep 3.11 with `--exclude-dir=vendor` no longer reports a long line in the module's `vendor/`; no folder `vendor` lies in the core's grep paths (`bin src tests migrations public config`); `assets/vendor/installed.php` is outside them. With E62 to E64 applied, `composer lint` is green on the core (176 files) and on the module.
- Repeat: as E62, with a line over 120 characters in the module's `vendor/`.
