<?php

namespace Vereinshafen\Finance\Category;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Validation\InvalidNameException;
use Vereinshafen\Finance\FinanceModule;

#[Autoconfigure(public: true)]
final class CategoryService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CategoryRepository $categories,
        private readonly ClockInterface $clock,
        private readonly Actor $actor,
    ) {
    }

    /** @throws InvalidNameException */
    public function create(string $name, CategoryKind $kind, int $position, ?TaxSphere $sphere = null, bool $noReceipts = false): Category
    {
        $this->actor->require(FinanceModule::CONFIGURE);
        $category = new Category($this->validName($name, $kind), $kind, $position, $sphere, $noReceipts);
        $this->entityManager->persist($category);
        $this->entityManager->flush();

        return $category;
    }

    /** @throws InvalidNameException */
    public function update(Category $category, string $name, int $position, ?TaxSphere $sphere, ?bool $noReceipts = null): void
    {
        $this->actor->require(FinanceModule::CONFIGURE);
        $category->update($this->validName($name, $category->getKind(), $category), $position, $sphere, $noReceipts);
        $this->entityManager->flush();
    }

    public function archive(Category $category): void
    {
        $this->actor->require(FinanceModule::CONFIGURE);
        if ($category->isArchived()) {
            return;
        }
        $category->archiveAt(DateTimeImmutable::createFromInterface($this->clock->now()));
        $this->entityManager->flush();
    }

    public function restore(Category $category): void
    {
        $this->actor->require(FinanceModule::CONFIGURE);
        $category->archiveAt(null);
        $this->entityManager->flush();
    }

    private function validName(string $name, CategoryKind $kind, ?Category $except = null): string
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidNameException(InvalidNameException::BLANK);
        }
        if (mb_strlen($name) > 100) {
            throw new InvalidNameException(InvalidNameException::TOO_LONG);
        }
        if ($this->categories->nameTaken($name, $kind, $except)) {
            throw new InvalidNameException(InvalidNameException::TAKEN);
        }

        return $name;
    }
}
