<?php

namespace Vereinshafen\Core\Tests\SecondFactor;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Vereinshafen\Core\SecondFactor\RelyingParty;
use Vereinshafen\Core\SecondFactor\SecurityKeys;
use Vereinshafen\Core\Tests\Support\SecurityKeyFixture;

final class SecurityKeysTest extends KernelTestCase
{
    private const string MEMBER = 'member:4711';
    private const string OTHER = 'member:4712';
    private const string NOW = '2026-12-24 10:00:00';

    /**
     * How the assertion differs from the right one, and whether it is accepted.
     *
     * @return iterable<string, array{string|null, bool, bool, bool, bool}> origin (null: the one of APP_URL),
     *                                                                      a challenge of its own, a wrong signature, the key of another account, accepted
     */
    public static function loginCases(): iterable
    {
        yield 'the right key' => [null, false, false, false, true];
        yield 'a wrong signature' => [null, false, true, false, false];
        yield 'a wrong challenge' => [null, true, false, false, false];
        yield 'another port as origin' => ['https://' . SecurityKeyFixture::HOST . ':8443', false, false, false, false];
        yield 'a subdomain as origin' => ['https://sicher.' . SecurityKeyFixture::HOST, false, false, false, false];
        yield 'a key of another account' => [null, false, false, true, false];
    }

    #[Test]
    #[DataProvider('loginCases')]
    public function IAM_20_KeyLogsIn(?string $origin, bool $ownChallenge, bool $wrongSignature, bool $otherAccount, bool $accepted): void
    {
        self::bootKernel();
        $keys = self::keys(SecurityKeyFixture::APP_URL);
        self::assertTrue($keys->available(), 'Keys are not available with an https APP_URL.');
        $own = SecurityKeyFixture::create();
        $foreign = SecurityKeyFixture::create();
        self::register($keys, self::MEMBER, $own);
        self::register($keys, self::OTHER, $foreign);
        self::assertTrue($keys->hasKeys(self::MEMBER), 'The registered key is not counted.');

        $options = $keys->requestOptions(self::MEMBER);
        self::assertNotNull($options, 'No request options were made for an account with a key.');
        $key = $otherAccount ? $foreign : $own;
        $response = $ownChallenge
            ? $key->assertion(random_bytes(32), rightSignature: !$wrongSignature)
            : $key->assertionFor($options, $origin, rightSignature: !$wrongSignature);

        self::assertSame($accepted, $keys->checkAssertion(self::MEMBER, $options, $response), $accepted ? 'The right key was refused.' : 'The assertion was accepted.');
    }

    #[Test]
    public function IAM_20_OnlyOverHttps(): void
    {
        self::bootKernel();
        $url = 'http://' . SecurityKeyFixture::HOST;
        $keys = self::keys($url);
        $key = SecurityKeyFixture::create();
        SecurityKeyFixture::storeRecord(self::connection(), self::MEMBER, $key->record(self::MEMBER));

        self::assertFalse($keys->available(), 'Keys are available with an http:// APP_URL.');
        self::assertNull($keys->requestOptions(self::MEMBER), 'Request options were made with an http:// APP_URL.');

        $challenge = SecurityKeys::newChallenge();
        self::assertNull(
            $keys->verifyRegistration(self::OTHER, 'bernd.kiel@example.org', 'Bernd Kiel', $challenge, SecurityKeyFixture::create()->registration($challenge, $url)),
            'A registration for the http origin was accepted.'
        );

        $requestChallenge = SecurityKeys::newChallenge();
        $options = json_encode([
            'challenge' => SecurityKeyFixture::base64Url($requestChallenge),
            'timeout' => 60000,
            'rpId' => SecurityKeyFixture::HOST,
            'allowCredentials' => [['type' => 'public-key', 'id' => $key->id()]],
            'userVerification' => 'preferred',
        ], JSON_THROW_ON_ERROR);
        self::assertFalse(
            $keys->checkAssertion(self::MEMBER, $options, $key->assertion($requestChallenge, $url)),
            'An assertion for the http origin was accepted.'
        );
    }

    #[Test]
    public function IAM_22_SyncedPasskeyCounterZero(): void
    {
        self::bootKernel();
        $keys = self::keys(SecurityKeyFixture::APP_URL);
        $passkey = SecurityKeyFixture::create();
        self::register($keys, self::MEMBER, $passkey, SecurityKeyFixture::SYNCED_PASSKEY);

        for ($login = 1; $login <= 3; ++$login) {
            // The record as stored, but not backed up: only a record rewritten from the login says it is again.
            [$stored] = SecurityKeyFixture::records(self::connection(), self::MEMBER);
            $record = json_decode($stored, true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($record);
            $record['backupStatus'] = false;
            self::connection()->update('core__second_factor', ['data' => json_encode($record, JSON_THROW_ON_ERROR)], ['principal' => self::MEMBER]);

            $options = $keys->requestOptions(self::MEMBER);
            self::assertNotNull($options, sprintf('No request options for login %d.', $login));
            self::assertTrue(
                $keys->checkAssertion(self::MEMBER, $options, $passkey->assertionFor($options, flags: SecurityKeyFixture::SYNCED_PASSKEY, counter: 0)),
                sprintf('Login %d with the counter 0 was refused.', $login)
            );

            $records = SecurityKeyFixture::records(self::connection(), self::MEMBER);
            self::assertCount(1, $records, 'The login changed the number of keys.');
            $saved = json_decode($records[0], true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($saved);
            self::assertTrue($saved['backupStatus'] ?? null, sprintf('The record was not rewritten after login %d.', $login));
            self::assertSame(0, $saved['counter'] ?? null, sprintf('The stored counter is not 0 after login %d.', $login));
        }
    }

    private static function keys(string $appUrl): SecurityKeys
    {
        return new SecurityKeys(self::connection(), RelyingParty::fromAppUrl($appUrl), new MockClock(new DateTimeImmutable(self::NOW, new DateTimeZone('UTC'))));
    }

    /** Registers the key for the principal from the creation options and stores the record that comes back. */
    private static function register(SecurityKeys $keys, string $principal, SecurityKeyFixture $key, int $flags = SecurityKeyFixture::SECURITY_KEY): void
    {
        $challenge = SecurityKeys::newChallenge();
        $userName = $principal . '@example.org';
        $options = $keys->creationOptions($principal, $userName, 'Anna Berg', $challenge);
        $record = $keys->verifyRegistration($principal, $userName, 'Anna Berg', $challenge, $key->registrationFor($options, flags: $flags));
        self::assertNotNull($record, sprintf('The registration of a key for %s was refused.', $principal));
        SecurityKeyFixture::storeRecord(self::connection(), $principal, $record);
    }

    private static function connection(): Connection
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager->getConnection();
    }
}
