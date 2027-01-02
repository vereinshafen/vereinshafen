# UI-SPEC: Vereinshafen

Binding rules for everything the user sees.

- Foundation: Tabler 1.8 with its own components, spacing and typography. No
  components of our own where Tabler has one. Markup of Tabler that recurs may
  become a Twig component when it brings no look of its own; a component comes
  into being only when the same markup is there several times.
- `Core:Card` is such a component: frame, title as `h2` and space below; its
  content is free. Every card of the core uses it, modules may.
- Colour: the harbour blue of the logo, `#0f5e9c`, as primary colour. In
  the dark a lighter shade of it, with a contrast of at least 4.5:1 for links
  on the background and for the text on buttons.
- Light and dark: both, as the device is set unless the user chose one, changing with it while a page is
  open. The dark variant is Tabler's (`data-bs-theme`), the error page has both
  too. Styles of the core and of modules use the colour variables of Tabler,
  never fixed colour values.
- Layout: Tabler's layout with a menu on the left and a bar at the top. The
  menu carries the logo at its top. The bar shows the name of the application
  on the left (from milestone 2 on: of the club), on its right the user menu: e-mail
  address (the administrator: "Administrator"), "Passwort ändern", then between dividing lines the group "Darstellung" with "Hell", "Dunkel" and "Automatisch" (tooltip "Folgt der Einstellung deines Geräts"), each with an icon and the current one with a tick, then "Abmelden". On a phone there is only the bar,
  with the button for the menu, which folds out over the page.
- The menu has at most one level below the top, indented. All of this holds for
  every entry alike, those of modules included, and on a phone too:
  - An entry either opens a page or folds a submenu out and in, never both. One with a
    submenu is a button over the whole row with an arrow at its right (collapse of
    Bootstrap) that works with the keyboard and tells a screen reader whether it is open.
  - A submenu is folded in unless the open page lies in it. The state is not remembered.
  - An entry with a submenu has no right of its own and shows only when at least one
    entry under it does.
  - The entry of the open page has a light blue tinted surface with round corners
    and blue text (`bg-primary-lt`), no line below it. When it stands in a
    submenu, only it is tinted and the entry above it is bold. It stays so on the pages below it,
    such as that of a single role (UI-22).
- Settings have one place, the entry "Einstellungen" with a submenu. "Allgemein" is a page
  with one card per subject, each with its own form and save button. A subject with many
  settings gets a page of its own beside it.
- The title of a page stands in the content as `h1` above the cards, not in the
  bar. It comes from the component `Core:PageTitle`. Every page below a list has a link above it, an arrow
  to the left and the name of the list, which always leads to the list; a page in the menu has none and is called like its menu entry. The content is one column of cards.
- Something that is on or off and takes effect at once is a switch of Tabler
  (`form-check form-switch`): a checkbox with `role="switch"`,
  `autocomplete="off"` and a label for screen readers that names the thing. It
  sends its form when changed. What cannot be switched is locked, and the reason
  stands beside it as text.
- On/off as one field of a form with a save button ("Archiviert") is the same switch, but takes effect
  with the saving and does not send the form.
- Messages after an action stand at the top of the page. A refused form says so once above
  its own fields, not at the top of the page, and shows each error at its field: "Das hat
  nicht geklappt. Bitte prüfe die markierten Felder." A message on a combination of fields stands in
  the box itself instead of that sentence, and no field is marked. This comes from one form theme on top of
  Symfony's for Bootstrap 5, for the forms of modules too.
- A new password is entered twice, the current one once.
- Buttons: one primary button per form, others plain, deleting in red.
- Every page works at phone width without scrolling sideways and with the
  keyboard.
- Language: German, plain, addressing the user with "du".
- The menu on the left is 14rem wide (`--tblr-sidebar-width`); no entry wraps or is cut off.
- The grants on the page of a user stand in a table with headings; "Rolle", "Bereich" and "Hinzufügen" stand in
  one line on a wide screen and below each other on a phone (the grid of Tabler, no CSS of our own).
- An archived area carries the badge "archiviert" wherever it is named beside others. A locked user carries the
  badge "gesperrt" beside the name in the same way.
- Setup, login, forgotten and new password are one narrow card with the logo above it,
  without menu and bar.
- Order of the menu, of the settings cards and of the groups of rights: by priority, the largest number first, with
  wide gaps so that modules fit in between. Without a number a module has 0.

  | Menu entry | Priority |
  |------------|----------|
  | Dashboard | 1000 |
  | Members (layer 5) | 800 |
  | Finances (layer 6) | 700 |
  | Mass mail (layer 7) | 600 |
  | a module that names none | 0 |
  | Benutzer (phase 06) | -900 |
  | Einstellungen | -1000 |

  | Under Einstellungen | Priority |
  |---------------------|----------|
  | Allgemein | 1000 |
  | Rollen (phase 07) | 900 |
  | Bereiche (phase 08) | 800 |
  | Module | 700 |
  | System-Log (layer 3) | 600 |
  | a module that names none | 0 |

  | Settings card | Priority |
  |---------------|----------|
  | Verein | 1000 |
  | a module that names none | 0 |

  | Group of rights in the role form | Priority |
  |----------------------------------|----------|
  | Members (layer 5) | 800 |
  | Finances (layer 6) | 700 |
  | Mass mail (layer 7) | 600 |
  | a module that names none | 0 |
  | Verwaltung: "Benutzer und Rollen verwalten", "Bereiche verwalten" (phase 08), "Einstellungen und Module verwalten" | -900, -950, -1000 |
- "Benutzer" is a plain entry of the menu until the members come (layer 5). The page of a user
  has one card per subject: e-mail address, roles, invitation, lock and delete. The administrator
  has no such page and stands in the list without a link.
- The error page has a sentence of its own for 403, "Für diese Seite fehlt dir das Recht.",
  beside those for 404 and for everything else.
- Deleting asks first in a dialog of Tabler that says what goes with it, through one component of the core,
  which brings "Das lässt sich nicht rückgängig machen." after the question and the buttons "Abbrechen" and "Löschen".
- Tables are all built alike: the table lies directly in the card and reaches its edge, with
  `table table-vcenter card-table`; a form below it stands in a `card-body` of its own. Lists get a component of their own in layer 3.
- The space below the button of a form is the padding of the card, set once in the form theme.
- The role form lists the rights as checkboxes, one field per group with the heading as its label,
  without search, folding or "select all"; the hint of a right stands below it, and
  a right without area says "Wirkt nur mit dem Bereich „Überall“.", in a line of its own below a hint it has already. Both belong to the checkbox for screen readers.
