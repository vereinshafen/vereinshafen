<?php

namespace Vereinshafen\Core\Tests\Linter;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder as DbalQueryBuilder;
use Doctrine\ORM\AbstractQuery;
use Doctrine\Persistence\ObjectManager;
use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Type\ObjectType;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\File\FileStorage;
use Vereinshafen\Core\Module\ModuleStateFile;
use Vereinshafen\Core\Settings\Settings;

/**
 * Per call inside a method of a class under Vereinshafen\Core\ (tests excluded): a write, a question to Actor, or a
 * call of a method of the same class ($this->x(), self::x(), static::x()).
 *
 * @implements Collector<CallLike, array{string, string, string, string, int}>
 */
final class WriteCallCollector implements Collector
{
    /** Writes, by receiver type and method. */
    public const array WRITES = [
        ObjectManager::class => ['persist', 'remove', 'flush'],
        Connection::class => ['executeStatement', 'insert', 'update', 'delete'],
        AbstractQuery::class => ['execute'],
        DbalQueryBuilder::class => ['executeStatement'],
        // The unchecked writing helpers, each with its reason:
        // Settings::set: the typed stores above it ask who acts.
        Settings::class => ['set'],
        // FileStorage store/delete: the file storage stays without a check (ARCHITECTURE.md "Overview").
        FileStorage::class => ['store', 'delete'],
        // ModuleStateFile::write: listed so that ModuleManager and the other writers of the module state are seen.
        ModuleStateFile::class => ['write'],
    ];

    public const array ACTOR = ['require', 'requireOwn', 'requireSystem', 'principal'];

    public function getNodeType(): string
    {
        return CallLike::class;
    }

    public function processNode(Node $node, Scope $scope): ?array
    {
        $class = $scope->getClassReflection();
        $function = $scope->getFunction();
        if ($class === null || $class->isAnonymous() || $function === null) {
            return null;
        }
        $className = $class->getName();
        if (!str_starts_with($className, 'Vereinshafen\\Core\\') || str_starts_with($className, 'Vereinshafen\\Core\\Tests\\')) {
            return null;
        }
        $method = $function->getName();
        $line = $node->getStartLine();

        if (($node instanceof MethodCall || $node instanceof NullsafeMethodCall) && $node->name instanceof Identifier) {
            $name = $node->name->toString();
            if ($node->var instanceof Variable && $node->var->name === 'this') {
                return [$className, $method, 'call', $name, $line];
            }
            $receiver = $scope->getType($node->var);
            if (in_array($name, self::ACTOR, true) && (new ObjectType(Actor::class))->isSuperTypeOf($receiver)->yes()) {
                return [$className, $method, 'actor', 'Actor::' . $name, $line];
            }
            foreach (self::WRITES as $type => $methods) {
                if (in_array($name, $methods, true) && (new ObjectType($type))->isSuperTypeOf($receiver)->yes()) {
                    $short = substr($type, (int) strrpos($type, '\\') + 1);

                    return [$className, $method, 'write', $short . '::' . $name, $line];
                }
            }

            return null;
        }
        if ($node instanceof StaticCall && $node->class instanceof Name && $node->name instanceof Identifier
            && in_array(strtolower($node->class->toString()), ['self', 'static'], true)) {
            return [$className, $method, 'call', $node->name->toString(), $line];
        }

        return null;
    }
}
