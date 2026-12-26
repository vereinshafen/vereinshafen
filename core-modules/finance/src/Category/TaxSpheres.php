<?php

namespace Vereinshafen\Finance\Category;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Settings\Settings;
use Vereinshafen\Finance\FinanceModule;

/** The switch for the tax spheres and their assignment to the categories. */
#[Autoconfigure(public: true)]
final readonly class TaxSpheres
{
    private const string SETTING = 'finance.spheres';

    public function __construct(private Settings $settings, private EntityManagerInterface $entityManager, private Actor $actor)
    {
    }

    public function enabled(): bool
    {
        return $this->settings->get(self::SETTING) === true;
    }

    /**
     * Saves switch and assignments together.
     *
     * @param array<int, ?TaxSphere> $spheres category id => sphere
     *
     * @return list<int> ids of categories without a sphere that prevent switching on; then nothing is saved
     */
    public function save(bool $enabled, array $spheres): array
    {
        $this->actor->require(FinanceModule::CONFIGURE);
        $categories = $this->entityManager->getRepository(Category::class)->findAll();
        $missing = [];
        foreach ($categories as $category) {
            $id = (int) $category->getId();
            if ((array_key_exists($id, $spheres) ? $spheres[$id] : $category->getSphere()) === null) {
                $missing[] = $id;
            }
        }
        if ($enabled && $missing !== []) {
            return $missing;
        }
        foreach ($categories as $category) {
            $id = (int) $category->getId();
            if (array_key_exists($id, $spheres)) {
                $category->update($category->getName(), $category->getPosition(), $spheres[$id]);
            }
        }
        $this->entityManager->flush();
        $this->settings->set(self::SETTING, $enabled);

        return [];
    }
}
