<?php

namespace Vereinshafen\Core\Tests\Security;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Vereinshafen\Core\Tests\Support\AdminFixture;

final class AccessTest extends WebTestCase
{
    #[Test]
    public function AUTH_03_PageNeedsLogin(): void
    {
        $client = self::createClient();
        $admin = AdminFixture::create($client);

        $client->request('GET', '/');
        self::assertResponseRedirects('/login');

        $client->request('GET', '/login');
        self::assertResponseStatusCodeSame(200);

        $client->loginUser($admin, AdminFixture::FIREWALL);
        $client->request('GET', '/');
        self::assertResponseStatusCodeSame(200);
    }
}
