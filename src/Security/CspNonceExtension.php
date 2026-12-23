<?php

namespace Vereinshafen\Core\Security;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** Twig function csp_nonce(): the key of the page for inline scripts. */
final class CspNonceExtension extends AbstractExtension
{
    public function __construct(private readonly CspNonce $nonce)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('csp_nonce', $this->nonce->get(...))];
    }
}
