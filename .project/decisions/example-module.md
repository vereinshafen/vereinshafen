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
  config/services.yaml
  migrations/Version20270101120000_CreateNote.php
  src/
    ExampleModule.php
    ExampleMenu.php
    ExampleDashboardSlot.php
    ExampleCard.php
    NoteMailer.php
    Command/ListNotesCommand.php
    Controller/NoteController.php
    Entity/Note.php
    EventListener/HeaderListener.php
    Form/NoteType.php
    Form/NoticeType.php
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

```yaml
# config/services.yaml
services:
    _defaults:
        autowire: true
        autoconfigure: true

    Vereinshafen\Example\:
        resource: '../src/'
        exclude: '../src/ExampleModule.php'
```

```php
final class ExampleModule extends AbstractBundle
{
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import('../config/services.yaml');
    }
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
        private readonly NoteMailer $mailer
    ) {
    }

    #[Route('/example/notes', name: 'example_notes', methods: ['GET', 'POST'])]
    public function notes(Request $request): Response
    {
        $form = $this->createForm(NoteType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            // saves the note, has it mailed, sets the messages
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

## Draft of 2027-01-01, waiting for the user's approval

Nothing of it is built before the user agrees. The examples above were tried
in a throwaway folder against an unchanged copy of the core (`a9f3a3b`).

The user's order: every extension point once and as simply as possible (page
with a table of its own, menu entry, block on the dashboard, settings card,
scheduled task, event, command, form with a message of its own, mail); no page
under the settings; no release; what is awkward in the module is a hint that the
core should become simpler and is reported, not worked around.

Requirements of the module:

- NOTE-01 The page "Notizen" in the menu lists the notes, newest first, and adds one [unit]
- NOTE-02 An empty note is refused with a message of the module at the field [unit]
- NOTE-03 The dashboard shows how many notes there are [unit]
- NOTE-04 The card "Notizen" in the settings takes an address; each new note is mailed to it, without an address nothing is sent; a mail that fails leaves the note saved and says so [unit]
- NOTE-05 Notes older than a year are deleted every night [unit]
- NOTE-06 The command `example:notes` lists the notes [unit]
- NOTE-07 A listener adds the header `X-Example` to every answer [unit]
- DEV-01 Linter and tests run in the module's own repository against the unchanged application, with the style rules of the core [none]
- DEV-02 CI packs the ZIP that the module page takes; a version tag would publish it, and none is set [none]

Proposed: no Stimulus controller, because the user's list does not name one.

Proposed for the core, before the module is built (1, 2 and 3 tried out in the copy):

1. The kernel loads the classes of an enabled module as services. Then
   `config/services.yaml` and `loadExtension()` go from every module, and a
   class that is silently missing is no longer possible.
2. `Kernel::$modulesDirectory` gets the folder `modules/` as its default. Without
   it no test of a module starts: `KernelTestCase` passes two values only.
3. PHPStan gets the entity manager (`objectManagerLoader`); otherwise it
   reports every generated id of an entity.
4. `Settings::set()` takes null and then deletes the value; otherwise an emptied
   field of a card needs `?? ''` on saving and on reading.
5. The handbook names `{% trans_default_domain 'example' %}` instead of the
   domain at every text of a template.
