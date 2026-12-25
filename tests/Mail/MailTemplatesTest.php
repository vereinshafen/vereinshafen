<?php

namespace Vereinshafen\Core\Tests\Mail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Vereinshafen\Core\Mail\MailTemplate;
use Vereinshafen\Core\Mail\MailTemplateNotFoundException;
use Vereinshafen\Core\Mail\MailTemplates;
use Vereinshafen\Core\Mail\MailTemplateType;
use Vereinshafen\Core\Mail\UnknownPlaceholderException;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;
use Vereinshafen\Core\Validation\RefusedMessage;

final class MailTemplatesTest extends ModuleTestCase
{
    private const string KEY = 'alpha.greeting';

    #[Test]
    public function MAIL_02_EditedTemplateIsUsed(): void
    {
        self::install(on: ['alpha']);
        $templates = self::templates();

        $name = 'Anna & <b>{{name}}</b>';
        $shown = 'Anna &amp; &lt;b&gt;{{name}}&lt;/b&gt;';
        $original = ['Moin ' . $name, "<p>Hallo $shown,</p><p>willkommen an Bord, $shown!</p>"];
        self::assertSame($original, $templates->render(self::KEY, ['name' => $name]));

        $templates->edit(self::KEY, 'Ahoi {{name}}', 'Schön, dass du da bist, {{name}}.');
        self::assertTrue($templates->get(self::KEY)->edited);
        $edited = ['Ahoi Anna', 'Schön, dass du da bist, Anna.'];
        self::assertSame($edited, $templates->render(self::KEY, ['name' => 'Anna']));

        $refusal = null;
        try {
            $templates->edit(self::KEY, 'Servus {{nmae}}', '{{name}} von {{verein}} {{ Name }}');
        } catch (UnknownPlaceholderException $caught) {
            $refusal = $caught;
        }
        self::assertNotNull($refusal, 'A text with unknown placeholders was stored.');
        self::assertEqualsCanonicalizing(['nmae', 'verein', ' Name '], $refusal->names);
        self::assertSame($edited, $templates->render(self::KEY, ['name' => 'Anna']), 'The refused text is used.');

        $templates->reset(self::KEY);
        self::assertFalse($templates->get(self::KEY)->edited);
        self::assertSame($original, $templates->render(self::KEY, ['name' => $name]));
    }

    #[Test]
    public function MAIL_02_ModulesBringTemplates(): void
    {
        self::install(on: ['alpha']);
        self::assertContains(self::KEY, self::keys());
        self::templates()->edit(self::KEY, 'Ahoi {{name}}', 'Bis bald');

        self::install(on: [], off: ['alpha']);
        self::assertNotContains(self::KEY, self::keys());
        $missing = null;
        try {
            self::templates()->get(self::KEY);
        } catch (MailTemplateNotFoundException $caught) {
            $missing = $caught;
        }
        self::assertNotNull($missing, 'The template is there although the module is off.');

        self::install(on: ['alpha']);
        self::assertContains(self::KEY, self::keys());
        self::assertSame(['Ahoi Anna', 'Bis bald'], self::templates()->render(self::KEY, ['name' => 'Anna']));
    }

    #[Test]
    public function MAIL_14_TemplateFileFormats(): void
    {
        self::install(on: []);
        self::writeState((new ModuleState())->with(self::entry(self::writePackage('formats', self::formatsModule()))));
        $values = ['name' => 'Anna', 'link' => 'https://example.org/anmelden'];

        [, $formatted] = self::templates()->render('formats.formatted', $values);
        self::assertStringContainsString('<strong>Anna</strong>', $formatted, 'The .html file is not formatted text.');
        self::assertStringContainsString('<a href="https://example.org/anmelden">Anmelden</a>', $formatted);

        [, $plain] = self::templates()->render('formats.plain', $values);
        self::assertStringNotContainsString('<b>', $plain, 'The text file is read as HTML.');
        self::assertStringContainsString('&lt;b&gt;Ahoi&lt;/b&gt; &amp; bis bald', $plain, 'The text file is not shown escaped.');
        self::assertMatchesRegularExpression('#<p>Hallo Anna,</p>\s*<p>#', $plain, 'The blank line does not separate paragraphs.');
        self::assertMatchesRegularExpression('#bis bald<br\s*/?>\s*Dein Vorstand#', $plain, 'The line break is lost.');
    }

    /** @return iterable<string, array{string, string, string}> the field, the subject and the body */
    public static function refusals(): iterable
    {
        yield 'subject missing' => ['subject', '', '<p>Hallo {{name}}</p>'];
        yield 'subject too long' => ['subject', str_repeat('a', 256), '<p>Hallo {{name}}</p>'];
        yield 'body missing' => ['body', 'Moin {{name}}', ''];
    }

