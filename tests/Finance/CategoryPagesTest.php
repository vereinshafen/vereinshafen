<?php

namespace Vereinshafen\Core\Tests\Finance;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Schema\MigrationRunner;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Category\Category;
use Vereinshafen\Finance\Category\CategoryKind;
use Vereinshafen\Finance\Category\CategoryRepository;

final class CategoryPagesTest extends FinanceTestCase
{
    private const string LIST = '/finance/categories';

    private const array STARTER_LIST = [
        'income' => ['Mitgliedsbeiträge', 'Spenden', 'Zuschüsse', 'Getränke- und Speisenverkauf', 'Standeinnahmen', 'Sonstige Einnahmen'],
        'expense' => ['Wareneinkauf', 'Raumkosten', 'Künstler und Technik', 'Werbung', 'Druck und Büro', 'Versicherungen', 'Gebühren', 'Sonstige Ausgaben'],
    ];

    #[Test]
    public function FIN_03_StarterList(): void
    {
        self::assertSame(self::STARTER_LIST, self::storedNames());

        // The club has renamed one; the migration then runs again as after a lost version table.
        self::assertSame(1, self::connection()->update('finance__category', ['name' => 'Einzelspenden'], ['name' => 'Spenden']));
        self::connection()->executeStatement('DELETE FROM finance__migration_versions');
        self::assertNotSame([], self::service(MigrationRunner::class)->migrate('finance'), 'The migrations did not run again.');

        $expected = self::STARTER_LIST;
        $expected['income'][1] = 'Einzelspenden';
        self::assertSame($expected, self::storedNames());
    }

    #[Test]
    public function FIN_03_CategoriesAreDefined(): void
    {
        $this->save(self::LIST . '/new', ['name' => 'Eintrittsgelder', 'kind' => 'income', 'position' => '7']);
        self::assertResponseRedirects(self::LIST);
        self::assertStringContainsString('Einnahme', self::listRow('Eintrittsgelder', $this->client->followRedirect())->text());
        $this->save(self::LIST . '/new', ['name' => 'Bootspflege', 'kind' => 'expense', 'position' => '9']);
        self::assertResponseRedirects(self::LIST);
        self::assertStringContainsString('Ausgabe', self::listRow('Bootspflege', $this->client->followRedirect())->text());
        self::assertSame([...self::STARTER_LIST['income'], 'Eintrittsgelder', ...self::STARTER_LIST['expense'], 'Bootspflege'], self::offered());

        // A new name and position, for one of each kind.
        foreach (['Eintrittsgelder' => 'Eintritt', 'Bootspflege' => 'Werft'] as $name => $newName) {
            $category = self::stored(Category::class, ['name' => $name]);
            $this->save(self::LIST . '/' . $category->getId(), ['name' => $newName, 'position' => '0']);
            self::assertResponseRedirects(self::LIST);
            self::assertSame($category->getId(), self::stored(Category::class, ['name' => $newName])->getId());
        }
        self::assertSame(['Eintritt', ...self::STARTER_LIST['income'], 'Werft', ...self::STARTER_LIST['expense']], self::offered());

        // The same name in other case, first within the kind, then in the other one.
        self::assertRefusedAt('name', $this->save(self::LIST . '/new', ['name' => 'EINTRITT', 'kind' => 'income', 'position' => '8']));
        self::assertNotContains('EINTRITT', self::offered());
        $this->save(self::LIST . '/new', ['name' => 'EINTRITT', 'kind' => 'expense', 'position' => '10']);
        self::assertResponseRedirects(self::LIST);
        self::assertSame(CategoryKind::Expense, self::stored(Category::class, ['name' => 'EINTRITT', 'kind' => CategoryKind::Expense])->getKind());
    }

    #[Test]
    public function FIN_03_ArchivedCategory(): void
    {
        $path = self::LIST . '/' . self::storeCategory('Bootspflege')->getId();
        self::assertContains('Bootspflege', self::offered());

        $this->client->submit($this->client->request('GET', $path)->selectButton('Archivieren')->form());
        self::assertResponseRedirects();
        self::assertNotContains('Bootspflege', self::offered());
        self::assertStringContainsString('archiviert', self::listRow('Bootspflege', $this->client->request('GET', self::LIST))->text());

        $this->client->submit($this->client->request('GET', $path)->selectButton('Wiederherstellen')->form());
        self::assertResponseRedirects();
        self::assertContains('Bootspflege', self::offered());
        self::assertStringNotContainsString('archiviert', self::listRow('Bootspflege', $this->client->request('GET', self::LIST))->text());
    }

    #[Test]
    public function FIN_18_MembershipFeesNeedNoReceipts(): void
    {
        $entityManager = self::service(EntityManagerInterface::class);
        $entityManager->clear();
        $switches = [];
        foreach ($entityManager->getRepository(Category::class)->findAll() as $category) {
            $switches[$category->getName()] = $category->isNoReceipts();
        }
        ksort($switches);

        $expected = array_fill_keys([...self::STARTER_LIST['income'], ...self::STARTER_LIST['expense']], false);
        $expected['Mitgliedsbeiträge'] = true;
        ksort($expected);
        self::assertSame($expected, $switches);
    }

    #[Test]
    public function FIN_18_CategoryNeedsNoReceipts(): void
    {
        self::assertStringContainsString('Braucht keine Belege', $this->client->request('GET', self::LIST . '/new')->filter('main')->text());
        $this->save(self::LIST . '/new', ['name' => 'Liegegeld', 'kind' => 'income', 'position' => '7', 'no_receipts' => true]);
        self::assertResponseRedirects(self::LIST);
        self::assertTrue(self::stored(Category::class, ['name' => 'Liegegeld'])->isNoReceipts());

        $path = self::LIST . '/' . self::storeCategory('Bootspflege')->getId();
        foreach ([true, false] as $noReceipts) {
            $this->save($path, ['no_receipts' => $noReceipts]);
            self::assertResponseRedirects(self::LIST);
            self::assertSame($noReceipts, self::stored(Category::class, ['name' => 'Bootspflege'])->isNoReceipts());
        }
    }

    /** @return list<string> the names of the categories a booking can choose from, in their order */
    private static function offered(): array
    {
        return array_map(static fn(Category $category): string => $category->getName(), self::service(CategoryRepository::class)->active());
    }

    /** @return array<string, list<string>> kind => names; each kind counts its positions from 1, and no category has a sphere */
    private static function storedNames(): array
    {
        $entityManager = self::service(EntityManagerInterface::class);
        $entityManager->clear();
        $names = ['income' => [], 'expense' => []];
        foreach ($entityManager->getRepository(Category::class)->findBy([], ['position' => 'ASC', 'id' => 'ASC']) as $category) {
            $kind = $category->getKind()->value;
            $names[$kind][] = $category->getName();
            self::assertSame(count($names[$kind]), $category->getPosition(), $category->getName());
            self::assertNull($category->getSphere(), $category->getName());
        }

        return $names;
    }
}
