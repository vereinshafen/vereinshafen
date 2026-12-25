<?php

namespace Vereinshafen\Core\Security;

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
            if ($class === null || !class_exists($class)) {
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
