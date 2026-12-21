<?php

namespace Vereinshafen\Core\Install;

use Symfony\Component\Yaml\Yaml;
use Vereinshafen\Core\Environment\DataDirectory;

final class WebInstaller
{
    private const string MINIMUM_PHP = '8.4';
    private const array EXTENSIONS = ['ctype', 'dom', 'fileinfo', 'iconv', 'libxml', 'sodium', 'zip', 'bcmath', 'intl', 'mbstring', 'gd'];

    /** @var list<string> */
    private readonly array $extensions;
    private readonly string $phpVersion;

    /**
     * $phpVersion and $extensions default to PHP_VERSION and get_loaded_extensions() (added for the tests).
     *
     * @param list<string>|null $extensions
     */
    public function __construct(private readonly string $projectDir, ?string $phpVersion = null, ?array $extensions = null)
    {
        $this->phpVersion = $phpVersion ?? PHP_VERSION;
        $this->extensions = array_map(strtolower(...), $extensions ?? get_loaded_extensions());
    }

    /**
     * GET: the requirement check and, if it passes, the form; POST: probe, then write .env.local.php
     * (DATABASE_URL, APP_SECRET of 32 random bytes in hex, APP_URL from scheme, host and port of the request,
     * APP_ENV=prod) and redirect 303 to /.
     *
     * @param array<string, mixed> $server
     * @param array<string, mixed> $post
     */
    public function handle(string $method, array $server, array $post): PlainResponse
    {
        $texts = $this->texts();
        $problems = $this->problems($texts);
        if ($problems !== []) {
            return $this->page(200, $texts, $problems, [], []);
        }

        $drivers = $this->drivers();
        $form = ['driver' => $drivers[0], 'host' => 'localhost', 'port' => '', 'name' => '', 'user' => ''];
        if ($method !== 'POST') {
            return $this->page(200, $texts, [], $form, $drivers);
        }

        foreach (array_keys($form) as $field) {
            $value = $post[$field] ?? null;
            $form[$field] = is_string($value) ? trim($value) : $form[$field];
        }
        $password = is_string($post['password'] ?? null) ? $post['password'] : '';

        $error = $this->install($texts, $server, $form, $password, $drivers);
        if ($error === null) {
            return new PlainResponse(303, ['Location' => '/'], '');
        }

        return $this->page(200, $texts, [], $form, $drivers, $error);
    }

    /**
     * @param array<string, string> $texts
     * @param array<string, mixed>  $server
     * @param array<string, string> $form
     * @param list<string>          $drivers
     *
     * @return string|null the message at the form, null when written
     */
    private function install(array $texts, array $server, array $form, string $password, array $drivers): ?string
    {
        $target = $this->projectDir . '/.env.local.php';
        if (file_exists($target)) {
            return $texts['exists'];
        }
        if (!in_array($form['driver'], $drivers, true) || $form['host'] === '' || $form['name'] === '' || $form['user'] === '') {
            return $texts['missing'];
        }
        if ($form['port'] !== '' && (!ctype_digit($form['port']) || (int) $form['port'] < 1 || (int) $form['port'] > 65535)) {
            return $texts['invalid_port'];
        }
        $appUrl = self::appUrl($server);
        if ($appUrl === null) {
            return $texts['invalid_host'];
        }

        $access = new DatabaseAccess($form['driver'] === 'postgresql' ? 'postgresql' : 'mariadb', $form['host'], $form['port'] === '' ? null : (int) $form['port'], $form['name'], $form['user'], $password);
        try {
            $url = $access->url($access->probe());
        } catch (DatabaseAccessException $failure) {
            return $failure->getMessage();
        }

        $config = ['DATABASE_URL' => $url, 'APP_SECRET' => bin2hex(random_bytes(32)), 'APP_URL' => $appUrl, 'APP_ENV' => 'prod'];
        $temporary = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($temporary, '<?php return ' . var_export($config, true) . ";\n") === false || !@chmod($temporary, 0o600) || !@rename($temporary, $target)) {
            @unlink($temporary);

            return $texts['write_failed'];
        }

