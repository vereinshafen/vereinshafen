<?php

namespace Vereinshafen\Core\Tests\Members;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Members\Status\Status;

final class StatusPagesTest extends MembersTestCase
{
    #[Test]
    public function MEM_02_StatusesAreDefined(): void
    {
        $this->save('/members/statuses/new', ['name' => 'Aktiv', 'position' => '2']);
        self::assertResponseRedirects('/members/statuses');
        $this->save('/members/statuses/new', ['name' => 'Passiv', 'position' => '1']);
        self::assertResponseRedirects('/members/statuses');
        self::assertRows(['Passiv', 'Aktiv'], $this->client->followRedirect());

        // A new name and position.
        $active = self::stored(Status::class, ['name' => 'Aktiv']);
        $this->save(sprintf('/members/statuses/%d', $active->getId()), ['name' => 'Vollmitglied', 'position' => '0']);
        self::assertResponseRedirects('/members/statuses');
        self::assertRows(['Vollmitglied', 'Passiv'], $this->client->followRedirect());
        self::assertSame($active->getId(), self::stored(Status::class, ['name' => 'Vollmitglied'])->getId());

        // The same name in other case.
        self::assertRefusedAt('name', $this->save('/members/statuses/new', ['name' => 'VOLLMITGLIED', 'position' => '3']));
        self::assertSame(2, self::service(EntityManagerInterface::class)->getRepository(Status::class)->count());

        $page = $this->delete(sprintf('/members/statuses/%d', $active->getId()), 'Status löschen');
        self::assertRouteSame('members_status_index');
        self::assertRows(['Passiv'], $page);
    }

    #[Test]
    public function MEM_02_StatusInUseStays(): void
    {
        $status = self::storeStatus('Aktiv');
        $other = self::storeStatus('Passiv', 2);
        foreach (['Svea', 'Jonte', 'Merle'] as $firstName) {
            self::storeMember(self::input($firstName, 'Ankerberg', status: $status));
        }
        self::storeMember(self::input('Piet', 'Brandt', status: $other));

        $page = $this->delete(sprintf('/members/statuses/%d', $status->getId()), 'Status löschen');
        self::assertSelectorExists('input[name="name"]');
        self::assertErrorNames(3, $page);
        self::assertSame($status->getId(), self::stored(Status::class, ['name' => 'Aktiv'])->getId());
    }
}
