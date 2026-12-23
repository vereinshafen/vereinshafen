<?php

namespace Vereinshafen\Core\Tests\Mail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Mail\MailHtml;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

final class MailHtmlTest extends ModuleTestCase
{
    #[Test]
    public function MAIL_11_TextPartKeepsAddresses(): void
    {
        $html = '<h2>Einladung</h2>'
            . '<p>Hallo&nbsp;Anna, <strong>willkommen</strong> an Bord.</p>'
            . '<p>Fragen an max_mustermann@example.org oder <a href="mailto:vorstand_nord@example.org">den Vorstand</a>.</p>'
            . '<p>Der <a href="https://example.org/toern_2027/*/plan?a=1&amp;b=2">Törnplan</a> und die Fotos unter https://example.org/fotos_*_2027</p>'
            . '<ul><li>Erster Punkt</li><li>Zweiter Punkt</li></ul>'
            . '<p>Bis bald</p>';

        $text = self::mailHtml()->toText($html);

        foreach ([
            'Einladung', 'Hallo Anna', 'willkommen', 'an Bord', 'max_mustermann@example.org', 'den Vorstand',
            'mailto:vorstand_nord@example.org', 'Törnplan', 'https://example.org/toern_2027/*/plan?a=1&b=2',
            'https://example.org/fotos_*_2027', 'Erster Punkt', 'Zweiter Punkt', 'Bis bald',
        ] as $part) {
            self::assertStringContainsString($part, $text, sprintf('The text part lacks "%s": %s', $part, $text));
        }
        self::assertStringNotContainsString('\\', $text, 'The text part holds escapes.');
        foreach (['&nbsp;', "\u{a0}", '&amp;', '<p>', '<strong>', '<a ', '<li>'] as $markup) {
            self::assertStringNotContainsString($markup, $text, sprintf('The text part holds "%s".', $markup));
        }
    }

    /** @return iterable<string, array{string, list<string>, list<string>}> HTML, what the result must hold (entities decoded), what it must not hold */
    public static function sanitizeCases(): iterable
    {
        yield 'script' => ['<p>a<script>alert(1)</script>b</p>', ['<p>ab</p>'], ['<script', 'alert']];
        yield 'form' => [
            '<p>Moin</p><form action="https://evil.example/x"><input name="x"><textarea>t</textarea><button>Los</button></form>',
            ['<p>Moin</p>'],
            ['<form', '<input', '<textarea', '<button', 'evil.example'],
        ];
        yield 'iframe' => ['<p>Moin</p><iframe src="https://evil.example/x"></iframe>', ['<p>Moin</p>'], ['<iframe', 'evil.example']];
        yield 'image' => [
            '<p><img src="https://evil.example/a.png" alt="a">Text<img src="data:image/png;base64,AAAA" alt="b"></p>',
            ['Text'],
            ['<img', 'evil.example', 'data:'],
        ];
        yield 'javascript link' => [
            '<p><a href="javascript:alert(1)">Eins</a> <a href="JaVaScRiPt&#x09;:alert(2)">Zwei</a></p>',
            ['Eins', 'Zwei'],
            ['href', 'javascript', 'JaVaScRiPt', 'alert'],
        ];
        yield 'data link' => ['<p><a href="data:text/html;base64,PHNjcmlwdD4=">Klick</a></p>', ['Klick'], ['href', 'data:']];
        yield 'relative link' => ['<p><a href="/system/mail/settings">Klick</a></p>', ['Klick'], ['href', '/system']];
        yield 'protocol-relative link' => ['<p><a href="//evil.example/x">Klick</a></p>', ['Klick'], ['href', 'evil.example']];
        yield 'class' => ['<p class="lead">Moin</p>', ['Moin'], ['class', 'lead']];
        yield 'style property outside the list' => [
            '<p style="position: fixed; top: 0; color: blue;">Moin</p>',
            ['color: blue', 'Moin'],
            ['position', 'fixed', 'top'],
        ];
        yield 'url( in a style' => [
            '<p><span style="background-color: url(https://evil.example/x.png);">Moin</span></p>',
            ['Moin'],
            ['url(', 'evil.example'],
        ];
        yield 'http link' => ['<p><a href="http://example.org/termine">Termine</a></p>', ['<a href="http://example.org/termine">Termine</a>'], []];
        yield 'https link' => ['<p><a href="https://example.org/termine">Termine</a></p>', ['<a href="https://example.org/termine">Termine</a>'], []];
        yield 'mailto link' => [
            '<p><a href="mailto:vorstand@example.org">Vorstand</a></p>',
            ['<a href="mailto:vorstand@example.org">Vorstand</a>'],
            [],
        ];
        yield 'the six style properties' => [
            '<p style="text-align: center;"><span style="color: rgb(230, 0, 0); background-color: #ff0; font-weight: bold; font-style: italic; text-decoration: underline;">x</span></p>',
            ['text-align: center', 'color: rgb(230, 0, 0)', 'background-color: #ff0', 'font-weight: bold', 'font-style: italic', 'text-decoration: underline'],
            [],
        ];
        yield 'link target that is one placeholder' => ['<p><a href="{{link}}">{{link}}</a></p>', ['<a href="{{link}}">{{link}}</a>'], []];
        yield 'placeholders in text' => [
            '<p>Hallo {{name}}, dein Beitrag: {{fee.amount}} bis {{valid_until}}</p>',
            ['<p>Hallo {{name}}, dein Beitrag: {{fee.amount}} bis {{valid_until}}</p>'],
            [],
        ];
        yield 'text longer than 20000 bytes' => [
            '<p>' . str_repeat('Segeln am Sonnabend. ', 1200) . '</p><p>ENDE</p>',
            [str_repeat('Segeln am Sonnabend. ', 1200), '<p>ENDE</p>'],
            [],
        ];
    }

