<?php

namespace Vereinshafen\Core\Tests\Linter;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\InClassMethodNode;

/**
 * Every method of a class under Vereinshafen\Core\ (tests excluded): class, name, public, line of the name.
 *
 * @implements Collector<InClassMethodNode, array{string, string, bool, int}>
 */
final class MethodCollector implements Collector
{
    public function getNodeType(): string
    {
        return InClassMethodNode::class;
    }

    public function processNode(Node $node, Scope $scope): ?array
    {
        $class = $node->getClassReflection();
        if ($class->isAnonymous()) {
            return null;
        }
        $className = $class->getName();
        if (!str_starts_with($className, 'Vereinshafen\\Core\\') || str_starts_with($className, 'Vereinshafen\\Core\\Tests\\')) {
            return null;
        }
        $method = $node->getOriginalNode();

        return [$className, $method->name->toString(), $method->isPublic(), $method->name->getStartLine()];
    }
}
