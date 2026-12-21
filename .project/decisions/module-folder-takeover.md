# Q20: when a replaced folder of a running module is taken over

Partly superseded on the same day: see "Changed afterwards" at the end
(no file list, no notice, retry after a failure, upload and uninstall in
the first version). DECISIONS.md holds what is valid.

Decided by the user on 2026-12-21 in a clarification session. Nothing was
built or changed; this file is the only result.

## Decision

A new version of a switched-on module is recognised on every request by a
cheap version comparison, the module is held at once, and the application
takes the new folder over by itself as soon as the folder is complete. The
click on "Übernehmen" goes away.

1. On every request the application compares, for every running module,
   the version its code reports (`ModuleInterface::version()`) with the
   version that was taken over last. The taken-over version is kept in the
   existing state file (`modules.json`, `installedVersion`); the user does
   not care where, "if we already have a file for the module information,
   we use that".
2. When the version differs, or the module cannot be loaded (folder gone,
   manifest class missing or unreadable), the module does not run from
   that request on. New code must never work against the old tables,
   routes, templates and assets.
3. The folder is taken over as soon as it is complete. Complete has a
   definition, not a waiting time: the module brings a list of all its
   files with a checksum each, written by the release workflow when the
   archive is built; the folder is complete exactly when every listed file
   is there with the right checksum. Until then the module stays held and
   the module page says that it is still being copied and how many files
   are missing. A module without such a list (mainly a developer working
   in the folder) is taken over at once, protected by the start check
   only.
4. The first request after the folder is complete starts the take-over,
   whoever makes it. The core runs the same steps as today: start check,
   schema step (migrations), asset build. While it runs, everybody sees
   the short notice that the installation is being updated, as during an
   update of the application.
5. When a step fails, the module is switched off and shown as faulty with
   the message on the module page, everything else keeps running, and the
   administrators get a mail with the module name and the message.
6. The module page keeps its fingerprint comparison for changes that do
   not raise the version number, and takes those over by itself when it
   is opened, by the same rules (complete, then steps, failure switches
   off).
7. Modules get no install function of their own. Installing is what the
   core already does for every module. A module author must raise the
   version number with every release; the release workflow of the example
   module should set it from the version tag.
8. Switching a module off keeps its data, as today.

## Reasons

- With the click, and with every variant that waits for a visit of the
  module page, the new PHP code already runs (about three seconds after
  the copy) while tables, compiled container, routes, templates and assets
  are still the old ones. The user rejects any such intermediate state.
  The click does not protect from the new code, it only prolongs the mix.
- The user wants a check that is fast and still says when a module lies
  there in a newer version. Calling the version function costs next to
  nothing: the manifest of every running module is loaded on every request
  anyway, and so is the state file. The user preferred the function over a
  look at `composer.json`, because it answers exactly when the new code
  really runs.
- Operators on shared hosting have no command line and should not need to
  know a button; "in WordPress it simply works".
- A waiting time ("nothing changed for some seconds") has no defensible
  limit; the user asked where the limit is, and there is none. The file
  list gives a real one, also catches a file damaged in transfer, and is
  cheapest to add to the module format now, before the first release. The
  user accepted it on the recommendation of the session ("if you are happy
  with it") and noted that the large CMS vendors do not have it; that is
  right, they get completeness by unpacking an archive aside and moving it
  into place, which here is the later upload in the interface (HOST-12).
- The mail on failure is the user's addition, after WordPress: the
  take-over now runs without anybody watching.

## Rejected alternatives

- The click stays (today): everybody must know it, and the mixed state
  lasts until then.
- The module page takes over when opened, without a check on normal
  requests: the mixed state lasts until somebody opens the page.
- A hint on every page that leads to the module page: same mixed state.
- Comparing all files of all modules on every request: slow on cheap web
  space.
- Watching `composer.json` instead of the version function: replaced by
  the user's proposal.
- A waiting time as the sign of a finished copy: no real limit.
- Advising operators to upload under another name and rename: rejected
  firmly by the user, a module must never be in two folders at once.
- Install and uninstall functions in each module: arbitrary code would get
  around MOD-08 (only own tables) and MOD-09 (repeatable); the user agreed
  the steps can live in the core. A hook can be added later without
  breaking modules.
- Cleaning up (dropping the module's tables) when a module is switched
  off: the user proposed it; dropped, because a failed update now switches
  a module off by itself and would then delete its data, and WordPress
  also keeps data on deactivation and deletes only on "Delete".
- The application running from a checked copy of its own instead of the
  copied folder: closes every gap, but is a large change to the core and
  doubles the storage; not before the first release, fits HOST-12.

## Known limits (accepted)

- While files are overwritten one by one, files that arrive before the
  manifest class run as new code until the version change is seen. Deleting
  the old folder first, as the operator guide says, has no such gap,
  because the missing folder is noticed at once.
- A changed folder with the same version number is noticed only by the
  module page.
- The failure mail arrives only when the mail settings work; the message
  on the module page is always there.

## New open question for the coordinating session

- Uninstalling a module: the user wants a module to be removable cleanly
  so that it can be installed afresh. Agreed direction: a separate
  "Deinstallieren" step with a confirmation that drops the module's
  tables, apart from switching off. Not decided: who may do it, what
  happens to the module's files and to backups, whether it is part of the
  first release. The user decided to treat it as a question of its own.

## Affects

- REQUIREMENTS: MOD-09 and MOD-11 (take-over without a click, held until
  complete), MOD-05 (failure of a take-over: switched off, faulty, mail),
  MOD-19 (the release archive carries the file list), a requirement for
  the version check on every request and for the mail.
- ARCHITECTURE "Core: kernel and module manager": version comparison in
  the kernel, held state, file list in the module format, take-over
  started by a request with the update notice, mail on failure; the
  DECISIONS entry "A changed folder of a switched-on module is taken over
  by a click" is replaced.
- `docs/operation/modules.md` ("Ein Modul ersetzen oder entfernen", "Die
  Modulseite") and the developer documentation of the module format and
  the release workflow of the example module.

## Technical notes (not discussed with the user, for planning)

- The check must run before the compiled container is used; the state
  file is read before the container is built, which is why the version
  is compared with `modules.json` and not with a container parameter (the
  user first thought of the Symfony DI container and then left the place
  open).
- A half-uploaded manifest file can be a parse error; the kernel has to
  treat it as "hold the module", not crash.
- Holding one module only would need a cache directory for the set
  without it; the user was offered, and did not object to, the simpler
  notice for the whole installation during the take-over.
- Name and format of the file list, and whether leftover files that the
  list does not name are reported, are open.
- Without `proc_open` the take-over runs in steps in a page today; a
  take-over started by an anonymous request needs a way through that.

## Changed afterwards (2026-12-21, coordinating session)

- The user dropped the file list of point 3 and any lock for an upload: a
  held module is taken over at once.
- Point 5 changed with it: a failed take-over leaves the module held and
  faulty and is tried again by itself as soon as the folder has changed;
  one mail per version.
- Point 4 changed: no notice while a module is taken over.
- The new open question (uninstalling) is answered: before the release,
  data and files (MOD-25).
