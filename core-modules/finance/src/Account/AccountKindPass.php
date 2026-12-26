<?php

namespace Vereinshafen\Finance\Account;

use ReflectionClass;
use RuntimeException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/** Fails the container build for two kinds with one key or a key outside [a-z0-9_]{1,20}. */
final class AccountKindPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        $classes = [];
        foreach ($container->findTaggedServiceIds('finance.account_kind') as $id => $tags) {
            $class = $container->getDefinition($id)->getClass() ?? $id;
            if (!is_a($class, AccountKindInterface::class, true)) {
                throw new RuntimeException(sprintf('%s is tagged as an account kind but does not implement AccountKindInterface.', $class));
            }
            // key() is a fixed string, so the kind is read without its constructor.
            $key = (new ReflectionClass($class))->newInstanceWithoutConstructor()->key();
            if (preg_match('/^[a-z0-9_]{1,20}$/', $key) !== 1) {
                throw new RuntimeException(sprintf('The account kind %s has the key "%s"; it must be 1 to 20 lower-case letters, digits or "_".', $class, $key));
            }
            if (isset($classes[$key])) {
                throw new RuntimeException(sprintf('The account kinds %s and %s have the same key "%s".', $classes[$key], $class, $key));
            }
            $classes[$key] = $class;
        }
    }
}
