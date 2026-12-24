<?php

namespace Vereinshafen\Core\Validation;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/** Replaces the setTranslator argument of 'validator.builder' with QuietValidatorTranslator. */
final class QuietValidatorTranslatorPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('validator.builder')) {
            return;
        }
        $container->setDefinition(QuietValidatorTranslator::class, new Definition(QuietValidatorTranslator::class, [new Reference('translator'), new Reference('translator.default')]));
        $builder = $container->getDefinition('validator.builder');
        $calls = $builder->getMethodCalls();
        foreach ($calls as $i => [$method]) {
            if ($method === 'setTranslator') {
                $calls[$i] = ['setTranslator', [new Reference(QuietValidatorTranslator::class)]];
            }
        }
        $builder->setMethodCalls($calls);
    }
}
