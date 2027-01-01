<?php

namespace Vereinshafen\Tests\User;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;
use Vereinshafen\User\Entity\User;

final class ThemeTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    /**
     * @return array<string, array{string, ?string, string}> choice, theme stored before, data-theme afterwards
     */
    public static function choices(): array
    {
        return [
            'light' => ['light', 'dark', 'light'],
            'dark' => ['dark', 'light', 'dark'],
            'as the device' => ['device', 'dark', '']
        ];
    }

    #[DataProvider('choices')]
    public function testUI_20_ChoiceRememberedForUser(string $choice, ?string $before, string $dataTheme): void
    {
        $client = self::userClient();
        self::getContainer()->get('cache.rate_limiter')->clear();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->getRepository(User::class)->findOneBy(['email' => 'user@example.org'])?->setTheme($before);
        $entityManager->flush();

        $form = $client->request('GET', '/')->filter('form[action="/theme/' . $choice . '"]')->form();
        $client->submit($form);
        self::assertResponseRedirects();

        $client->getCookieJar()->expire('PHPSESSID');
        $form = $client->request('GET', '/login')->selectButton('Anmelden')->form();
        $client->submit($form, ['_username' => 'user@example.org', '_password' => self::PASSWORD]);
        self::assertResponseRedirects('/');
        $crawler = $client->request('GET', '/');

        self::assertSame($dataTheme, $crawler->filter('script[data-theme]')->attr('data-theme'));
    }
}
