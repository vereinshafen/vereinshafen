<?php

namespace Vereinshafen\Core\Tests\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\UX\LiveComponent\LiveComponentHydrator;
use Symfony\UX\LiveComponent\Metadata\LiveComponentMetadataFactory;
use Symfony\UX\TwigComponent\ComponentAttributes;
use Symfony\UX\TwigComponent\ComponentFactory;
use Twig\Environment;
use Twig\Runtime\EscaperRuntime;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\LoginTestCase;
use Vereinshafen\Fixture\Careless\CarelessModule;
use Vereinshafen\Members\MembersModule;

/** The core refuses a Live Component that names no right, and holds the right one names, in its own requests and inside a page (SEC-06). */
final class LiveComponentAccessTest extends LoginTestCase
{
    private const string OPEN = 'Careless:Open';
    private const string OPEN_CONTENT = 'careless open component';
    private const string GUARDED = 'Careless:Guarded';
    private const string GUARDED_CONTENT = 'careless guarded component';

    protected static function modules(): array
    {
        return ['members', 'login', 'careless'];
    }

    /** @return iterable<string, array{bool}> whether the component is reached inside its login_only page */
    public static function ways(): iterable
    {
        yield 'its own request' => [false];
        yield 'inside the login_only page' => [true];
    }

    #[Test]
    #[DataProvider('ways')]
    public function SEC_06_ComponentWithoutRightRefused(bool $insidePage): void
    {
        // The member holds the right of the module too: the component still names none.
        $this->storeCarelessMember('svea@example.org');

        $this->logInAdmin();
        $this->reach(self::OPEN, $insidePage);
        self::assertResponseStatusCodeSame(403, 'The administrator reaches a Live Component that names no right.');
        self::assertStringNotContainsString(self::OPEN_CONTENT, (string) $this->client->getResponse()->getContent());

        $this->logIn('svea@example.org');
        $this->reach(self::OPEN, $insidePage);
        self::assertResponseStatusCodeSame(403, 'A member reaches a Live Component that names no right.');
        self::assertStringNotContainsString(self::OPEN_CONTENT, (string) $this->client->getResponse()->getContent());
    }

    #[Test]
    #[DataProvider('ways')]
    public function SEC_06_ComponentRightHolds(bool $insidePage): void
    {
        $this->storeLoginMember('Piet', 'Brandt', 'piet@example.org');
        $this->storeCarelessMember('svea@example.org');

        $this->logIn('piet@example.org');
        $this->reach(self::GUARDED, $insidePage);
        self::assertResponseStatusCodeSame(403, 'An account without the right of the Live Component reaches it.');
        self::assertStringNotContainsString(self::GUARDED_CONTENT, (string) $this->client->getResponse()->getContent());

        $this->logIn('svea@example.org');
        $this->reach(self::GUARDED, $insidePage);
        self::assertResponseStatusCodeSame(200, 'An account with the right of the Live Component does not reach it.');
        self::assertStringContainsString(self::GUARDED_CONTENT, (string) $this->client->getResponse()->getContent());
    }

    #[Test]
    public function SEC_06_LoginOnlyComponentAnswers(): void
    {
        $member = $this->storeLoginMember('Svea', 'Ankerberg', 'svea@example.org');
        $role = AccessFixture::role(self::getContainer(), 'Lesen', [MembersModule::READ]);
        AccessFixture::grant(self::getContainer(), $role, self::key($member), null);
        self::storeMember(self::input('Piet', 'Brandt'));
        $this->logIn('svea@example.org');

        $page = $this->client->request('GET', '/members');
        self::assertResponseStatusCodeSame(200);
        self::assertRows(['Ankerberg', 'Brandt'], $page);

        // The browser renders the list again with the props of the page.
        $list = $page->filter('[data-live-name-value="Core:DataList"]');
        self::assertCount(1, $list, 'The page has no list component.');
        $again = $this->client->request('POST', $this->componentUrl('Core:DataList'), [
            'data' => json_encode(['props' => json_decode((string) $list->attr('data-live-props-value'), true, flags: JSON_THROW_ON_ERROR)], JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(200, 'The re-render of the list is refused.');
        self::assertRows(['Ankerberg', 'Brandt'], $again);
    }

    /** Stores a member with the login and the right of the module. */
    private function storeCarelessMember(string $email): void
    {
        $member = $this->storeLoginMember('Svea', 'Ankerberg', $email);
        $role = AccessFixture::role(self::getContainer(), 'Sorglos', [CarelessModule::USE]);
        AccessFixture::grant(self::getContainer(), $role, self::key($member), null);
    }

    /** Requests the component of careless, alone under /_components or through its login_only page. */
    private function reach(string $component, bool $insidePage): Crawler
    {
        if ($insidePage) {
            return $this->client->request('GET', $component === self::OPEN ? '/careless/components/open' : '/careless/components/guarded');
        }

        return $this->client->request('POST', $this->componentUrl($component), ['data' => json_encode(['props' => $this->props($component)], JSON_THROW_ON_ERROR)]);
    }

    /**
     * The props of a component as its first render hands them to the browser,
     * built without mounting it here, where no account is logged in.
     *
     * @return array<string, mixed>
     */
    private function props(string $name): array
    {
        $container = self::getContainer();
        $factory = $container->get('ux.twig_component.component_factory');
        self::assertInstanceOf(ComponentFactory::class, $factory);
        $hydrator = $container->get('ux.live_component.component_hydrator');
        self::assertInstanceOf(LiveComponentHydrator::class, $hydrator);
        $metadata = $container->get('ux.live_component.metadata_factory');
        self::assertInstanceOf(LiveComponentMetadataFactory::class, $metadata);
        $twig = $container->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $attributes = new ComponentAttributes(['id' => 'careless-component'], $twig->getRuntime(EscaperRuntime::class));

        return $hydrator->dehydrate($factory->get($name), $attributes, $metadata->getMetadata($name))->getProps();
    }

    private function componentUrl(string $name): string
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(UrlGeneratorInterface::class, $router);

        return $router->generate('ux_live_component', ['_live_component' => $name]);
    }
}
