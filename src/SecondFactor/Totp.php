<?php

namespace Vereinshafen\Core\SecondFactor;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use OTPHP\TOTP as OtpTotp;
use Symfony\Component\Clock\NativeClock;

/** Pure functions around otphp and bacon-qr-code: 30 s, SHA1, 6 digits, 20-byte secret. */
final class Totp
{
    public const int PERIOD = 30;

    /** A new Base32 secret. */
    public static function newSecret(): string
    {
        return OtpTotp::create(null, self::PERIOD, 'sha1', 6, 0, new NativeClock(), 20)->getSecret();
    }

    /** otpauth URI; colons in $issuer and $account are replaced by spaces (otphp refuses them). */
    public static function uri(string $secret, string $issuer, string $account): string
    {
        assert($secret !== '');
        $totp = OtpTotp::createFromSecret($secret, new NativeClock());
        $totp->setIssuer(self::clean($issuer));
        $totp->setLabel(self::clean($account));

        return $totp->getProvisioningUri();
    }

    /** The QR code of $uri as an inline <svg> element (XML declaration cut off). */
    public static function qrSvg(string $uri): string
    {
        $renderer = new ImageRenderer(new RendererStyle(220, 2), new SvgImageBackEnd());
        $svg = (new Writer($renderer))->writeString($uri, 'UTF-8', ErrorCorrectionLevel::M());

        return substr($svg, (int) strpos($svg, '<svg'));
    }

    /** The time step (unix time div 30) of the code among current-1, current, current+1; null when none matches. */
    public static function matchStep(string $secret, string $code, int $now): ?int
    {
        if ($secret === '') {
            return null;
        }
        $totp = OtpTotp::createFromSecret($secret, new NativeClock());
        $current = intdiv($now, self::PERIOD);
        $found = null;
        foreach ([$current - 1, $current, $current + 1] as $step) {
            if ($step >= 0 && hash_equals($totp->at($step * self::PERIOD), $code)) {
                $found = $step;
            }
        }

        return $found;
    }

    /** @return non-empty-string */
    private static function clean(string $text): string
    {
        $text = trim(str_replace(':', ' ', $text));

        return $text === '' ? '-' : $text;
    }
}
