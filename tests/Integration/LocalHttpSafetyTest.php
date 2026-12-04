<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Integration;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Security\ApplicationPassword;
use JOOservices\WordPressSdk\SiteClient;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class LocalHttpSafetyTest extends TestCase
{
    public function testDefaultTransportRetriesOnlySafeMethodsAndBlocksRedirects(): void
    {
        $this->withServer(function (string $url, string $state): void {
            $site = new SiteClient(new SiteConfig($url, allowHttp: true, retryAttempts: 2));
            self::assertSame(200, $site->request('GET', 'retry')->status);
            self::assertSame('2', file_get_contents($state . '/retry'));

            try {
                $site->request('POST', 'retry-post');
                self::fail('POST must not retry.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.server.failed', $error->errorCode());
            }
            self::assertSame('1', file_get_contents($state . '/retry-post'));
            self::assertSame(302, $site->request('GET', 'redirect')->status);
            self::assertFileDoesNotExist($state . '/target');
        });
    }

    public function testAuthenticatedDefaultTransportUsesCredentialsAndNeverFollowsRedirects(): void
    {
        $this->withServer(function (string $url, string $state): void {
            $config = new SiteConfig($url, allowHttp: true);
            $good = new SiteClient($config, credentials: new ApplicationPassword('test-user', 'test-password'));
            self::assertSame('{"id":1}', $good->request('GET', 'auth')->body);
            self::assertSame(302, $good->request('GET', 'cross-redirect')->status);
            self::assertFileDoesNotExist($state . '/target');

            $bad = new SiteClient($config, credentials: new ApplicationPassword('test-user', 'sdk-canary-secret'));
            try {
                $bad->request('GET', 'auth');
                self::fail('Invalid credentials must fail.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.auth.unauthorized', $error->errorCode());
                self::assertStringNotContainsString('sdk-canary-secret', (string) $error);
            }

            try {
                $good->request('POST', 'forbidden');
                self::fail('Insufficient capability must fail.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.auth.forbidden', $error->errorCode());
            }
        });
    }

    public function testDefaultTransportRespectsTimeout(): void
    {
        $this->withServer(function (string $url): void {
            $site = new SiteClient(new SiteConfig(
                $url,
                allowHttp: true,
                timeoutSeconds: 0.2,
                connectTimeout: 0.2,
            ));
            try {
                $site->request('GET', 'slow');
                self::fail('Expected timeout.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.transport.failed', $error->errorCode());
            }
        });
    }

    /** @param callable(string, string): void $run */
    private function withServer(callable $run): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            throw new RuntimeException('Cannot allocate a loopback test port.');
        }
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        if ($address === false) {
            throw new RuntimeException('Cannot resolve the loopback test port.');
        }
        $colon = strrchr($address, ':');
        if ($colon === false) {
            throw new RuntimeException('Cannot parse the loopback test port.');
        }
        $port = (int) substr($colon, 1);
        $state = sys_get_temp_dir() . '/joowp-http-' . bin2hex(random_bytes(8));
        mkdir($state);
        $router = dirname(__DIR__) . '/Fixtures/http-safety-router.php';
        $process = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, $router],
            [
                0 => ['pipe', 'r'],
                1 => ['file', $state . '/server.log', 'a'],
                2 => ['file', $state . '/server.log', 'a'],
            ],
            $pipes,
            null,
            ['JOOWP_HTTP_STATE' => $state],
        );
        if (! is_resource($process)) {
            throw new RuntimeException('Cannot start local test server.');
        }
        try {
            $ready = false;
            for ($attempt = 0; $attempt < 40; ++$attempt) {
                $probe = @fsockopen('127.0.0.1', $port, $errorCode, $errorMessage, 0.05);
                if (is_resource($probe)) {
                    fclose($probe);
                    $ready = true;
                    break;
                }
                usleep(50_000);
            }
            if (! $ready) {
                throw new RuntimeException('Local test server did not start.');
            }
            $run('http://127.0.0.1:' . $port, $state);
        } finally {
            fclose($pipes[0]);
            proc_terminate($process);
            proc_close($process);
            foreach (glob($state . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($state);
        }
    }
}
