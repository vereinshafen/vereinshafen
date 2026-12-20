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
- [ ] later: kernel: after an update from a release archive with unchanged modules the operator would keep running the old compiled container, because `composer.json` has no version for the name of the cache directory; the release build of phase 11 (REL-02) has to set one (source: 03 03-02 review)
- [ ] bug: module source: an operator who puts a second copy of a running copied module next to it under a name that sorts earlier (`backup-notes` beside `notes`) runs that second copy from the next request on, without a start check, because the first folder by name wins (source: 03 03-18 review)
- [ ] bug: module manager: when the folder of a running module was replaced by a broken version and still waits to be taken over, switching on any other module fails the start check and marks that healthy module faulty, because the check boots the whole set with the new files (source: 03 03-22 review)
- [ ] later: page header: on a phone a long page title is covered by two buttons beside it (seen on "Fehlgeschlagene Mails"), so it cannot be read in full; phase 11 (UI-02) has to let the buttons wrap below (source: 04 close)
- [ ] bug: mail: on an installation without Docker whose php.ini sets a local time zone (Europe/Berlin), the administrator sees mail times one or two hours early and a mail that is just being sent is shown as "unklar" at once, because stored UTC times are read in PHP's default time zone and nothing sets that to UTC (source: 04 verifier)
- [ ] later: member form: a module that adds a field to the member form cannot show its stored value when a member is edited, because the form does not say which member it is for; the field of the example module in phase 06 (MOD-07) needs that, for example as an optional option of `MemberType` (source: 05 05-12 review)
