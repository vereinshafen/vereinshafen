<?php

namespace Vereinshafen\Core\Tests\Mail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mime\Email;
use Vereinshafen\Core\Mail\MailFrame;
use Vereinshafen\Core\Mail\MailFrameStore;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Core\Tests\Support\TestPrincipal;

/** Uses the mail helpers of the base; the fixture module "alpha" brings the template. */
final class MailTestPagesTest extends MembersTestCase
{
    protected static function modules(): array
    {
        return ['alpha'];
    }

    /** @return iterable<string, array{string, string, string, string}> page, label of the field ("body" names it), text typed in, its words in the mail */
    public static function pages(): iterable
    {
        yield 'template page' => ['/system/mail/templates/alpha.greeting', 'body', '<p>Probe für {{name}}</p>', 'Probe für'];
        yield 'frame page' => [MailFramePageTest::PAGE, 'Kopf', '<p>Neuer Kopf</p>', 'Neuer Kopf'];
    }

    #[Test]
    #[DataProvider('pages')]
    public function MAIL_16_PagesSendTestMail(string $path, string $field, string $typed, string $shown): void
    {
        $this->client->disableReboot();
        self::saveMailSettings();
        self::service(MailFrameStore::class)->save(new MailFrame('<p>Gespeicherter Kopf</p>', '<p>Gespeicherter Fuß</p>'));
        $before = MailPreviewPagesTest::storedTexts();

        $page = $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(200);
        $recipient = MailFramePageTest::fieldName($page, 'Empfänger');
        $form = $page->selectButton('Testmail senden')->form();
        self::assertSame(AdminFixture::EMAIL, $form->getValues()[$recipient] ?? null, 'The recipient is not the own address.');
        $name = $field === 'body' ? 'body' : MailFramePageTest::fieldName($page, $field);
        $values = [$name => $typed, $recipient => 'anna@example.org'];

        $this->client->submit($form, $values);
        LoginForm::followRedirects($this->client);
        self::assertSame(['anna@example.org'], self::sentTo(), 'The test mail was not sent to the address typed in.');
        $mail = self::mailServer()->sent[0];
        self::assertInstanceOf(Email::class, $mail);
        self::assertStringContainsString($shown, (string) $mail->getHtmlBody(), 'The test mail is not what stands in the form.');
        self::assertSame($before, MailPreviewPagesTest::storedTexts(), 'The test mail saved the form.');

        // An account without the right, with a valid form.
        $member = new TestPrincipal('member:1');
        $member->during($this->client, fn() => $this->client->submit($form, $values));
        self::assertResponseStatusCodeSame(403);
        self::assertCount(1, self::mailIds(), 'The refused account wrote a test mail.');
        self::assertSame(['anna@example.org'], self::sentTo());
    }
}
