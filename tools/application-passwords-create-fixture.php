<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\ApplicationPasswordCreated;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Security\ApplicationPassword;
use JOOservices\WordPressSdk\SiteClient;

function independentApplicationPasswordDelete(
    string $siteUrl,
    string $username,
    string $password,
    string $user,
    string $uuid,
): void {
    requireConsumer(
        preg_match('/^[a-f0-9-]{36}$/iD', $uuid) === 1,
        'invalid Application Password cleanup UUID'
    );
    $handle = curl_init($siteUrl . '/wp-json/wp/v2/users/' . $user . '/application-passwords/' . $uuid);
    requireConsumer($handle !== false, 'independent Application Password cleanup client missing');
    curl_setopt_array($handle, [
        CURLOPT_CUSTOMREQUEST => 'DELETE',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_USERPWD => $username . ':' . $password,
        CURLOPT_TIMEOUT => 10,
    ]);
    $body = curl_exec($handle);
    requireConsumer(
        is_string($body) && curl_getinfo($handle, CURLINFO_RESPONSE_CODE) === 200,
        'independent Application Password cleanup failed'
    );
}

function verifyApplicationPasswordCreate(
    SiteClient $admin,
    SiteClient $subscriber,
    string $siteUrl,
    string $adminPassword,
    string $subscriberPassword,
): void {
    $adminId = $admin->users()->me('edit')->id;
    $subscriberId = $subscriber->users()->me('edit')->id;
    $created = [];
    try {
        $options = json_decode(
            $admin->request('OPTIONS', 'wp/v2/users/me/application-passwords')->body,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $postArgs = null;
        foreach ($options['endpoints'] ?? [] as $endpoint) {
            if (is_array($endpoint) && ($endpoint['methods'] ?? null) === ['POST']) {
                $postArgs = array_keys($endpoint['args'] ?? []);
            }
        }
        requireConsumer($postArgs === ['app_id', 'name'], 'Application Password create OPTIONS drift');

        $name = 'joowp149-' . bin2hex(random_bytes(4));
        $self = $admin->applicationPasswords()->create($name);
        $created[] = ['joowp13_admin', $adminPassword, 'me', $self->metadata->uuid];
        requireCreatedApplicationPassword($self, $name);
        $secret = $self->revealPassword();
        requireConsumer(is_string($secret) && $secret !== '', 'one-time credential missing');
        $usingCreated = new SiteClient(
            new SiteConfig($siteUrl, allowHttp: true),
            credentials: new ApplicationPassword('joowp13_admin', $secret)
        );
        requireConsumer($usingCreated->users()->me()->id === $adminId, 'created credential does not authenticate');
        $rawSelf = independentApplicationPasswordRead(
            $siteUrl,
            'joowp13_admin',
            $adminPassword,
            'users/me/application-passwords/' . $self->metadata->uuid
        );
        requireConsumer(! array_key_exists('password', $rawSelf), 'plaintext credential returned by later REST read');
        requireConsumer(
            $admin->applicationPasswords()->get($self->metadata->uuid)->uuid === $self->metadata->uuid,
            'created credential absent from typed read'
        );

        $appId = '00000000-0000-5000-8000-' . bin2hex(random_bytes(6));
        $numericName = $name . '-numeric';
        $numeric = $admin->applicationPasswords($adminId)->create($numericName, $appId);
        $created[] = ['joowp13_admin', $adminPassword, (string) $adminId, $numeric->metadata->uuid];
        requireCreatedApplicationPassword($numeric, $numericName);
        requireConsumer($numeric->metadata->appId === $appId, 'numeric create app_id mismatch');
        $rawNumeric = independentApplicationPasswordRead(
            $siteUrl,
            'joowp13_admin',
            $adminPassword,
            'users/' . $adminId . '/application-passwords/' . $numeric->metadata->uuid
        );
        requireConsumer(! array_key_exists('password', $rawNumeric), 'numeric later REST read exposed credential');

        $subscriberName = $name . '-subscriber';
        $own = $subscriber->applicationPasswords()->create($subscriberName);
        $created[] = ['joowp13_subscriber', $subscriberPassword, (string) $subscriberId, $own->metadata->uuid];
        requireCreatedApplicationPassword($own, $subscriberName);
        $rawSubscriber = independentApplicationPasswordRead(
            $siteUrl,
            'joowp13_subscriber',
            $subscriberPassword,
            'users/' . $subscriberId . '/application-passwords/' . $own->metadata->uuid
        );
        requireConsumer(
            ! array_key_exists('password', $rawSubscriber),
            'subscriber later REST read exposed credential'
        );

        foreach (
            [
                [static fn() => $subscriber->applicationPasswords($adminId)->create('denied'),
                    'wordpresssdk.auth.forbidden'],
                [static fn() => (new SiteClient(new SiteConfig($siteUrl, allowHttp: true)))
                    ->applicationPasswords()->create('denied'), 'wordpresssdk.auth.unauthorized'],
                [static fn() => $admin->applicationPasswords()->create(' '), 'wordpresssdk.request.invalid'],
                [static fn() => $admin->applicationPasswords()->create('invalid', 'not-a-uuid'),
                    'wordpresssdk.request.invalid'],
            ] as [$action, $code]
        ) {
            try {
                $action();
                throw new RuntimeException('consumer: invalid Application Password create succeeded');
            } catch (WordPressSdkException $error) {
                requireConsumer($error->errorCode() === $code, 'Application Password create error category');
            }
        }
    } finally {
        foreach ($created as [$username, $password, $user, $uuid]) {
            independentApplicationPasswordDelete($siteUrl, $username, $password, $user, $uuid);
        }
    }
}

function requireCreatedApplicationPassword(ApplicationPasswordCreated $result, string $name): void
{
    $secret = $result->revealPassword();
    requireConsumer($result->metadata->name === $name, 'created credential name mismatch');
    requireConsumer(is_string($secret) && $secret !== '', 'created credential secret missing');
    requireConsumer(
        ! array_key_exists('password', $result->metadata->additional),
        'created metadata exposed credential'
    );
    requireConsumer(
        ! str_contains(json_encode($result, JSON_THROW_ON_ERROR), $secret),
        'created credential exposed by serialization'
    );
}
