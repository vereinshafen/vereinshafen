<?php

namespace Vereinshafen\Tests\Mail;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Vereinshafen\Tests\ChangesEnvironment;
use Vereinshafen\Tests\ModulesDirectory;

final class MailTestCommandTest extends KernelTestCase
{
    use ChangesEnvironment;
    use Mailpit;
    use ModulesDirectory;

    public function testMAIL_19_SentSaysSo(): void
    {
        self::clearMailpit();

        $tester = self::command();
        $tester->execute(['address' => 'pruefung@example.org']);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('Die Testmail an pruefung@example.org ist verschickt.', $tester->getDisplay());
        $mails = self::mailsTo('pruefung@example.org');
        self::assertCount(1, $mails);
        self::assertSame('Testmail von Vereinshafen', $mails[0]['Subject']);
    }

    public function testMAIL_19_FailedNamesReason(): void
    {
        // Nothing listens on port 1, so the connection is refused at once.
        $this->setEnvironmentVariable('MAIL_HOST', '127.0.0.1');
        $this->setEnvironmentVariable('MAIL_PORT', '1');

        $tester = self::command();
        $tester->execute(['address' => 'pruefung@example.org']);

        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        $display = $tester->getDisplay();
        self::assertStringContainsString('Die Testmail an pruefung@example.org wurde nicht verschickt: ', $display);
        self::assertStringContainsStringIgnoringCase('Connection refused', $display);
    }

    private static function command(): CommandTester
    {
        return new CommandTester((new Application(self::bootKernel()))->find('app:mail:test'));
    }
}
