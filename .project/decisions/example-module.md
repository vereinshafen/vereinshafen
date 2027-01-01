# The example module, a project of its own

`module-example` lies beside this project in the workspace, in the repository
`vereinshafen/module-example`, under AGPL-3.0. It is set up in milestone 1
once phase 04 of the core is built, and grows with every layer. Its first
requirements move into its own REQUIREMENTS.md then:

- The module shows every extension point of the core once [unit]
- The module is tested in its own repository against the unchanged
  application; its CI is the proof [none]
- A version tag in the repository produces the ZIP that is uploaded or
  unpacked into the modules directory. A run started by hand, without a tag
  and without a release, is the proof [none]

## The shape of a module

Agreed with the user on 2026-12-31.

```
module-example/
  composer.json
  migrations/Version20270101120000_CreateNote.php
  src/
    ExampleModule.php
    ExampleMenu.php
    ExampleDashboardSlot.php
    ExampleCard.php
    Command/ListNotesCommand.php
    Controller/NoteController.php
    Entity/Note.php
    EventListener/HeaderListener.php
    Form/NoteType.php
    Form/SettingsType.php
    Task/NoteCleanupTask.php
  templates/dashboard.html.twig
  templates/note/index.html.twig
  translations/example.de.yaml
  translations/validators.de.yaml
```

```json
{
    "name": "vereinshafen/module-example",
    "type": "vereinshafen-module",
    "version": "0.1.0",
    "description": "Notizen, als Vorlage für eigene Module",
    "license": "AGPL-3.0-only",
    "require": { "vereinshafen/vereinshafen": "^0.1" },
    "autoload": { "psr-4": { "Vereinshafen\\Example\\": "src/" } },
    "extra": {
        "vereinshafen": {
            "id": "example",
            "bundle": "Vereinshafen\\Example\\ExampleModule"
        }
    }
}
```

```php
final class ExampleModule extends AbstractBundle
{
}
```

Agreed with the user on 2026-12-31 (phase 01): `migrations/` uses the
namespace `Vereinshafen\Example\Migrations` (the PSR-4 prefix plus
`Migrations`), `assets/` is served as `modules/example/`, and its Stimulus
controllers lie in `assets/controllers/example/` and are named
`example--<name>`. The kernel registers all of it; the module writes no
configuration for it.

Symfony names the Twig namespace after the bundle class, here `@ExampleModule`
(only the ending "Bundle" would be cut off).

```php
final class NoteController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        private readonly Settings $settings,
        private readonly Mailer $mailer,
        private readonly TranslatorInterface $translator
    ) {
    }

    #[Route('/example/notes', name: 'example_notes', methods: ['GET', 'POST'])]
    public function notes(Request $request): Response
    {
        $form = $this->createForm(NoteType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            // saves the note, mails it to the address of the settings, sets the messages
            return $this->redirectToRoute('example_notes');
        }

        return $this->render('@ExampleModule/note/index.html.twig', [
            'form' => $form,
            'notes' => $this->entityManager->getRepository(Note::class)->findBy([], ['createdAt' => 'DESC'])
        ]);
    }
}
```

The menu entry names the translation file of the module (`example.de.yaml`) with
the ordinary `TranslatableMessage` of Symfony.

```php
final class ExampleMenu implements MenuProviderInterface
{
    public function menuItems(): array
    {
        return [new MenuItem(new TranslatableMessage('menu.notes', domain: 'example'), 'example_notes')];
    }
}
```

## Approved by the user on 2027-01-01

The user's order: every extension point once and as simply as possible (page
with a table of its own, menu entry, block on the dashboard, settings card,
scheduled task, event, command, form with a message of its own, mail); no page
under the settings; no release; what is awkward in the module is a hint that the
core should become simpler and is reported, not worked around.

The requirements are in the REQUIREMENTS.md of `module-example`, whose documents
hold what applies from now on.

- No Stimulus controller: the user's list does not name one.
- No class of its own for the mail: the controller reads the address and calls
  `Mailer::send()`.
- Linter and tests run against the branch `wcc/milestone-1` of the core, because
  `main` has no code yet. The name stands in one place, `scripts/ci` of
  `module-example`; it changes to the released version after the first release.
- The core became simpler before the module was built: it loads the classes of a
  module itself, has the modules folder as default, shows PHPStan the entities, and
  `Settings::set()` takes null.
