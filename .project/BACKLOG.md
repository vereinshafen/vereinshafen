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
- [ ] later: kernel: after an update from a release archive with unchanged modules the operator would keep running the old compiled container, because the name of the cache directory uses `Vereinshafen\Core\Version::CURRENT`, which stays the same until it is raised; the release build of phase 11 (REL-02) has to set it (source: 03 03-02 review)
- [ ] later: page header: on a phone a long page title is covered by two buttons beside it (seen on "Fehlgeschlagene Mails"), so it cannot be read in full; phase 11 (UI-02) has to let the buttons wrap below (source: 04 close)
- [ ] bug: module manager: when the changed, broken folder of a running module waits to be taken over and an administrator switches another module off, or takes over another broken one (which is then marked faulty), the failed start check of the remaining set is ignored and it goes live, so every page may fail until that folder is repaired or that module is switched off by server command (source: B1 planning and verifier, read from the code)
- [ ] bug: backup restore: after a restore in the browser on a web space that cannot start a PHP process, the restored modules look unstyled until the next module change or update, because the restore's assets step compiles nothing without `proc_open` (source: 20 verifier)
