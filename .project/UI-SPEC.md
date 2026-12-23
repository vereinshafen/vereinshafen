# UI-SPEC: Vereinshafen

Binding rules for everything the user sees. Whoever builds user interface
follows them and invents nothing on top. What is missing here is added before
it is built.

## Foundation

- Component library or design system: Tabler 1.8 (Bootstrap 5 based) with
  Tabler Icons 3 (outline, inline SVG). Only Tabler's classes and the Twig
  components of the core are used; no utility CSS framework, no own CSS
  per module except for what Tabler lacks, and then in one file per
  module. The mail editor (Jodit) is the one further library, used
  only for formatted mail text.
- Reference: the agreed mockups in `.project/mockups/` (see the end of
  this file).

## Logo

- The logo is `.project/mockups/logo.svg`, approved by the user on
  2026-12-21: a white anchor under a roof with a small chimney in a
  circle of the primary colour. It replaces the anchor icon as the
  brand on the login page and in the menu and is the symbol of the
  browser tab (UI-06); the word mark beside it is "Vereinshafen".

## Colours

- Tabler's default palette through its CSS variables; nothing is written
  as a literal colour in a template, except in the skeleton of a mail,
  which mail programs can only style inline.
- Primary (accent, links, primary buttons): `#0f5e9c` (harbour blue)
- Success `#2fb344`, warning `#f59f00`, error `#d63939`, information
  `#4299e1` (Tabler defaults)
- Amounts: income in the success colour, expenses in the text colour with
  a minus sign, never colour alone.
- Light and dark mode: both, following the system setting.

## Typography

- Tabler's system font stack, no web font. Body 14 px, small print 12 px,
  page title 20 px, section title 16 px.
- Numbers in tables are right-aligned with tabular figures; amounts as
  `1.234,56 €`, dates as `31.12.2026`.

## Spacing and grid

- Base unit: 4 px, Bootstrap spacing steps 1 to 5 only.
- Maximum content width `container-xl` (1320 px); breakpoints of
  Bootstrap. Below `lg` the sidebar collapses behind a menu button.

## Building blocks

Every building block is a Twig component of the core, built once and
reused everywhere.

- `Core:Button`: variants primary, secondary, danger, link; with optional
  icon; states default, hover, focus, disabled, loading (spinner, no
  double submit). One primary button per page.
- `Core:Card`: titled box for a form or a section.
- `Core:PageHeader`: title, optional subtitle, actions on the right.
- `Core:DataList`: table with search field, filters, sortable headers,
  paging, empty state and optional export; below `md` each row becomes a
  stacked card, so nothing scrolls sideways. A list with a bulk action
  (FIN-21) shows it only to an account with the right of that action: a
  checkbox in front of every row and one in the table head for all rows
  of the page. As soon as a row is ticked, a bar between the filters and
  the table shows "<n> ausgewählt", the fields of the action and its
  button; when all rows of the page are ticked and the list has more
  hits, the bar offers "Alle <n> Treffer auswählen". Changing the page,
  the search, a filter or the order clears the selection. After the
  action the list is reloaded and the result is a flash message.
- `Core:FormRow`: label, field, help text, error text under the field.
- `Core:Badge`: status in a word with a colour (for example sent, failed,
  no receipt).
- `Core:Alert` and flash messages: success, warning, error, information;
  shown under the page header.
- `Core:ConfirmDialog`: modal for everything that deletes or cannot be
  undone (close a year, delete a member), naming what happens.
- `Core:EmptyState`: icon, one sentence, the action that fills the page.
- `Core:Money`, `Core:Date`: the only way amounts and dates are printed.
- `Core:FileUpload`: plain file field with a hint naming the accepted
  types.

## Views

- Frame: sidebar on the left with the menu in the sections "Verein"
  (dashboard and modules) and "System" (areas, roles, modules, mail,
  settings), top bar with the name of the club and the account menu.
  A module with more than one page has a submenu under its entry, as in
  the mockup: the further pages of the module, open while one of them is
  shown, the current one marked (UI-07).
- Login and setup: one centred card without the frame. The same card
  serves setting a password from an invitation, "Passwort vergessen",
  the confirmation of a new e-mail address, the installation in the
  browser with its steps, the update page and the maintenance page; a
  run in steps shows a progress bar and the current step in that card.
  The setup has two pages in that card: the club and the administrator,
  then "Erstes Mitglied" with a help text saying that the administrator
  is the account for emergencies and that the daily work is done as a
  member, the fields "Vorname", "Nachname", "E-Mail-Adresse",
  "Passwort", the button "Einrichtung abschließen" and the link
  "Überspringen" (OPS-10).
