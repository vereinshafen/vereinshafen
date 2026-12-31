STATUS: IN_PROGRESS

<!-- Allowed values: IDEA, IDEA_DONE, SPEC_REVIEW, READY, IN_PROGRESS, MANUAL_CHECK, BLOCKED, DONE -->

## Current state

<!-- Where the project stands: the fields below and at most a few lines
     more, one or two sentences each. What happened is in the git history,
     what waits for the user under "Open manual checks", what was agreed
     in DECISIONS.md. -->

- Milestone: 1
- Phase: -
- Base branch: wcc/milestone-1
- Last done: 01 docker compose up shows the German start page with the logo;
  modules copied into modules/ are in use with the next request, their
  migrations run once behind a lock, and their scripts and styles are served
  without a command. The trial results are in ARCHITECTURE.md.
- CI: if a push brings no run within two minutes, start it with
  `gh workflow run ci.yml --ref wcc/milestone-1` and wait for that run.
- Next: stop and wait for the user's word: they read the code of phase 01 and
  get the trial result before 02 Module page starts (stop again after 02).

## Open manual checks

<!-- Requirements verified as "manual" that the user still has to look at,
     one line each: "- UI-04 (03): <requirement>". The guide is in
     phases/<id>/CHECKS.md. /wcc:project walks through them at the end of the
     milestone. -->

- DOC-04 (01): the installation guide can be followed without asking

## Open decisions

<!-- Questions only the user can answer: findings that would change
     REQUIREMENTS.md, SPEC.md or ARCHITECTURE.md, and wishes not yet taken
     up. One question each, with context, options and a recommendation.
     /wcc:project asks them before it builds and takes answers any
     time. -->

- Q4 (01, verifier): How shall the application know that a page was opened over HTTPS when a reverse proxy in front of it handles HTTPS, as the installation guide recommends?
  - Context: The guide puts a proxy with HTTPS in front of the plain-HTTP port 127.0.0.1:8080, and the application does not trust the proxy's forwarded headers; so it sees every request as plain HTTP and the session cookie gets no Secure flag, which SEC-01 asks for over HTTPS.
  - Options: 1. Trust the forwarded headers from private address ranges, as a fixed value (the port is reachable from the machine itself only). 2. A setting `TRUSTED_PROXIES`, described in the operation guide. 3. The guide lets FrankenPHP handle HTTPS itself with the domain as `SERVER_NAME`, without a proxy.
  - Recommendation: 1, because it needs no setting and only the machine itself reaches the port.
  - Affects: SEC-01, OPS-01, DOC-02, DOC-04

## If BLOCKED

- Reason: -
- Decision needed: -
