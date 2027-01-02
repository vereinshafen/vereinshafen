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

    private const array BUTTONS = ['light' => 'Hell', 'dark' => 'Dunkel', 'device' => 'Automatisch'];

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

        $form = $client->request('GET', '/')->selectButton(self::BUTTONS[$choice])->form();
        $client->submit($form);
        self::assertResponseRedirects();

        $client->getCookieJar()->expire('PHPSESSID');
        $form = $client->request('GET', '/login')->selectButton('Anmelden')->form();
        $client->submit($form, ['_username' => 'user@example.org', '_password' => self::PASSWORD]);
        self::assertResponseRedirects('/');
        $crawler = $client->request('GET', '/');

        self::assertSame($dataTheme, $crawler->filter('script[data-theme]')->attr('data-theme'));
    }

    /**
     * @return array<string, array{?string, string}> theme stored, choice that carries the tick
     */
    public static function storedChoices(): array
    {
        return [
            'light' => ['light', 'light'],
            'dark' => ['dark', 'dark'],
            'nothing stored' => [null, 'device']
        ];
    }

    #[DataProvider('storedChoices')]
    public function testUI_20_CurrentChoiceTicked(?string $stored, string $ticked): void
    {
        $client = self::userClient();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->getRepository(User::class)->findOneBy(['email' => 'user@example.org'])?->setTheme($stored);
        $entityManager->flush();

        $crawler = $client->request('GET', '/');

        $userMenu = $crawler->selectLink('Abmelden')->closest('.dropdown');
        self::assertNotNull($userMenu, 'The page has no user menu with "Abmelden".');
        self::assertStringContainsString('Darstellung', $userMenu->text());
        $labels = ['light' => 'Hell', 'dark' => 'Dunkel', 'device' => 'Automatisch'];
        foreach ($labels as $choice => $label) {
            $item = $userMenu->filter('form[action="/theme/' . $choice . '"] .dropdown-item');
            self::assertCount(1, $item, $choice);
            self::assertStringContainsString($label, $item->text());
            $current = $choice === $ticked;
            self::assertSame($current ? 'true' : null, $item->attr('aria-current'), $choice);
            self::assertSame($current ? 1 : 0, $item->filter('.dropdown-item-indicator')->count(), $choice);
        }
    }
}
