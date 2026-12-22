<?php

namespace Vereinshafen\Core\Dashboard;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'core__dashboard_layout')]
#[ORM\UniqueConstraint(name: 'uniq_core__dashboard_layout_widget', columns: ['principal_key', 'widget_key'])]
class DashboardLayoutEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(name: 'principal_key', length: 100)]
        private string $principalKey,
        #[ORM\Column(name: 'widget_key', length: 150)]
        private string $widgetKey,
        #[ORM\Column(type: 'integer')]
        private int $position,
        #[ORM\Column(type: 'boolean')]
        private bool $hidden = false,
    ) {
    }

    public function getPrincipalKey(): string
    {
        return $this->principalKey;
    }

    public function getWidgetKey(): string
    {
        return $this->widgetKey;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = $position;
    }

    public function isHidden(): bool
    {
        return $this->hidden;
    }

    public function setHidden(bool $hidden): void
    {
        $this->hidden = $hidden;
    }
}
