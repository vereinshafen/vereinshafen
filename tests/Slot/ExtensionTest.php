<?php

namespace Vereinshafen\Core\Tests\Slot;

use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Fixture\Beta\ReceivedNicknames;

final class ExtensionTest extends ModuleTestCase
{
    private const string FIELD = 'form input[name="beta_nickname"]';
    private const string ACTION = 'a[href="#beta"]';
    private const string SECTION = 'section#beta';

    #[Test]
    public function MOD_06_ExtensionAddsToAModulePage(): void
    {
        self::install(on: ['alpha', 'beta']);
        $client = self::createClient();
        $admin = AdminFixture::logIn($client);

        $page = $client->request('GET', '/alpha/new');
        self::assertResponseStatusCodeSame(200);
        foreach ([self::FIELD, self::ACTION, self::SECTION] as $selector) {
            self::assertCount(1, $page->filter($selector), sprintf('"%s" of the extension is not there once.', $selector));
        }

        $client->submit($page->selectButton('Speichern')->form(), ['name' => 'Boje', 'beta_nickname' => 'Tonne']);
        self::assertResponseRedirects('/alpha');
        $received = $client->getContainer()->get(ReceivedNicknames::class);
        self::assertInstanceOf(ReceivedNicknames::class, $received);
        self::assertSame(['Tonne'], $received->values);

        self::install(on: ['alpha'], off: ['beta']);
        $client = self::createClient();
        $client->loginUser($admin, AdminFixture::FIREWALL);
        $page = $client->request('GET', '/alpha/new');
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $page->filter('form input[name="name"]'), 'The form of the module itself is gone.');
        foreach ([self::FIELD, self::ACTION, self::SECTION] as $selector) {
            self::assertCount(0, $page->filter($selector), sprintf('"%s" is there although the extension is off.', $selector));
        }
    }
}
