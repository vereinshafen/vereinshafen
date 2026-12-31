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
  assets/
    controllers/example/
  migrations/Version20270104101500_CreateNote.php
  src/
    ExampleModule.php
    ExampleMenu.php
    Controller/NoteController.php
    Entity/Note.php
  templates/note/list.html.twig
  translations/example.de.yaml
```

```json
{
    "name": "vereinshafen/module-example",
    "type": "vereinshafen-module",
    "version": "0.1.0",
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
    #[Route('/example/notes', name: 'example_notes')]
    public function list(EntityManagerInterface $entityManager): Response
    {
        $notes = $entityManager->getRepository(Note::class)->findAll();

        return $this->render('@ExampleModule/note/list.html.twig', ['notes' => $notes]);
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
        return [
            new MenuItem(
                label: new TranslatableMessage('menu.notes', domain: 'example'),
                route: 'example_notes'
            )
        ];
    }
}
```
