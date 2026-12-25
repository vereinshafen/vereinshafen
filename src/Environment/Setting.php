<?php

namespace Vereinshafen\Core\Environment;

/** Every setting the product reads outside the container; every such read goes through it. */
enum Setting: string
{
    case DatabaseUrl = 'DATABASE_URL';
    case AppSecret = 'APP_SECRET';
    case AppUrl = 'APP_URL';
    case TrustedProxies = 'TRUSTED_PROXIES';
    case DataDir = 'VEREINSHAFEN_DATA_DIR';
    case SafeMode = 'VEREINSHAFEN_SAFE_MODE';

    /**
     * @param array<string, mixed> $env the environment, then the values of .env.local.php; '' when not set
     */
    public function in(array $env): string
    {
        $value = $env[$this->value] ?? null;

        return is_string($value) ? $value : '';
    }
}
