<?php

namespace Vereinshafen\Example;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Environment;
use Vereinshafen\Core\Slot\SlotContributorInterface;

/** The card "Beispielnotizen" on the dashboard: the number of notes and a link, only with the right example.use. */
final class DashboardCard implements SlotContributorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly Environment $twig,
    ) {
    }

    public function slots(): array
    {
        return ['core.dashboard'];
    }

    public function render(string $slot, array $context): string
    {
        if (!$this->authorization->isGranted(ExampleModule::USE)) {
            return '';
        }
        $count = (int) $this->entityManager->createQuery(sprintf('SELECT COUNT(n.id) FROM %s n', Note::class))->getSingleScalarResult();

        return $this->twig->render('@Example/_dashboard_card.html.twig', ['count' => $count]);
    }
}
