<?php

namespace Vereinshafen\Core\Tests\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Vereinshafen\Core\Module\ModuleInstallException;
use Vereinshafen\Core\Module\ModuleRepository;

final class ModuleRepositoryTest extends TestCase
{
    private const string SECRET = 'geheim4711';

    /** @return iterable<string, array{string, string|null, string|null}> address, --repository-type, stored type (null: refused) */
    public static function addresses(): iterable
    {
        yield 'web address' => ['https://git.example.org/acme/module.git', null, 'vcs'];
        yield 'web address of a package server' => ['https://packages.example.org', 'composer', 'composer'];
        yield 'http' => ['http://git.example.org/acme/module.git', null, null];
        yield 'http with a password' => ['http://deploy:' . self::SECRET . '@git.example.org/acme/module.git', null, null];
        yield 'user name' => ['https://' . self::SECRET . '@git.example.org/acme/module.git', null, null];
        yield 'user name and password' => ['https://deploy:' . self::SECRET . '@git.example.org/acme/module.git', null, null];
        yield 'token as a parameter' => ['https://git.example.org/acme/module.git?access_token=' . self::SECRET, null, null];
        yield 'password for a package server' => ['https://deploy:' . self::SECRET . '@packages.example.org', 'composer', null];
    }

    #[Test]
    #[DataProvider('addresses')]
    public function MOD_01_WebAddressIsReadOrRefused(string $address, ?string $option, ?string $type): void
    {
        try {
            $repository = ModuleRepository::fromInput($address, $option);
        } catch (ModuleInstallException $refusal) {
            self::assertNull($type, 'A valid address was refused: ' . $refusal->getMessage());
            self::assertNotSame('', $refusal->getMessage());
            self::assertStringNotContainsString(self::SECRET, $refusal->getMessage());

            return;
        }

        self::assertNotNull($type, 'The address was not refused.');
        self::assertSame($type, $repository->type);
        self::assertSame($address, $repository->url);
    }
}
