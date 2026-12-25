<?php

namespace Vereinshafen\Core\Tests\Mail;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Vereinshafen\Core\Mail\MailFrameStore;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\MembersTestCase;

/** Uses the helpers of the base; no module runs. */
final class MailFramePageTest extends MembersTestCase
{
    public const string PAGE = '/system/mail/frame';

    protected static function modules(): array
    {
        return [];
    }

    #[Test]
    public function MAIL_12_FrameIsSetOnThePage(): void
    {
        $settings = $this->client->request('GET', '/system/mail/settings');
        self::assertResponseStatusCodeSame(200);
        $page = $this->client->click($settings->selectLink('Rahmen')->link());
        self::assertResponseStatusCodeSame(200);
        self::assertSame(self::PAGE, $this->client->getRequest()->getPathInfo());
        $logoField = self::fieldName($page, 'Logo');

        // Refused at the field: not PNG or JPEG, and larger than 200 KB.
        $png = (string) base64_decode(MailBuildTest::LOGO_PNG, true);
        $refused = [
            'logo.gif' => "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;",
            'large.png' => $png . str_repeat("\0", MailFrameStore::LOGO_BYTES + 1 - strlen($png)),
        ];
        foreach ($refused as $name => $content) {
            $answer = $this->saveFrame(['Kopf' => '<p>Kopf</p>'], $name, $content);
            self::assertRefusedAt($logoField, $answer);
            self::assertNull(self::frames()->logo(), sprintf('The logo %s was stored.', $name));
        }

        $this->saveFrame(['Kopf' => '<p>Segelverein Nordwind</p>', 'Fuß' => '<p>Hafenstraße 1, Kiel</p>'], 'logo.png', $png);
        self::assertResponseRedirects();
        LoginForm::followRedirects($this->client);
        $frame = self::frames()->frame();
        self::assertStringContainsString('Segelverein Nordwind', $frame->head);
        self::assertStringContainsString('Hafenstraße 1, Kiel', $frame->foot);
        $logo = self::frames()->logo();
        self::assertNotNull($logo, 'The logo was not stored.');
        self::assertSame(hash('sha256', $png), self::connection()->fetchOne('SELECT sha256 FROM core__file WHERE id = ?', [$logo->getId()]));

        $page = $this->client->request('GET', self::PAGE);
        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString('Segelverein Nordwind', $page->filter(sprintf('[name="%s"]', self::fieldName($page, 'Kopf')))->text());
        $this->client->submit($page->selectButton('Logo entfernen')->form());
        LoginForm::followRedirects($this->client);
        self::assertNull(self::frames()->logo(), 'The logo was not removed.');
        $frame = self::frames()->frame();
        self::assertStringContainsString('Segelverein Nordwind', $frame->head, 'Removing the logo lost the head.');
        self::assertStringContainsString('Hafenstraße 1, Kiel', $frame->foot, 'Removing the logo lost the foot.');
    }

    /** The name of the form field the label with exactly this text belongs to. */
    public static function fieldName(Crawler $page, string $label): string
    {
        $labels = $page->filter('label')->reduce(static fn(Crawler $node): bool => trim($node->text()) === $label);
        self::assertCount(1, $labels, sprintf('The page has not exactly one label "%s".', $label));
        $field = $page->filter('#' . $labels->attr('for'));
        self::assertCount(1, $field, sprintf('The label "%s" belongs to no field.', $label));

        return (string) $field->attr('name');
    }

    /**
     * Fills the frame form as it is shown, chooses a logo and presses "Speichern"; redirects are not followed.
     *
     * @param array<string, string> $texts label => value
     */
    private function saveFrame(array $texts, string $logoName, string $logoContent): Crawler
    {
        $page = $this->client->request('GET', self::PAGE);
        self::assertResponseStatusCodeSame(200);
        $form = $page->selectButton('Speichern')->form();
        foreach ($texts as $label => $value) {
            $form->setValues([self::fieldName($page, $label) => $value]);
        }
        $folder = self::dataDir() . '/logo-' . bin2hex(random_bytes(6));
        mkdir($folder);
        file_put_contents($folder . '/' . $logoName, $logoContent);
        $logo = $form[self::fieldName($page, 'Logo')];
        self::assertInstanceOf(FileFormField::class, $logo);
        $logo->upload($folder . '/' . $logoName);

        return $this->client->submit($form);
    }

    private static function frames(): MailFrameStore
    {
        return self::service(MailFrameStore::class);
    }
}
