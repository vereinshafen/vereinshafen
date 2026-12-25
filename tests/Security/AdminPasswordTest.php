<?php

namespace Vereinshafen\Core\Tests\Security;

use Closure;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Security\AdminPassword;
use Vereinshafen\Core\Security\ChangePasswordType;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;
use Vereinshafen\Core\Validation\RefusedMessage;

/** The administrator's password: changed only by the administrator, reset only by the system, never too short. */
final class AdminPasswordTest extends KernelTestCase
{
    private const string NEW_PASSWORD = 'ein-neues-langes-Passwort';

    /** @return iterable<string, array{Closure(ContainerInterface): void, string, bool}> who acts, the method, whether it is served */
    public static function callers(): iterable
    {
        $administrator = static function (ContainerInterface $container): void {
            ActsAs::administrator($container);
        };
        $system = static function (ContainerInterface $container): void {
            ActsAs::system($container);
        };
        $everyRight = static function (ContainerInterface $container): void {
            ActsAs::accountWithEveryRight($container, 'member:every-right');
        };

        yield 'change by the administrator' => [$administrator, 'change', true];
        yield 'change by a member holding every right' => [$everyRight, 'change', false];
        yield 'change by the system' => [$system, 'change', false];
        yield 'reset by the system' => [$system, 'reset', true];
        yield 'reset by the administrator' => [$administrator, 'reset', false];
    }

    /** @param Closure(ContainerInterface): void $actAs */
    #[Test]
    #[DataProvider('callers')]
    public function SEC_23_OwnOrSystem(Closure $actAs, string $method, bool $served): void
    {
        $container = self::getContainer();
        $admin = ActsAs::administrator($container);
        $hash = $admin->getPassword();
        $actAs($container);

        $refused = false;
        try {
            self::call($method, $admin, self::NEW_PASSWORD);
        } catch (AccessDeniedException) {
            $refused = true;
        }

        $stored = self::storedAdmin();
        if ($served) {
            self::assertFalse($refused, 'The call was refused.');
            self::assertTrue(self::hasher()->isPasswordValid($stored, self::NEW_PASSWORD), 'The new password was not stored.');

            return;
        }
        self::assertTrue($refused, 'The call was served.');
        self::assertSame($hash, $stored->getPassword(), 'The refused call changed the password.');
    }

    /** @return iterable<string, array{string}> */
    public static function ways(): iterable
    {
        yield 'change' => ['change'];
        yield 'reset' => ['reset'];
    }

    #[Test]
    #[DataProvider('ways')]
    public function SEC_24_TooShort(string $method): void
    {
        $container = self::getContainer();
        $admin = ActsAs::administrator($container);
        $hash = $admin->getPassword();
        $short = str_repeat('a', AdminPassword::MIN_LENGTH - 1);

        $forms = $container->get(FormFactoryInterface::class);
        self::assertInstanceOf(FormFactoryInterface::class, $forms);
        $form = $forms->create(ChangePasswordType::class, null, ['csrf_protection' => false]);
        $form->submit(['current_password' => AdminFixture::PASSWORD, 'new_password' => ['first' => $short, 'second' => $short]]);
        $shown = array_map(static fn(FormError $error): string => $error->getMessage(), iterator_to_array($form->get('new_password')->getErrors(true), false));
        self::assertNotSame([], $shown, 'The form takes the password; the case does not show a rule.');

        if ($method === 'reset') {
            ActsAs::system($container);
        }
        $refusal = null;
        try {
            self::call($method, $admin, $short);
        } catch (InputRefusedException $caught) {
            $refusal = $caught;
        }

        self::assertNotNull($refusal, 'The service took a password the form refuses.');
        self::assertSame(['new_password'], array_keys($refusal->fields), 'The refusal is not at the field of the form.');
        $rules = $container->get(InputRules::class);
        self::assertInstanceOf(InputRules::class, $rules);
        self::assertSame($shown, array_map(static fn(RefusedMessage $message): string => $rules->text($message), $refusal->of('new_password')));
        self::assertSame($hash, self::storedAdmin()->getPassword(), 'The refused password was stored.');
    }

    private static function call(string $method, Admin $admin, string $password): void
    {
        $service = self::getContainer()->get(AdminPassword::class);
        self::assertInstanceOf(AdminPassword::class, $service);
        if ($method === 'change') {
            $service->change($admin, $password);

            return;
        }
        $service->reset($password);
    }

    private static function storedAdmin(): Admin
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->clear();
        $admin = $entityManager->getRepository(Admin::class)->findOneBy(['email' => AdminFixture::EMAIL]);
        self::assertInstanceOf(Admin::class, $admin);

        return $admin;
    }

    private static function hasher(): UserPasswordHasherInterface
    {
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertInstanceOf(UserPasswordHasherInterface::class, $hasher);

        return $hasher;
    }
}
