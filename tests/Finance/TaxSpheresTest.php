<?php

namespace Vereinshafen\Core\Tests\Finance;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Category\Category;
use Vereinshafen\Finance\Category\TaxSphere;
use Vereinshafen\Finance\Category\TaxSpheres;

final class TaxSpheresTest extends FinanceTestCase
{
    private const string PAGE = '/finance/spheres';
    private const string NEW_CATEGORY = '/finance/categories/new';

    #[Test]
    public function FIN_14_OffByDefault(): void
    {
        self::assertFalse(self::service(TaxSpheres::class)->enabled());

        $this->save(self::NEW_CATEGORY, ['name' => 'Bootspflege', 'kind' => 'expense', 'position' => '9']);
        self::assertCount(0, $this->client->getCrawler()->filter('[name="sphere"]'));
        self::assertResponseRedirects('/finance/categories');
        self::assertNull(self::stored(Category::class, ['name' => 'Bootspflege'])->getSphere());
    }

    #[Test]
    public function FIN_14_EveryCategoryHasOne(): void
    {
        // An archived category needs one as well.
        $missing = self::storeCategory('Altes Vereinsheim');
        $missing->archiveAt(new DateTimeImmutable('2025-06-01'));
        self::service(EntityManagerInterface::class)->flush();
        $fields = [];
        foreach (array_keys(self::storedSpheres()) as $id) {
            $fields[sprintf('spheres[%d]', $id)] = 'purpose';
        }
        $missingField = sprintf('spheres[%d]', $missing->getId());

        $page = $this->save(self::PAGE, ['enabled' => true, $missingField => ''] + $fields);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([$missingField], $page->filter('select.is-invalid')->extract(['name']), 'The page does not name the category without a sphere, and only it.');
        self::assertFalse(self::service(TaxSpheres::class)->enabled());
        self::assertSame([], array_filter(self::storedSpheres()), 'A refused form stored a sphere.');

        $this->save(self::PAGE, ['enabled' => true, $missingField => 'asset'] + $fields);
        self::assertResponseRedirects();
        self::assertTrue(self::service(TaxSpheres::class)->enabled());
        $assigned = self::storedSpheres();
        self::assertSame(TaxSphere::Asset, $assigned[(int) $missing->getId()]);
        unset($assigned[(int) $missing->getId()]);
        self::assertSame([], array_filter($assigned, static fn(?TaxSphere $sphere): bool => $sphere !== TaxSphere::Purpose));

        // A new category.
        $values = ['name' => 'Bootspflege', 'kind' => 'expense', 'position' => '9'];
        self::assertRefusedAt('sphere', $this->save(self::NEW_CATEGORY, $values));
        self::assertNotContains('Bootspflege', self::connection()->fetchFirstColumn('SELECT name FROM finance__category'));
        $this->save(self::NEW_CATEGORY, $values + ['sphere' => 'commercial']);
        self::assertResponseRedirects('/finance/categories');
        self::assertSame(TaxSphere::Commercial, self::stored(Category::class, ['name' => 'Bootspflege'])->getSphere());

        $before = self::storedSpheres();
        $this->save(self::PAGE, ['enabled' => false]);
        self::assertResponseRedirects();
        self::assertFalse(self::service(TaxSpheres::class)->enabled());
        self::assertSame($before, self::storedSpheres());
    }

    /** @return array<int, TaxSphere|null> category id => sphere */
    private static function storedSpheres(): array
    {
        $entityManager = self::service(EntityManagerInterface::class);
        $entityManager->clear();
        $spheres = [];
        foreach ($entityManager->getRepository(Category::class)->findBy([], ['id' => 'ASC']) as $category) {
            $spheres[(int) $category->getId()] = $category->getSphere();
        }

        return $spheres;
    }
}
