<?php

namespace Vereinshafen\Core\Tests\MassMail;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\MassMailTestCase;
use Vereinshafen\MassMail\MailingState;
use Vereinshafen\MassMail\MailingTracker;

final class MailingPagesTest extends MassMailTestCase
{
    private const array LABELS = [
        'queued' => 'wartet',
        'sent' => 'gesendet',
        'failed' => 'fehlgeschlagen',
        'no_address' => 'keine Adresse',
        'unclear' => 'unklar',
    ];

    #[Test]
    public function MASS_02_SecondConfirmationOpensTheSentMail(): void
    {
        self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org');
        self::storeAddressee('Bert', 'Brandt', 'bert@example.org');
        $path = '/mass-mail/' . self::storeMailing('Sommerfest', state: MailingState::Draft)->getId();
        $token = $this->token('mailing-send-' . basename($path));

        foreach (['first', 'second'] as $confirmation) {
            $this->client->request('POST', $path . '/send', ['_token' => $token]);
            self::assertResponseRedirects($path, 303, sprintf('The %s confirmation does not lead to the mailing.', $confirmation));
            $page = LoginForm::followRedirects($this->client);
            self::assertResponseStatusCodeSame(200);
            self::assertStringContainsString('Sommerfest', $page->filter('main')->text());
            foreach (['mass_mail__recipient', 'core__mail_message'] as $table) {
                self::assertSame(2, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM ' . $table), sprintf('%s after the %s confirmation', $table, $confirmation));
            }
        }
    }

    #[Test]
    public function MASS_04_SentMailIsShown(): void
    {
        $older = self::storeMailing('Ansegeln', state: MailingState::Done);
        self::connection()->update('mass_mail__mailing', ['created_at' => '2026-01-02 10:00:00'], ['id' => $older->getId()]);
        $mailing = self::storeMailing('Sommerfest', 'Wir treffen uns um neun Uhr am Steg.');

        $names = [
            'queued' => ['Anna Ankerberg', 'Bert Brandt'],
            'sent' => ['Cora Carstens', 'Dora Dahl', 'Emil Ewald'],
            'failed' => ['Fiete Friese'],
            'no_address' => ['Gesa Gerdes'],
            'unclear' => ['Hauke Harms'],
        ];
        foreach ($names as $state => $members) {
            foreach ($members as $name) {
                [$firstName, $lastName] = explode(' ', $name);
                $email = $state === 'no_address' ? null : strtolower($firstName) . '@example.org';
                $recipient = self::storeRecipient($mailing, self::storeAddressee($firstName, $lastName, $email));
                match ($state) {
                    'sent' => self::setMail($recipient, MailState::Sent),
                    'failed' => self::setMail($recipient, MailState::Failed),
                    'unclear' => self::setMail($recipient, MailState::Sending, '-11 minutes'),
                    default => null,
                };
            }
        }
        $deleted = self::storeAddressee('Ilka', 'Iversen', 'ilka@example.org');
        self::storeRecipient($mailing, $deleted);
        self::connection()->delete('members__member', ['id' => $deleted->getId()]);
        $names['queued'][] = 'Gelöschtes Mitglied';
        self::service(MailingTracker::class)->align();

        $list = $this->client->request('GET', '/mass-mail');
        self::assertResponseStatusCodeSame(200);
        self::assertRows(['Sommerfest', 'Ansegeln'], $list);

        $page = $this->client->request('GET', '/mass-mail/' . $mailing->getId())->filter('main');
        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString('Sommerfest', $page->text());
        self::assertStringContainsString('Wir treffen uns um neun Uhr am Steg.', $page->text());
        self::assertStringNotContainsString('Iversen', $page->text());
        self::assertStringNotContainsString('ilka@example.org', $page->text());

        self::assertCount(array_sum(array_map(count(...), $names)), $page->filter('[data-recipient]'));
        foreach ($names as $state => $members) {
            foreach ($members as $name) {
                $row = $page->filter('[data-recipient]')->reduce(static fn(Crawler $row): bool => str_contains($row->text(), $name));
                self::assertCount(1, $row, sprintf('The page does not show "%s" once.', $name));
                self::assertSame($state, $row->attr('data-state'), $name);
                self::assertStringContainsString(self::LABELS[$state], $row->text());
            }
        }
        self::assertCounts(array_map(count(...), $names), $page);
    }

    /**
     * Outside the recipients each state stands next to its number, the number always before or always after it.
     *
     * @param array<string, int> $counts state => number
     */
    private static function assertCounts(array $counts, Crawler $page): void
    {
        foreach ($page->filter('[data-recipient]') as $row) {
            $row->parentNode?->removeChild($row);
        }
        $text = $page->text();

        $before = $after = [];
        foreach (array_keys($counts) as $state) {
            $label = preg_quote(self::LABELS[$state], '/');
            $before[$state] = preg_match('/(\d+)\s*' . $label . '/', $text, $match) === 1 ? (int) $match[1] : null;
            $after[$state] = preg_match('/' . $label . ':?\s*(\d+)/', $text, $match) === 1 ? (int) $match[1] : null;
        }
        self::assertContains($counts, [$before, $after], 'The page does not show the number per state: ' . $text);
    }

    /** A token of the session of $this->client, as a form of the application would carry it. */
    private function token(string $id): string
    {
        $this->client->disableReboot();
        $value = null;
        $listener = static function () use ($id, &$value): void {
            $value ??= self::service(CsrfTokenManagerInterface::class)->getToken($id)->getValue();
        };
        $dispatcher = self::service(EventDispatcherInterface::class);
        $dispatcher->addListener(KernelEvents::CONTROLLER, $listener);
        try {
            $this->client->request('GET', '/mass-mail');
        } finally {
            $dispatcher->removeListener(KernelEvents::CONTROLLER, $listener);
            $this->client->enableReboot();
        }
        self::assertResponseStatusCodeSame(200);
        self::assertIsString($value);

        return $value;
    }
}
