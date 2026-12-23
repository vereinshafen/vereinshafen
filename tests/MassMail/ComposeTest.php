<?php

namespace Vereinshafen\Core\Tests\MassMail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mime\Email;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Vereinshafen\Core\Mail\MailFrame;
use Vereinshafen\Core\Mail\MailFrameStore;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\MassMailTestCase;
use Vereinshafen\MassMail\Compose;
use Vereinshafen\MassMail\Mailing;
use Vereinshafen\MassMail\MailingState;
use Vereinshafen\MassMail\RecipientSelection;

final class ComposeTest extends MassMailTestCase
{
    use InteractsWithLiveComponents;

    #[Test]
    public function MASS_01_PreviewFollowsTheSelection(): void
    {
        $active = self::storeStatus('Aktiv');
        $passive = self::storeStatus('Passiv', 2);
        $mate = self::storeRank('Steuermann');
        foreach ([['Anna', 'Ankerberg', $mate], ['Bert', 'Brandt', $mate], ['Cora', 'Carstens', null], ['Dora', 'Dahl', null], ['Emil', 'Ewald', null], ['Fiete', 'Friese', null]] as [$firstName, $lastName, $rank]) {
            self::storeAddressee($firstName, $lastName, strtolower($firstName) . '@example.org', status: $active, rank: $rank);
        }
        self::storeAddressee('Gesa', 'Gerdes', status: $active);
        self::storeAddressee('Hauke', 'Harms', 'hauke@example.org', status: $passive, rank: $mate);
        [$activeId, $passiveId, $mateId] = [(string) $active->getId(), (string) $passive->getId(), (string) $mate->getId()];
        $firstFive = ['Ankerberg', 'Brandt', 'Carstens', 'Dahl', 'Ewald'];

        $compose = $this->compose();
        self::assertPreview(7, $firstFive, ['Gerdes'], $compose);

        self::fill($compose, ['who' => 'selection', 'status' => [$activeId]]);
        self::assertPreview(6, $firstFive, ['Gerdes'], $compose);
        self::assertPreview(6, [...$firstFive, 'Friese'], ['Gerdes'], $compose->call('showAll'));

        self::fill($compose, ['rank' => [$mateId]]);
        self::assertPreview(2, ['Ankerberg', 'Brandt'], [], $compose);
        self::fill($compose, ['status' => [$activeId, $passiveId]]);
        self::assertPreview(3, ['Ankerberg', 'Brandt', 'Harms'], [], $compose);
        self::fill($compose, ['status' => [$passiveId], 'rank' => []]);
        self::assertPreview(1, ['Harms'], [], $compose);
    }

    /**
     * @param array<string, string|list<string>> $values what differs from a complete mail to all members
     * @param string|null                        $field  where the error stands; null: anywhere on the page
     */
    #[Test]
    #[DataProvider('incompleteMails')]
    public function MASS_01_IncompleteMailIsRefused(array $values, ?string $field, string $named = ''): void
    {
        self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org');
        $unreachable = self::storeStatus('Unerreichbar');
        self::storeAddressee('Bert', 'Brandt', status: $unreachable);
        if (isset($values['status'])) {
            $values['status'] = [(string) $unreachable->getId()];
        }

        $compose = $this->compose();
        self::fill($compose, $values + ['subject' => 'Sommerfest', 'body' => 'Moin {{name}}!']);
        $page = $compose->call('confirm')->render()->crawler();

        self::assertResponseStatusCodeSame(422);
        if ($field !== null) {
            self::assertRefusedAt($field, $page);
        }
        $errors = $page->filter('.invalid-feedback, .alert-danger');
        self::assertGreaterThan(0, $errors->count(), 'The page shows no error.');
        self::assertStringContainsString($named, $errors->text());
        $this->assertComponentNotDispatchBrowserEvent($compose, 'mass-mail:confirm');
        self::assertSame(0, self::countMailings());
    }

