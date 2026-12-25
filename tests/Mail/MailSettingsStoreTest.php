<?php

namespace Vereinshafen\Core\Tests\Mail;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Vereinshafen\Core\Mail\MailEncryption;
use Vereinshafen\Core\Mail\MailLimit;
use Vereinshafen\Core\Mail\MailLimitPeriod;
use Vereinshafen\Core\Mail\MailSettings;
use Vereinshafen\Core\Mail\MailSettingsStore;
use Vereinshafen\Core\Mail\MailSettingsType;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;
use Vereinshafen\Core\Validation\RefusedMessage;

final class MailSettingsStoreTest extends KernelTestCase
{
    #[Test]
    public function MAIL_01_PasswordIsKeptUntilReplaced(): void
    {
        $store = self::getContainer()->get(MailSettingsStore::class);
        self::assertInstanceOf(MailSettingsStore::class, $store);

        $store->save(self::settings('alt.example.org', 'verein', 'erstes'), false);
        self::assertEquals(self::settings('alt.example.org', 'verein', 'erstes'), $store->load());

        $store->save(self::settings('neu.example.org', 'verein', ''), true);
        self::assertEquals(self::settings('neu.example.org', 'verein', 'erstes'), $store->load(), 'The password was not kept.');

        $store->save(self::settings('neu.example.org', 'verein', 'zweites'), false);
        self::assertSame('zweites', $store->load()?->password, 'The password was not replaced.');

        $store->save(self::settings('neu.example.org', '', ''), true);
        self::assertEquals(self::settings('neu.example.org', '', ''), $store->load(), 'The password is there without a user name.');
        $store->save(self::settings('neu.example.org', 'verein', ''), true);
        self::assertSame('', $store->load()?->password, 'The password came back with the user name.');
    }

    /**
     * Each case: the field, the value the form gets there, and the same value given to the store.
     *
     * @return iterable<string, array{string, string, Closure(MailSettingsStore): void}>
     */
    public static function refusals(): iterable
    {
        $long = str_repeat('a', 256);

        yield 'host missing' => ['host', '', static fn(MailSettingsStore $store) => $store->save(self::valid(host: ''), false)];
        yield 'host too long' => ['host', $long, static fn(MailSettingsStore $store) => $store->save(self::valid(host: $long), false)];
        yield 'port out of range' => ['port', '0', static fn(MailSettingsStore $store) => $store->save(self::valid(port: 0), false)];
        yield 'sender address missing' => ['from_address', '', static fn(MailSettingsStore $store) => $store->save(self::valid(fromAddress: ''), false)];
        yield 'sender address malformed' => ['from_address', 'verein.example.org', static fn(MailSettingsStore $store) => $store->save(self::valid(fromAddress: 'verein.example.org'), false)];
        yield 'sender name too long' => ['from_name', $long, static fn(MailSettingsStore $store) => $store->save(self::valid(fromName: $long), false)];
        yield 'limit out of range' => ['limit_count', '0', static fn(MailSettingsStore $store) => $store->saveLimit(new MailLimit(0, MailLimitPeriod::Hour))];
        yield 'days to keep out of range' => ['keep_sent_days', '3651', static fn(MailSettingsStore $store) => $store->saveKeepSentDays(3651)];
    }

    /** @param Closure(MailSettingsStore): void $save */
    #[Test]
    #[DataProvider('refusals')]
    public function SEC_24_RefusedLikeForm(string $field, string $value, Closure $save): void
    {
        $container = self::getContainer();
        $store = $container->get(MailSettingsStore::class);
        self::assertInstanceOf(MailSettingsStore::class, $store);
        $forms = $container->get(FormFactoryInterface::class);
        self::assertInstanceOf(FormFactoryInterface::class, $forms);

        ActsAs::account($container, 'mail', ['core.mail.manage']);
        $store->save(self::valid(), false);
        $store->saveLimit(new MailLimit(100, MailLimitPeriod::Day));
        $store->saveKeepSentDays(90);
        $stored = [$store->load(), $store->limit(), $store->keepSentDays()];

        $form = $forms->create(MailSettingsType::class, null, ['csrf_protection' => false]);
        $form->submit([...self::validFormData(), $field => $value]);
        $shown = array_map(static fn(FormError $error): string => $error->getMessage(), iterator_to_array($form->get($field)->getErrors(), false));
        self::assertNotSame([], $shown, 'The form takes the value; the case does not show a rule.');

        $refusal = null;
        try {
            $save($store);
        } catch (InputRefusedException $caught) {
            $refusal = $caught;
        }
        self::assertNotNull($refusal, 'The store took a value the form refuses.');
        self::assertSame([$field], array_keys($refusal->fields), 'The refusal is not at the field of the form.');
        $rules = $container->get(InputRules::class);
        self::assertInstanceOf(InputRules::class, $rules);
        self::assertSame($shown, array_map(static fn(RefusedMessage $message): string => $rules->text($message), $refusal->of($field)));
        self::assertEquals($stored, [$store->load(), $store->limit(), $store->keepSentDays()], 'The refused value was stored.');
    }

    private static function valid(string $host = 'smtp.example.org', int $port = 587, string $fromAddress = 'verein@example.org', string $fromName = 'Segelverein'): MailSettings
    {
        return new MailSettings($host, $port, MailEncryption::StartTls, '', '', $fromAddress, $fromName);
    }

    /** @return array<string, string> what the form gets for self::valid() and a limit */
    private static function validFormData(): array
    {
        return [
            'host' => 'smtp.example.org',
            'port' => '587',
            'encryption' => MailEncryption::StartTls->value,
            'user' => '',
            'password' => '',
            'from_address' => 'verein@example.org',
            'from_name' => 'Segelverein',
            'limit_count' => '100',
            'limit_period' => MailLimitPeriod::Day->value,
            'keep_sent_days' => '90',
        ];
    }

    private static function settings(string $host, string $user, string $password): MailSettings
    {
        return new MailSettings($host, 587, MailEncryption::StartTls, $user, $password, 'verein@example.org', 'Segelverein');
    }
}
