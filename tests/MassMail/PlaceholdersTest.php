<?php

namespace Vereinshafen\Core\Tests\MassMail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Vereinshafen\MassMail\Placeholders;
use Vereinshafen\Members\Member\MemberView;

final class PlaceholdersTest extends TestCase
{
    /** @return iterable<string, array{string, string, ?string, string}> */
    public static function texts(): iterable
    {
        yield 'name' => ['Moin {{name}}, {{name}}!', 'Karl', 'Kalle', 'Moin Karl Krause, Karl Krause!'];
        yield 'first name' => ['Moin {{first_name}}!', 'Karl', 'Kalle', 'Moin Karl!'];
        yield 'nickname' => ['Moin {{nickname}}!', 'Karl', 'Kalle', 'Moin Kalle!'];
        yield 'no nickname' => ['Moin {{nickname}}!', 'Karl', null, 'Moin Karl!'];
        // Both directions: replacing one placeholder after the other fails in one of them.
        yield 'placeholder in the first name' => ['Moin {{first_name}} {{nickname}}!', '{{nickname}}', 'Kalle', 'Moin {{nickname}} Kalle!'];
        yield 'placeholder in the nickname' => ['Moin {{first_name}} {{nickname}}!', 'Karl', '{{first_name}}', 'Moin Karl {{first_name}}!'];
    }

    #[Test]
    #[DataProvider('texts')]
    public function MASS_03_AddressesPersonally(string $text, string $firstName, ?string $nickname, string $expected): void
    {
        $member = new MemberView(1, $firstName, 'Krause', $nickname, null, null, null, null, null, null, null, false, null, null, []);

        self::assertSame($expected, Placeholders::render($text, $member));
    }
}
