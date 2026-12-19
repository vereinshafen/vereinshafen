# Stack research (read 2026-12-19)

Method: version numbers come from PyPI JSON, GitHub, and official docs fetched today. "Unconfirmed" marks what I could not verify at a primary source. Nothing is installed in the project yet.

## 1. Versions and compatibility

| Item | Newest stable | Date | Notes |
|---|---|---|---|
| Python | 3.15 (bugfix), 3.14 (bugfix), 3.13/3.12 security | 3.15 released 2026-10-09 | 3.12 EOL 2028-10, 3.13 2029-10, 3.14 2030-10. Python has no LTS line, only 5 years per release. https://devguide.python.org/versions/ |
| Django | 6.1.4 (feature line), released 6.1 on 2026-08-05; 6.1.4 uploaded 2026-12-02 | | 6.0.11 (extended support to Apr 2027), 5.2.20 LTS (extended support to Apr 2028). **Next LTS: 6.2, April 2027** (support to Apr 2030). https://www.djangoproject.com/download/ , https://docs.djangoproject.com/en/6.1/releases/6.1/ |
| Django requirements | 6.x needs Python >= 3.12; 6.1 officially covers 3.12-3.15; 6.1 needs PostgreSQL >= 15, SQLite >= 3.37 | | https://docs.djangoproject.com/en/6.1/ref/databases/ |
| PostgreSQL | 18.7 (18 released 2025-09-25, EOL 2030-11-14); 19.0 released 2026-11-19 | | 17.12, 16.16, 15.20 still supported. PostgreSQL has no LTS label; every major gets 5 years. https://www.postgresql.org/support/versioning/ |
| htmx | 4.0.2 marked "Latest" (4.0.0 on 28 Aug 2026; 4.0.2 on 18 Nov, year inferred from assets); 2.0.11 on 2026-09-22 | | https://github.com/bigskysoftware/htmx/releases . Unconfirmed: the 2-to-4 migration guide (page not reachable) and the support promise for 2.x. 2.0.11 backports `<hx-partial>` from 4.0, so 2.x is still being maintained. |
| django-htmx (helper) | 1.29.0 | 2026-08-05 | Lists Django 5.2, 6.0, 6.1. MIT. |
| pytest | 9.2.0 | 2026-10-27 | Python >= 3.10. |
| pytest-django | 4.14.0 (2026-08-10) | | Official Django 6.0 support (4.12). **Django 6.1 official support is only in the unreleased 4.15.0**. 4.14 restored "unofficial" support for older Djangos, so 6.1 will probably work but is not declared. https://github.com/pytest-dev/pytest-django/blob/main/docs/changelog.rst |
| Playwright for Python | 1.66.1 | 2026-12-18 | Python >= 3.10. Needs `playwright install` (browser download); Docker CI should use Microsoft's Playwright image. |
| psycopg | 3.3.10 | 2026-12-08 | Django 6.1 requires 3.1.12+. |

Compatibility: Python 3.14 (or 3.13) + Django 6.1 or 5.2 LTS + PostgreSQL 15-19 + psycopg 3 + pytest 9.2 + pytest-django 4.14 + Playwright 1.66 are all within declared ranges. The only gap: pytest-django officially names Django 6.1 only in the unreleased 4.15. This is a small risk; it can be handled by pinning and running the suite.

Django choice for a project starting now (my reading, not an upstream statement):
- Django 5.2 LTS gets security fixes until April 2028 and is the choice of the widest third-party compatibility. It lacks `django.tasks` (the django-tasks backport covers it, version 0.12.0).
- Django 6.1 is the newest line; its mainstream support ends April 2027, extended support Dec 2027. django-oauth-toolkit CI tests 6.1; django-q2 and django-htmx list 6.1.
- Django 6.2 LTS arrives April 2027. If the first release ships after that, move to it. From 2028 on, Django gives every feature release 3 years of support (the old LTS scheme ends with 6.2).
- Python 3.13 or 3.14 as the base image: both are supported by Django 5.2, 6.0, 6.1, and by all libraries below. 3.15 is only 2 months old.

## 2. Libraries per need

