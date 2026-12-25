<?php

namespace Vereinshafen\Core\Dashboard;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Vereinshafen\Core\Access\Actor;

final class DashboardLayout
{
    /** @var array<string, DashboardWidgetInterface> */
    private array $widgets = [];

    /** @param iterable<DashboardWidgetInterface> $widgets */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Actor $actor,
        #[AutowireIterator('vereinshafen.dashboard_widget')]
        iterable $widgets,
    ) {
        foreach ($widgets as $widget) {
            $this->widgets[$widget->key()] = $widget;
        }
    }

    /** @return list<RenderedWidget> */
    public function shown(string $principalKey): array
    {
        $rows = $this->rows($principalKey);
        $shown = [];
        foreach ($rows as $row) {
            $widget = $this->widgets[$row->getWidgetKey()] ?? null;
            if ($widget === null || $row->isHidden()) {
                continue;
            }
            $html = $widget->render();
            if ($html !== '') {
                $shown[] = new RenderedWidget($widget, $html);
            }
        }

        $later = [];
        foreach ($this->widgets as $key => $widget) {
            if (!$widget->inDefaultSet() || isset($rows[$key])) {
                continue;
            }
            $later[] = $widget;
        }
        usort($later, static fn(DashboardWidgetInterface $a, DashboardWidgetInterface $b): int => [$b->defaultOrder(), $a->key()] <=> [$a->defaultOrder(), $b->key()]);
        foreach ($later as $widget) {
            $html = $widget->render();
            if ($html !== '') {
                $shown[] = new RenderedWidget($widget, $html);
            }
        }

        return $shown;
    }

    /** @return list<DashboardWidgetInterface> */
    public function offered(string $principalKey): array
    {
        $shownKeys = [];
        foreach ($this->shown($principalKey) as $rendered) {
            $shownKeys[$rendered->widget->key()] = true;
        }

        $offered = [];
        foreach ($this->widgets as $key => $widget) {
            if (!isset($shownKeys[$key]) && $widget->render() !== '') {
                $offered[] = $widget;
            }
        }
        usort($offered, static fn(DashboardWidgetInterface $a, DashboardWidgetInterface $b): int => strcmp($a->label(), $b->label()));

        return $offered;
    }

    public function add(string $principalKey, string $widgetKey): void
    {
        $this->actor->requireOwn($principalKey);
        $offered = false;
        foreach ($this->offered($principalKey) as $widget) {
            $offered = $offered || $widget->key() === $widgetKey;
        }
        if (!$offered) {
            throw new UnknownWidgetException(sprintf('Widget "%s" is not offered.', $widgetKey));
        }

        $rows = $this->materialize($principalKey);
        $position = $this->lastPosition($rows) + 10;
        if (isset($rows[$widgetKey])) {
            $rows[$widgetKey]->setHidden(false);
            $rows[$widgetKey]->setPosition($position);
        } else {
            $this->entityManager->persist(new DashboardLayoutEntry($principalKey, $widgetKey, $position));
        }
        $this->entityManager->flush();
    }

    public function remove(string $principalKey, string $widgetKey): void
    {
        $this->actor->requireOwn($principalKey);
        $this->requireShown($principalKey, $widgetKey);
        $rows = $this->materialize($principalKey);
        $rows[$widgetKey]->setHidden(true);
        $this->entityManager->flush();
    }

    /** @param -1|1 $direction */
    public function move(string $principalKey, string $widgetKey, int $direction): void
    {
        $this->actor->requireOwn($principalKey);
        $size = $this->requireShown($principalKey, $widgetKey);
        $rows = $this->materialize($principalKey);

        $sameSize = [];
        foreach ($this->shown($principalKey) as $rendered) {
            if ($rendered->widget->size() === $size) {
                $sameSize[] = $rendered->widget->key();
            }
        }
        $index = array_search($widgetKey, $sameSize, true);
        $neighbour = $sameSize[$index + $direction] ?? null;
        if ($neighbour === null) {
            return;
        }

        $position = $rows[$widgetKey]->getPosition();
        $rows[$widgetKey]->setPosition($rows[$neighbour]->getPosition());
        $rows[$neighbour]->setPosition($position);
        $this->entityManager->flush();
    }

    public function forget(string $principalKey): void
    {
        $this->actor->requireSystem();
        $this->entityManager->createQueryBuilder()
            ->delete(DashboardLayoutEntry::class, 'e')
            ->where('e.principalKey = :principal')
            ->setParameter('principal', $principalKey)
            ->getQuery()
            ->execute();
    }

    private function requireShown(string $principalKey, string $widgetKey): DashboardWidgetSize
    {
        foreach ($this->shown($principalKey) as $rendered) {
            if ($rendered->widget->key() === $widgetKey) {
                return $rendered->widget->size();
            }
        }

        throw new UnknownWidgetException(sprintf('Widget "%s" is not shown.', $widgetKey));
    }

    /**
     * Writes a row for every widget shown that has none (behind the existing positions).
     *
     * @return array<string, DashboardLayoutEntry>
     */
    private function materialize(string $principalKey): array
    {
        $rows = $this->rows($principalKey);
        $position = $this->lastPosition($rows);
        foreach ($this->shown($principalKey) as $rendered) {
            $key = $rendered->widget->key();
            if (!isset($rows[$key])) {
                $position += 10;
                $rows[$key] = new DashboardLayoutEntry($principalKey, $key, $position);
                $this->entityManager->persist($rows[$key]);
            }
        }
        $this->entityManager->flush();

        return $rows;
    }

    /** @param array<string, DashboardLayoutEntry> $rows */
    private function lastPosition(array $rows): int
    {
        return $rows === [] ? 0 : max(array_map(static fn(DashboardLayoutEntry $row): int => $row->getPosition(), $rows));
    }

    /** @return array<string, DashboardLayoutEntry> by widget key, ordered by position */
    private function rows(string $principalKey): array
    {
        /** @var list<DashboardLayoutEntry> $entries */
        $entries = $this->entityManager->getRepository(DashboardLayoutEntry::class)->findBy(['principalKey' => $principalKey], ['position' => 'ASC', 'id' => 'ASC']);
        $rows = [];
        foreach ($entries as $entry) {
            $rows[$entry->getWidgetKey()] = $entry;
        }

        return $rows;
    }
}
