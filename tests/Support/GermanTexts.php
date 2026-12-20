<?php

namespace Vereinshafen\Core\Tests\Support;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpKernel\Profiler\Profile;
use Symfony\Component\Translation\DataCollector\TranslationDataCollector;
use Symfony\Component\Translation\DataCollectorTranslator;
use Symfony\Component\VarDumper\Cloner\Data;

/** Check of a page's texts for a WebTestCase; call $client->enableProfiler() before the request. */
trait GermanTexts
{
    /** Every text of the last page, also those of the module with the domain $domain, comes from a German file. */
    protected static function assertTextsAreGerman(KernelBrowser $client, string $domain): void
    {
        $profile = $client->getProfile();
        self::assertInstanceOf(Profile::class, $profile);
        $collector = $profile->getCollector('translation');
        self::assertInstanceOf(TranslationDataCollector::class, $collector);
        $messages = $collector->getMessages();
        $messages = $messages instanceof Data ? $messages->getValue(true) : $messages;
        self::assertIsArray($messages);

        self::assertContains($domain, array_column($messages, 'domain'), 'The page shows no text of the module.');
        $wrong = array_filter(
            $messages,
            static fn(array $message): bool => $message['state'] !== DataCollectorTranslator::MESSAGE_DEFINED || $message['locale'] !== 'de'
        );
        self::assertSame([], array_column($wrong, 'id'), 'Missing or fallback messages.');
    }
}
