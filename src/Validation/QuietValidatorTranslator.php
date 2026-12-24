<?php

namespace Vereinshafen\Core\Validation;

use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The translator of the validator: forwards an id to the recording translator
 * only when its catalogue has it in the domain, else to the plain one, so the
 * profiler records no missing message for a key or finished text of another domain.
 */
final class QuietValidatorTranslator implements TranslatorInterface, LocaleAwareInterface
{
    public function __construct(
        private readonly TranslatorInterface&TranslatorBagInterface&LocaleAwareInterface $recording,
        private readonly TranslatorInterface&TranslatorBagInterface&LocaleAwareInterface $plain,
    ) {
    }

    /** @param array<string, mixed> $parameters */
    public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
    {
        $known = $this->recording->getCatalogue($locale)->has($id, $domain ?? 'messages');

        return ($known ? $this->recording : $this->plain)->trans($id, $parameters, $domain, $locale);
    }

    public function getLocale(): string
    {
        return $this->recording->getLocale();
    }

    public function setLocale(string $locale): void
    {
        $this->recording->setLocale($locale);
        $this->plain->setLocale($locale);
    }
}
