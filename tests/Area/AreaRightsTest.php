<?php

namespace Vereinshafen\Core\Tests\Area;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Area\AreaService;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\ActsAs;

final class AreaRightsTest extends KernelTestCase
{
    private const string MANAGE = 'core.roles.manage';

    /**
     * @return iterable<string, array{'create'|'rename'|'archive'|'restore', 'without'|'with'|'nobody', bool}> method, who acts, served
     */
    public static function cases(): iterable
    {
        foreach (['create', 'rename', 'archive', 'restore'] as $method) {
            yield "$method: an account without the right" => [$method, 'without', false];
            yield "$method: an account with the right" => [$method, 'with', true];
        }
        yield 'create: nobody' => ['create', 'nobody', false];
    }

    /**
     * @param 'create'|'rename'|'archive'|'restore' $method
     * @param 'without'|'with'|'nobody'             $actor
     */
    #[Test]
    #[DataProvider('cases')]
    public function SEC_23_Rights(string $method, string $actor, bool $served): void
    {
        $container = self::getContainer();
        $area = AccessFixture::area($container, 'Jugend');
        if ($method === 'restore') {
            ActsAs::bySystem($container, static fn() => self::service()->archive($area));
        }
        match ($actor) {
            'without' => ActsAs::account($container, 'member:1'),
            'with' => ActsAs::account($container, 'member:1', [self::MANAGE]),
            'nobody' => ActsAs::nobody($container),
        };
        $before = self::stored();

        $refused = null;
        try {
            match ($method) {
                'create' => self::service()->create('Senioren'),
                'rename' => self::service()->rename($area, 'Jugendabteilung'),
                'archive' => self::service()->archive($area),
                'restore' => self::service()->restore($area),
            };
        } catch (AccessDeniedException $caught) {
            $refused = $caught;
        }

        self::entityManager()->clear();
        if (!$served) {
            self::assertNotNull($refused, 'The call was not refused.');
            self::assertSame($before, self::stored(), 'A refused call changed the areas.');

            return;
        }
        self::assertNull($refused, 'The call was refused.');
        $expected = $before;
        match ($method) {
            'create' => $expected['Senioren'] = false,
            'rename' => $expected = self::renamed($expected, 'Jugend', 'Jugendabteilung'),
            'archive' => $expected['Jugend'] = true,
            'restore' => $expected['Jugend'] = false,
        };
        ksort($expected);
        self::assertSame($expected, self::stored(), 'The call did not take place.');
    }

    /**
     * @param array<string, bool> $areas
     *
     * @return array<string, bool>
     */
    private static function renamed(array $areas, string $from, string $to): array
    {
        $areas[$to] = $areas[$from];
        unset($areas[$from]);

        return $areas;
    }

    /** @return array<string, bool> every stored area by name, whether it is archived, sorted by name */
    private static function stored(): array
    {
        $rows = self::entityManager()->getConnection()->fetchAllAssociative('SELECT name, archived_at FROM core__area');
        $areas = [];
        foreach ($rows as $row) {
            $areas[(string) $row['name']] = $row['archived_at'] !== null;
        }
        ksort($areas);

        return $areas;
    }

    private static function service(): AreaService
    {
        $service = self::getContainer()->get(AreaService::class);
        self::assertInstanceOf(AreaService::class, $service);

        return $service;
    }

    private static function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