### OIDC provider
- django-oauth-toolkit 3.4.2 (2026-12-03), BSD licence (compatible with AGPL-3.0). Maintained (org `django-oauth`). Supports Django 4.2-6.0 in metadata and tests 5.2/6.0/6.1 in CI.
- OIDC features: authorization code + PKCE, implicit, hybrid, RS256 ID tokens, discovery (`/o/.well-known/openid-configuration`), JWKS, userinfo, RP-initiated logout (opt-in), dynamic client registration docs exist. Custom claims through `get_additional_claims` / `get_userinfo_claims` in a validator (that is how roles go out as a `groups` claim). https://django-oauth-toolkit.readthedocs.io/en/latest/oidc.html
- Pitfalls: RSA private key must be stored outside the code and rotated with a waiting period of at least the ID token lifetime; `auth_time` comes from `last_login`; CORS middleware can break userinfo; back-channel logout not documented; the default login flow assumes Django users (member accounts must be Django users or the login view must be custom); `Application.clean()` does not run on `save()`.
- Not checked: OpenID certification, and `groups` claim examples. A hand-written provider on authlib is the alternative; not researched.

### LDAP server (read-only bind/search)
- ldaptor 26.0.0 (2026-12-08), MIT, Python >= 3.11, Twisted-based. Has `LDAPServer` with a pluggable back end (in-memory, LDIF). Maintained (new release 11 days ago).
- Pitfall: it is a Twisted application, not asyncio or WSGI. It must run as its own process (own port, 389/636, TLS), and its back end must read Django data through the ORM from threads (or from a synchronized in-memory tree). Neither works inside the Django web process. Twisted TLS and password schemes need work (it verifies a few `userPassword` schemes; Django hashes are not LDAP hashes, so bind has to call back into Django's password check).
- Unconfirmed: any Django-integrated LDAP server library. I found none. Plan: ldaptor in a separate `manage.py` command/process, or a small own server over a protocol library. LDAP is read-only, so the surface is small (bind, search, unbind, optionally StartTLS and paged results).

### FinTS
- fints (python-fints) 5.0.1 (2026-10-09), Python >= 3.11, licence LGPL-3.0-or-later (usable from an AGPL-3.0 project). Maintained. https://python-fints.readthedocs.io/
- **Product registration with Deutsche Kreditwirtschaft is required** ("all FinTS client programs", since 2019-09-14; library developers are explicitly allowed to register). Send the form to the ZKA registration address; the number goes into every dialog init; processing takes 10-15 working days; no fee is mentioned. https://www.fints.org/de/hersteller/produktregistrierung . Unconfirmed: whether an open-source project distributing one product ID to all self-hosters is accepted, and whether each club may need its own. This must be asked at the registration office.
- TAN: pushTAN/decoupled and other SCA methods are handled (`response.decoupled`, `send_tan`, client state `deconstruct()` / `from_data`, `pause_dialog`). Sparkasse is in the tested-banks list (4.0.0 docs). 5.0 changes: automatic fallback to XML (CAMT) statements when the bank has no MT940; new VOP (name check) response for transfers. https://python-fints.readthedocs.io/en/stable/tans.html
- Unconfirmed: the current PSD2 rules (90-day/180-day exemption from SCA at the Sparkasse) and how often a TAN is needed for each statement fetch. Not found in primary docs.

### MT940 and CAMT.052/053
- MT940: mt-940 5.1.3 (2026-10-28), BSD-3-Clause, maintained. The fints library also contains an MT940 parser.
- CAMT: only young or niche packages (camt053 0.0.5, pycamt, sepa 0.4.13 with camt.053 v6 only, bankstatementparser 0.0.4). None looks like a stable base. Recommendation: parse CAMT XML yourself with `lxml` or `xml.etree` (use `defusedxml`), namespace-agnostic, for the versions .052/.053 in `001.02` ... `001.08`. The fields needed are few (entry date, value date, amount, credit/debit indicator, `AcctSvcrRef`/`EntryRef`, remittance info, counterparty name/IBAN, balances `OPBD`/`CLBD`).
- Note: banks move from camt V02 to V08 (Sparkasse Nürnberg: V02 switched off Nov 2025; MT format is being discontinued). Parser must accept several versions.

### PDF
- WeasyPrint 70.0 (BSD, Python >= 3.10, pure Python with Pango >= 1.44, needs `libpango-1.0-0`, `libpangoft2-1.0-0`, `libharfbuzz-subset0` on Debian; fonts must be installed, e.g. `fonts-dejavu` or Liberation). HTML/CSS templates (same templates tech as the UI, page breaks and tables are fine for a statement). Windows bare metal needs MSYS2 Pango (awkward); Linux is fine.
- ReportLab 5.1.3 as reported by PyPI JSON (BSD): no system packages, code-built layout; fine for tables, more code to write, no HTML. Unconfirmed: that 5.1.3 is the newest line (my fetch gave this as `info.version`).
- Recommendation: WeasyPrint for statement and label sheets; Docker image installs the Pango packages and a font; bare-metal guide lists the distribution packages. ReportLab is the fallback if the system-library requirement is unwanted.

### QR codes
- segno 1.6.6 (2025-03-12; no release since, so slow-moving but small and complete), BSD, pure Python, writes SVG (good for WeasyPrint) and PNG. Alternative: `qrcode` (not checked today).

### TOTP
- pyotp 2.12.5 (2026-12-10), MIT. Maintained.

### Encryption of stored secrets
- `cryptography` 51.0.1, Apache-2.0 or BSD-3. Use its `Fernet` (or `MultiFernet` for key rotation) with the key in a file or environment outside the database. Pitfall: Fernet loads the whole value in memory (fine for passwords). django-cryptography packages exist; not evaluated. Fits the "only audited libraries, no own crypto" non-goal.

### Background and scheduled jobs (mail, FinTS)
- Django 6.0+ ships `django.tasks` (`@task`, `.enqueue()`, `TASKS` setting). **It includes no worker and only two dev/test backends** (`ImmediateBackend` runs inline, `DummyBackend` stores only). https://docs.djangoproject.com/en/6.1/ref/tasks/ . No scheduling.
- Production backend options: django-tasks 0.12.0 (backport, DB backend, BSD-3, 2026-02-06) and django-tasks-db 0.13.0 (ORM backend with `manage.py db_worker`; BSD-3, 2026-08-28; README says the worker is not recommended in production because tasks may not stop cleanly). Both still young.
- django-q2 1.11.1 (2026-08-26, MIT, lists Django 5.2/6.0/6.1): has an ORM broker (no Redis), cluster process (`manage.py qcluster`), schedules stored in the DB. This is the most complete "no extra service" option today, but it needs one extra process in addition to the web process.
- Huey 3.5.5 (2026-12-11): SQLite storage possible; licence not stated in metadata (check the LICENSE file; historically MIT). Celery 5.7.0 (BSD): needs a broker (Redis/RabbitMQ); too heavy for bare-metal clubs.
- All options need one extra process, or the web process spawns a thread. Option with zero extra processes: a `manage.py run_jobs` called by cron/systemd timer, or an in-process thread started in `AppConfig.ready()` (fragile with several gunicorn workers). Recommendation: write the job code against `django.tasks` (stable API, third-party modules get a standard interface), with a pluggable backend; ship django-q2 or django-tasks-db with one worker process (supervisord/second container; one systemd unit on bare metal). Final choice is for the architecture step.
- Mass mail "exactly once" needs a sent-marker per recipient in the DB; this is independent of the queue.

### Translation incl. plugins
- Django i18n with gettext: each installed app's `locale/<lang>/LC_MESSAGES/django.po` is found automatically (order: `LOCALE_PATHS`, then `INSTALLED_APPS` in order, then Django's own). A module shipped as a pip package carries its compiled `.mo` files. Use `gettext_lazy` for model/form strings. `makemessages` needs GNU gettext (>= 0.19) on the developer machine; the release build should ship compiled `.mo` files so that servers need no gettext. https://docs.djangoproject.com/en/6.1/topics/i18n/translation/
- Pitfall: a message id that exists in two apps is won by the earlier app in INSTALLED_APPS; modules must use their own msgids (no reuse of core strings by accident) or the core order must be fixed.

