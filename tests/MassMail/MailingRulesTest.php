<?php

namespace Vereinshafen\Core\Tests\MassMail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\MassMailTestCase;
use Vereinshafen\MassMail\Mailing;
use Vereinshafen\MassMail\MailingService;
use Vereinshafen\MassMail\MailingState;
use Vereinshafen\MassMail\MailingType;
use Vereinshafen\MassMail\MassMailModule;
use Vereinshafen\MassMail\RecipientSelection;

/** The mailing service refuses what MailingType refuses, with the form's texts: a draft's subject on saving, the whole draft on sending. */
final class MailingRulesTest extends MassMailTestCase
{
    use MassMailTables;

    /**
     * @return iterable<string, array{string, string, bool, string}>
     *                                                               the stored subject, the stored body, whether "all" is chosen, the field of the refusal
     */
    public static function draftsRefusedAtSending(): iterable
    {
        yield 'blank subject' => ['  ', 'Moin', true, 'subject'];
        yield 'a subject with {{vorname}}' => ['Moin {{vorname}}', 'Moin', true, 'subject'];
        yield 'a body that is blank after trimming' => ['Sommerfest', "  \n ", true, 'body'];
        yield 'a body with an unknown placeholder' => ['Sommerfest', 'Hallo {{vorname}}', true, 'body'];
        yield 'a selection that ticks nothing' => ['Sommerfest', 'Moin', false, 'mailing'];
    }

    #[Test]
    #[DataProvider('draftsRefusedAtSending')]
    public function SEC_28_AtSending(string $subject, string $body, bool $all, string $field): void
    {
        self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org');
        $submitted = ['subject' => $subject, 'body' => $body, 'who' => $all ? 'all' : 'selection'];
        $shown = $field === 'mailing' ? self::formRootErrors($submitted) : self::formErrors(MailingType::class, null, [], $submitted, $field);
        $mailing = self::storeMailing($subject, $body, MailingState::Draft, new RecipientSelection($all));
        $service = self::service(MailingService::class);
        ActsAs::account(self::getContainer(), 'schriftwart', [MassMailModule::SEND]);
        $before = self::massMailState();

        self::assertInputRefused($field, $shown, static fn(): mixed => $service->send((int) $mailing->getId()));

        self::assertSame(MailingState::Draft, self::mailingState($mailing));
        self::assertSame($before, self::massMailState(), 'The refused send changed the mailing, stored recipients or queued a mail.');
    }

    /** @return iterable<string, array{string, string, bool}> the method, the subject, whether it is served */
    public static function draftSubjects(): iterable
    {
        yield 'saveDraft with a subject over 255 characters' => ['saveDraft', str_repeat('a', 256), false];
        yield 'keepDraft with a subject over 255 characters' => ['keepDraft', str_repeat('a', 256), false];
        yield 'saveDraft with a blank subject' => ['saveDraft', '', true];
    }

    #[Test]
    #[DataProvider('draftSubjects')]
    public function SEC_28_Draft(string $method, string $subject, bool $served): void
    {
        $draft = $method === 'keepDraft' ? self::storeMailing('Sommerfest', 'Moin', MailingState::Draft) : null;
        $id = $draft?->getId();
        $service = self::service(MailingService::class);
        ActsAs::account(self::getContainer(), 'schriftwart', [MassMailModule::SEND]);
        $call = static fn(): mixed => $method === 'keepDraft'
            ? $service->keepDraft($id, $subject, 'Moin', new RecipientSelection(true))
            : $service->saveDraft($id, $subject, 'Moin', new RecipientSelection(true));

        if ($served) {
            $stored = $call();
            self::assertIsInt($stored);
            $mailing = self::stored(Mailing::class, ['id' => $stored]);
            self::assertSame(MailingState::Draft, $mailing->getState());
            self::assertSame($subject, $mailing->getSubject());

            return;
        }
        $shown = self::formErrors(MailingType::class, null, [], ['subject' => $subject, 'body' => 'Moin', 'who' => 'all'], 'subject');
        $before = self::massMailState();

        self::assertInputRefused('subject', $shown, $call);

        self::assertSame($before, self::massMailState(), 'The refused call stored something.');
    }

    /**
     * The errors MailingType shows for the form itself, not for one of its fields.
     *
     * @param array<string, mixed> $submitted
     *
     * @return list<string>
     */
    private static function formRootErrors(array $submitted): array
    {
        $form = self::service(FormFactoryInterface::class)->create(MailingType::class, null, ['csrf_protection' => false]);
        $form->submit($submitted);
        $texts = [];
        foreach ($form->getErrors() as $error) {
            self::assertInstanceOf(FormError::class, $error);
            $texts[] = $error->getMessage();
        }
        self::assertNotSame([], $texts, 'The form takes the selection; the case shows no rule.');

        return $texts;
    }
}
