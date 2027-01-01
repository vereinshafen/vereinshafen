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
- Light and dark: both, as the device is set, changing with it while a page is
  open. The dark variant is Tabler's (`data-bs-theme`), the error page has both
  too. Styles of the core and of modules use the colour variables of Tabler,
  never fixed colour values.
- Layout: Tabler's layout with a menu on the left and a bar at the top. The
  menu carries the logo at its top. The bar shows the name of the application
  on the left (from layer 2 on: of the club); its right side is the place of
  the user menu (layer 2: e-mail address, change password, light/dark/as the
  device, log out) and stays empty until then. On a phone there is only the bar,
  with the button for the menu, which folds out over the page.
- The menu has at most one level below the top, indented and always open, on a
  phone too. The entry of the open page is highlighted.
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
