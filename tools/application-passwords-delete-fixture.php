<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\UserWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Security\ApplicationPassword;
use JOOservices\WordPressSdk\SiteClient;

function verifyApplicationPasswordRevocation(
    SiteClient $admin,
    SiteClient $subscriber,
    string $siteUrl,
    string $adminPassword,
): void {
    $adminId = $admin->users()->me('edit')->id;
    $name = 'joowp151-' . bin2hex(random_bytes(4));
    $single = $admin->applicationPasswords()->create($name . '-single');
    $singleUuid = $single->metadata->uuid;
    $singleNeedsCleanup = true;
    $temporaryUserId = null;
    try {
        $singleSecret = $single->revealPassword();
        requireConsumer(is_string($singleSecret) && $singleSecret !== '', 'single credential secret missing');
        $singleClient = new SiteClient(
            new SiteConfig($siteUrl, allowHttp: true),
            credentials: new ApplicationPassword('joowp13_admin', $singleSecret)
        );
        requireConsumer($singleClient->users()->me()->id === $adminId, 'single credential did not authenticate');
        $singleRoute = 'wp/v2/users/me/application-passwords/' . $singleUuid;
        requireApplicationPasswordDeleteOptions($admin, $singleRoute);
        $deleted = $admin->applicationPasswords()->delete($singleUuid);
        $singleNeedsCleanup = false;
        requireConsumer(
            $deleted->deleted && $deleted->previous->uuid === $singleUuid
                && $deleted->previous->name === $name . '-single'
                && ! array_key_exists('password', $deleted->previous->additional),
            'single credential deletion metadata mismatch'
        );
        independentApplicationPasswordRead(
            $siteUrl,
            'joowp13_admin',
            $adminPassword,
            'users/me/application-passwords/' . $singleUuid,
            expectedStatus: 404
        );
        requireRevokedApplicationPassword($singleClient);

        $username = $name . '-user';
        $user = $admin->users()->create(new UserWrite(
            username: $username,
            email: $username . '@example.test',
            password: bin2hex(random_bytes(24)),
            roles: ['subscriber']
        ));
        $temporaryUserId = $user->id;
        $numeric = $admin->applicationPasswords($temporaryUserId);
        $first = $numeric->create($name . '-bulk-a');
        $second = $numeric->create($name . '-bulk-b');
        $bulkSecret = $first->revealPassword();
        requireConsumer(is_string($bulkSecret) && $bulkSecret !== '', 'bulk credential secret missing');
        $bulkClient = new SiteClient(
            new SiteConfig($siteUrl, allowHttp: true),
            credentials: new ApplicationPassword($username, $bulkSecret)
        );
        requireConsumer(
            $bulkClient->users()->me()->id === $temporaryUserId,
            'bulk credential did not authenticate'
        );
        $collectionRoute = 'wp/v2/users/' . $temporaryUserId . '/application-passwords';
        requireApplicationPasswordDeleteOptions($admin, $collectionRoute);
        foreach (
            [
                [static fn() => $subscriber->applicationPasswords($temporaryUserId)
                    ->delete($first->metadata->uuid), 'wordpresssdk.auth.forbidden'],
                [static fn() => $subscriber->applicationPasswords($temporaryUserId)
                    ->deleteAll(), 'wordpresssdk.auth.forbidden'],
                [static fn() => (new SiteClient(new SiteConfig($siteUrl, allowHttp: true)))
                    ->applicationPasswords($temporaryUserId)->deleteAll(), 'wordpresssdk.auth.unauthorized'],
                [static fn() => $numeric->delete('../invalid'), 'wordpresssdk.request.invalid'],
                [static fn() => $numeric->delete('00000000-0000-4000-8000-000000000000'),
                    'wordpresssdk.resource.missing'],
            ] as [$action, $code]
        ) {
            try {
                $action();
                throw new RuntimeException('consumer: invalid Application Password deletion succeeded');
            } catch (WordPressSdkException $error) {
                requireConsumer($error->errorCode() === $code, 'Application Password deletion error category');
            }
        }
        $bulk = $numeric->deleteAll();
        requireConsumer($bulk->deleted && $bulk->count === 2, 'bulk credential deletion count mismatch');
        $raw = independentApplicationPasswordRead(
            $siteUrl,
            'joowp13_admin',
            $adminPassword,
            'users/' . $temporaryUserId . '/application-passwords'
        );
        requireConsumer($raw === [], 'bulk credential deletion independent readback mismatch');
        requireRevokedApplicationPassword($bulkClient);
        try {
            $numeric->get($second->metadata->uuid);
            throw new RuntimeException('consumer: bulk credential unexpectedly remained');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'bulk credential read category');
        }
    } finally {
        if ($singleNeedsCleanup) {
            independentApplicationPasswordDelete($siteUrl, 'joowp13_admin', $adminPassword, 'me', $singleUuid);
        }
        if ($temporaryUserId !== null) {
            $admin->users()->delete($temporaryUserId, $adminId);
        }
    }
}

function requireApplicationPasswordDeleteOptions(SiteClient $site, string $route): void
{
    $options = json_decode($site->request('OPTIONS', $route)->body, true, 512, JSON_THROW_ON_ERROR);
    $deleteArgs = null;
    foreach ($options['endpoints'] ?? [] as $endpoint) {
        if (is_array($endpoint) && ($endpoint['methods'] ?? null) === ['DELETE']) {
            $deleteArgs = array_keys($endpoint['args'] ?? []);
        }
    }
    requireConsumer($deleteArgs === [], 'Application Password DELETE OPTIONS drift');
}

function requireRevokedApplicationPassword(SiteClient $client): void
{
    try {
        $client->users()->me();
        throw new RuntimeException('consumer: revoked Application Password still authenticates');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === 'wordpresssdk.auth.unauthorized', 'revoked credential auth category');
    }
}