    /** @return iterable<string, array{0: array<string, string|list<string>>, 1: string|null, 2?: string}> */
    public static function incompleteMails(): iterable
    {
        yield 'without subject' => [['subject' => ''], 'mailing[subject]'];
        yield 'without text' => [['body' => ''], 'mailing[body]'];
        yield 'unknown placeholder in the subject' => [['subject' => 'Moin {{kosename}}'], 'mailing[subject]', 'kosename'];
        yield 'unknown placeholder in the text' => [['body' => 'Moin {{kosename}}'], 'mailing[body]', 'kosename'];
        yield 'nothing ticked' => [['who' => 'selection'], null];
        yield 'no reachable recipient' => [['who' => 'selection', 'status' => ['of the member without an address']], null];
    }

    #[Test]
    public function MASS_01_DraftIsContinuedAndDeleted(): void
    {
        $active = self::storeStatus('Aktiv');
        $activeId = (int) $active->getId();
        self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org', status: $active);

        $compose = $this->compose();
        self::fill($compose, ['subject' => 'Sommerfest', 'body' => 'Moin {{name}}!', 'who' => 'selection', 'status' => [(string) $activeId]]);
        $this->assertComponentDispatchBrowserEvent($compose->call('confirm'), 'mass-mail:confirm');
        $draft = self::stored(Mailing::class, ['subject' => 'Sommerfest']);
        self::assertSame(MailingState::Draft, $draft->getState());
        self::assertSame('Moin {{name}}!', $draft->getBody());
        self::assertEquals(new RecipientSelection(false, [$activeId]), $draft->getSelection());

        self::fill($compose, ['subject' => 'Herbstfest']);
        $this->assertComponentDispatchBrowserEvent($compose->call('confirm'), 'mass-mail:confirm');
        self::assertSame(1, self::countMailings());
        self::assertSame('Herbstfest', self::stored(Mailing::class, ['id' => $draft->getId()])->getSubject());

        $path = sprintf('/mass-mail/%d/edit', $draft->getId());
        $page = $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('Herbstfest', $page->filter('[name="mailing[subject]"]')->attr('value'));
        self::assertSame('Moin {{name}}!', $page->filter('[name="mailing[body]"]')->text());
        self::assertSame(['selection'], $page->filter('[name="mailing[who]"][checked]')->extract(['value']));
        self::assertSame([(string) $activeId], $page->filter('[name="mailing[status][]"][checked]')->extract(['value']));

        $this->delete($path, 'Entwurf löschen');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(0, self::countMailings());

        // Sent in another window while the page of the draft is still open.
        $sent = self::storeMailing('Sommerfest', state: MailingState::Draft);
        $page = $this->client->request('GET', sprintf('/mass-mail/%d/edit', $sent->getId()));
        $form = $page->filter('form[action$="/delete"]')->selectButton('Entwurf löschen')->form();
        self::connection()->update('mass_mail__mailing', ['state' => MailingState::Sending->value], ['id' => $sent->getId()]);
        $this->client->submit($form);
        self::assertSame(MailingState::Sending, self::mailingState($sent));
    }

    #[Test]
    public function MAIL_15_PreviewFollowsTheForm(): void
    {
        self::service(MailFrameStore::class)->save(new MailFrame('<p>Kopf vom Segelverein</p>', ''));

        $compose = $this->compose();
        self::fill($compose, ['subject' => 'Sommerfest', 'body' => '<p><strong>Sommerfest</strong> am Steg</p>']);
        $preview = self::preview($compose);
        self::assertStringContainsString('<strong>Sommerfest</strong> am Steg', $preview);
        self::assertStringContainsString('Kopf vom Segelverein', $preview);

        self::fill($compose, ['body' => '<p><em>Herbstfest</em> im Hafen</p>']);
        $preview = self::preview($compose);
        self::assertStringContainsString('<em>Herbstfest</em> im Hafen', $preview);
        self::assertStringNotContainsString('Sommerfest', $preview);
        self::assertSame(0, self::countMailings());
    }

