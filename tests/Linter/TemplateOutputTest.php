<?php

namespace Vereinshafen\Core\Tests\Linter;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Source;

/**
 * Unescaped output planted outside the list of the template check, in a template and inside an embedded
 * template, is reported with the template and the expression.
 */
final class TemplateOutputTest extends KernelTestCase
{
    private const string TEMPLATE = 'planted/output.html.twig';

    /**
     * @return iterable<string, array{string}>
     */
    public static function rawOutputs(): iterable
    {
        yield 'in a template' => ['<p>{{ planted_value|raw }}</p>'];
        yield 'inside an embedded template' => [
            "{% embed 'base.html.twig' %}{% block body %}<p>{{ planted_value|raw }}</p>{% endblock %}{% endembed %}",
        ];
    }

    #[Test]
    #[DataProvider('rawOutputs')]
    public function SEC_16_RawOutput(string $code): void
    {
        $findings = self::findings(self::applicationTwig(), $code);

        self::assertCount(1, $findings, implode("\n", $findings));
        self::assertStringStartsWith(self::TEMPLATE . ':', $findings[0]);
        self::assertStringContainsString('planted_value', $findings[0]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function safeCallables(): iterable
    {
        yield 'in a template' => ["<p>{{ planted_html('x') }}</p>"];
        yield 'inside an embedded template' => [
            "{% embed 'base.html.twig' %}{% block body %}<p>{{ planted_html('x') }}</p>{% endblock %}{% endembed %}",
        ];
    }

    #[Test]
    #[DataProvider('safeCallables')]
    public function SEC_16_SafeCallable(string $code): void
    {
        $twig = new Environment(new ArrayLoader(), ['autoescape' => 'html']);
        $twig->addExtension(new PlantedSafeExtension());

        $findings = self::findings($twig, $code);

        self::assertCount(1, $findings, implode("\n", $findings));
        self::assertStringStartsWith(self::TEMPLATE . ':', $findings[0]);
        self::assertStringContainsString('planted_html', $findings[0]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function escapingSwitchedOff(): iterable
    {
        yield 'in a template' => ['{% autoescape false %}<p>{{ planted_value }}</p>{% endautoescape %}'];
        yield 'inside an embedded template' => [
            "{% embed 'base.html.twig' %}{% block body %}{% autoescape false %}<p>{{ planted_value }}</p>{% endautoescape %}{% endblock %}{% endembed %}",
        ];
    }

    #[Test]
    #[DataProvider('escapingSwitchedOff')]
    public function SEC_16_EscapingSwitchedOff(string $code): void
    {
        $findings = self::findings(self::applicationTwig(), $code);

        self::assertNotEmpty($findings);
        foreach ($findings as $finding) {
            self::assertStringStartsWith(self::TEMPLATE . ':', $finding);
        }
    }

    private static function applicationTwig(): Environment
    {
        self::bootKernel();
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig;
    }

    /**
     * @return list<string>
     */
    private static function findings(Environment $twig, string $code): array
    {
        return (new TemplateOutput($twig))->findings([new Source($code, self::TEMPLATE)]);
    }
}
