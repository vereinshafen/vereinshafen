<?php

declare(strict_types=1);

namespace Vereinshafen\Core\Security;

use Closure;
use Symfony\Component\DependencyInjection\EnvVarProcessorInterface;

/**
 * Env type `https_url`: true exactly when the value starts with https://.
 */
final class HttpsUrlEnvVarProcessor implements EnvVarProcessorInterface
{
    public function getEnv(string $prefix, string $name, Closure $getEnv): bool
    {
        return str_starts_with(strtolower((string) $getEnv($name)), 'https://');
    }

    /** @return array{https_url: 'bool'} */
    public static function getProvidedTypes(): array
    {
        return ['https_url' => 'bool'];
    }
}
