<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\BlockTypeRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** @return array<array-key, mixed> */
function independentBlockTypeRead(string $siteUrl, string $password, string $path, array $query = []): array
{
    $target = $siteUrl . '/wp-json/wp/v2/block-types' . $path;
    if ($query !== []) {
        $target .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
    $handle = curl_init($target);
    requireConsumer($handle !== false, 'independent block type client missing');
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_USERPWD => 'joowp13_admin:' . $password,
        CURLOPT_TIMEOUT => 15,
    ]);
    $body = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    requireConsumer(is_string($body) && $status === 200, 'independent block type read failed');
    $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($data), 'independent block type response invalid');
    return $data;
}

function verifyBlockTypesRead(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $password,
): void {
    $expectedFields = [
        'allowed_blocks', 'ancestor', 'api_version', 'attributes', 'block_hooks',
        'category', 'description', 'editor_script', 'editor_script_handles',
        'editor_style', 'editor_style_handles', 'example', 'icon', 'is_dynamic',
        'keywords', 'name', 'parent', 'provides_context', 'script', 'script_handles',
        'selectors', 'style', 'style_handles', 'styles', 'supports', 'textdomain',
        'title', 'uses_context', 'variations', 'view_script', 'view_script_handles',
        'view_script_module_ids', 'view_style_handles',
    ];
    foreach (
        [
            'wp/v2/block-types' => ['context', 'namespace'],
            'wp/v2/block-types/core' => ['context', 'namespace'],
            'wp/v2/block-types/core/paragraph' => ['context', 'name', 'namespace'],
        ] as $route => $expectedArgs
    ) {
        $options = json_decode($admin->request('OPTIONS', $route)->body, true, 512, JSON_THROW_ON_ERROR);
        requireConsumer(is_array($options), 'block type OPTIONS missing');
        $fields = array_keys($options['schema']['properties'] ?? []);
        sort($fields);
        requireConsumer($fields === $expectedFields, 'block type field schema drift');
        $args = null;
        foreach ($options['endpoints'] ?? [] as $endpoint) {
            if (is_array($endpoint) && in_array('GET', $endpoint['methods'] ?? [], true)) {
                $args = array_keys($endpoint['args'] ?? []);
                break;
            }
        }
        if ($args !== null) {
            sort($args);
        }
        sort($expectedArgs);
        requireConsumer($args === $expectedArgs, 'block type GET arguments drift on ' . $route);
    }

    $all = $admin->blockTypes()->list();
    $rawAll = independentBlockTypeRead($siteUrl, $password, '');
    requireConsumer($all !== [] && count($all) === count($rawAll), 'block type collection count mismatch');
    foreach ($all as $index => $record) {
        requireConsumer($record instanceof BlockTypeRecord, 'block type collection is not typed');
        requireConsumer($record->name === ($rawAll[$index]['name'] ?? null), 'block type collection identity mismatch');
    }
    $core = $admin->blockTypes()->forNamespace('core');
    $rawCore = independentBlockTypeRead($siteUrl, $password, '/core');
    requireConsumer($core !== [] && count($core) === count($rawCore), 'core block namespace count mismatch');
    foreach ($core as $index => $record) {
        requireConsumer($record->name === ($rawCore[$index]['name'] ?? null), 'core block namespace identity mismatch');
    }
    $filtered = $admin->blockTypes()->list(['namespace' => 'core']);
    requireConsumer(count($filtered) === count($core), 'block type namespace filter count mismatch');

    $item = $admin->blockTypes()->get('core', 'paragraph');
    $raw = independentBlockTypeRead($siteUrl, $password, '/core/paragraph');
    $known = [
        'name' => $item->name, 'title' => $item->title, 'description' => $item->description,
        'category' => $item->category, 'icon' => $item->icon,
        'api_version' => $item->apiVersion, 'is_dynamic' => $item->isDynamic,
        'attributes' => $item->attributes, 'supports' => $item->supports,
        'allowed_blocks' => $item->allowedBlocks, 'ancestor' => $item->ancestor,
        'parent' => $item->parent, 'keywords' => $item->keywords,
        'uses_context' => $item->usesContext, 'styles' => $item->styles,
        'variations' => $item->variations, 'block_hooks' => $item->blockHooks,
        'provides_context' => $item->providesContext, 'selectors' => $item->selectors,
        'example' => $item->example, 'textdomain' => $item->textdomain,
        'script' => $item->script, 'editor_script' => $item->editorScript,
        'view_script' => $item->viewScript, 'style' => $item->style,
        'editor_style' => $item->editorStyle, 'script_handles' => $item->scriptHandles,
        'editor_script_handles' => $item->editorScriptHandles,
        'view_script_handles' => $item->viewScriptHandles,
        'view_script_module_ids' => $item->viewScriptModuleIds,
        'style_handles' => $item->styleHandles,
        'editor_style_handles' => $item->editorStyleHandles,
        'view_style_handles' => $item->viewStyleHandles,
    ];
    foreach ($known as $field => $value) {
        requireConsumer($value === ($raw[$field] ?? null), 'block type item field mismatch: ' . $field);
    }
    $sparse = $admin->blockTypes()->get('core', 'paragraph', ['_fields' => 'name,title']);
    $rawSparse = independentBlockTypeRead($siteUrl, $password, '/core/paragraph', ['_fields' => 'name,title']);
    requireConsumer($sparse->name === $rawSparse['name'] && $sparse->title === $rawSparse['title'], 'block type sparse mismatch');
    requireConsumer($sparse->attributes === null && $sparse->supports === null, 'block type sparse projection leaked fields');

    foreach ([[$subscriber, 'wordpresssdk.auth.forbidden'], [$anonymous, 'wordpresssdk.auth.unauthorized']] as [$client, $code]) {
        foreach (
            [
                static fn() => $client->blockTypes()->list(),
                static fn() => $client->blockTypes()->forNamespace('core'),
                static fn() => $client->blockTypes()->get('core', 'paragraph'),
            ] as $action
        ) {
            try {
                $action();
                throw new RuntimeException('consumer: lower-role block type read succeeded');
            } catch (WordPressSdkException $error) {
                requireConsumer($error->errorCode() === $code, 'block type permission category mismatch');
            }
        }
    }
    try {
        $admin->blockTypes()->get('core', 'joowp-missing');
        throw new RuntimeException('consumer: missing block type read succeeded');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'missing block type category mismatch');
    }
    requireConsumer($admin->blockTypes()->forNamespace('joowp-missing') === [], 'missing block namespace is not empty');
}
