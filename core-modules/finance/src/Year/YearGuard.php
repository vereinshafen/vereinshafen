<?php

namespace Vereinshafen\Finance\Year;

use Doctrine\ORM\Mapping as ORM;

/** The one row (id 1) that writers lock shared and a closing locks exclusively; written by the migration only. */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'finance__year_guard')]
final class YearGuard
{
    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    private int $id = 1;
}
