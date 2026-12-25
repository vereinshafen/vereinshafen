<?php

namespace Vereinshafen\Core\Tests\Members;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Members\Field\Field;
use Vereinshafen\Members\Field\FieldService;
use Vereinshafen\Members\Field\FieldType;
use Vereinshafen\Members\MembersModule;
use Vereinshafen\Members\Rank\FeeInterval;
use Vereinshafen\Members\Rank\FeeKind;
use Vereinshafen\Members\Rank\Rank;
use Vereinshafen\Members\Rank\RankService;
use Vereinshafen\Members\Rank\RankType;
use Vereinshafen\Members\Status\Status;
use Vereinshafen\Members\Status\StatusService;

/** Statuses, ranks and custom fields are changed only with members.write; a rank's fee is never below zero. */
final class StatusRankFieldServiceTest extends MembersTestCase
{
    /**
     * Each case: what is stored before (its result is passed on) and the step under test.
     *
     * @return iterable<string, array{Closure(): mixed, Closure}>
     */
    public static function steps(): iterable
    {
        $nothing = static fn(): mixed => null;
        $statuses = static fn(): StatusService => self::service(StatusService::class);
        $ranks = static fn(): RankService => self::service(RankService::class);
        $fields = static fn(): FieldService => self::service(FieldService::class);

        yield 'StatusService create' => [$nothing, static fn(): mixed => $statuses()->create('Passiv', 2)];
        yield 'StatusService update' => [static fn(): mixed => self::storeStatus('Aktiv'), static function (Status $status) use ($statuses): mixed {
            $statuses()->update($status, 'Ehrenmitglied', 3);

            return null;
        }];
        yield 'StatusService delete' => [static fn(): mixed => self::storeStatus('Aktiv'), static function (Status $status) use ($statuses): mixed {
            $statuses()->delete($status);

            return null;
        }];
        yield 'RankService create' => [$nothing, static fn(): mixed => $ranks()->create('Jugend', FeeKind::Reduced, FeeInterval::Yearly, 3000)];
        yield 'RankService update' => [static fn(): mixed => self::storeRank('Erwachsene'), static function (Rank $rank) use ($ranks): mixed {
            $ranks()->update($rank, 'Senioren', FeeKind::Reduced, FeeInterval::Monthly, 500);

            return null;
        }];
        yield 'RankService delete' => [static fn(): mixed => self::storeRank('Erwachsene'), static function (Rank $rank) use ($ranks): mixed {
            $ranks()->delete($rank);

            return null;
        }];
        yield 'FieldService create' => [$nothing, static fn(): mixed => $fields()->create('Beruf', FieldType::Text, [], 1, true)];
        yield 'FieldService update' => [static fn(): mixed => self::storeField('beruf', 'Beruf'), static function (Field $field) use ($fields): mixed {
            $fields()->update($field, 'Tätigkeit', [], 2, false);

            return null;
        }];
        yield 'FieldService delete' => [static fn(): mixed => self::storeField('beruf', 'Beruf'), static function (Field $field) use ($fields): mixed {
            $fields()->delete($field);

            return null;
        }];
    }

    /**
     * @param Closure(): mixed $prepare
     */
    #[Test]
    #[DataProvider('steps')]
    public function SEC_25_Rights(Closure $prepare, Closure $step): void
    {
        $container = self::getContainer();
        $prepared = ActsAs::bySystem($container, $prepare);
        $before = self::membersState();

        ActsAs::account($container, 'leser', [MembersModule::READ]);
        $refused = false;
        try {
            $step($prepared);
        } catch (AccessDeniedException) {
            $refused = true;
        }
        self::assertTrue($refused, 'An account holding only members.read was served.');
        self::assertSame($before, self::membersState(), 'The refused step changed something.');

        ActsAs::account($container, 'schreiber', [MembersModule::WRITE]);
        $step($prepared);
        self::assertNotSame($before, self::membersState(), 'An account holding members.write was not served.');
    }

    /** @return iterable<string, array{bool}> through update (else create) */
    public static function ways(): iterable
    {
        yield 'create' => [false];
        yield 'update' => [true];
    }

    #[Test]
    #[DataProvider('ways')]
    public function SEC_26_FeeNotNegative(bool $update): void
    {
        $shown = self::formErrors(RankType::class, null, [], ['name' => 'Jugend', 'fee_kind' => 'normal', 'fee_interval' => 'yearly', 'fee' => '-5,00'], 'fee');
        $rank = $update ? self::stored(Rank::class, ['id' => self::storeRank('Erwachsene')->getId()]) : null;
        $service = self::service(RankService::class);
        ActsAs::account(self::getContainer(), 'schreiber', [MembersModule::WRITE]);

        self::assertInputRefused('fee', $shown, static function () use ($service, $rank): mixed {
            if ($rank === null) {
                return $service->create('Jugend', FeeKind::Normal, FeeInterval::Yearly, -500);
            }
            $service->update($rank, 'Jugend', FeeKind::Normal, FeeInterval::Yearly, -500);

            return null;
        });
    }
}
