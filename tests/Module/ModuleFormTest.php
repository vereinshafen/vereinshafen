<?php

namespace Vereinshafen\Tests\Module;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;

final class ModuleFormTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    public function testMOD_08_RefusedInputShowsModuleText(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');
        $client = self::administratorClient();
        $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $crawler = $client->request('GET', '/fixture/form');

        $client->submit($crawler->filter('form[name="note"]')->form(), ['note[text]' => '']);

        self::assertSelectorTextContains(
            'input#note_text.is-invalid ~ .invalid-feedback',
            'Schreib einen Text in die Notiz.'
        );
    }
}
