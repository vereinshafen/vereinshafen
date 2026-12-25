<?php

namespace Vereinshafen\Core\Security;

use Error;
use ReflectionClass;
use RuntimeException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Login accounts come only from the core and the core modules (SEC-17): a provider whose class file lies elsewhere
 * is refused in the trial of a module set and loses its tag in a normal start.
 */
final readonly class ForeignAccountProviderPass implements CompilerPassInterface
{
    private const string TAG = 'vereinshafen.account_provider';

    /**
     * @param list<string> $folders the folders whose classes may be providers: src/ and the delivered modules
     * @param bool         $trial   a candidate module set is tried
     */
    public function __construct(private array $folders, private bool $trial)
    {
    }

    public function process(ContainerBuilder $container): void
    {
        foreach ($container->getDefinitions() as $definition) {
            $class = $definition->getClass();
            if ($class === null || !$this->loadable($class)) {
                continue;
            }
            if (!$definition->hasTag(self::TAG) && !is_a($class, AccountProviderInterface::class, true)) {
                continue;
            }
            $file = (string) (new ReflectionClass($class))->getFileName();
            if ($this->isOwn($file)) {
                continue;
            }
            if ($this->trial) {
                throw new RuntimeException(sprintf('The module brings login accounts (%s); only the core and the core modules may bring an AccountProviderInterface.', $class));
            }
            $definition->clearTag(self::TAG);
        }
    }

    /**
     * A `--no-dev` install leaves out packages such as nikic/php-parser, so a dev-only service may extend or implement
     * something missing; class_exists() then throws an Error instead of returning false. Such a class is skipped.
     *
     * @phpstan-assert-if-true class-string $class
     */
    private function loadable(string $class): bool
    {
        try {
            return class_exists($class);
        } catch (Error) {
            return false;
        }
    }

    private function isOwn(string $file): bool
    {
        $file = realpath($file);
        foreach ($this->folders as $folder) {
            $folder = realpath($folder);
            if ($file !== false && $folder !== false && str_starts_with($file, $folder . DIRECTORY_SEPARATOR)) {
                return true;
            }
        }

        return false;
    }
}
