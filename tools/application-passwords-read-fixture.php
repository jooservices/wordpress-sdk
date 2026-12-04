<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\ApplicationPasswordRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** @return array<array-key, mixed> */
function independentApplicationPasswordRead(
    string $siteUrl,
    string $username,
    string $password,
    string $route,
    int $expectedStatus = 200,
): array {
    requireConsumer(
        preg_match(
            '~^users/(?:me|[1-9][0-9]*)/application-passwords(?:/(?:introspect|[a-f0-9-]{36}))?$~iD',
            $route
        ) === 1,
        'invalid Application Password REST route'
    );
    $handle = curl_init($siteUrl . '/wp-json/wp/v2/' . $route);
    requireConsumer($handle !== false, 'independent Application Password HTTP client missing');
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_USERPWD => $username . ':' . $password,
        CURLOPT_TIMEOUT => 10,
    ]);
    $body = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    requireConsumer(
        is_string($body) && $status === $expectedStatus,
        'independent Application Password status mismatch'
    );
    $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($data), 'independent Application Password response malformed');
    return $data;
}

function verifyApplicationPasswordReads(
    SiteClient $admin,
    SiteClient $subscriber,
    string $siteUrl,
    string $adminPassword,
    string $subscriberPassword,
): void {
    $adminId = $admin->users()->me('edit')->id;
    foreach (['users/me', 'users/' . $adminId] as $base) {
        foreach (
            ['application-passwords', 'application-passwords/' . '00000000-0000-4000-8000-000000000001',
            'application-passwords/introspect'] as $suffix
        ) {
            $options = json_decode(
                $admin->request('OPTIONS', 'wp/v2/' . $base . '/' . $suffix)->body,
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            requireConsumer(
                is_array($options) && is_array($options['endpoints'] ?? null),
                'Application Password OPTIONS missing'
            );
            $get = null;
            foreach ($options['endpoints'] as $endpoint) {
                if (is_array($endpoint) && ($endpoint['methods'] ?? null) === ['GET']) {
                    $get = array_keys($endpoint['args'] ?? []);
                }
            }
            requireConsumer($get === ['context'], 'Application Password GET OPTIONS drift');
        }
    }

    $self = $admin->applicationPasswords();
    $current = $self->introspect('edit');
    requireConsumer(
        $current instanceof ApplicationPasswordRecord && $current->name === 'joowp13-smoke',
        'administrator credential introspection mismatch'
    );
    $rawCurrent = independentApplicationPasswordRead(
        $siteUrl,
        'joowp13_admin',
        $adminPassword,
        'users/me/application-passwords/introspect'
    );
    requireConsumer($current->uuid === ($rawCurrent['uuid'] ?? null), 'independent credential introspection mismatch');
    $list = $self->list('edit');
    requireConsumer(in_array($current->uuid, array_map(
        static fn(ApplicationPasswordRecord $item): string => $item->uuid,
        $list->items
    ), true), 'administrator credential absent from list');
    $rawList = independentApplicationPasswordRead(
        $siteUrl,
        'joowp13_admin',
        $adminPassword,
        'users/me/application-passwords'
    );
    requireConsumer(
        in_array($current->uuid, array_column($rawList, 'uuid'), true),
        'independent credential list mismatch'
    );
    requireConsumer(
        $self->get($current->uuid, 'edit')->name === $current->name,
        'administrator credential item mismatch'
    );

    $numeric = $admin->applicationPasswords($adminId);
    requireConsumer($numeric->introspect()->uuid === $current->uuid, 'numeric user introspection mismatch');
    requireConsumer($numeric->get($current->uuid)->uuid === $current->uuid, 'numeric user credential item mismatch');
    requireConsumer(count($numeric->list()->items) === count($list->items), 'numeric user credential list mismatch');
    $rawNumeric = independentApplicationPasswordRead(
        $siteUrl,
        'joowp13_admin',
        $adminPassword,
        'users/' . $adminId . '/application-passwords/' . $current->uuid
    );
    requireConsumer(($rawNumeric['uuid'] ?? null) === $current->uuid, 'independent numeric credential readback');

    $subscriberId = $subscriber->users()->me('edit')->id;
    $subscriberCurrent = $subscriber->applicationPasswords()->introspect();
    requireConsumer(
        $subscriberCurrent->uuid !== '' && $subscriberCurrent->name === 'joowp13-smoke',
        'subscriber credential introspection mismatch'
    );
    requireConsumer($subscriber->applicationPasswords($subscriberId)->get($subscriberCurrent->uuid)->uuid
        === $subscriberCurrent->uuid, 'subscriber numeric credential item mismatch');
    $rawSubscriber = independentApplicationPasswordRead(
        $siteUrl,
        'joowp13_subscriber',
        $subscriberPassword,
        'users/me/application-passwords/introspect'
    );
    requireConsumer(
        ($rawSubscriber['uuid'] ?? null) === $subscriberCurrent->uuid,
        'independent subscriber introspection mismatch'
    );

    foreach (
        [
        [static fn() => (new SiteClient(new SiteConfig($siteUrl, allowHttp: true)))
            ->applicationPasswords()->list(), 'wordpresssdk.auth.unauthorized'],
        [static fn() => $subscriber->applicationPasswords($adminId)->list(), 'wordpresssdk.auth.forbidden'],
        [static fn() => $admin->applicationPasswords()->get('00000000-0000-4000-8000-000000000000'),
            'wordpresssdk.resource.missing'],
        ] as [$action, $code]
    ) {
        try {
            $action();
            throw new RuntimeException('consumer: forbidden Application Password read succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === $code, 'Application Password read error category');
        }
    }
}