    #[Test]
    public function MAIL_16_TestMailOfDraft(): void
    {
        self::saveMailSettings();
        self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org');
        $compose = $this->compose();
        $compose->set('mailing.body', '<p>Wir treffen uns</p>');
        $compose->call('upload', [], ['attachments' => [self::upload('Einladung.txt', 'Moin')]]);
        self::assertResponseStatusCodeSame(200);
        $draft = self::stored(Mailing::class, []);
        $component = $compose->component();
        self::assertInstanceOf(Compose::class, $component);
        self::assertSame(AdminFixture::EMAIL, $component->testRecipient, 'The field is not filled with the own address.');

        self::fill($compose, ['subject' => 'Sommerfest', 'body' => '<p><strong>Neu</strong> am Steg</p>']);
        $compose->set('testRecipient', 'kasse@example.org');
        self::assertResponseStatusCodeSame(200);
        $compose->call('sendTest');
        self::assertResponseStatusCodeSame(200);

        self::assertSame(['kasse@example.org'], self::sentTo());
        $mail = self::mailServer()->sent[0];
        self::assertInstanceOf(Email::class, $mail);
        self::assertStringContainsString('Sommerfest', (string) $mail->getSubject());
        self::assertStringContainsString('<strong>Neu</strong> am Steg', (string) $mail->getHtmlBody());
        self::assertSame([['Einladung.txt' => 'Moin']], self::mailServer()->files);
        self::assertSame([true], array_map(boolval(...), self::connection()->fetchFirstColumn('SELECT test FROM core__mail_message')));

        $stored = self::stored(Mailing::class, ['id' => $draft->getId()]);
        self::assertSame(MailingState::Draft, $stored->getState());
        self::assertSame('', $stored->getSubject());
        self::assertStringNotContainsString('Neu', $stored->getBody());
        self::assertSame(1, self::countMailings());
        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM mass_mail__recipient'));
    }

    /** The compose form for a new mail. */
    private function compose(): TestLiveComponent
    {
        $compose = $this->createLiveComponent('MassMail:Compose', [], $this->client);
        // The helper switches it off, but a refused form is answered through an exception.
        $this->client->catchExceptions(true);

        return $compose;
    }

    /** @param array<string, string|list<string>> $values field => value, a checkbox group as a whole */
    private static function fill(TestLiveComponent $compose, array $values): void
    {
        foreach ($values as $field => $value) {
            $compose->set('mailing.' . $field, $value);
            self::assertResponseStatusCodeSame(200);
        }
    }

    /**
     * @param list<string> $shown          last names, in this order
     * @param list<string> $withoutAddress last names
     */
    private static function assertPreview(int $count, array $shown, array $withoutAddress, TestLiveComponent $compose): void
    {
        $page = $compose->render()->crawler();
        self::assertResponseStatusCodeSame(200);
        self::assertSame((string) $count, $page->filter('[data-recipient-count]')->text());
        foreach (['[data-preview-recipient]' => $shown, '[data-without-address]' => $withoutAddress] as $selector => $names) {
            $texts = $page->filter($selector)->each(static fn(Crawler $element): string => $element->text());
            self::assertCount(count($names), $texts, sprintf('%s: %s', $selector, implode(' | ', $texts)));
            foreach ($names as $index => $name) {
                self::assertStringContainsString($name, $texts[$index]);
            }
        }
    }

    /** The finished mail the card "Vorschau" shows after "Vorschau aktualisieren". */
    private static function preview(TestLiveComponent $compose): string
    {
        $frame = $compose->call('preview')->render()->crawler()->filter('iframe[sandbox]');
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $frame, 'The page shows no preview.');

        return (string) $frame->attr('srcdoc');
    }

    private static function countMailings(): int
    {
        return (int) self::connection()->fetchOne('SELECT COUNT(*) FROM mass_mail__mailing');
    }
}
