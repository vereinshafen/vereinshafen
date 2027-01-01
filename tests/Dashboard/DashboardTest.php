<?php

namespace Vereinshafen\Tests\Dashboard;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;

final class DashboardTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    /**
     * @return array<string, array{string, bool, string}> e-mail address, administrator, title of the welcome card
     */
    public static function users(): array
    {
        return [
            'administrator' => ['admin@example.org', true, 'Hallo, Administrator'],
            'user' => ['user@example.org', false, 'Hallo, user@example.org'],
            'apostrophe' => ["o'neil@example.org", false, "Hallo, o'neil@example.org"]
        ];
    }

    #[DataProvider('users')]
    public function testUI_10_Greeting(string $email, bool $administrator, string $greeting): void
    {
        $client = self::clientWithoutUser();
        $client->loginUser(self::createUser($email, $administrator, self::PASSWORD));

        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertAnySelectorTextSame('.card-title', $greeting);
    }
}
