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
- [ ] bug: tooling: `compose.tools.yaml` fixes the project name `vereinshafen-tools`, so every checkout and worktree shares one test database, and plans whose tests run at the same time break each other (duplicate users, lost database host); phase 05 worked around it with `-p vereinshafen-<plan>` (source: 05 05-03 and 05-04)