## 3. How pretix and InvenTree handle third-party plugins

pretix (2026.10.2 on PyPI, AGPL-3.0 with extra terms; used pattern: entry points):
- Plugins are Python packages that register in the entry-point group `pretix.plugin` (example `pretix_paypal=pretix_paypal:PretixPluginMeta`). After `pip install`, pretix finds them. Metadata sits in `PretixPluginMeta` (name, author, version, description, category, `compatibility` such as `"pretix>=2.7.0"`, `level` event/organizer/hybrid, `visible`, `restricted`, `experimental`). `compatibility_errors` / `compatibility_warnings` can check the installation at start. Signal receivers live in a `signals` submodule imported in `AppConfig.ready()`. https://docs.pretix.eu/dev/development/api/plugins.html
- Per event (or organizer) the admin switches a plugin on; globally the plugin is an installed app.
- Docker: the official image `pretix/standalone` is not extended at runtime; you build your own image `FROM pretix/standalone:stable` with `pip install <plugin>` plus `python -m pretix migrate` and `python -m pretix rebuild` (rebuild = static files and compression), and you must rebuild the image after each pretix update. Bare metal: `pip install` into the venv, then `migrate`, `rebuild`, restart the services. (From the search summaries of docs.pretix.eu small-scale Docker and enterprise pages; the pages themselves returned 403 to my fetch, so the exact command lines are unconfirmed.)
- Pitfalls reported there: image must be rebuilt on updates; static files need `rebuild` (collectstatic + compress); plugin migrations are not applied automatically.

