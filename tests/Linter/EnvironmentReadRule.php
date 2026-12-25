<?php

namespace Vereinshafen\Core\Tests\Linter;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Vereinshafen\Core\Environment\Setting;

/**
 * The build rule of SEC-18: a setting is read through Setting, never from the environment directly. A keyed read
 * of $_SERVER or $_ENV (also isset, ??, empty, ??=) and getenv() with an argument is reported with
 * vereinshafen.environmentRead. An accepted place carries an ignore comment naming this identifier, with its
 * reason in parentheses; one ignore removes one error, a line with two reads needs it twice.
 * Not seen: writes, whole-array uses, getenv() without argument, the names APP_ENV, APP_DEBUG and APP_BUILD_DIR
 * (Symfony's own), $GLOBALS, a copy of $_SERVER, filter_input(), apache_getenv(), files under tests/ and e2e/.
 *
 * @implements Rule<Node\Expr>
 */
final class EnvironmentReadRule implements Rule
{
    public const string IDENTIFIER = 'vereinshafen.environmentRead';

    private const array SYMFONY_NAMES = ['APP_ENV', 'APP_DEBUG', 'APP_BUILD_DIR'];

    public function getNodeType(): string
    {
        return Node\Expr::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (preg_match('~/(tests|e2e)/~', $scope->getFile()) === 1
            || ($scope->isInClass() && $scope->getClassReflection()->getName() === Setting::class)) {
            return [];
        }
        $readByAssign = false;
        if ($node instanceof Node\Expr\AssignOp) { // `??=` writes and reads
            $node = $node->var;
            $readByAssign = true;
        }
        $nameArg = null;
        if ($node instanceof ArrayDimFetch && $node->var instanceof Variable && in_array($node->var->name, ['_SERVER', '_ENV'], true)) {
            if ($node->dim === null || (!$readByAssign && $scope->isInExpressionAssign($node))) {
                return [];
            }
            $nameArg = $node->dim;
        } elseif ($node instanceof FuncCall && $node->name instanceof Name && $node->name->toLowerString() === 'getenv' && $node->getArgs() !== []) {
            $nameArg = $node->getArgs()[0]->value;
        }
        if ($nameArg === null) {
            return [];
        }
        $names = array_map(static fn($string) => $string->getValue(), $scope->getType($nameArg)->getConstantStrings());
        if ($names !== [] && array_diff($names, self::SYMFONY_NAMES) === []) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                'The environment variable %s is read past Setting; read a setting through Setting.',
                $names === [] ? 'with a computed name' : implode(', ', $names)
            ))->identifier(self::IDENTIFIER)->line($node->getStartLine())->build(),
        ];
    }
}
