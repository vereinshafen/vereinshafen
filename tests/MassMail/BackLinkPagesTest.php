<?php

namespace Vereinshafen\Core\Tests\MassMail;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\BackLinks;
use Vereinshafen\Core\Tests\Support\MassMailTestCase;

final class BackLinkPagesTest extends MassMailTestCase
{
    use BackLinks;

    /** @return iterable<string, array{Closure(): string, bool}> the page; whether it is a form */
    public static function pages(): iterable
    {
        yield 'compose page > Serienmails' => [static fn(): string => '/mass-mail/new', true];
        yield 'mailing detail > Serienmails' => [static fn(): string => '/mass-mail/' . self::storeMailing()->getId(), false];
    }

    /** @param Closure(): string $path */
    #[Test]
    #[DataProvider('pages')]
    public function UI_10_MassMailPagesLinkBack(Closure $path, bool $form): void
    {
        $page = $this->client->request('GET', $path());
        self::assertResponseStatusCodeSame(200);

        self::assertBackLink($page, '/mass-mail', 'Serienmails');
        if ($form) {
            self::assertCancelLeadsTo($page, '/mass-mail');
        }
    }
}