InvenTree (stable line 1.7.7, 2026-12-17; plugin docs fetched today):
- Four plugin kinds: built-in, mandatory (cannot be disabled, can be configured for third-party plugins), sample (debug only), third-party (PyPI classifier; "use at your own risk"). Install: `plugins.txt` + `invoke plugins`, or superuser web UI (adds to `plugins.txt`), or local directory `data/plugins/` or `INVENTREE_PLUGIN_DIR` (not recommended for production). https://docs.inventree.org/en/stable/plugins/install/
- Plugin support must be switched on in the server config before start; activation/deactivation through the UI reloads automatically; command-line changes need a restart of web server and background worker.
- Docker: packages go into an ephemeral virtualenv that dies with the container, so "check plugins on startup" must be set to reinstall them on every start; or a plugin folder in the mounted data volume.
- Plugins with models (`AppMixin`) add themselves to `INSTALLED_APPS`; **migrations do not run automatically: run `invoke migrate`, then restart** (called "Danger Zone" in the docs). Missing `check_user_permission` on a plugin model denies all access.
- Pitfalls named in the docs: "Plugin Registry Mismatch" (INVE-E20) when worker and web processes load different plugin versions; reinstalling without a version bump leaves old code in other processes; dependency updates need a full restart; source changes in local dirs are not detected. No documented recovery path for a plugin that breaks start-up beyond editing `plugins.txt` and restarting (unconfirmed, inferred).

Lessons for Vereinshafen: (a) entry-point discovery plus pip install is the proven pattern; (b) runtime enable/disable can only be done safely at the data level (flag in DB), while code load needs a restart; (c) installation in Docker should be a derived image or a mounted wheelhouse that is installed by an entrypoint step, with failure of one module's import caught and logged so that the core still starts in a safe mode (the admin can then disable the module by a setting or CLI) -- neither project offers this fully; (d) run `migrate` and `collectstatic` as explicit steps after each install; (e) store a `compatibility` specifier for the core version in each module; (f) one process model for web and worker, restarted together.

## 4. Export formats

Verified:
- Banks are moving from MT940/MT942 to camt (ISO 20022): Sparkasse Nürnberg offers camt V08 (camt.053 = movements, camt.052 = intraday) and switched V02 off in Nov 2025; MT format "is being discontinued"; one file per account per day in automatic export. (Sparkasse Nürnberg FAQ; the PDF itself returned 404 today, the facts come from search summaries.) Commerzbank (since 2026-06-24) switches HBCI statements to camt too.
- DATEV guidance: structured CSV files have no opening or closing balance (programs compute them). Booking-by-booking CSV has no reliable id in general.
- PayPal Activity Download (developer docs): CSV, TAB, PDF (IIF/QIF US only), UTF-8, 50,000 rows max per file (larger exports are split into a ZIP). Columns include Transaction ID (17-character, mandatory, unchangeable, absent in PDF), Reference Txn ID (parent transaction), Date, Time, TimeZone, Gross, Fee, Net, Balance (running available balance per transaction currency). Date and money formats are localized by the account country (German decimal comma, `dd.mm.yyyy`). https://developer.paypal.com/reports/activity-download.md

