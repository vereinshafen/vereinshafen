# Read-only LDAP service for Vereinshafen: research (2026-12-19)

Marking: [C] = confirmed at a primary source today (release page, repo, docs). [U] = not confirmed / from memory.

## Requirement recap
Read-only bind + search for users and groups; accounts and password hashes (PHP `password_hash`: bcrypt `$2y$`, or argon2id `$argon2id$`) live in the app's PostgreSQL; no second weaker copy of passwords.

## 1. Lightweight LDAP servers with an external source

### GLAuth (Go)
- Newest: v2.5.5, released 2026-11-21 (bug fixes: second factor on every bind DN variant, disabled accounts rejected on proxy bind, unauthenticated client could crash the server). Maintained, releases via release-please. [C] https://api.github.com/repos/glauth/glauth/releases/latest
- Licence MIT. [C] https://github.com/glauth/glauth
- Users come from: config file, S3, ownCloud, another LDAP, or SQL plugins (SQLite, MySQL/MariaDB, PostgreSQL) that read the DB directly. [C] https://glauth.github.io/docs/backends.html and https://glauth.github.io/docs/databases.html
- Postgres plugin: config `datastore="plugin"`, `plugin="postgres.so"`, `pluginhandler="NewPostgresHandler"`, `database="<connection string>"`. Fixed schema: `users` (name, uidnumber, primarygroup, othergroups as comma-separated GIDs, mail, sshkeys, custattr JSON, pass columns), `ldapgroups`, `includegroups`, `capabilities`. [C] https://glauth.github.io/docs/postgresql.html , https://github.com/glauth/glauth-postgres
  - Consequence: the fixed schema can be satisfied by PostgreSQL VIEWs over the app's own tables, so no copy is made. Group IDs must be numeric gidnumbers. [U: that views work with the plugin is my inference, not documented]
- Password hashes on bind (source: v2/pkg/handler/ldapopshelper.go): [C]
  - `passbcrypt`: the stored value is HEX-DECODED first, then `bcrypt.CompareHashAndPassword`. So the DB column must contain `hex(bcrypt-string)`; a view can produce it (`encode(convert_to(hash,'UTF8'),'hex')`). Go's bcrypt reading `$2y$` prefixes: [U] (I believe it accepts any minor version char; test it).
  - `passsha256`: unsalted SHA-256 hex, plain string compare. Not usable for us.
  - Argon2 / argon2id: NOT supported (not mentioned in docs or code). [C]
  - So: bcrypt works (if PHP `PASSWORD_BCRYPT` is used), argon2id does not. Argon2id would need the app to keep bcrypt.
- memberOf: derived from `primarygroup` + `othergroups` (+ `includegroups` nesting). [C] databases.html
- TLS: LDAPS via `--ldaps`, `--ldaps-cert`, `--ldaps-key`. [C] README. StartTLS: [U]
- Docker image `glauth/glauth` exists. [C badge only] Whether `postgres.so` is shipped in the image: NOT confirmed. Go plugins (.so) must be built with the exact same Go toolchain and module versions as the binary, so a custom build is likely needed. [U] Building docs: https://glauth.github.io/docs/building.html (not read).
- Limitations with non-LDAP backends: no directory browsing, `ou=` scoped searches do not filter, `scope=one` not supported, limited RootDSE, no schema, no "who am I". Fine for "bind + search by uid/filter" clients, may fail for clients that browse. [C] https://glauth.github.io/docs/limitations.html
- Extras: rate limiting, TOTP/Yubikey, capabilities. Only 24 open issues, 2 PRs. Maintainer activity looks alive (release in Nov 2026), but commit history size is small (377 commits). [C]

### lldap (Rust)
- Newest: v0.6.4, 2026-12-05, a "security release, upgrade urgently". Licence GPL-3.0 (compatible with AGPL-3.0 as a separate service; no linking). [C] https://github.com/lldap/lldap
- Own database (SQLite default, MySQL/MariaDB, PostgreSQL) and web UI; users are created through its GraphQL API or `bootstrap.sh`, i.e. PUSH model, it is the source of truth for its own users. [C]
- Passwords: stored with an OPAQUE-based zero-knowledge scheme; the README says apps needing the raw hash are unsupported. Importing existing bcrypt/argon2 hashes is not documented; I found nothing. So it cannot verify our existing hashes, and the app would have to send plaintext passwords to lldap on every password change (a second copy in a different form) and migrate existing users via password reset. [C for scheme; U for import]
- memberOf supported; LDAPS optional; Docker images (also rootless) official. [C]
- Maintenance warning in README: single maintainer, "PR reviews take months, including for non-critical security fixes". [C]
- Verdict: wrong fit (second user store, no hash import).

### Others
- Not found a better lightweight option in the time given. Dex/Authelia LDAP backends are clients, not servers. [U] (not researched)

