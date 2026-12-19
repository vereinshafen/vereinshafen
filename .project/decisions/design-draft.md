# Design draft (shown to the user 2026-12-19, not confirmed yet)

Stack proposal, from `stack-research.md`:

- Python with Django 5.2 LTS (move to 6.2 LTS when it is out in April
  2027), PostgreSQL 18 as the only database, server-rendered pages with
  htmx, no frontend build.
- Modules and extensions are Python packages found through entry points
  (pattern of pretix and InvenTree); installed by the server administrator
  with a restart, switched on and off in the interface.
- django-q2 worker for background and scheduled work; WeasyPrint for PDF;
  own CAMT parser with defusedxml; pytest, pytest-django, Playwright.
- Rejected: PHP with Symfony, TypeScript with NestJS and React.

Components: core (login, areas, roles, mail, module registry, commands,
backup, interface frame), members module, finance module, extensions mass
mail, file import (formats pluggable), example module, worker process.

Questions put to the user:

1. Modules are installed on the server with a restart and switched on and
   off in the interface (recommended) or uploaded in the interface.
2. Import formats of milestone 1: bank XML (camt.053) and PayPal CSV
   (recommended), others later as extensions.
3. PostgreSQL as the only database (recommended), no SQLite.
4. Amounts in euro only.
5. Administrator login with password only in milestone 1; second factor
   comes with the login module.

Update 2026-12-19: the user rejected Python (at home in PHP and JavaScript)
and agreed to questions 1 to 5 as recommended. A second research compares
PHP stacks (`stack-research-php.md`). REQUIREMENTS.md and ROADMAP.md do not
depend on the language and stay.

Update 2026-12-19: asked which PHP framework the user knows: "if any,
rather Symfony". The user also asked why not JavaScript/Node.js and how
the interface is built; answered in the conversation (Node is possible,
no hard reason against it; interface proposed as server-rendered pages
with small interactive parts, no single-page application). Framework and
interface approach are decided with the next draft, after the PHP research.

## Second draft, shown 2026-12-19 (PHP)

From `stack-research-php.md` and `ldap-research.md`:

- PHP with PostgreSQL. Framework put to the user: Symfony 7.4 LTS
  (recommended by Claude: the user knows it, security fixes to Nov 2029)
  or Laravel 13 (the researcher's verdict: simpler module loading,
  Livewire without build, no LTS, yearly major).
- Interface: server-rendered Twig pages with Symfony UX (Turbo, Live
  Components, Stimulus) and AssetMapper, prebuilt component CSS, no Node
  build for module authors; assets are compiled by the module install
  command. With Laravel it would be Blade and Livewire.
- Modules are Composer packages (bundles); the install command registers
  them, runs migrations, compiles assets and rebuilds the cache;
  switching on and off in the interface rebuilds the cache. A safe mode
  by server command switches off a module that crashes the application.
- Symfony Messenger on the database plus one worker process for mail and
  scheduled work; Dompdf for PDF; genkgo/camt for camt.053; OpenSpout for
  table files; PHPUnit, PHPStan, Playwright (JavaScript) for browser
  tests; VitePress for the guides.
- Later, login module: OIDC as an own thin layer on league/oauth2-server,
  checked with the official conformance suite. LDAP by GLAuth (ready-made
  server) reading views of the database, no LDAP server in PHP; GLAuth
  verifies bcrypt only, so member passwords would be hashed with bcrypt;
  a spike before the login module settles it (plugin build, hash format,
  whether the user's application copes with GLAuth's limits). Fallback:
  FreeDSx as a separate PHP process.
- FinTS later with nemiah/php-fints; needs a product registration with
  Deutsche Kreditwirtschaft.
- User wants a modern interface: UI-04 reworded. MOD-05 reworded because
  PHP cannot catch every failure of a module.
