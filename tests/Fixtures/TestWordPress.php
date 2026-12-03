<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Fixtures;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\SiteClient;
use RuntimeException;

final readonly class TestWordPress
{
    private function __construct(
        public string $url,
        public string $user,
        public string $password,
        public string $version,
    ) {
    }

    public static function load(): self
    {
        $path = getenv('WP_TEST_ENV_FILE') ?: dirname(__DIR__, 2) . '/.env.test';
        if (! is_file($path)) {
            throw new RuntimeException('Run tools/test-wordpress up before the real WordPress test suites.');
        }

        $env = parse_ini_file($path);
        if (! is_array($env)) {
            throw new RuntimeException('The WordPress test environment could not be loaded.');
        }

        $port = $env['WP_TEST_PORT'] ?? null;
        $user = $env['WP_TEST_ADMIN_USER'] ?? null;
        $password = $env['WP_TEST_APP_PASSWORD'] ?? null;
        $version = $env['WP_TEST_WP_VERSION'] ?? null;
        if (! is_string($port) || ! is_string($user) || ! is_string($password) || ! is_string($version)) {
            throw new RuntimeException('The WordPress test environment is incomplete.');
        }

        return new self('http://127.0.0.1:' . $port, $user, $password, $version);
    }

    public function client(): SiteClient
    {
        return SiteClient::withApplicationPassword(new SiteConfig($this->url, true), $this->user, $this->password);
    }
}