    #[Test]
    #[DataProvider('refusals')]
    public function SEC_24_RefusedLikeForm(string $field, string $subject, string $body): void
    {
        self::install(on: ['alpha']);
        $container = self::getContainer();
        $forms = $container->get(FormFactoryInterface::class);
        self::assertInstanceOf(FormFactoryInterface::class, $forms);
        $templates = self::templates();

        ActsAs::account($container, 'mail', ['core.mail.manage']);
        $templates->edit(self::KEY, 'Ahoi {{name}}', '<p>Schön, dass du da bist, {{name}}.</p>');
        $before = $templates->get(self::KEY);

        $form = $forms->create(MailTemplateType::class, null, ['csrf_protection' => false, 'placeholders' => $before->placeholders]);
        $form->submit(['subject' => $subject, 'body' => $body, 'recipient' => '']);
        $shown = array_map(static fn(FormError $error): string => $error->getMessage(), iterator_to_array($form->get($field)->getErrors(), false));
        self::assertNotSame([], $shown, 'The form takes the text; the case does not show a rule.');

        $refusal = null;
        try {
            $templates->edit(self::KEY, $subject, $body);
        } catch (InputRefusedException $caught) {
            $refusal = $caught;
        }
        self::assertNotNull($refusal, 'The template took a text the form refuses.');
        self::assertSame([$field], array_keys($refusal->fields), 'The refusal is not at the field of the form.');
        $rules = $container->get(InputRules::class);
        self::assertInstanceOf(InputRules::class, $rules);
        self::assertSame($shown, array_map(static fn(RefusedMessage $message): string => $rules->text($message), $refusal->of($field)));
        self::assertEquals($before, $templates->get(self::KEY), 'The refused text was stored.');
    }

    /**
     * The files of a module with one template file in HTML and one in plain text, for writePackage().
     *
     * @return array<string, string>
     */
    private static function formatsModule(): array
    {
        // Used once: a class stays loaded until the last test has run.
        $name = 'Formats' . bin2hex(random_bytes(6));
        $namespace = 'Vereinshafen\Fixture\\' . $name;

        return [
            'composer.json' => json_encode([
                'name' => 'fixture/' . strtolower($name),
                'type' => 'vereinshafen-module',
                'version' => '1.0.0',
                'autoload' => ['psr-4' => [$namespace . '\\' => 'src/']],
                'extra' => ['vereinshafen' => ['module' => $namespace . '\FormatsModule']],
            ], JSON_THROW_ON_ERROR),
            'mail/subject.txt' => 'Moin {{name}}',
            'mail/formatted.body.html' => "<p>Hallo <strong>{{name}}</strong>,</p>\n<p><a href=\"{{link}}\">Anmelden</a></p>\n",
            'mail/plain.body.txt' => "Hallo {{name}},\n\n<b>Ahoi</b> & bis bald\nDein Vorstand\n",
            'src/FormatsBundle.php' => sprintf(
                "<?php\n\nnamespace %s;\n\nfinal class FormatsBundle extends \\Vereinshafen\\Core\\Module\\AbstractModuleBundle\n{\n}\n",
                $namespace
            ),
            'src/FormatsModule.php' => sprintf(
                <<<'PHP'
                    <?php

                    namespace %s;

                    use Vereinshafen\Core\Mail\MailTemplateDefinition;

                    final class FormatsModule extends \Vereinshafen\Core\Tests\Support\FixtureModule
                    {
                        public function id(): string
                        {
                            return 'formats';
                        }

                        public function bundle(): string
                        {
                            return FormatsBundle::class;
                        }

                        public function mailTemplates(): array
                        {
                            $mail = dirname(__DIR__) . '/mail/';

                            return [
                                new MailTemplateDefinition('formats.formatted', 'module.name', $mail . 'subject.txt', $mail . 'formatted.body.html', ['name', 'link']),
                                new MailTemplateDefinition('formats.plain', 'module.name', $mail . 'subject.txt', $mail . 'plain.body.txt', ['name', 'link']),
                            ];
                        }
                    }

                    PHP,
                $namespace
            ),
        ];
    }

    /** @return list<string> */
    private static function keys(): array
    {
        return array_map(static fn(MailTemplate $template): string => $template->key, self::templates()->all());
    }

    private static function templates(): MailTemplates
    {
        $templates = self::getContainer()->get(MailTemplates::class);
        self::assertInstanceOf(MailTemplates::class, $templates);

        return $templates;
    }
}
