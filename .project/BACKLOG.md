# BACKLOG

A parking lot: work worth a plan that no phase asked for. Nothing here
is scheduled by itself; `/wcc:project` takes chosen items into a backlog
phase. Every item states what goes wrong for whom and has a severity:
`security`, `data`, `bug`, `later` (a named later phase needs it) or
`minor` (a cosmetic finding the user wants to keep). Cleanups, rare cases
and taste do not go here; a finding that needs a change to REQUIREMENTS.md,
SPEC.md or ARCHITECTURE.md goes to "Open decisions" in STATUS.md. Items worked off or dropped
are deleted.

- [ ] <severity>: <component>: <what goes wrong for whom> (source: <phase> <plan> review)
- [ ] bug: Operation: compose.yaml gives neither `app` nor `scheduler` a restart policy, so after a reboot of the server or of Docker the application stays down and no scheduled task runs until the operator runs `docker compose up -d` again (source: 03 verifier)
