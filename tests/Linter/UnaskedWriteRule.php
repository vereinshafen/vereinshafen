<?php

namespace Vereinshafen\Core\Tests\Linter;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Vereinshafen\Core\File\FileStorage;
use Vereinshafen\Core\Module\ModuleStateFile;
use Vereinshafen\Core\Settings\Settings;
use Vereinshafen\Finance\Log\BookingLog;
use Vereinshafen\Members\Member\MemberWriter;

/**
 * A public method of a checked class (core or core module) that reaches a write, also through the methods of its own
 * class, without reaching a question to Actor.
 *
 * @implements Rule<CollectedDataNode>
 */
final class UnaskedWriteRule implements Rule
{
    public const string IDENTIFIER = 'vereinshafen.unaskedWrite';

    /** The writing helpers themselves (unchecked, reason at WriteCallCollector::WRITES). */
    private const array HELPERS = [Settings::class, FileStorage::class, ModuleStateFile::class, BookingLog::class, MemberWriter::class];

    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        /** @var array<string, array<string, array{file: string, public: bool, line: int, name: string}>> $methods */
        $methods = [];
        foreach ($node->get(MethodCollector::class) as $file => $entries) {
            foreach ($entries as [$class, $method, $public, $line]) {
                $methods[$class][strtolower($method)] = ['file' => $file, 'public' => $public, 'line' => $line, 'name' => $method];
            }
        }
        $calls = $writes = $actor = [];
        foreach ($node->get(WriteCallCollector::class) as $entries) {
            foreach ($entries as [$class, $method, $kind, $detail, $line]) {
                $key = strtolower($method);
                match ($kind) {
                    'call' => $calls[$class][$key][strtolower($detail)] = true,
                    'actor' => $actor[$class][$key] = true,
                    'write' => $writes[$class][$key] ??= [$detail, $line, $method],
                    default => null,
                };
            }
        }

        $errors = [];
        foreach ($methods as $class => $classMethods) {
            if (in_array($class, self::HELPERS, true)) {
                continue;
            }
            foreach ($classMethods as $key => $info) {
                if (!$info['public'] || $key === '__construct') {
                    continue;
                }
                $seen = [$key => true];
                $queue = [$key];
                $write = null;
                $asked = false;
                while ($queue !== []) {
                    $current = array_shift($queue);
                    $asked = $asked || isset($actor[$class][$current]);
                    $write ??= $writes[$class][$current] ?? null;
                    foreach (array_keys($calls[$class][$current] ?? []) as $callee) {
                        if (isset($classMethods[$callee]) && !isset($seen[$callee])) {
                            $seen[$callee] = true;
                            $queue[] = $callee;
                        }
                    }
                }
                if ($write === null || $asked) {
                    continue;
                }
                [$what, $line, $in] = $write;
                $where = strtolower($in) === $key ? 'line ' . $line : $in . '() line ' . $line;
                $errors[] = RuleErrorBuilder::message(sprintf('%s::%s() writes (%s, %s) without asking Actor who acts.', $class, $info['name'], $what, $where))
                    ->identifier(self::IDENTIFIER)
                    ->file($info['file'])
                    ->line($info['line'])
                    ->build();
            }
        }

        return $errors;
    }
}
