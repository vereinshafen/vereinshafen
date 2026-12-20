<?php

namespace Vereinshafen\Core\Tests\Members;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Members\Rank\FeeInterval;
use Vereinshafen\Members\Rank\FeeKind;
use Vereinshafen\Members\Rank\Rank;

final class RankPagesTest extends MembersTestCase
{
    #[Test]
    public function MEM_03_RanksAreDefined(): void
    {
        $this->save('/members/ranks/new', ['name' => 'Steuermann', 'fee_kind' => 'normal', 'fee_interval' => 'yearly', 'fee' => '60,00']);
        self::assertResponseRedirects('/members/ranks');
        self::assertRows(['Steuermann'], $this->client->followRedirect());
        $rank = self::stored(Rank::class, ['name' => 'Steuermann']);
        self::assertSame([FeeKind::Normal, FeeInterval::Yearly, 6000], [$rank->getFeeKind(), $rank->getFeeInterval(), $rank->getFeeCents()]);

        $path = sprintf('/members/ranks/%d', $rank->getId());
        $this->save($path, ['name' => 'Schiffsjunge', 'fee_kind' => 'reduced', 'fee_interval' => 'monthly', 'fee' => '0']);
        self::assertResponseRedirects('/members/ranks');
        self::assertRows(['Schiffsjunge'], $this->client->followRedirect());
        $changed = self::stored(Rank::class, ['name' => 'Schiffsjunge']);
        self::assertSame($rank->getId(), $changed->getId());
        self::assertSame([FeeKind::Reduced, FeeInterval::Monthly, 0], [$changed->getFeeKind(), $changed->getFeeInterval(), $changed->getFeeCents()]);

        foreach (['zwölf', '-5,00'] as $fee) {
            self::assertRefusedAt('fee', $this->save('/members/ranks/new', ['name' => 'Kapitän', 'fee_kind' => 'normal', 'fee_interval' => 'yearly', 'fee' => $fee]));
            self::assertRefusedAt('fee', $this->save($path, ['fee' => $fee]));
        }
        self::assertSame(0, self::stored(Rank::class, ['name' => 'Schiffsjunge'])->getFeeCents());
        self::assertSame(1, self::service(EntityManagerInterface::class)->getRepository(Rank::class)->count());
    }

    #[Test]
    public function MEM_03_RankInUseStays(): void
    {
        $rank = self::storeRank('Steuermann');
        $other = self::storeRank('Kapitän');
        foreach (['Svea', 'Jonte', 'Merle'] as $firstName) {
            self::storeMember(self::input($firstName, 'Ankerberg', rank: $rank));
        }
        self::storeMember(self::input('Piet', 'Brandt', rank: $other));

        $page = $this->delete(sprintf('/members/ranks/%d', $rank->getId()), 'Rang löschen');
        self::assertSelectorExists('input[name="name"]');
        self::assertErrorNames(3, $page);
        self::assertSame($rank->getId(), self::stored(Rank::class, ['name' => 'Steuermann'])->getId());
    }
}
