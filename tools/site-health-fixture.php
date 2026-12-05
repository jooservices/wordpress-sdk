<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\SiteHealthDiagnostic;
use JOOservices\WordPressSdk\Dto\SiteHealthDirectorySizes;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Verify all seven stock Site Health methods against independent live REST. */
function verifySiteHealth(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $adminPassword,
): void {
    $base = $siteUrl . '/wp-json/wp-site-health/v1/';
    $direct = static function (string $method, string $path) use ($base, $adminPassword): array {
        $handle = curl_init($base . $path);
        requireConsumer($handle !== false, 'Site Health independent HTTP client missing');
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_USERPWD => 'joowp13_admin:' . $adminPassword,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_TIMEOUT => 30,
        ]);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        requireConsumer(is_string($body), 'Site Health independent HTTP call failed');
        $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        requireConsumer(is_array($data), 'Site Health independent response malformed');
        return [$status, $data];
    };

    $client = $admin->siteHealth();
    foreach ([
        ['directory-sizes', static fn() => $client->directorySizes()],
        ['tests/authorization-header', static fn() => $client->authorizationHeader()],
        ['tests/background-updates', static fn() => $client->backgroundUpdates()],
        ['tests/dotorg-communication', static fn() => $client->dotOrgCommunication()],
        ['tests/https-status', static fn() => $client->httpsStatus()],
        ['tests/loopback-requests', static fn() => $client->loopbackRequests()],
        ['tests/page-cache', static fn() => $client->pageCache()],
    ] as [$path, $operation]) {
        [$optionsStatus, $options] = $direct('OPTIONS', $path);
        requireConsumer($optionsStatus === 200, 'Site Health OPTIONS failed');
        requireConsumer(($options['methods'] ?? null) === ['GET'], 'Site Health OPTIONS methods changed');
        requireConsumer(
            ($options['endpoints'][0]['methods'] ?? null) === ['GET']
            && ($options['endpoints'][0]['args'] ?? null) === [],
            'Site Health endpoint or arguments changed',
        );
        if (str_starts_with($path, 'tests/') && $path !== 'tests/page-cache') {
            requireConsumer(
                isset($options['schema']['properties']['test'], $options['schema']['properties']['status']),
                'Site Health diagnostic schema changed',
            );
        }

        [$status, $raw] = $direct('GET', $path);
        requireConsumer($status === 200, 'Site Health independent GET failed');
        $typed = $operation();
        if ($path === 'directory-sizes') {
            requireConsumer($typed instanceof SiteHealthDirectorySizes, 'Site Health directory DTO missing');
            requireConsumer(is_int($raw['raw'] ?? null) && $typed->raw >= 0, 'Site Health raw size invalid');
            requireConsumer(
                array_keys($typed->components) === array_values(array_diff(array_keys($raw), ['raw'])),
                'Site Health directory components changed by SDK',
            );
            requireConsumer(array_keys($typed->data) === array_keys($raw), 'Site Health directory fields lost');
            requireConsumer(isset($typed->components['total_size']), 'Site Health total size missing');
            continue;
        }
        requireConsumer($typed instanceof SiteHealthDiagnostic, 'Site Health diagnostic DTO missing');
        requireConsumer(
            $typed->test === ($raw['test'] ?? null)
            && $typed->label !== ''
            && is_string($raw['label'] ?? null)
            && $raw['label'] !== ''
            && $typed->status !== ''
            && is_array($typed->badge)
            && array_keys($typed->data) === array_keys($raw),
            'Site Health diagnostic differs from direct REST contract',
        );
    }

    foreach ([
        [static fn() => $anonymous->siteHealth()->directorySizes(), 'wordpresssdk.auth.unauthorized'],
        [static fn() => $subscriber->siteHealth()->authorizationHeader(), 'wordpresssdk.auth.forbidden'],
    ] as [$operation, $code]) {
        try {
            $operation();
            throw new RuntimeException('consumer: Site Health restricted call succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === $code, 'Site Health permission category changed');
        }
    }
}