Unconfirmed (no primary source reachable): the exact list of export formats in Sparkasse's online banking today. Third-party blogs report an export "CSV-CAMT" (name seen as "Excel (CSV-CAMT V2)"), plus MT940 and CAMT XML; one forum says some Sparkassen give CSV together with the XML formats. A reported 90-day history limit for CSV is unconfirmed. Treat as an item to check with a real export from the user's Sparkasse before the SPEC fixes the formats.

Assessment for duplicate detection and closing balance (from format structure, partly my knowledge):
- CAMT.052/053 XML: has `AcctSvcrRef` (bank reference), `EntryRef`, `EndToEndId`, plus opening and closing balances (`OPBD`/`CLBD`) per statement. Best source. The bank reference is usually unique per account, but not guaranteed for every entry type; use a hash fallback (account + booking date + value date + amount + reference text + sequence index within identical rows).
- MT940: field `:61:` has a customer reference and bank reference ("NONREF" often), `:60F:` and `:62F:` give opening and closing balances; the id is weak, so hash fallback is needed.
- CSV-CAMT (Sparkasse): per-row data, no balances, no stable id (unconfirmed); the hash of the row content is the only key, and identical rows on one day are ambiguous (use an occurrence counter).
- PayPal CSV: Transaction ID unique per row except that fees and currency conversions create extra rows tied by Reference Txn ID (exact row model unconfirmed from the docs fetched); running Balance column gives the closing balance per row. Reliable.

## 5. Structure and tests (Django, practice)

Stated from practice and from the pretix/InvenTree layouts; no single upstream document to cite, so treat as common practice, not a rule.
- Project: `src/` layout; a core package (settings, user, areas, roles, mail, module loader), one Django app per module, each installable as its own package with its own `pyproject.toml`, `migrations/`, `templates/<app>/`, `static/<app>/`, `locale/`.
- Business logic in plain Python service modules (`services/`, `selectors`) with typed inputs, which call the ORM but do not touch `request`; views only parse and render. Importers (MT940, CAMT, CSV, PayPal) are pure functions: bytes in, list of dataclasses out; the booking and duplicate logic is a separate service. The EÜR calculation is a pure function over a query, easy to table-test.
- Tests: pytest + pytest-django for services and views (Django test client; htmx requests via the `HX-Request` header); `django.test.Client` with `RequestFactory` for fragments; Playwright for a few end-to-end browser paths (login, import, statement, phone viewport); fixture files with real (anonymised) exports; `DummyBackend`/`ImmediateBackend` for the tasks; `mail.outbox` for mail.
- Plugin interface tests: ship a contract-test helper in the core (`vereinshafen.testing`) that a module runs against its own registration (entry point resolves, AppConfig declares rights and menu items, migrations apply on empty DB, `makemigrations --check` clean, no import side effects); keep the example module in the repo as the reference and run those same tests on it in CI, including a test that installs the example as a wheel into a clean venv and starts the app without core changes (this proves success criterion 11).

## 6. SQLite besides PostgreSQL?

- Django 6.1 supports SQLite >= 3.37, but its docs warn: low concurrency ("database is locked"), `select_for_update()` is a no-op, Decimal is stored as REAL (no exact decimal arithmetic) and case-folding of non-ASCII differs. https://docs.djangoproject.com/en/6.1/ref/databases/ . For a finance module the decimal point matters: sums in the ORM (`Sum`) over `DecimalField` on SQLite are floats. Money can be stored as integer cents to avoid this, but then every module author must do the same.
- Task queues with a DB backend and several workers on SQLite are a known weak point (older django-tasks docs warned of double execution; the current status is unconfirmed).
- Recommendation (my judgement): support one database, PostgreSQL, for the product. It also fits Docker (two containers via compose) and the planned modules (concurrent web, worker, LDAP process, IdP). SQLite may remain usable for development and tests only if the same suite passes; do not promise it in the installation guide. Cost of the choice: bare-metal installation needs a PostgreSQL server (apt install); I judge this acceptable for a self-hosted club tool.

