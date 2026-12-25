<?php

namespace Vereinshafen\Core\Tests\Background;

use Closure;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Background\CronToken;
use Vereinshafen\Core\Tests\Support\ActsAs;

/** The secret of the address /cron/{token} is made only for the administrator or the system. */
final class CronTokenTest extends KernelTestCase
{
    /** @return iterable<string, array{Closure(ContainerInterface): void, bool}> who acts, and whether get() serves */
    public static function actors(): iterable
    {
        yield 'administrator' => [static function (ContainerInterface $container): void {
            ActsAs::administrator($container);
        }, true];
        yield 'system' => [static function (ContainerInterface $container): void {
            ActsAs::system($container);
        }, true];
        yield 'member holding every right of the core' => [static function (ContainerInterface $container): void {
            ActsAs::accountWithEveryRight($container, 'member:every-right');
        }, false];
    }

    /** @param Closure(ContainerInterface): void $actAs */
    #[Test]
    #[DataProvider('actors')]
    public function SEC_23_AdministratorOnly(Closure $actAs, bool $served): void
    {
        $container = self::getContainer();
        $token = $container->get(CronToken::class);
        self::assertInstanceOf(CronToken::class, $token);

        $actAs($container);
        $before = self::settingRows();

        if ($served) {
            self::assertNotSame('', $token->get(), 'The secret is empty.');

            return;
        }

        $refused = false;
        try {
            $token->get();
        } catch (AccessDeniedException) {
            $refused = true;
        }
        self::assertTrue($refused, 'The secret of the background address was given to a member.');
        self::assertSame($before, self::settingRows(), 'The refused call stored a secret.');
    }

    /** @return list<array<string, mixed>> every stored setting */
    private static function settingRows(): array
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return $connection->fetchAllAssociative('SELECT * FROM core__setting ORDER BY name');
    }
}
