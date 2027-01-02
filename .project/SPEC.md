# SPEC: Vereinshafen

Goals and non-goals are in IDEA.md, the requirements in REQUIREMENTS.md.

## Stack

Versions as of 2026-12-31.

- PHP 8.5 (8.6 is only weeks old; moving up later is one line in the Dockerfile)
- Symfony 7.4 LTS, bug fixes and security fixes until November 2029
- Doctrine ORM 3.8, Doctrine Migrations 3.10
- PostgreSQL 19
- FrankenPHP 1.14 in Docker, in the classic mode without a worker, so that
  every request reads the current code
- Twig 3, AssetMapper, Stimulus 3.2, Tabler 1.8 (delivered by the
  installation, never by a foreign server)
- Symfony Mailer, Symfony Lock, dragonmantank/cron-expression
- `conflict` in the `composer.json` lists Symfony packages `>=8`, because Flex holds them at 7.4 only in the core
  itself and not where a module installs the core for the IDE; the list is adapted when the core moves to Symfony 8.
- From milestone 2 on symfony/security-bundle and symfony/rate-limiter, both 7.4
- From layer 5 on OpenSpout 5 (.xlsx), from layer 6 on genkgo/camt 2.11
- PHPUnit 13, PHPStan 2, PHP-CS-Fixer 3, Playwright 1.66, Mailpit 1.35
- Package name: `vereinshafen/vereinshafen`, namespace `Vereinshafen\`

## References

- Bank exports: camt.052 (`camt.052.001.08`, "CAMT V8") and camt.053, also as
  a ZIP with several files. The reference of a booking is `Ntry/AcctSvcrRef`,
  the closing balance the `Bal` with the code `CLBD`; camt.052 does not
  guarantee one.
- A booking read before is recognised per account by that reference, otherwise
  by a hash of date, amount, other party and purpose with a counter for equal
  entries of one day.
- An XML file with a DOCTYPE is refused before it is read: an internal entity
  can blow it up to gigabytes.
- Retention: bookings 10 years, business letters 6 years (German tax law).

## Accounts and secrets

- `APP_SECRET`: secret of Symfony, made up by whoever installs
- `DATABASE_PASSWORD`: password of the database, letters and digits only, made
  up by whoever installs; the database container gets it as `POSTGRES_PASSWORD`
- `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SENDER`,
  `MAIL_VERIFY_CERTIFICATE`: the mail server of whoever installs, optional; tests and the
  demo use Mailpit
- GitHub: login of `gh`, for the repositories

## Machine prerequisites

- Elevated rights: none
- Docker with Compose. PHP and Node run in containers only.

## Repository

- Host: https://github.com/vereinshafen/vereinshafen, public. The user
  allowed creating it and pushing to it on 2026-12-31.
- Tool: `gh`
- Licence: AGPL-3.0-only
- CI: `.github/workflows/ci.yml`, on pushes to `main` and `wcc/milestone-*`
  and on pull requests: linter, fast tests, image build, audit of the
  packages; the audit also runs every week. End-to-end tests stay local.

## Release

- none. The first version is not a release: no release and no published
  Docker image before the user asks for one.

## Documentation

Plain Markdown in `docs/`, in German, read on GitHub. A tool that builds a site
comes with the homepage.

- D1 User guide: `docs/anwender/`, for whoever works with the application
- D2 Operation guide: `docs/betrieb/`, for whoever runs it: installation,
  every setting, every server command
- D3 Developer handbook: `docs/entwickler/`, for authors of modules: every
  extension point, how a module is built, tested and installed