- Second factor (phases 37 and 38): the step after the password is the
  same centred card, with the field "Code", the link "Wiederherstellungscode
  verwenden" and, where keys are registered and usable, the button
  "Sicherheitsschlüssel verwenden". When the last second step passed
  in this browser was a key (a cookie that holds only that word) and
  the account still has keys, the browser's key dialog opens by itself
  when the page is shown; the code field stays usable behind it, and
  after a cancelled dialog nothing opens again by itself. Where the
  browser refuses a dialog without a click, the button is the way. The
  page "Zweiter Faktor" in the
  account menu lists "Authenticator-App" and "Sicherheitsschlüssel und
  Passkeys" with "Einrichten", "Hinzufügen", "Entfernen" (ConfirmDialog)
  and the number of recovery codes left with "Neue Codes erzeugen"; the
  recovery codes are shown once, with "Kopieren" and a note to keep them.
  The role form has the checkbox "Zweiter Faktor ist Pflicht"; the
  member's page has "Zweiten Faktor zurücksetzen" (ConfirmDialog).
  The forced set-up is the centred card without the menu, with
  "Abmelden". Setting up the first factor starts with the recovery
  codes and the checkbox "Ich habe die Codes gesichert" before the
  factor itself.
- Slots for modules outside the content (phase 32): the login card
  renders the slot `core.login` below its form, separated by a line;
  the frame and the login card render the slot `core.notice` above the
  page content, where flash messages show. Without a contribution
  neither leaves a trace. Setup, update, maintenance and restore use
  the same card and render neither slot.
- A member's detail page gets the cards "Rollen" (the grants with area,
  a form to grant one, a button to revoke) with the action "Einladung
  senden", and "Änderungen" (the change log as a plain table).
- "Meine Daten" is a form page whose read-only values stand in a card
  above the form. A role form has, when it holds the right to grant
  roles, the choice "alle Rollen" or a list of roles to tick.
- System settings, backup and background work are form pages of cards;
  the address for background work is shown with a copy button.
- The menu shows an entry only with its right; a member without further
  rights sees "Übersicht", "Meine Daten", "Passwort ändern" and
  "Abmelden".
- List page: page header with the primary action "new", below it one
  `Core:DataList`. A page header holds only actions on what the page
  shows, never links to other pages of the module (UI-07). Form and
  detail pages show above the title a link back to the page they belong
  to, with an arrow and the name of that page (UI-10).
- Form page: page header, one or more cards, buttons "Speichern" and
  "Abbrechen" at the bottom left; errors at the field. A date field
  offers a calendar to pick the day and takes a typed `31.12.2026`
  (UI-08).
- Detail page: page header with actions, cards for the sections, slots of
  extensions as further cards below.
- Booking split, import preview and mass mail recipients are Live
  Components that update in place.
- Bookings list: the bulk action "Mehrere ändern" (right
  `finance.book` in at least one area) has the selects "Kategorie" and
  "Bereich", each starting with "unverändert", the area select offering
  only areas the account may book in, and the button "Übernehmen",
  disabled while both are unchanged. The result: a success message
  "<n> Buchungen geändert." and, when bookings were left out, a warning
  "<m> nicht geändert:" with the count per reason ("aufgeteilt",
  "Umbuchung", "abgeschlossenes Jahr", "kein Recht im Bereich").
- Statement: selection of period and areas on top, then one table per
  group with sums; every number is a link to its bookings.
- "Jahresabschluss": one card with a table of years (missing categories and
  receipts, state) and a button per open year, with a confirmation.
- Module page (System > Module): the list of modules as above; above it
  a card "Modul hochladen" with `Core:FileUpload` for one ZIP and a
  button (phase 25). A faulty module shows its message in its row. A
  switched-off module has the action "Deinstallieren", which asks on a
  page of its own, naming what is deleted (tables, settings and granted
  rights, the folder), with a red button and "Abbrechen". There is no
  button "Übernehmen".
- Everything else (module list, roles, areas, mail outbox with failed
  mails, change log of a booking) is a list, form or detail page as
  above; no view has a layout of its own.
