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
  address (the administrator: "Administrator"), "Passwort ändern", light/dark/as the device, "Abmelden". On a phone there is only the bar,
  with the button for the menu, which folds out over the page.
- The menu has at most one level below the top, indented. All of this holds for
  every entry alike, those of modules included, and on a phone too:
  - A submenu is folded in. Only the one of the area the open page lies in is
    unfolded when the page loads: on the page of the entry itself and on those
    under it. The state is not remembered.
  - An entry with a submenu has an arrow on its right, a button of its own: the
    text opens the page, the arrow only folds the submenu out or in (collapse of
    Bootstrap) and shows whether it is open. The button works with the keyboard
    and has a label for screen readers that names the entry.
  - The entry of the open page has a light blue tinted surface with round corners
    and blue text (`bg-primary-lt`), no line below it. When it stands in a
    submenu, only it is tinted and the entry above it is bold.
- Settings have one place: a page with one card per subject, each with its own
  form and save button. A subject with many settings gets a page of its own under
  "Einstellungen" in the menu.
- The title of a page stands in the content as `h1` above the cards, not in the
  bar. The content is one column of cards.
- Something that is on or off and takes effect at once is a switch of Tabler
  (`form-check form-switch`): a checkbox with `role="switch"`,
  `autocomplete="off"` and a label for screen readers that names the thing. It
  sends its form when changed. What cannot be switched is locked, and the reason
  stands beside it as text.
- Messages after an action stand at the top of the page. A refused form says so
  in one sentence at the top and shows each error at its field.
- Buttons: one primary button per form, others plain, deleting in red.
- Every page works at phone width without scrolling sideways and with the
  keyboard.
- Language: German, plain, addressing the user with "du".
- Setup, login, forgotten and new password are one narrow card with the logo above it,
  without menu and bar.
- Order of the menu and of the settings cards: by priority, the largest number first, with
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

  | Settings card | Priority |
  |---------------|----------|
  | Verein | 1000 |
  | Mail | 900 |
  | a module that names none | 0 |
- Menu: "Benutzer" with "Rollen" and "Bereiche" under it. The page of a user has one card
  per subject: e-mail address, roles, invitation, lock and delete.
- The error page has a sentence of its own for 403, "Für diese Seite fehlt dir das Recht.",
  beside those for 404 and for everything else.
- Deleting asks first in a dialog of Tabler that says what goes with it.
- The role form lists the rights as checkboxes; the hint of a right stands below it, and
  from phase 08 on a right without area says "gilt nur überall".
