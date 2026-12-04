<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\UserWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Security\ApplicationPassword;
use JOOservices\WordPressSdk\SiteClient;

/** @param callable(): mixed $action */
function expectUserWriteError(callable $action, string $code, string $canary): void
{
    try {
        $action();
        throw new RuntimeException('consumer: user write unexpectedly succeeded');
    } catch (WordPressSdkException $error) {
        requireConsumer(
            $error->errorCode() === $code,
            'user write error category: expected ' . $code . ', got ' . $error->errorCode()
        );
        requireConsumer(! str_contains($error->getMessage(), $canary), 'user password leaked in exception');
    }
}

function verifyUsersWrite(
    SiteClient $admin,
    SiteClient $subscriber,
    string $siteUrl,
    string $adminPassword,
): void {
    $adminId = $admin->users()->me('edit')->id;
    $writeFields = [
        'description', 'email', 'first_name', 'last_name', 'locale', 'meta', 'name',
        'nickname', 'password', 'roles', 'slug', 'url', 'username',
    ];
    foreach (
        [
        ['users', ['POST'], $writeFields, null],
        ['users/' . $adminId, ['POST', 'PUT', 'PATCH'], [...$writeFields, 'id'], ['force', 'id', 'reassign']],
        ['users/me', ['POST', 'PUT', 'PATCH'], $writeFields, ['force', 'reassign']],
        ] as [$route, $writeMethods, $fields, $deleteFields]
    ) {
        $options = json_decode($admin->request('OPTIONS', 'wp/v2/' . $route)->body, true, 512, JSON_THROW_ON_ERROR);
        requireConsumer(is_array($options) && is_array($options['endpoints'] ?? null), 'user write OPTIONS missing');
        $foundWrite = false;
        $foundDelete = $deleteFields === null;
        foreach ($options['endpoints'] as $endpoint) {
            if (! is_array($endpoint)) {
                continue;
            }
            $methods = $endpoint['methods'] ?? [];
            if ($methods === $writeMethods) {
                $actual = array_keys($endpoint['args'] ?? []);
                sort($actual);
                sort($fields);
                requireConsumer($actual === $fields, 'user write OPTIONS arguments drift');
                $foundWrite = true;
            }
            if ($methods === ['DELETE'] && is_array($deleteFields)) {
                $actual = array_keys($endpoint['args'] ?? []);
                sort($actual);
                sort($deleteFields);
                requireConsumer($actual === $deleteFields, 'user delete OPTIONS arguments drift');
                $foundDelete = true;
            }
        }
        requireConsumer($foundWrite && $foundDelete, 'user write OPTIONS methods drift');
    }
    $username = 'joowp147_' . bin2hex(random_bytes(5));
    $canary = bin2hex(random_bytes(24));
    $id = null;
    try {
        $user = $admin->users()->create(new UserWrite(
            username: $username,
            email: $username . '@example.invalid',
            password: $canary,
            name: 'SDK user',
            roles: ['administrator'],
        ));
        $id = $user->id;
        requireConsumer($user->username === $username && $user->name === 'SDK user', 'created user mismatch');
        requireConsumer(
            ! str_contains(json_encode($user, JSON_THROW_ON_ERROR), $canary),
            'created user exposed password'
        );
        $raw = independentUserRead($siteUrl, 'joowp13_admin', $adminPassword, 'users/' . $id, ['context' => 'edit']);
        requireConsumer(($raw['name'] ?? null) === 'SDK user', 'independent user create readback');

        foreach (
            [
            ['update', new UserWrite(name: 'SDK updated')],
            ['replace', new UserWrite(firstName: 'First')],
            ['patch', new UserWrite(lastName: 'Last')],
            ] as [$method, $write]
        ) {
            $changed = $admin->users()->{$method}($id, $write);
            requireConsumer($changed->id === $id, 'user item write ID mismatch');
        }
        $raw = independentUserRead($siteUrl, 'joowp13_admin', $adminPassword, 'users/' . $id, ['context' => 'edit']);
        requireConsumer(($raw['name'] ?? null) === 'SDK updated' && ($raw['first_name'] ?? null) === 'First'
            && ($raw['last_name'] ?? null) === 'Last', 'independent user item update readback');

        expectUserWriteError(
            static fn() => $subscriber->users()->create(new UserWrite(
                $username . '_bad',
                $username . '_bad@example.invalid',
                $canary
            )),
            'wordpresssdk.auth.forbidden',
            $canary,
        );
        expectUserWriteError(
            static fn() => $subscriber->users()->update($id, new UserWrite(name: 'Forbidden')),
            'wordpresssdk.auth.forbidden',
            $canary,
        );
        expectUserWriteError(
            static fn() => $subscriber->users()->delete($id, $adminId),
            'wordpresssdk.auth.forbidden',
            $canary,
        );
        expectUserWriteError(
            static fn() => $admin->users()->create(new UserWrite($username, $username . '@example.invalid', $canary)),
            'wordpresssdk.validation.failed',
            $canary,
        );

        $passwordResponse = $admin->request(
            'POST',
            'wp/v2/users/' . $id . '/application-passwords',
            body: ['name' => 'joowp147-consumer']
        );
        $passwordData = json_decode($passwordResponse->body, true, 512, JSON_THROW_ON_ERROR);
        requireConsumer(
            is_array($passwordData) && is_string($passwordData['password'] ?? null),
            'temporary user credential setup failed'
        );
        $self = new SiteClient(
            new SiteConfig($siteUrl, allowHttp: true),
            credentials: new ApplicationPassword($username, $passwordData['password'])
        );
        requireConsumer(
            $self->users()->updateMe(new UserWrite(nickname: 'SDK Nick'))->id === $id,
            'current user POST mismatch'
        );
        requireConsumer(
            $self->users()->replaceMe(new UserWrite(description: 'SDK Bio'))->id === $id,
            'current user PUT mismatch'
        );
        requireConsumer(
            $self->users()->patchMe(new UserWrite(name: 'SDK Self'))->id === $id,
            'current user PATCH mismatch'
        );
        $raw = independentUserRead($siteUrl, 'joowp13_admin', $adminPassword, 'users/' . $id, ['context' => 'edit']);
        requireConsumer(($raw['nickname'] ?? null) === 'SDK Nick' && ($raw['description'] ?? null) === 'SDK Bio'
            && ($raw['name'] ?? null) === 'SDK Self', 'independent current user update readback');

        $deleted = $self->users()->deleteMe($adminId);
        requireConsumer($deleted->record->id === $id, 'current user deletion mismatch');
        $id = null;
        $gone = independentUserRead(
            $siteUrl,
            'joowp13_admin',
            $adminPassword,
            'users/' . $deleted->record->id,
            expectedStatus: 404
        );
        requireConsumer(($gone['code'] ?? null) === 'rest_user_invalid_id', 'current user deletion readback');

        $other = $admin->users()->create(new UserWrite(
            username: $username . '_other',
            email: $username . '_other@example.invalid',
            password: $canary,
        ));
        $id = $other->id;
        requireConsumer($admin->users()->delete($id, $adminId)->record->id === $id, 'user item deletion mismatch');
        $id = null;
    } finally {
        if (is_int($id)) {
            $admin->users()->delete($id, $adminId);
        }
    }
}