## 7. Verdict

Candidate (Python/Django, PostgreSQL, server-rendered templates + htmx, modules as Django apps via entry points) is sound for this problem. Reasons:
- Third-party plugins: Django apps give models, migrations, templates, static files, translations and admin commands in one installable package; pretix (AGPL-3.0) and InvenTree prove entry points plus pip for exactly this. No frontend build for authors (htmx or plain forms).
- OIDC provider: django-oauth-toolkit is maintained, BSD, tested on Django 6.1, with discovery, JWKS and custom claims for groups. No equal ready-made option on PHP or Node was checked in this research (not verified).
- LDAP server: no Django-native server exists. ldaptor (MIT, 26.0.0 on 2026-12-08) is the only maintained Python option I found; it needs a separate Twisted process. This is awkward but contained to one module.
- FinTS: python-fints 5.0.1 (LGPL-3.0-or-later, maintained). The library is the strongest Python advantage; the product registration with Deutsche Kreditwirtschaft is needed in any language. A PHP library (e.g. nemiah/phpFinTS) or the Node `lib-fints` exist (names only from search results, not examined).
- PDF: WeasyPrint (HTML to PDF) in the same ecosystem; reports and QR labels are cheap.
- Reports/finance: Decimal is exact on PostgreSQL.

Risks of the candidate: (1) Python deployment on bare metal is heavier than PHP (venv, system libraries, a second worker process); (2) no sandbox (accepted by the IDEA); (3) the tasks story is still young (Django's own framework has no production worker; pick django-q2 or django-tasks-db); (4) htmx 4 is new (Aug 2026) and 2.x remains available; pin one major, and choose one for the module docs; (5) the DK registration blocks FinTS (later).

PHP with Symfony (latest 8.2.2, LTS 7.4.27, PHP 8.2/8.4): easier cheap hosting and plain-file deployment (no daemon besides cron), mature bundles (Doctrine, Messenger with Doctrine transport for mail queue). Plugin story: bundles are loaded at compile time (container cache), so installing third-party modules by an administrator without Composer or a rebuild is awkward; no OIDC provider library comparable to django-oauth-toolkit was checked (PHP `league/oauth2-server`, `Keycloak` alternatives are only known from memory, unverified); no ready LDAP server component known. Worse fit for the later identity-provider module and for third parties dropping in packages.

TypeScript with NestJS (latest 12.7.3 per the npm registry) plus React: requires a frontend build, which conflicts with "third-party modules need no build"; module loading at runtime is possible but dependency injection graphs are fixed at boot; the German banking ecosystem (FinTS lib-fints exists), PDF (needs headless Chromium or pdfmake) and LDAP server (node `ldapjs`, which is deprecated/unmaintained as far as I recall, unverified today) are weaker; two build chains to package for a release archive.

Version recommendation: Python 3.13 or 3.14, Django 5.2 LTS or 6.1 moving to 6.2 LTS in April 2027 (decide in the SPEC; 6.1 avoids a later jump over 6.0 and 6.1 removals, 5.2 maximizes third-party compatibility), PostgreSQL 17 or 18, psycopg 3.3, htmx 2.0.11 or 4.0.2 (decide after reading the htmx 4 migration notes; I could not read them), pytest 9.2, pytest-django 4.14, Playwright 1.66.1, WeasyPrint 70.0, fints 5.0.1, django-oauth-toolkit 3.4.2, ldaptor 26.0.0, mt-940 5.1.3, pyotp 2.12.5, segno 1.6.6, cryptography 51.x.

## Not confirmed

- Sparkasse export format list and CSV details (no primary source reached).
- DK registration terms for open-source projects, PSD2/SCA exemption behaviour for FinTS.
- pretix and InvenTree exact Docker/bare-metal commands for pretix (docs returned 403; search summaries only).
- htmx 4 migration guide and support promise for htmx 2.
- Latest ReportLab line (fetched value 5.1.3 not cross-checked), WeasyPrint release date, cryptography release date.
- Whether a Django-embedded LDAP server library exists anywhere other than ldaptor.
