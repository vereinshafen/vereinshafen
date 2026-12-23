<?php

namespace Vereinshafen\Core\Tests\Setup;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Settings\Settings;
use Vereinshafen\Core\Tests\Support\AdminFixture;

final class SetupTest extends WebTestCase
{
    private const array VALID = [
        'club_name' => 'TSV Hafenstadt 1898 e. V.',
        'email' => 'vorstand@example.org',
        'password[first]' => 'ein-sehr-langes-Passwort',
        'password[second]' => 'ein-sehr-langes-Passwort',
    ];

    /**
     * @return iterable<string, array{array<string, string>, string|null}>
     */
    public static function forms(): iterable
    {
        yield 'valid form' => [[], null];
        yield 'passwords differ' => [['password[second]' => 'ein-anderes-langes-Passwort'], 'password[first]'];
        yield 'password shorter than 12' => [['password[first]' => 'abcdefghijk', 'password[second]' => 'abcdefghijk'], 'password[first]'];
        yield 'invalid e-mail' => [['email' => 'keine-adresse'], 'email'];
    }

    /**
     * @param array<string, string> $changes
     */
    #[Test]
    #[DataProvider('forms')]
    public function OPS_02_SetupRunsOnce(array $changes, ?string $wrongField): void
    {
        $client = self::createClient();
        AdminFixture::withoutAdmin($client);

        $client->request('GET', '/');
        self::assertResponseRedirects('/setup');

        $page = $client->request('GET', '/setup');
        self::assertResponseStatusCodeSame(200);
        $form = self::setupForm($page);
        foreach (array_keys($form->all()) as $name) {
            self::assertStringNotContainsString('username', $name, 'The setup form still asks for a user name.');
        }

        $values = array_merge(self::VALID, $changes);
        $fields = [];
        foreach ($values as $field => $value) {
            $fields[self::fieldName($form, $field)] = $value;
        }
        $answer = $client->submit($form, $fields);

        if ($wrongField !== null) {
            self::assertResponseStatusCodeSame(422);
            $input = $answer->filter(sprintf('[name="%s"]', self::fieldName(self::setupForm($answer), $wrongField)));
            self::assertCount(1, $input, 'The form is not shown again.');
            self::assertTrue(
                str_contains((string) $input->attr('class'), 'is-invalid') || $input->attr('aria-invalid') === 'true',
                sprintf('The field %s carries no error.', $wrongField)
            );
            self::assertSame(0, self::admins($client), 'An invalid form created an administrator.');
            self::assertNull(self::settings($client)->get('club.name'), 'An invalid form stored the club name.');

            return;
        }

        self::assertResponseRedirects('/setup', 303);
        $second = $client->followRedirect();
        $client->submit($second->selectButton('Überspringen')->form());
        self::assertResponseRedirects('/login', 303);
        $admin = self::entityManager($client)->getRepository(Admin::class)->findOneBy([]);
        self::assertInstanceOf(Admin::class, $admin, 'No administrator was created.');
        self::assertSame(self::VALID['email'], $admin->getEmail());
        self::assertSame(1, self::admins($client), 'The setup created more than one administrator.');
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = $client->getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue($hasher->isPasswordValid($admin, self::VALID['password[first]']), 'The password was not stored.');
        self::assertSame(self::VALID['club_name'], self::settings($client)->get('club.name'));

        $client->request('GET', '/setup');
        self::assertResponseStatusCodeSame(404);
    }

    private static function setupForm(Crawler $page): Form
    {
        $form = $page->filter('input[type="password"]')->closest('form');
        self::assertNotNull($form, 'The page has no setup form.');

        return $form->form();
    }

    /** The real name of a field of the setup form, with or without the form's name in front. */
    private static function fieldName(Form $form, string $field): string
    {
        $suffix = preg_replace('/^([^\[]+)/', '[$1]', $field);
        foreach (array_keys($form->all()) as $name) {
            if ($name === $field || str_ends_with($name, (string) $suffix)) {
                return $name;
            }
        }
        self::fail(sprintf('The setup form has no field %s.', $field));
    }

    private static function admins(KernelBrowser $client): int
    {
        return self::entityManager($client)->getRepository(Admin::class)->count([]);
    }

    private static function entityManager(KernelBrowser $client): EntityManagerInterface
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = $client->getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager;
    }

    private static function settings(KernelBrowser $client): Settings
    {
        /** @var Settings $settings */
        $settings = $client->getContainer()->get(Settings::class);

        return $settings;
    }
}
