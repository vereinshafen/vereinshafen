# Draft of milestone 2: users, login, areas, roles and rights

Status: shown to the user on 2027-01-01, not approved. REQUIREMENTS.md, SPEC.md,
ARCHITECTURE.md and ROADMAP.md are changed once the user has answered; this file
is deleted then. Read in the source of Symfony 7.4, not tried: `IsGranted`,
`AuthenticatedVoter`, `LoginLinkHandler`, `ContextListener`, `PdoSessionHandler`.

## Pages

- `/setup` (public, closed once a user exists): name of the club, e-mail address
  and password of the administrator. `/login` leads here while there is no user.
- `/login`, `/password/forgotten` (public); `/login/link` checks the link of a mail.
- `/password` (every user): new password.
- User menu in the bar: change password, light/dark/as the device, log out.
- Menu "Benutzer" `/users`: list, create, page of one user (e-mail address, roles,
  invitation, lock, delete). Below it "Rollen" `/roles` and "Bereiche" `/areas`.
- `/` greets the user. `/settings` and `/settings/modules`: administrator only.

## Rights

- `User/Api/RightProviderInterface::rights(): list<Right>`; `Right(name, label,
  perArea = false)` in `User/Model/`. Names start with `app.` or the module id.
- `app.users` "Benutzer und Rollen verwalten", `app.areas` "Bereiche verwalten",
  both without area. One right for users and roles, because each of the two
  alone is enough to give oneself every right.
- One voter, `RightVoter`: the administrator holds every right; without a subject a
  right counts when granted everywhere, or, if it knows areas, in any area; with a
  subject (`BelongsToAreaInterface::getArea()`) when granted everywhere or there.
- `UserAreas::with(right): list<Area>` for lists and for the choices of a form.
- `MenuItem` gets the right of its page; entries without it are left out.

## Who may open a page

- Always `#[IsGranted]` of Symfony: `PUBLIC_ACCESS`, `ROLE_USER`, `ROLE_ADMIN` or a
  right; for a record `#[IsGranted('example.notes', subject: 'note')]`.
- `access_control` cannot close a page that says nothing and still let a module have
  public pages. One listener of about ten lines refuses a controller without
  `#[IsGranted]`. To be tried: Symfony's own redirect of a trailing slash.

## Tables

- `app_user` (email, password or null, locked, administrator, theme), `area` (name,
  archived), `role` (name, rights as JSON), `role_grant` (user, role, area or null =
  everywhere), `sessions` (of Symfony).

## Taken from Symfony Security

- `form_login`, `logout`, `login_throttling` (needs symfony/rate-limiter), password
  hasher, entity provider, `UserCheckerInterface` for locked users,
  `EquatableInterface` ends the open sessions of a locked user, `login_link` for
  invitation (7 days) and forgotten password (1 hour), signed with the password so it
  ends when the password changes, `PdoSessionHandler` with a lifetime of two hours.

## Phases, the work stops after each

- 05 Setup and login; every page says who may open it. module-example: its page says
  `ROLE_USER`, its tests log in.
- 06 Users: administration (administrator only so far), invitation, forgotten and
  own password, lock, light/dark.
- 07 Roles and rights, granted everywhere; menu by right. module-example: a right of
  its own on page, menu entry and dashboard block.
- 08 Areas: administration, granting for one area. module-example: a note belongs to
  an area, the list shows the areas of the user, a note is deleted (check of a record).

## Changes to the requirements

- ROLE-09: a page needs one right; finances have two (see, edit), as SEC-05 says.
- ROLE-10: the whole settings page, not only mail and modules.
- ROLE-06: "every right" is every right there is at the setup; later ones are ticked.
- IAM-07: the administrator is changed by nobody else, its e-mail address included.
- IAM-03, IAM-08, ROLE-05: no right of its own for locking; one right for users and roles.
- SEC-04 repeats IAM-01; the times move to IAM-01 and IAM-02, SEC-04 goes.
- UI-10 moves here from layer 3; UI-06 goes, UI-22 and the menu by right cover it.

## Open questions to the user

1. The link of a mail logs in and leads to the one page for a new password, which does
   not ask for the old one. Recommended: yes.
2. One right for users and roles together. Recommended: yes.
3. The listener that closes a page that says nothing. Recommended: yes.
4. New: setting `TRUSTED_HOSTS`, handed on to Symfony, against forged addresses in the
   links of mails. Recommended: yes.
5. New: card "Verein" in the settings to change the name of the club. Recommended: yes.
6. Dependabot security updates and alerts are switched off in the repository on GitHub;
   switch them on. Recommended: yes.
