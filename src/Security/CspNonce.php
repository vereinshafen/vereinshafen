<?php

namespace Vereinshafen\Core\Security;

use Symfony\Component\HttpFoundation\RequestStack;

/** The key of the page for the script policy: made once per main request (sub-requests get the key of the main request). */
final class CspNonce
{
    public function __construct(private readonly RequestStack $requests)
    {
    }

    public function get(): string
    {
        $request = $this->requests->getMainRequest();
        if ($request === null) {
            return base64_encode(random_bytes(16));
        }
        $nonce = $request->attributes->get('_csp_nonce');
        if (!is_string($nonce)) {
            $nonce = base64_encode(random_bytes(16));
            $request->attributes->set('_csp_nonce', $nonce);
        }

        return $nonce;
    }
}
