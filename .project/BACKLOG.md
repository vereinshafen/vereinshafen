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
- [ ] later: build rule of SEC-18 (phase 43): the reads of APP_ENV and APP_DEBUG (UpdateRun, SchemaRun, ModuleRunRequest, ModuleTakeOver, bin/module-process) and of APP_BUILD_DIR (Kernel) are Symfony conventions outside the list `Setting`; without an exception at each place the rule reports them (source: B3 B3-14 review)
- [ ] security: finance import: someone who uploaded a statement and then loses the booking right for that account's area still sees its preview (the account's balance and which entries are booked) until the pending upload expires, because the preview checks only who uploaded; committing stays refused (source: 43 43-03 review)
