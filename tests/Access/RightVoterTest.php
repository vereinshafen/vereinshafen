<?php

namespace Vereinshafen\Core\Tests\Access;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\TestPrincipal;
use Vereinshafen\Core\Tests\Support\TestRightProvider;

final class RightVoterTest extends KernelTestCase
{
    #[Test]
    public function ROLE_05_VoterRefusesWithoutRight(): void
    {
        $container = self::getContainer();
        $granted = AccessFixture::area($container, 'Jugend');
        $other = AccessFixture::area($container, 'Senioren');
        $principal = new TestPrincipal('member:7');
        $role = AccessFixture::role($container, 'Leser', [TestRightProvider::READ]);
        AccessFixture::grant($container, $role, $principal->key(), $granted);

        $tokenStorage = $container->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokenStorage);
        $tokenStorage->setToken(new UsernamePasswordToken($principal, AdminFixture::FIREWALL, $principal->getRoles()));
        $checker = $container->get('security.authorization_checker');
        self::assertInstanceOf(AuthorizationCheckerInterface::class, $checker);

        self::assertTrue($checker->isGranted(TestRightProvider::READ, $granted));
        self::assertFalse($checker->isGranted(TestRightProvider::READ, $other));
    }
}
