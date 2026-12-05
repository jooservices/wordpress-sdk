<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Dto\AbilityInput;
use JOOservices\WordPressSdk\SiteClient;

function verifyAbilities(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $adminPassword,
): void {
    $base = $siteUrl . '/wp-json/wp-abilities/v1';
    $raw = static function (string $method, string $path, array $query = []) use ($base, $adminPassword): array {
        $url = $base . $path . ($query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
        $handle = curl_init($url);
        requireConsumer($handle !== false, 'independent Abilities HTTP client missing');
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_USERPWD => 'joowp13_admin:' . $adminPassword,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        requireConsumer(is_string($body), 'independent Abilities HTTP call failed');
        return [$status, json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
    };

    foreach (['/abilities', '/categories', '/abilities/joowp/echo', '/categories/sdk-fixture'] as $path) {
        [$status, $document] = $raw('OPTIONS', $path);
        requireConsumer($status === 200 && is_array($document), 'Abilities OPTIONS contract missing');
        $methods = $document['methods'] ?? [];
        requireConsumer(is_array($methods) && in_array('GET', $methods, true), 'Abilities GET contract missing');
    }
    [$status, $runOptions] = $raw('OPTIONS', '/abilities/joowp/echo/run');
    requireConsumer($status === 200 && is_array($runOptions), 'Ability run OPTIONS contract missing');
    foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
        requireConsumer(in_array($method, $runOptions['methods'] ?? [], true), 'Ability run method not advertised');
    }

    $abilities = $admin->abilities();
    $list = $abilities->list(1, ['category' => 'sdk-fixture', 'per_page' => 1]);
    requireConsumer($list->total === 3 && count($list->items) === 1, 'Ability list pagination failed');
    [$status, $rawList] = $raw('GET', '/abilities', ['category' => 'sdk-fixture', 'per_page' => 1]);
    requireConsumer($status === 200 && $list->items[0]->data === $rawList[0], 'Ability list differs from WordPress');
    $echo = $abilities->get('joowp/echo');
    [$status, $rawEcho] = $raw('GET', '/abilities/joowp/echo');
    requireConsumer($status === 200 && $echo->data === $rawEcho, 'Ability detail differs from WordPress');
    requireConsumer(($echo->meta['annotations']['readonly'] ?? null) === false, 'Ability annotations missing');
    $categories = $abilities->categories(1, ['per_page' => 100]);
    requireConsumer($categories->total !== null && $categories->total >= 3, 'Ability category list missing');
    $category = $abilities->getCategory('sdk-fixture');
    [$status, $rawCategory] = $raw('GET', '/categories/sdk-fixture');
    requireConsumer($status === 200 && $category->data === $rawCategory, 'Ability category differs from WordPress');

    $key = bin2hex(random_bytes(6));
    $input = ['key' => $key, 'text' => 'Tiếng Việt <strong>đậm</strong>'];
    try {
        requireConsumer(
            $abilities->run('joowp/echo', AbilityInput::of($input))->data === ['echo' => $input['text']],
            'Ability POST output mismatch',
        );
        [$status, $stored] = $raw('GET', '/abilities/joowp/read-value/run', ['input' => ['key' => $key]]);
        requireConsumer($status === 200 && $stored === ['value' => $input['text']], 'Ability write not persisted');
        requireConsumer(
            $abilities->run('joowp/read-value', AbilityInput::of(['key' => $key]))->data === $stored,
            'Ability GET output mismatch',
        );
        requireConsumer(
            $abilities->run('joowp/delete', AbilityInput::of(['key' => $key]))->data === ['deleted' => true],
            'Ability DELETE output mismatch',
        );
        [$status, $deleted] = $raw('GET', '/abilities/joowp/read-value/run', ['input' => ['key' => $key]]);
        requireConsumer($status === 200 && $deleted === ['value' => ''], 'Ability DELETE did not clear state');
    } finally {
        $abilities->run('joowp/delete', AbilityInput::of(['key' => $key]));
    }

    foreach (['GET', 'PUT', 'PATCH', 'DELETE'] as $method) {
        try {
            $abilities->runWithMethod('joowp/echo', $method, AbilityInput::of($input));
            throw new RuntimeException('consumer: invalid Ability method succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->getCode() === 405, 'Ability method restriction not enforced by WordPress');
        }
    }
    foreach ([
        [static fn() => $abilities->get('joowp/hidden'), 'wordpresssdk.resource.missing'],
        [static fn() => $subscriber->abilities()->run('joowp/echo', AbilityInput::of($input)), 'wordpresssdk.auth.forbidden'],
        [static fn() => $anonymous->abilities()->list(), 'wordpresssdk.auth.unauthorized'],
    ] as [$action, $code]) {
        try {
            $action();
            throw new RuntimeException('consumer: Ability access unexpectedly succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === $code, 'Ability access error category mismatch');
        }
    }
}
