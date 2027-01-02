<?php

namespace Vereinshafen\Settings;

use Doctrine\ORM\EntityManagerInterface;
use Twig\Attribute\AsTwigFunction;
use Vereinshafen\Settings\Entity\Setting;

/** Text values kept in the database; a module's names start with its id and a dot. */
final class Settings
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /** The stored value, or null when nothing is stored under this name. */
    #[AsTwigFunction('setting')]
    public function get(string $name): ?string
    {
        return $this->entityManager->find(Setting::class, $name)?->getValue();
    }

    /** Stores the value at once; an existing value is replaced, and deleted with null. */
    public function set(string $name, ?string $value): void
    {
        $setting = $this->entityManager->find(Setting::class, $name);
        if ($setting === null && $value !== null) {
            $this->entityManager->persist(new Setting($name, $value));
        } elseif ($setting !== null && $value !== null) {
            $setting->setValue($value);
        } elseif ($setting !== null) {
            $this->entityManager->remove($setting);
        }
        $this->entityManager->flush();
    }
}