## 2. OpenLDAP / 389 DS with one-way sync
- OpenLDAP latest stable 2.7.2 (2026/10/21 per changes page; 2.7.3 engineering). [C] https://www.openldap.org/software/release/changes.html
- {ARGON2} is provided by the `argon2` password module (formerly contrib pw-argon2), loaded with `olcModuleLoad`; scheme `{ARGON2}` is then recognised in `userPassword`. [C] man page slappw-argon2(5), https://man7.org/linux/man-pages/man5/slappw-argon2.5.html . Whether PHP's `$argon2id$...` string maps 1:1 to `{ARGON2}$argon2id$...`: very likely (the module uses the standard encoded form) [U], test.
- `{CRYPT}` with `$2y$` bcrypt depends on the libc crypt (glibc does not do bcrypt; musl/libxcrypt does). Not confirmed. [U]
- Effort: a sync worker (PHP CLI or listener on changes) that writes entries via ldapadd/modify, rebuild on schema change, handling deletions, group `member`/`memberOf` overlay (slapo-memberof), plus operating a full slapd (cn=config). Hash is copied (same strength, but a second place that holds hashes: acceptable as "not weaker").
- Pitfalls: drift between DB and directory, password change race, ACLs for read-only, Docker image (bitnami images were withdrawn/changed, use osixia or own build) [U].
- 389 Directory Server: argon2 support not confirmed; not researched further. [U]
- Verdict: works, but heavier than a DB-reading proxy; sync code is the main cost.

## 3. Identity broker (Authentik, Keycloak)
- Authentik 2026.11.1 (2026-12-17). Its LDAP outpost exposes authentik's users/groups, with memberOf; binds go through a flow (direct or cached). [C] https://docs.goauthentik.io/docs/add-secure-apps/providers/ldap/ ; https://api.github.com/repos/goauthentik/authentik/releases/latest
- Keycloak 26.8.3 (2026-12-15). It has an LDAP user federation (client) but no built-in LDAP server. [C release; U on the no-LDAP-server claim: I believe this is correct]
- Authentik would become the user store (it needs its own PostgreSQL and server+worker), so Vereinshafen's users would have to be pushed into it; plugging "our DB + our hashes" into it is not the intended use. Too heavy for a small club and it duplicates the identity provider module planned for Vereinshafen. [judgement]

## 4. Sidecar in another language calling an HTTP endpoint
- Node: `ldapjs` is archived and decommissioned (archived 2024-05-14); the maintainer recommends Go for such gateways. Do not use. [C] https://github.com/ldapjs/node-ldapjs
- Go: GLAuth itself is the maintained Go server; for a custom sidecar the library choice (the fork GLAuth uses, `nmcclain/ldap`/`go-ldap` is client-focused) was NOT verified. [U]
- Effort for a custom Go sidecar: a Go binary of maybe 300-600 lines (bind -> POST /internal/ldap/bind; search -> GET /internal/ldap/users), but you own an LDAP parser-dependent component in a language the developer does not use. Its advantage: the PHP app verifies passwords with `password_verify` itself, any hash scheme works. The cost: new language, new endpoint to secure (shared secret, localhost only).
- GLAuth also has an LDAP-proxy backend and Go plugin interface that could call HTTP: a custom plugin of ~100 lines of Go is the smaller variant of this idea. [C that plugin interface exists; U on effort]

## 5. FreeDSx LDAP (PHP)
- Newest 0.9.0, 2026-08-28 (maintenance-branch release: server shutdown fixes, signal handlers, `max_clients` default 1024, POSIX extension required). Packagist 227,708 installs. Licence MIT. PHP >= 7.1. [C] https://github.com/FreeDSx/LDAP , https://packagist.org/packages/freedsx/ldap
- Server: README says "very limited LDAP server functionality". Process model: forks per client (Linux only). Custom handler: implement `RequestHandlerInterface` (`bind()`, `search()`), TLS via `ssl_cert`, `ssl_cert_key`. Paging needs own handler. [C] docs/Server/General-Usage.md
- Version is 0.x; no production references listed ("Used by" empty). [C/U]
- Fits the developer's skills, would call `password_verify` directly with any hash. Risks: 0.x, fork-per-client and Linux only (no native Windows bare metal), small maintainer base, security-sensitive parser exposed in PHP.

## Recommendation
1. Default: GLAuth with the PostgreSQL plugin reading VIEWs on the app's database (or, simpler to start, the `config`/`file` backend generated by the app is NOT recommended because it copies hashes into a file).
   - Needs the app to store (or expose in the view) bcrypt hashes; the view hex-encodes them. Hashes stay single-sourced; no weaker copy.
   - Open items to verify in a spike before deciding: (a) `postgres.so` availability in the Docker image or a pinned build recipe; (b) `$2y$` accepted by Go bcrypt; (c) the target app's required LDAP operations vs GLAuth's limitations; (d) plugin on bare metal needs same Go toolchain.
   - If argon2id is mandatory for the app: GLAuth cannot verify it; use option 5 or 4.
2. Fallback if the plugin route fails: small FreeDSx LDAP CLI service (PHP, MIT, maintained) behind `max_clients`, or a Go GLAuth plugin calling the app's HTTP endpoint. Choose FreeDSx only if the developer accepts a long-running PHP process.
3. Not recommended: lldap (no hash import, GPL, single maintainer), Authentik/Keycloak (heavy, duplicate IdP), ldapjs (archived), OpenLDAP sync (works, but more moving parts).

## Not confirmed
GLAuth: Docker image contents, plugin build, StartTLS, `$2y$`. OpenLDAP: `{CRYPT}` bcrypt, `{ARGON2}` string compatibility. 389 DS: all. lldap hash import. Keycloak LDAP server absence. Go LDAP server library status. Last commit dates of GLAuth and FreeDSx (page content did not show them; release dates used instead).