- Formatted mail text (mail template, head and foot of the frame, mass
  mail): the field is an editor with a toolbar (bold, italic, heading,
  list, link, alignment, colour, "Platzhalter" as a menu of the
  placeholders of this text, and a switch to the HTML source and back).
  Below the form a card "Vorschau" shows the finished mail in its frame
  and follows the form after "Vorschau aktualisieren"; a card "Testmail"
  holds the field "Empfänger" (filled in with the own address) and the
  button "Testmail senden", which sends what stands in the form and
  leaves the form as it is. The frame is a page "Rahmen" in the submenu
  of System > E-Mail with the logo upload ("Logo", with "Logo
  entfernen"), "Kopf" and "Fuß". A text that is not valid and an unknown
  or broken placeholder are named at the field; after saving the field
  shows the cleaned text, and a help text below it says what is not
  allowed. A logo chosen but not saved yet does not show in the preview
  or the test mail.
- Dashboard ("Übersicht"), as in the mockup: a greeting line under the
  title ("Moin <display name of the account>, das steht im <club name> an."), then a row
  of cards that modules contribute through the slot `core.dashboard`,
  each with an icon, a headline with the number, one line of text and a
  link in the footer (bookings without category, bookings without
  receipt, members); below it the larger boxes of the slot
  `core.dashboard.boxes`: the table "Kontostände" (account, kind, area,
  last import, balance, and the sum of all accounts; the column of the
  last import shows "–" for an account without one) and beside it
  "Letzte Serienmails" (subject, date, recipients, a badge "Gesendet" or
  "<n> fehlgeschlagen", link "Serienmail schreiben"). A hint inside a
  card that needs attention (members lacking a required value) is a link
  of its own. Without any contribution the dashboard shows an empty
  state. From phase 29 cards and boxes are dashboard widgets and no
  slot contributions (UI-09): every account adds widgets from a
  selection of all that modules bring and its rights allow, removes them
  and reorders them on the dashboard itself; the control for it is always
  there, and with everything removed the empty state says so and leads
  to it. Without an arrangement the default sets of the modules show. The last import (date, account, number of
  new bookings, link to a new import) stands on the bookings page
  (IMP-13).
- Member list: a warning banner above the list when members who have not
  left lack a value
  for a required custom field ("<n> Mitgliedern fehlt ein Pflichtwert",
  with a link that filters the list to them), and a warning badge at
  each of these members.

## Behaviour

- Navigation and form submissions go through Turbo; a full reload never
  happens inside the application. Search and filters react while typing
  with a delay of 300 ms.
- Loading: the button that started it shows the spinner; a list dims
  while it reloads. Empty states use `Core:EmptyState`. Errors of a form
  stand at the field; an unexpected error shows the error page of the
  frame with a way back.
- Keyboard and accessibility: every action reachable by keyboard, visible
  focus, labels on all fields, icons never without text or `aria-label`,
  contrast of Tabler's defaults kept.
- Phone: every page usable at 360 px width without scrolling sideways
  (UI-02).

## Language of the interface

- German, informal address ("du"), short and factual; buttons are verbs
  ("Speichern", "Importieren"). Technical terms of club finances in their
  German form (Einnahmen-Überschuss-Rechnung, Buchung, Beleg, Bereich).

## Agreed mockups

The user agreed the look of the mockups in `.project/mockups/` on
2026-12-19; they are the reference for layout and markup of the frame,
lists, forms, the booking, the import preview, the statement, mass mail
and the module list. Where they differ from the rules above, these
points hold:

- The frame uses Tabler's combined layout (`data-bs-navbar-position=
  "combined"` on `<html>`); below `lg` the top bar is hidden and brand,
  theme toggle and account menu sit in the bar of the sidebar.
- Dark mode is set with `data-bs-theme` by a small script of the core
  that follows the system setting.
- Own CSS of the core beyond Tabler: the primary colour variables and one
  class for tabular figures.
- `Core:DataList` below `md` uses Tabler's stacked rows and offers a
  select for the sort order, because the table head is hidden there; a
  list with a bulk action shows the checkbox "Alle auf dieser Seite"
  beside that select, and each stacked row carries its checkbox.
- In the statement every number is a link; income stays in the success
  colour, expenses take the link colour with a minus sign.
- `Core:FileUpload` is the plain file input with a hint; no drag and drop.
