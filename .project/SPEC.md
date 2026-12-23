# SPEC: Vereinshafen

Goals and non-goals are in IDEA.md, the requirements in REQUIREMENTS.md.

## Stack

Reasoning and sources are in DECISIONS.md and in
`decisions/stack-research-php.md` and `decisions/stack-research-symfony.md`.

- Version rule: every package is required with a constraint that allows
  all newer versions below the next major (`^x.y`); `composer.lock` pins
  what is tested. The versions below are those current at the time of
  writing.
- PHP: the code requires `>=8.4`; the Docker image is built on PHP 8.5.
  PHP 8.6 is the newest release, but doctrine/dbal 4.6 does not test
  against it yet; 8.6 runs in the CI matrix and the image moves when DBAL
  supports it.
- Symfony 7.4 (long-term-support line; 7.4.27 at the time of writing),
  Twig 3, Composer 2.
- Doctrine ORM 3.8, DBAL 4.6, doctrine-bundle 3.4, Doctrine Migrations
  3.10 (run per owner as ARCHITECTURE.md describes).
- Databases: PostgreSQL 19 (shipped in the Docker package) and MariaDB
  11.8 LTS or newer (tested with 11.8 and 12.3; shared hosting offers
  MariaDB only). MySQL and SQLite are not supported.
- Interface: Symfony UX 3.9 (Turbo, Live Components, Stimulus) with
  AssetMapper, no Node build. Tabler 1.8 (CSS and JavaScript, based on
  Bootstrap 5) and Tabler Icons 3 as SVG, both copied into the repository;
  Tabler's `dist/libs` is not shipped.
- Date picker: air-datepicker 3.6 (MIT), declared in `importmap.php` and
  downloaded at install like Turbo and Stimulus; no runtime requests (E126).
- Mail editor: Jodit 4.22 (MIT), its single-file build
  (`es2021/jodit.min.js` and `jodit.min.css`) copied into the repository
  like Tabler, because the build the import map would load has no source
  view; configured with `sourceEditor: 'area'` and `beautifyHTML: false`,
  so it loads nothing from another server. It is in the list of copied
  libraries (SEC-03) and is kept current, because it has had several
  security advisories.
- Security scanner (set up by phase 39, not there yet): ZAP 2.17 (Apache-2.0), the image
  `zaproxy/zap-stable:2.17.1` pinned by digest, run with one plan of its
  Automation Framework as a service of the end-to-end Compose project;
  not shipped, not in `THIRD-PARTY.md`, and none of the packaged scans
  or GitHub Actions of ZAP.
- Second factor: `spomky-labs/otphp` 11.6 (at least 11.6.0, MIT) for the
  one-time codes, `bacon/bacon-qr-code` 3.1 (BSD-2-Clause) for the QR
  code as SVG (needs the PHP extension `xmlwriter`),
  `web-auth/webauthn-lib` 5.3 (at least 5.3.18, MIT) for security keys
  and passkeys (needs the PHP extension `openssl`), without its Symfony
  bundle, installed by phase 38 and not there yet; no JavaScript library.
- Mails: `symfony/html-sanitizer` 7.4 (at least 7.4.27) makes stored and
  sent HTML safe; `league/html-to-markdown` 5.2 makes the text part.
- Background work: Symfony Messenger on the Doctrine transport and Symfony
  Lock, driven by the command `vereinshafen:cron`.
- Mail: Symfony Mailer.
- Files and formats: Dompdf 3 (PDF), OpenSpout 5 (`.xlsx`), genkgo/camt 2
  (camt.052 and camt.053, needs the PHP extension `bcmath`), league/csv 9 (PayPal
  CSV).
- Runtime: in Docker FrankenPHP 1.14 in classic mode (image
  `dunglas/frankenphp:1.14-php8.5-trixie`), with a second service of the same image for cron; on bare
  metal PHP-FPM behind nginx or Apache and one crontab line; on shared
  hosting without a command line Apache with the PHP the hoster runs
  (8.4 or newer), installed and updated in the browser, with background
  work by calls of a web address.
- Tests and checks: PHPUnit 13, PHPStan 2 with the Symfony and Doctrine
  extensions, PHP-CS-Fixer 3, Playwright 1.66 (JavaScript, from its
  official Docker image), Mailpit 1.35 as the mail server of the tests.
