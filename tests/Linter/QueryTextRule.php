<?php

namespace Vereinshafen\Core\Tests\Linter;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder as DbalQueryBuilder;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\NativeQuery;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder as OrmQueryBuilder;
use PDO;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;

/**
 * The build rule of SEC-15: the text of a query is fixed text and every value is a parameter. A call that hands
 * a query method of Doctrine or PDO text that is not a literal string (a variable glued in, a computed name) is
 * reported with vereinshafen.queryText. An accepted place carries an ignore comment naming this identifier, with its reason in parentheses.
 * Not seen: text inside expression objects (`expr()->eq(...)`), a false `literal-string` annotation, modules from outside.
 *
 * @implements Rule<MethodCall>
 */
final class QueryTextRule implements Rule
{
    public const string IDENTIFIER = 'vereinshafen.queryText';

    private const string ALL = 'all';

    /** Arguments that are query text, by receiver and method: argument numbers, or ALL; 'k' before a number: the keys of that array. */
    private const array CHECKED = [
        Connection::class => [
            'executeQuery' => [0], 'executeStatement' => [0], 'executeCacheQuery' => [0], 'prepare' => [0],
            'fetchAssociative' => [0], 'fetchNumeric' => [0], 'fetchOne' => [0], 'fetchAllNumeric' => [0],
            'fetchAllAssociative' => [0], 'fetchAllKeyValue' => [0], 'fetchAllAssociativeIndexed' => [0],
            'fetchFirstColumn' => [0], 'iterateNumeric' => [0], 'iterateAssociative' => [0],
            'iterateKeyValue' => [0], 'iterateAssociativeIndexed' => [0], 'iterateColumn' => [0],
            'insert' => [0, 'k1'], 'update' => [0, 'k1', 'k2'], 'delete' => [0, 'k1'],
        ],
        EntityManagerInterface::class => ['createQuery' => [0], 'createNativeQuery' => [0]],
        Query::class => ['setDQL' => [0]],
        NativeQuery::class => ['setSQL' => [0]],
        PDO::class => ['query' => [0], 'exec' => [0], 'prepare' => [0]],
        AbstractMigration::class => ['addSql' => [0]],
        OrmQueryBuilder::class => self::BUILDER,
        DbalQueryBuilder::class => self::BUILDER,
    ];

    private const array BUILDER = [
        'select' => self::ALL, 'addSelect' => self::ALL, 'distinct' => [], 'from' => self::ALL, 'update' => self::ALL,
        'delete' => self::ALL, 'insert' => self::ALL, 'join' => self::ALL, 'innerJoin' => self::ALL,
        'leftJoin' => self::ALL, 'rightJoin' => self::ALL, 'where' => self::ALL, 'andWhere' => self::ALL,
        'orWhere' => self::ALL, 'groupBy' => self::ALL, 'addGroupBy' => self::ALL, 'having' => self::ALL,
        'andHaving' => self::ALL, 'orHaving' => self::ALL, 'orderBy' => self::ALL, 'addOrderBy' => self::ALL,
        'set' => self::ALL, 'values' => self::ALL, 'setValue' => self::ALL, 'indexBy' => self::ALL,
    ];

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->name instanceof Identifier || preg_match('~/(tests|e2e)/~', $scope->getFile()) === 1) {
            return [];
        }
        $method = $node->name->toString();
        $receiver = $scope->getType($node->var);
        foreach (self::CHECKED as $class => $methods) {
            if (!isset($methods[$method]) || !(new ObjectType($class))->isSuperTypeOf($receiver)->yes()) {
                continue;
            }
            $positions = $methods[$method];
            foreach ($node->getArgs() as $index => $arg) {
                $all = $positions === self::ALL;
                $keys = !$all && in_array('k' . $index, $positions, true);
                if (!$keys && !$all && !in_array($index, $positions, true)) {
                    continue;
                }
                $type = $scope->getType($arg->value);
                if (!($keys ? $this->keysAreFixed($type) : $this->isFixed($type))) {
                    return [
                        RuleErrorBuilder::message(sprintf(
                            'Argument %d of %s::%s() is not fixed text: a value is glued into the query text; pass it as a parameter.',
                            $index + 1,
                            $class,
                            $method
                        ))->identifier(self::IDENTIFIER)->line($arg->getStartLine())->build(),
                    ];
                }
            }
        }

        return [];
    }

    private function keysAreFixed(Type $type): bool
    {
        return $type->isArray()->yes() ? $type->getIterableKeyType()->isLiteralString()->yes() || $type->getIterableKeyType()->isInteger()->yes() : false;
    }

    private function isFixed(Type $type): bool
    {
        if ($type instanceof UnionType) {
            foreach ($type->getTypes() as $inner) {
                if (!$this->isFixed($inner)) {
                    return false;
                }
            }

            return true;
        }
        if ($type->isLiteralString()->yes() || $type->isNull()->yes() || $type->isBoolean()->yes()
            || $type->isInteger()->yes() || $type->isFloat()->yes() || $type->isObject()->yes()) {
            return true;
        }

        return $type->isArray()->yes() && $this->isFixed($type->getIterableValueType());
    }
}