    /**
     * @param list<string> $kept
     * @param list<string> $removed
     */
    #[Test]
    #[DataProvider('sanitizeCases')]
    public function MAIL_13_SanitizeRemovesWhatIsNotAllowed(string $html, array $kept, array $removed): void
    {
        $clean = self::mailHtml()->sanitize($html);

        // The sanitizer may write characters as entities (e.g. "@" as "&#64;"), which mean the same.
        $decoded = html_entity_decode($clean, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        foreach ($kept as $part) {
            self::assertStringContainsString($part, $decoded, sprintf('"%s" was not kept: %s', $part, $clean));
        }
        foreach ($removed as $part) {
            self::assertStringNotContainsString($part, $clean, sprintf('"%s" was not removed.', $part));
        }
    }

    #[Test]
    public function MAIL_13_ValuesAreText(): void
    {
        $html = '<p>Hallo {{name}},</p><p>{{note}}</p><p><a href="{{link}}">Anmelden</a></p>';

        $filled = self::mailHtml()->fill($html, [
            'name' => '<b>Anna</b> & Co',
            'note' => "Zeile eins\nZeile zwei {{link}}",
            'link' => 'javascript:alert(1)',
        ]);

        self::assertStringNotContainsString('<b>', $filled, 'HTML in a value was read as HTML.');
        self::assertStringContainsString('&lt;b&gt;Anna&lt;/b&gt; &amp; Co', $filled, 'HTML in a value is not shown as text.');
        self::assertMatchesRegularExpression('#Zeile eins<br\s*/?>\s*Zeile zwei#', $filled, 'The line break of a value is not a <br>.');
        self::assertStringContainsString('Zeile zwei {{link}}', $filled, 'A placeholder inside a value was filled.');
        self::assertStringContainsString('Anmelden', $filled);
        self::assertStringNotContainsString('javascript', $filled, 'A javascript: value is a link target.');
        self::assertStringNotContainsString('alert', $filled);
    }

    #[Test]
    public function MAIL_14_FormattingIsKept(): void
    {
        // What the editor writes for each of its buttons.
        $formatted = [
            'bold' => '<p>abc <strong>def</strong> ghi</p>',
            'italic' => '<p>abc <em>def</em> ghi</p>',
            'bold and italic' => '<p>abc <strong><em>def</em></strong> ghi</p>',
            'heading' => '<h2>abc def ghi</h2>',
            'bulleted list' => '<ul><li>abc</li><li>def</li></ul>',
            'numbered list' => '<ol><li>abc</li><li>def</li></ol>',
            'link' => '<p>abc <a href="https://example.org/termine">def</a> ghi</p>',
            'alignment' => '<p style="text-align: center;">abc def ghi</p>',
            'text colour' => '<p>abc <span style="color: rgb(204, 204, 204);">def</span> ghi</p>',
            'background colour' => '<p>abc <span style="background-color: rgb(255, 255, 0);">def</span> ghi</p>',
        ];

        foreach ($formatted as $format => $html) {
            self::assertSame($html, self::mailHtml()->sanitize($html), sprintf('The %s did not come through unchanged.', $format));
        }
    }

    #[Test]
    public function SEC_02_IdAttributesAreDropped(): void
    {
        self::assertSame('<p>Moin</p>', self::mailHtml()->sanitize('<p id="x">Moin</p>'));
    }

    private static function mailHtml(): MailHtml
    {
        if (!self::$booted) {
            self::bootKernel(['withoutModules' => true]);
        }
        $mailHtml = self::getContainer()->get(MailHtml::class);
        self::assertInstanceOf(MailHtml::class, $mailHtml);

        return $mailHtml;
    }
}