- Documentation: VitePress 1.6.
- Module or package name: Composer package `vereinshafen/vereinshafen`,
  PHP namespace `Vereinshafen\` (`Vereinshafen\Core\` for the core,
  `Vereinshafen\<Name>\` per module), module packages
  `vereinshafen/module-<id>`, named like the repository of a module
  outside the core (the example module is the package
  `vereinshafen/module-example` in the repository
  `vereinshafen/module-example`), command prefix `vereinshafen:`,
  Docker image `ghcr.io/vereinshafen/vereinshafen`.

## References

External descriptions the project must match. Agents read the part a phase
touches here instead of relying on memory.

- camt.053: ISO 20022 `camt.053.001.08` as the German banks deliver it
  (older versions 02 and 04 are read as well), schema files shipped with
  genkgo/camt in `vendor/genkgo/camt/assets/`; settles element names. The
  booking reference is `Ntry/AcctSvcrRef`, the closing balance the `Bal`
  with code `CLBD`.
- camt.052: ISO 20022 `camt.052.001.08`, the account report German online
  banking delivers as "CAMT V8" (the user's bank exports are of this
  kind). Its entries are built like those of camt.053, under `Rpt`
  instead of `Stmt`; a closing balance is not guaranteed. That
  genkgo/camt 2 reads this version is not tried yet: phase 09 tries it
  with the files in `samples/private/` before it plans.
- PayPal activity download (CSV): column list at
  https://developer.paypal.com/docs/reports/online-reports/activity-download/
  (English names). The German column names are not documented by PayPal;
  they are taken from the user's sample file.
- Sample exports of the user's club: `samples/private/` in the project
  folder, ignored by git and never committed (real account data). Tests use
  anonymised files derived from them in `tests/fixtures/`.
- Symfony 7.4 documentation: https://symfony.com/doc/7.4/ ; Symfony UX:
  https://symfony.com/bundles/ux-live-component/current/ ; Tabler:
  https://docs.tabler.io/ (version 1.8).
- Module interface: `docs/dev/modules.md` of this repository.

## Accounts and secrets

What the user has to provide before the implementation runs. Values never
appear here, only names.

- GitHub (organisation `vereinshafen`, repository
  `vereinshafen/vereinshafen`, releases, container
  registry): login of `gh`, with the scopes `repo` and `workflow`. Workflows push
  the image with the built-in `GITHUB_TOKEN`.
- `PAGES_DEPLOY_KEY`: Actions secret of `vereinshafen/vereinshafen`, the
  private half of a deploy key with write access to
  `vereinshafen/vereinshafen.github.io` only; set up on 2026-12-21, the
  private half exists nowhere else. The publishing workflow uses it to
  push the built site.
- Application secret of a local installation: `APP_SECRET` in `.env`,
  generated by the setup.
- Database of a local installation: `DATABASE_URL` in `.env`, with the
  password the Compose file sets for its own database container.
- Administrator of the test installation (`E2E_ADMIN_USER` holds the
  e-mail address the administrator logs in with): `E2E_ADMIN_USER` and
  `E2E_ADMIN_PASSWORD` in `.env.test.local`, generated by the setup; the
  end-to-end tests create this account through the setup page. Optional
  until phase 01 is built.
- Mail in tests: Mailpit in the Compose file of the tests, no account.
- Shared hosting for the manual check HOST-11: the user's own Hetzner
  Webhosting, used by the user alone at the end of the milestone; agents
  get no access to it and need none.

## Machine prerequisites

- Elevated rights (administrator, root): none for build, tests and
  operation. Installing Docker Desktop itself asks for them once.
- Docker Desktop with Compose; PHP, Composer, Node and both databases run
  in containers, nothing else is installed on the machine.
- `git` and the GitHub command line `gh`.
- Free port 8080 (application) while tests run.

## Repository

- Host: https://github.com/vereinshafen/vereinshafen, public from the
  start (approved by the user on 2026-12-19; moved from the organisation
  `webcodingcat` on 2026-12-21, before the first release)
- Tool: `gh` logged in with the scopes repo and workflow
- Licence: AGPL-3.0-or-later. `THIRD-PARTY.md` in the repository lists
  every shipped library of others (Composer without development
  packages, import map, copied ones) with version and licence; a command
  makes it from `composer.lock`, `importmap.php` and the list of copied
  libraries, `ci.yml` and `release.yml` fail when it is out of date or
  a licence is not one of MIT, BSD-2-Clause, BSD-3-Clause, Apache-2.0,
  ISC, LGPL or (A)GPL-3.0-compatible ones named in the command, and the
  release packages hold it with the licence texts (REL-12).
- CI: `.github/workflows/ci.yml`, on pushes to `main` and
  `wcc/milestone-*` and on pull requests: PHP-CS-Fixer (check), PHPStan,
  the PHPUnit tests against PostgreSQL, MariaDB 12.3 and MariaDB 11.8
  (service containers) on PHP 8.5, the PHPUnit tests once on PHP 8.6, and the build
  of the documentation; end-to-end tests stay local
- Security checks (SEC-03, from phase 33): `ci.yml` and `release.yml`
  run `composer audit`, `bin/console importmap:audit` and `npm audit`
  and fail on a finding; `ci.yml` also runs every week on a schedule;
  `.github/dependabot.yml` proposes weekly updates for Composer, npm
  and GitHub Actions. Libraries copied into the repository (Tabler,
  Tabler Icons, Jodit) are listed with their versions in the developer guide
  and checked by hand before a release. The tools of the end-to-end
  tests (`e2e/package.json`) are not part of these checks, because they
  are not shipped.
- Scanner and code analysis (SEC-05 to SEC-09, from phase 39, not there
  yet): the scanner ZAP named under "Stack" runs every week on
  PostgreSQL, and `release.yml` needs a passing run on PostgreSQL and
  MariaDB; the analysis of the PHP code runs in `ci.yml`, its tool
  (Psalm's taint analysis or Semgrep) and version are entered here by
  the research of phase 39; GitHub's code scanning (CodeQL, the action
  `github/codeql-action`) reads the workflows and the JavaScript on
  `wcc/milestone-*`, on `main` and every week.
- Reporting a vulnerability (SEC-04): `SECURITY.md` names GitHub's
  private vulnerability reporting, which the user switches on in the
  settings of the repository, and the versions that get fixes
- Example module: https://github.com/vereinshafen/module-example,
  public, AGPL-3.0-or-later, reached with the same login of `gh`. Its CI
  checks out this repository (the branch `wcc/milestone-1` until the
  first release, the newest version tag afterwards), copies the module
  into it and runs the module's tests, PHP-CS-Fixer and PHPStan there;
  a version tag `vX.Y.Z` builds the ZIP of the module and attaches it
  to a GitHub release. Its checkout on the user's machine is the folder
  `module-example` next to this one (provided by the user on
  2026-12-21); a phase that changes the example module works there, may
  read and write that folder, and pushes to its `main`
- Organisation profile: https://github.com/vereinshafen/.github, public;
  its `profile/README.md` is the German page shown on the
  organisation's page, set up on 2026-12-21, changed there by hand when
  a repository is added. In the organisation members create no
  repositories and have no access by default
- Pages: https://github.com/vereinshafen/vereinshafen.github.io, public,
  AGPL-3.0-or-later, reached with the same login of `gh`, served from
  its branch `main` as https://vereinshafen.github.io. It is the home
  of the homepage, which is separate from this repository: plain
  static pages (HTML and CSS, no build step, `.nojekyll`) in its root,
  with one small script of its own for the switch between light and
  dark (REL-10) and nothing loaded from elsewhere.
  Its folder `docs/` holds the built documentation, written only by
  the release of this repository and never edited by hand. The
  homepage is committed and pushed on `main` of that repository and
  is public from then on, also before the first release (the user's
  answer to Q17); until the first release it says that no version can
  be downloaded yet.
  Its checkout on the user's machine is the folder
  `vereinshafen.github.io` next to this one (provided by the user on
  2026-12-21); the phase that builds
  the homepage works there, the one folder outside this repository it
  may read and write

## Release

- Version tag: `vX.Y.Z`; next version: `v0.1.0` for milestone 1, then
  minor per milestone, the user confirms
- Remote: `origin`, https://github.com/vereinshafen/vereinshafen
- Tools: `gh` logged in with the scopes repo and workflow
- Before the tag: CI green on the commit, shown by `gh run list --commit
  <sha>`
- The tag starts: the workflow `release.yml`, which builds the Docker
  image, pushes it to `ghcr.io/vereinshafen/vereinshafen:<version>` and
  `:latest`, builds the release archive and attaches it to the GitHub
  release; and the workflow `pages.yml`, which builds the documentation
  for the address `/docs/` and replaces the folder `docs/` on `main` of
  `vereinshafen/vereinshafen.github.io` with it, using
  `PAGES_DEPLOY_KEY`, so the published documentation describes the
  released version
- Notes: the message of the annotated tag (`gh release create
  --notes-from-tag`)
- Done when: `gh release view <tag>` lists the archive and `docker pull
  ghcr.io/vereinshafen/vereinshafen:<version>` succeeds, and
  https://vereinshafen.github.io answers with the homepage and
  https://vereinshafen.github.io/docs/ with the guides of that version

## Documentation

One VitePress site in `docs/`, built in the CI and published with every
release at https://vereinshafen.github.io/docs/. The homepage at
https://vereinshafen.github.io is not part of it and lives in the Pages
repository (see "Repository"): for the first release one plain German
page saying what Vereinshafen is and for whom, with links to the
guides, the download of the newest release and GitHub. Every phase brings the
documents up to date for what it delivers. They describe what is built,
never the target vision. The README of the application is written for
someone who wants to use Vereinshafen or set it up for their club (what it
is, how to get it, the way into the operation guide); what a developer needs
to set up and check the code stands in the developer guide, and the README
only leads there. The guides and the README are written in German;
code, code comments, commit messages and the planning documents stay
English.

- D1 Operation guide: `docs/operation/`, for administrators who install
  and run Vereinshafen, German; a guide covering installation with
  Docker, without, and on shared hosting without a command line,
  settings, server commands, modules, update, background work, backup
  and restore, and emergencies From phase 33 it has a page on running an installation safely (updates, HTTPS, backups, the administrator password).
- D2 User guide: `docs/user/`, for board and treasurer, German like the
  interface it describes; a guide covering members, roles and the login of members, the
  own data of a member, mass mail, accounts,
  bookings, import, receipts, year closing and the way from the exports to
  the statement
- D3 Developer handbook: `docs/dev/`, for contributors and authors of
  modules and extensions, German; covers setup, tests, architecture
  overview, conventions, every extension point of the module
  interface, which is declared provisional, and the way of a module in
  a repository of its own (tests against the application, local
  development, release archive, version statement)
