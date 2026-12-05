<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\ApplicationPasswordRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

function verifyApplicationPasswordUpdates(
    SiteClient $admin,
    SiteClient $subscriber,
    string $siteUrl,
    string $adminPassword,
): void {
    $adminId = $admin->users()->me('edit')->id;
    $name = 'joowp150-' . bin2hex(random_bytes(4));
    $created = $admin->applicationPasswords()->create($name);
    $uuid = $created->metadata->uuid;
    try {
        foreach (['me', (string) $adminId] as $user) {
            $options = json_decode(
                $admin->request('OPTIONS', 'wp/v2/users/' . $user . '/application-passwords/' . $uuid)->body,
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            $updateArgs = null;
            foreach ($options['endpoints'] ?? [] as $endpoint) {
                if (is_array($endpoint) && ($endpoint['methods'] ?? null) === ['POST', 'PUT', 'PATCH']) {
                    $updateArgs = array_keys($endpoint['args'] ?? []);
                }
            }
            requireConsumer($updateArgs === ['app_id', 'name'], 'Application Password update OPTIONS drift');
        }

        $postName = $name . '-post';
        $post = $admin->applicationPasswords()->update($uuid, name: $postName);
        requireApplicationPasswordUpdate($post, $uuid, $postName);
        $rawPost = independentApplicationPasswordRead(
            $siteUrl,
            'joowp13_admin',
            $adminPassword,
            'users/me/application-passwords/' . $uuid
        );
        requireConsumer(
            ($rawPost['name'] ?? null) === $postName && ! array_key_exists('password', $rawPost),
            'POST update independent readback mismatch'
        );

        $putName = $name . '-put';
        $put = $admin->applicationPasswords($adminId)->replace($uuid, name: $putName);
        requireApplicationPasswordUpdate($put, $uuid, $putName);
        $rawPut = independentApplicationPasswordRead(
            $siteUrl,
            'joowp13_admin',
            $adminPassword,
            'users/' . $adminId . '/application-passwords/' . $uuid
        );
        requireConsumer(
            ($rawPut['name'] ?? null) === $putName
                && ($rawPut['app_id'] ?? null) === ($rawPost['app_id'] ?? null)
                && ! array_key_exists('password', $rawPut),
            'PUT update independent readback mismatch'
        );

        $patchName = $name . '-patch';
        $patch = $admin->applicationPasswords()->patch($uuid, name: $patchName);
        requireApplicationPasswordUpdate($patch, $uuid, $patchName);
        $rawPatch = independentApplicationPasswordRead(
            $siteUrl,
            'joowp13_admin',
            $adminPassword,
            'users/me/application-passwords/' . $uuid
        );
        requireConsumer(
            ($rawPatch['name'] ?? null) === $patchName
                && ($rawPatch['app_id'] ?? null) === ($rawPost['app_id'] ?? null)
                && ! array_key_exists('password', $rawPatch),
            'PATCH update independent readback mismatch'
        );
        requireConsumer(
            $admin->applicationPasswords($adminId)->get($uuid)->name === $patchName,
            'updated credential typed read mismatch'
        );

        foreach (
            [
                [static fn() => $subscriber->applicationPasswords($adminId)->update($uuid, name: 'denied'),
                    'wordpresssdk.auth.forbidden'],
                [static fn() => (new SiteClient(new SiteConfig($siteUrl, allowHttp: true)))
                    ->applicationPasswords()->replace($uuid, name: 'denied'), 'wordpresssdk.auth.unauthorized'],
                [static fn() => $admin->applicationPasswords()->patch(
                    '00000000-0000-4000-8000-000000000000',
                    name: 'missing'
                ), 'wordpresssdk.resource.missing'],
                [static fn() => $admin->applicationPasswords()->update('../bad', name: 'invalid'),
                    'wordpresssdk.request.invalid'],
                [static fn() => $admin->applicationPasswords()->replace($uuid, name: ' '),
                    'wordpresssdk.request.invalid'],
            ] as [$action, $code]
        ) {
            try {
                $action();
                throw new RuntimeException('consumer: invalid Application Password update succeeded');
            } catch (WordPressSdkException $error) {
                requireConsumer($error->errorCode() === $code, 'Application Password update error category');
            }
        }
    } finally {
        independentApplicationPasswordDelete($siteUrl, 'joowp13_admin', $adminPassword, 'me', $uuid);
    }
}

function requireApplicationPasswordUpdate(ApplicationPasswordRecord $record, string $uuid, string $name): void
{
    requireConsumer(
        $record->uuid === $uuid && $record->name === $name,
        'Application Password update metadata mismatch'
    );
    requireConsumer(
        ! array_key_exists('password', $record->additional),
        'Application Password update exposed credential'
    );
}
