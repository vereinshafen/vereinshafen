<?php

namespace Vereinshafen\Core\Environment;

final class EnvironmentCheck
{
    private const array DATABASE_SCHEMES = ['postgresql', 'postgres', 'pgsql', 'mysql', 'mariadb'];
    private const array PROXY_KEYWORDS = ['REMOTE_ADDR', 'PRIVATE_SUBNETS', 'private_ranges'];

    /**
     * @return list<string> every variable the check knows
     */
    public static function variables(): array
    {
        return ['DATABASE_URL', 'APP_SECRET', 'APP_URL', 'VEREINSHAFEN_DATA_DIR', 'TRUSTED_PROXIES', 'VEREINSHAFEN_SAFE_MODE'];
    }

    /**
     * @param array<string, string|null> $env variable name => value (null or '' = not set)
     *
     * @throws InvalidEnvironmentException for the first missing or wrong variable
     */
    public function check(array $env, string $projectDir): void
    {
        $value = static fn(string $name): string => is_string($env[$name] ?? null) ? $env[$name] : '';

        $database = $value('DATABASE_URL');
        if ($database === '') {
            throw new InvalidEnvironmentException('DATABASE_URL', 'is not set');
        }
        $scheme = strtolower((string) parse_url($database, PHP_URL_SCHEME));
        if (!in_array($scheme, self::DATABASE_SCHEMES, true)) {
            throw new InvalidEnvironmentException('DATABASE_URL', 'must be a postgresql:// or mysql:// URL');
        }

        $secret = $value('APP_SECRET');
        if ($secret === '') {
            throw new InvalidEnvironmentException('APP_SECRET', 'is not set');
        }
        if (mb_strlen($secret) < 16) {
            throw new InvalidEnvironmentException('APP_SECRET', 'must have at least 16 characters');
        }

        $url = $value('APP_URL');
        if ($url === '') {
            throw new InvalidEnvironmentException('APP_URL', 'is not set');
        }
        $parts = parse_url($url);
        if ($parts === false || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || ($parts['host'] ?? '') === '') {
            throw new InvalidEnvironmentException('APP_URL', 'must be an absolute http:// or https:// URL');
        }

        $dir = DataDirectory::resolve($value('VEREINSHAFEN_DATA_DIR'), $projectDir);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new InvalidEnvironmentException('VEREINSHAFEN_DATA_DIR', sprintf('"%s" cannot be created', $dir));
        }
        if (!is_writable($dir)) {
            throw new InvalidEnvironmentException('VEREINSHAFEN_DATA_DIR', sprintf('"%s" is not writable', $dir));
        }

        if (!in_array($value('VEREINSHAFEN_SAFE_MODE'), ['', '0', '1'], true)) {
            throw new InvalidEnvironmentException('VEREINSHAFEN_SAFE_MODE', 'must be empty, 0 or 1');
        }

        $proxies = $value('TRUSTED_PROXIES');
        if ($proxies !== '') {
            foreach (explode(',', $proxies) as $proxy) {
                if (!self::isProxyAddress(trim($proxy))) {
                    throw new InvalidEnvironmentException('TRUSTED_PROXIES', 'must be a comma-separated list of IP addresses or networks');
                }
            }
        }
    }

    private static function isProxyAddress(string $proxy): bool
    {
        if (in_array($proxy, self::PROXY_KEYWORDS, true)) {
            return true;
        }
        $parts = explode('/', $proxy, 2);
        $address = $parts[0];
        $mask = $parts[1] ?? null;
        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        if ($mask === null) {
            return true;
        }
        $max = str_contains($address, ':') ? 128 : 32;

        return ctype_digit($mask) && (int) $mask <= $max;
    }
}
