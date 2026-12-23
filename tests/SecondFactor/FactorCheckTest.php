<?php

namespace Vereinshafen\Core\Tests\SecondFactor;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Vereinshafen\Core\SecondFactor\FactorCheck;
use Vereinshafen\Core\Settings\SecretBox;
use Vereinshafen\Core\Tests\Support\SecondFactorFixture;

final class FactorCheckTest extends KernelTestCase
{
    private const string MEMBER = 'member:4711';
    private const string OTHER = 'member:4712';
    /** In the middle of a time step, so the step is the same wherever the clock is read. */
    private const string NOW = '2026-12-23 10:00:15';

    /**
     * Each attempt: the time step of the code relative to now (null: a code of no step near now) and whether it is accepted.
     *
     * @return iterable<string, array{list<array{int|null, bool}>, bool}> attempts, whether the secret was sealed with another APP_SECRET
     */
    public static function codeCases(): iterable
    {
        yield 'current step' => [[[0, true]], false];
        yield 'one step before' => [[[-1, true]], false];
        yield 'one step after' => [[[1, true]], false];
        yield 'the same code again' => [[[0, true], [0, false]], false];
        yield 'a code of the same step after it' => [[[1, true], [1, false]], false];
        yield 'a code of an earlier step after it' => [[[0, true], [-1, false]], false];
        yield 'two steps before' => [[[-2, false]], false];
        yield 'two steps after' => [[[2, false]], false];
        yield 'a wrong code' => [[[null, false]], false];
        yield 'a secret that cannot be opened' => [[[0, false]], true];
    }

    /** @param list<array{int|null, bool}> $attempts */
    #[Test]
    #[DataProvider('codeCases')]
    public function IAM_16_CodeWorksOnce(array $attempts, bool $otherAppSecret): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $secret = SecondFactorFixture::totp($container, self::MEMBER, null, $otherAppSecret ? 'ein-ganz-anderes-APP_SECRET-' . bin2hex(random_bytes(8)) : null);
        $check = self::check();
        $now = SecondFactorFixture::step((new DateTimeImmutable(self::NOW, new DateTimeZone('UTC')))->getTimestamp());

        foreach ($attempts as $number => [$offset, $accepted]) {
            $code = $offset === null ? self::wrongCode($secret, $now) : SecondFactorFixture::code($secret, $now + $offset);
            self::assertSame(
                $accepted,
                $check->checkCode(self::MEMBER, $code),
                sprintf('Attempt %d (step %s) was %s.', $number + 1, $offset ?? 'none', $accepted ? 'refused' : 'accepted')
            );
        }
    }

    #[Test]
    public function IAM_17_RecoveryCodeWorksOnce(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $codes = SecondFactorFixture::recoveryCodes($container, self::MEMBER, 3);
        [$otherCode] = SecondFactorFixture::recoveryCodes($container, self::OTHER, 1);
        $check = self::check();

        self::assertTrue($check->useRecoveryCode(self::MEMBER, $codes[0]), 'The code typed with dashes was refused.');
        self::assertTrue($check->useRecoveryCode(self::MEMBER, str_replace('-', '', $codes[1])), 'The code typed without dashes was refused.');
        self::assertTrue($check->useRecoveryCode(self::MEMBER, strtoupper($codes[2])), 'The code typed in upper case was refused.');

        self::assertFalse($check->useRecoveryCode(self::MEMBER, $codes[0]), 'A used code was accepted again.');
        self::assertFalse($check->useRecoveryCode(self::MEMBER, str_replace('-', '', strtoupper($codes[1]))), 'A used code was accepted again in another spelling.');
        self::assertFalse($check->useRecoveryCode(self::MEMBER, $otherCode), 'The code of another account was accepted.');
        self::assertFalse($check->useRecoveryCode(self::MEMBER, SecondFactorFixture::newRecoveryCode()), 'An unknown code was accepted.');
    }

    private static function check(): FactorCheck
    {
        $container = self::getContainer();
        $entityManager = $container->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $secretBox = $container->get(SecretBox::class);
        self::assertInstanceOf(SecretBox::class, $secretBox);

        return new FactorCheck($entityManager->getConnection(), $secretBox, new MockClock(new DateTimeImmutable(self::NOW, new DateTimeZone('UTC'))));
    }

    /** Six digits that are the code of none of the steps from two before to two after now. */
    private static function wrongCode(string $secret, int $now): string
    {
        $near = array_map(static fn(int $offset): string => SecondFactorFixture::code($secret, $now + $offset), range(-2, 2));
        $code = SecondFactorFixture::code($secret, $now);
        do {
            $code = str_pad((string) (((int) $code + 1) % 1_000_000), 6, '0', STR_PAD_LEFT);
        } while (in_array($code, $near, true));

        return $code;
    }
}
