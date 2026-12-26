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
use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\Log\BookingLog;
use Vereinshafen\Members\Member\MemberWriter;

/**
 * Per call inside a method of a checked class (see checked()): a write, a question to Actor, or a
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
        // BookingLog and MemberWriter write on behalf of their callers, which must ask who acts first (E221).
        BookingLog::class => ['record', 'recordReceipt'],
        MemberWriter::class => ['create', 'update'],
    ];

    /** Calls that ask who acts, by receiver type (E220). */
    public const array ASKS = [
        Actor::class => ['require', 'requireOwn', 'requireSystem', 'principal'],
        FinanceAccess::class => ['assertMayBook'],
    ];

    /** A class under Vereinshafen\Core\ (tests excluded) or one in a file under core-modules/<id>/src/ (E218). */
    public static function checked(string $className, string $file): bool
    {
        if (str_starts_with($className, 'Vereinshafen\\Core\\')) {
            return !str_starts_with($className, 'Vereinshafen\\Core\\Tests\\');
        }

        return preg_match('#(^|/)core-modules/[^/]+/src/#', str_replace('\\', '/', $file)) === 1;
    }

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
        if (!self::checked($className, $scope->getFile())) {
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
            foreach (self::ASKS as $type => $methods) {
                if (in_array($name, $methods, true) && (new ObjectType($type))->isSuperTypeOf($receiver)->yes()) {
                    return [$className, $method, 'actor', substr($type, (int) strrpos($type, '\\') + 1) . '::' . $name, $line];
                }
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
