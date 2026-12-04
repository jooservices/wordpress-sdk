<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\UserRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** @return array<array-key, mixed> */
function independentUserRead(
    string $siteUrl,
    string $user,
    string $password,
    string $route,
    array $query = [],
    int $expectedStatus = 200,
): array {
    requireConsumer(preg_match('~^users(?:/[1-9][0-9]*|/me)?$~D', $route) === 1, 'invalid user route');
    $target = $siteUrl . '/wp-json/wp/v2/' . $route;
    if ($query !== []) {
        $target .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
    $handle = curl_init($target);
    requireConsumer($handle !== false, 'independent user HTTP client missing');
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_USERPWD => $user . ':' . $password,
        CURLOPT_TIMEOUT => 10,
    ]);
    $body = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    requireConsumer(is_string($body) && $status === $expectedStatus, 'independent user HTTP status mismatch');
    $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($data), 'independent user response malformed');
    return $data;
}

/** @return list<int> */
function userIds(array $rows): array
{
    $ids = [];
    foreach ($rows as $row) {
        requireConsumer(is_array($row) && is_int($row['id'] ?? null), 'independent user ID missing');
        $ids[] = $row['id'];
    }
    return $ids;
}

function verifyUsersRead(
    SiteClient $admin,
    SiteClient $subscriber,
    string $siteUrl,
    string $adminPassword,
    string $subscriberPassword,
): void {
    $options = json_decode($admin->request('OPTIONS', 'wp/v2/users')->body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($options) && is_array($options['endpoints'] ?? null), 'users OPTIONS missing');
    $expectedArgs = [
        'capabilities', 'context', 'exclude', 'has_published_posts', 'include', 'offset',
        'order', 'orderby', 'page', 'per_page', 'roles', 'search', 'search_columns', 'slug', 'who',
    ];
    $found = false;
    foreach ($options['endpoints'] as $endpoint) {
        if (is_array($endpoint) && in_array('GET', $endpoint['methods'] ?? [], true)) {
            $args = array_keys($endpoint['args'] ?? []);
            sort($args);
            sort($expectedArgs);
            requireConsumer($args === $expectedArgs, 'users collection GET arguments drift');
            $found = true;
        }
    }
    requireConsumer($found, 'users collection GET method missing');

    foreach (['users/1', 'users/me'] as $route) {
        $itemOptions = json_decode($admin->request('OPTIONS', 'wp/v2/' . $route)->body, true, 512, JSON_THROW_ON_ERROR);
        requireConsumer(is_array($itemOptions) && is_array($itemOptions['endpoints'] ?? null), 'user item OPTIONS missing');
        $get = null;
        foreach ($itemOptions['endpoints'] as $endpoint) {
            if (is_array($endpoint) && in_array('GET', $endpoint['methods'] ?? [], true)) {
                $get = array_keys($endpoint['args'] ?? []);
            }
        }
        requireConsumer(is_array($get), 'user item GET method missing');
        sort($get);
        requireConsumer($get === ($route === 'users/me' ? ['context'] : ['context', 'id']),
            'user item GET arguments drift');
    }

    $me = $admin->users()->me('edit');
    $rawMe = independentUserRead($siteUrl, 'joowp13_admin', $adminPassword, 'users/me', ['context' => 'edit']);
    requireConsumer($me->id === ($rawMe['id'] ?? null) && $me->username === 'joowp13_admin'
        && in_array('administrator', $me->roles ?? [], true), 'current administrator user mismatch');
    requireConsumer($me->email === ($rawMe['email'] ?? null) && $me->capabilities === ($rawMe['capabilities'] ?? null),
        'current user edit fields mismatch');
    requireConsumer(! property_exists($me, 'password') && ! array_key_exists('password', $me->additional),
        'current user exposed password');

    $item = $admin->users()->get($me->id, 'edit', ['name', 'email']);
    $rawItem = independentUserRead($siteUrl, 'joowp13_admin', $adminPassword, 'users/' . $me->id,
        ['context' => 'edit', '_fields' => ['name', 'email', 'id']]);
    requireConsumer($item instanceof UserRecord && $item->id === $rawItem['id']
        && $item->name === ($rawItem['name'] ?? null) && $item->email === ($rawItem['email'] ?? null),
        'projected user item mismatch');
    requireConsumer($item->username === null, 'projected user item leaked omitted field');

    $subscriberMe = $subscriber->users()->me('edit');
    $subscriberRaw = independentUserRead($siteUrl, 'joowp13_subscriber', $subscriberPassword,
        'users/me', ['context' => 'edit']);
    requireConsumer($subscriberMe->id === ($subscriberRaw['id'] ?? null)
        && in_array('subscriber', $subscriberMe->roles ?? [], true), 'subscriber self-read mismatch');

    $base = ['context' => 'edit'];
    $filterCases = [
        ['capabilities' => ['read']],
        ['exclude' => [$subscriberMe->id]],
        ['has_published_posts' => false],
        ['include' => [$me->id, $subscriberMe->id]],
        ['offset' => 1],
        ['order' => 'desc'],
        ['orderby' => 'id'],
        ['page' => 1],
        ['per_page' => 1],
        ['roles' => ['administrator']],
        ['search' => 'joowp13_admin'],
        ['search' => 'joowp13_admin', 'search_columns' => ['username']],
        ['slug' => ['joowp13_admin']],
        ['who' => 'authors'],
    ];
    foreach ($filterCases as $filter) {
        $query = [...$base, ...$filter];
        $page = $admin->users()->list($query);
        $raw = independentUserRead($siteUrl, 'joowp13_admin', $adminPassword, 'users', $query);
        requireConsumer(array_map(static fn(UserRecord $user): int => $user->id, $page->items) === userIds($raw),
            'user collection filter differs from independent REST');
        if (array_key_exists('offset', $filter)) {
            requireConsumer($page->nextPage === null && $page->previousPage === null,
                'user offset window incorrectly has page navigation');
        }
    }
    $first = $admin->users()->page(['context' => 'edit', 'per_page' => 1], 1);
    requireConsumer($first->total !== null && $first->total >= 2 && $first->nextPage === 2,
        'user page navigation missing');
    $second = $admin->users()->page(['context' => 'edit', 'per_page' => 1], 2);
    requireConsumer($second->number === 2 && $second->previousPage === 1,
        'user second page navigation missing');

    foreach ([
        [static fn(): UserRecord => (new SiteClient(new SiteConfig($siteUrl, allowHttp: true)))->users()->me(), 'wordpresssdk.auth.unauthorized'],
        [static fn(): UserRecord => $subscriber->users()->get($me->id, 'edit'), 'wordpresssdk.auth.forbidden'],
        [static fn(): UserRecord => $admin->users()->get(99999999), 'wordpresssdk.resource.missing'],
    ] as [$action, $code]) {
        try {
            $action();
            throw new RuntimeException('consumer: forbidden user read succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === $code, 'user read permission/error category');
        }
    }
}