        return null;
    }

    /** @param array<string, mixed> $server */
    private static function appUrl(array $server): ?string
    {
        $https = isset($server['HTTPS']) && is_string($server['HTTPS']) && $server['HTTPS'] !== '' && strtolower($server['HTTPS']) !== 'off';
        $hostHeader = is_string($server['HTTP_HOST'] ?? null) ? $server['HTTP_HOST'] : (is_string($server['SERVER_NAME'] ?? null) ? $server['SERVER_NAME'] : '');
        if (preg_match('~^(\[[0-9a-fA-F:.]+\]|[A-Za-z0-9.-]+)(?::(\d+))?$~', $hostHeader, $match) !== 1) {
            return null;
        }
        $port = $match[2] ?? (is_scalar($server['SERVER_PORT'] ?? null) ? (string) $server['SERVER_PORT'] : '');
        $default = $https ? '443' : '80';

        return ($https ? 'https' : 'http') . '://' . $match[1] . ($port === '' || $port === $default ? '' : ':' . $port);
    }

    /**
     * @param array<string, string> $texts
     *
     * @return list<string>
     */
    private function problems(array $texts): array
    {
        $problems = [];
        if (version_compare($this->phpVersion, self::MINIMUM_PHP, '<')) {
            $problems[] = strtr($texts['php_version'], ['%required%' => self::MINIMUM_PHP, '%found%' => $this->phpVersion]);
        }
        foreach (self::EXTENSIONS as $extension) {
            if (!in_array($extension, $this->extensions, true)) {
                $problems[] = strtr($texts['extension'], ['%name%' => $extension]);
            }
        }
        if ($this->drivers() === []) {
            $problems[] = $texts['database_extension'];
        }

        $dataConfigured = $_SERVER['VEREINSHAFEN_DATA_DIR'] ?? $_ENV['VEREINSHAFEN_DATA_DIR'] ?? getenv('VEREINSHAFEN_DATA_DIR');
        $dataDir = DataDirectory::resolve(is_string($dataConfigured) ? $dataConfigured : '', $this->projectDir);
        foreach (['.' => $this->projectDir, 'var' => $this->projectDir . '/var', $dataDir => $dataDir] as $label => $folder) {
            if (!self::writable($folder)) {
                $problems[] = strtr($texts['not_writable'], ['%folder%' => (string) $label]);
            }
        }

        return $problems;
    }

    /** A folder is fine when it can be written, or when it does not exist yet and its nearest existing parent can be. */
    private static function writable(string $folder): bool
    {
        while (!file_exists($folder) && dirname($folder) !== $folder) {
            $folder = dirname($folder);
        }

        return is_dir($folder) && is_writable($folder);
    }

    /** @return list<'mariadb'|'postgresql'> */
    private function drivers(): array
    {
        $drivers = [];
        if (in_array('pdo_mysql', $this->extensions, true)) {
            $drivers[] = 'mariadb';
        }
        if (in_array('pdo_pgsql', $this->extensions, true)) {
            $drivers[] = 'postgresql';
        }

        return $drivers;
    }

    /** @return array<string, string> */
    private function texts(): array
    {
        $all = Yaml::parseFile($this->projectDir . '/translations/core.de.yaml');
        $texts = is_array($all) && is_array($all['install'] ?? null) ? $all['install'] : [];

        return array_map(static fn(mixed $text): string => is_string($text) ? $text : '', $texts);
    }

    /**
     * @param array<string, string> $texts
     * @param list<string>          $problems
     * @param array<string, string> $form
     * @param list<string>          $drivers
     */
    private function page(int $status, array $texts, array $problems, array $form, array $drivers, ?string $error = null): PlainResponse
    {
        $stylesheet = null;
        $manifest = $this->projectDir . '/public/assets/manifest.json';
        if (is_file($manifest)) {
            $map = json_decode((string) file_get_contents($manifest), true);
            $stylesheet = is_array($map) && is_string($map['tabler/tabler.min.css'] ?? null) ? $map['tabler/tabler.min.css'] : null;
        }

        ob_start();
        require $this->projectDir . '/templates/install/installer.html.php';

        return new PlainResponse($status, ['Content-Type' => 'text/html; charset=UTF-8'], (string) ob_get_clean());
    }
}
