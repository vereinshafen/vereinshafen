<?php

namespace Vereinshafen\Core\Tests\Area;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Area\AreaRepository;
use Vereinshafen\Core\Area\AreaService;
use Vereinshafen\Core\Validation\InvalidNameException;

final class AreaServiceTest extends KernelTestCase
{
    #[Test]
    public function ROLE_01_CreatesRenamesArchivesAreas(): void
    {
        $service = self::service();
        $repository = self::repository();

        $area = $service->create('Jugend');
        $id = $area->getId();
        self::assertNotNull($id);
        self::assertSame('Jugend', $repository->get($id)->getName());
        self::assertFalse($area->isArchived());
        self::assertContains($id, self::activeIds());

        $service->rename($area, 'Jugendabteilung');
        self::entityManager()->clear();
        $area = $repository->get($id);
        self::assertSame('Jugendabteilung', $area->getName());

        $service->archive($area);
        self::entityManager()->clear();
        $area = $repository->get($id);
        self::assertTrue($area->isArchived());
        self::assertNotNull(self::archivedAt($id));
        self::assertNotContains($id, self::activeIds());
        self::assertSame('Jugendabteilung', $area->getName());

        $service->restore($area);
        self::entityManager()->clear();
        $area = $repository->get($id);
        self::assertFalse($area->isArchived());
        self::assertNull(self::archivedAt($id));
        self::assertContains($id, self::activeIds());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function invalidNames(): iterable
    {
        foreach (['create', 'rename'] as $operation) {
            yield "$operation: blank" => [$operation, '   ', InvalidNameException::BLANK];
            yield "$operation: over 100 characters" => [$operation, str_repeat('a', 101), InvalidNameException::TOO_LONG];
            yield "$operation: taken ignoring case" => [$operation, 'JUGEND', InvalidNameException::TAKEN];
            yield "$operation: taken by an archived area" => [$operation, 'senioren', InvalidNameException::TAKEN];
        }
    }

    #[Test]
    #[DataProvider('invalidNames')]
    public function ROLE_01_InvalidNameIsRefused(string $operation, string $name, string $reason): void
    {
        $service = self::service();
        $service->create('Jugend');
        $service->archive($service->create('Senioren'));
        $kasse = $service->create('Kasse');
        $kasseId = $kasse->getId();
        self::assertNotNull($kasseId);
        $before = self::allNames();

        try {
            if ($operation === 'create') {
                $service->create($name);
            } else {
                $service->rename($kasse, $name);
            }
            self::fail('The name was accepted.');
        } catch (InvalidNameException $refusal) {
            self::assertSame($reason, $refusal->reason);
        }

        self::entityManager()->clear();
        self::assertSame($before, self::allNames());
        self::assertSame('Kasse', self::repository()->get($kasseId)->getName());
    }

    /** @return list<int|null> */
    private static function activeIds(): array
    {
        return array_map(static fn(Area $area): ?int => $area->getId(), self::repository()->active());
    }

    /** When the area was archived, read by a query on the field as the list of areas reads it. */
    private static function archivedAt(int $id): mixed
    {
        return self::entityManager()
            ->createQuery('SELECT a.archivedAt FROM ' . Area::class . ' a WHERE a.id = :id')
            ->setParameter('id', $id)
            ->getSingleScalarResult();
    }

    /** @return list<string> the names of all stored areas, archived included, sorted */
    private static function allNames(): array
    {
        $names = self::entityManager()->getConnection()->fetchFirstColumn('SELECT name FROM core__area');
        $names = array_map(static fn(mixed $name): string => (string) $name, $names);
        sort($names);

        return $names;
    }

    private static function service(): AreaService
    {
        $service = self::getContainer()->get(AreaService::class);
        self::assertInstanceOf(AreaService::class, $service);

        return $service;
    }

    private static function repository(): AreaRepository
    {
        $repository = self::getContainer()->get(AreaRepository::class);
        self::assertInstanceOf(AreaRepository::class, $repository);

        return $repository;
    }

    private static function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
