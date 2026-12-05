<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\BlockDirectoryRecord;
use JOOservices\WordPressSdk\Dto\BlockPatternCategoryRecord;
use JOOservices\WordPressSdk\Dto\DirectoryBlockPatternRecord;
use JOOservices\WordPressSdk\Dto\RegisteredBlockPatternRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** @param array<string, mixed> $query
 *  @return list<array<string, mixed>>
 */
function independentBlockDiscoveryRead(string $siteUrl, string $password, string $route, array $query = []): array
{
    $target = $siteUrl . '/wp-json/' . $route;
    if ($query !== []) {
        $target .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
    $handle = curl_init($target);
    requireConsumer($handle !== false, 'independent block discovery client missing');
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_USERPWD => 'joowp13_admin:' . $password,
        CURLOPT_TIMEOUT => 15,
    ]);
    $body = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    requireConsumer(is_string($body) && $status === 200, 'independent block discovery read failed: ' . $route);
    $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($data) && array_is_list($data), 'independent block discovery collection invalid');
    return $data;
}

/** @param list<object> $records
 *  @return object
 */
function findBlockDiscoveryRecord(array $records, string $field, string|int $value): object
{
    foreach ($records as $record) {
        if ($record->$field === $value) {
            return $record;
        }
    }
    throw new RuntimeException('consumer: block discovery fixture record missing: ' . $field);
}

/** @param list<array<string, mixed>> $records
 *  @return array<string, mixed>
 */
function findRawBlockDiscoveryRecord(array $records, string $field, string|int $value): array
{
    foreach ($records as $record) {
        if (($record[$field] ?? null) === $value) {
            return $record;
        }
    }
    throw new RuntimeException('consumer: raw block discovery fixture record missing: ' . $field);
}

/** @param array<string, mixed> $fields
 *  @param array<string, mixed> $raw
 */
function matchBlockDiscoveryFields(array $fields, array $raw, string $route): void
{
    foreach ($fields as $name => $value) {
        requireConsumer($value === ($raw[$name] ?? null), 'block discovery field mismatch: ' . $route . ':' . $name);
    }
}

function verifyBlockDiscoveryRead(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $password,
): void {
    $contracts = [
        'wp/v2/block-patterns/categories' => [
            'args' => [], 'fields' => ['description', 'label', 'name'],
        ],
        'wp/v2/block-patterns/patterns' => [
            'args' => [], 'fields' => [
                'block_types', 'categories', 'content', 'description', 'inserter', 'keywords',
                'name', 'post_types', 'source', 'template_types', 'title', 'viewport_width',
            ],
        ],
        'wp/v2/pattern-directory/patterns' => [
            'args' => [
                'category', 'context', 'keyword', 'offset', 'order', 'orderby',
                'page', 'per_page', 'search', 'slug',
            ],
            'fields' => [
                'block_types', 'categories', 'content', 'description', 'id',
                'keywords', 'title', 'viewport_width',
            ],
        ],
        'wp/v2/block-directory/search' => [
            'args' => ['context', 'page', 'per_page', 'term'],
            'fields' => [
                'active_installs', 'author', 'author_block_count', 'author_block_rating',
                'description', 'humanized_updated', 'icon', 'id', 'last_updated',
                'name', 'rating', 'rating_count', 'title',
            ],
        ],
    ];
    foreach ($contracts as $route => $expected) {
        $options = json_decode($admin->request('OPTIONS', $route)->body, true, 512, JSON_THROW_ON_ERROR);
        requireConsumer(is_array($options), 'block discovery OPTIONS missing');
        $fields = array_keys($options['schema']['properties'] ?? []);
        sort($fields);
        requireConsumer($fields === $expected['fields'], 'block discovery schema drift: ' . $route);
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
        requireConsumer($args === $expected['args'], 'block discovery GET arguments drift: ' . $route);
    }

    $categories = $admin->blockPatterns()->categories();
    $rawCategories = independentBlockDiscoveryRead($siteUrl, $password, 'wp/v2/block-patterns/categories');
    requireConsumer(count($categories) === count($rawCategories), 'block pattern category count mismatch');
    foreach ($categories as $index => $record) {
        requireConsumer($record instanceof BlockPatternCategoryRecord, 'block pattern category not typed');
        requireConsumer($record->name === ($rawCategories[$index]['name'] ?? null), 'block category identity mismatch');
    }
    $category = findBlockDiscoveryRecord($categories, 'name', 'joowp-sdk-featured');
    requireConsumer($category->label === 'JOOWP Featured', 'registered block category label mismatch');
    matchBlockDiscoveryFields([
        'name' => $category->name,
        'label' => $category->label,
        'description' => $category->description,
    ], findRawBlockDiscoveryRecord($rawCategories, 'name', 'joowp-sdk-featured'), 'categories');

    $registered = $admin->blockPatterns()->registered();
    $rawRegistered = independentBlockDiscoveryRead($siteUrl, $password, 'wp/v2/block-patterns/patterns');
    requireConsumer(count($registered) === count($rawRegistered), 'registered pattern count mismatch');
    foreach ($registered as $index => $record) {
        requireConsumer($record instanceof RegisteredBlockPatternRecord, 'registered pattern not typed');
        requireConsumer($record->name === ($rawRegistered[$index]['name'] ?? null), 'registered pattern identity mismatch');
    }
    $pattern = findBlockDiscoveryRecord($registered, 'name', 'joowp-sdk/hero');
    requireConsumer(
        is_string($pattern->content) && str_contains($pattern->content, '<strong>JOOWP formatted pattern</strong>'),
        'registered pattern formatting lost',
    );
    matchBlockDiscoveryFields([
        'name' => $pattern->name,
        'title' => $pattern->title,
        'content' => $pattern->content,
        'description' => $pattern->description,
        'viewport_width' => $pattern->viewportWidth,
        'inserter' => $pattern->inserter,
        'categories' => $pattern->categories,
        'keywords' => $pattern->keywords,
        'block_types' => $pattern->blockTypes,
        'post_types' => $pattern->postTypes,
        'template_types' => $pattern->templateTypes,
        'source' => $pattern->source,
    ], findRawBlockDiscoveryRecord($rawRegistered, 'name', 'joowp-sdk/hero'), 'registered');

    $directoryQuery = ['search' => 'joowp', 'page' => 1, 'per_page' => 1];
    $directory = $admin->blockPatterns()->directory($directoryQuery);
    $rawDirectory = independentBlockDiscoveryRead(
        $siteUrl,
        $password,
        'wp/v2/pattern-directory/patterns',
        $directoryQuery,
    );
    requireConsumer(count($directory) === count($rawDirectory), 'pattern directory count mismatch');
    foreach ($directory as $index => $record) {
        requireConsumer($record instanceof DirectoryBlockPatternRecord, 'pattern directory result not typed');
        requireConsumer($record->id === ($rawDirectory[$index]['id'] ?? null), 'pattern directory identity mismatch');
    }
    $remotePattern = findBlockDiscoveryRecord($directory, 'id', 271828);
    requireConsumer(
        is_string($remotePattern->content) && str_contains($remotePattern->content, '<em>JOOWP remote pattern</em>'),
        'directory pattern formatting lost',
    );
    matchBlockDiscoveryFields([
        'id' => $remotePattern->id,
        'title' => $remotePattern->title,
        'content' => $remotePattern->content,
        'description' => $remotePattern->description,
        'categories' => $remotePattern->categories,
        'keywords' => $remotePattern->keywords,
        'viewport_width' => $remotePattern->viewportWidth,
        'block_types' => $remotePattern->blockTypes,
    ], findRawBlockDiscoveryRecord($rawDirectory, 'id', 271828), 'pattern-directory');

    $blocks = $admin->blockDirectory()->search('joowp-sdk-card', ['page' => 1, 'per_page' => 1]);
    $rawBlocks = independentBlockDiscoveryRead($siteUrl, $password, 'wp/v2/block-directory/search', [
        'term' => 'joowp-sdk-card', 'page' => 1, 'per_page' => 1,
    ]);
    requireConsumer(count($blocks) === count($rawBlocks), 'block directory count mismatch');
    foreach ($blocks as $index => $record) {
        requireConsumer($record instanceof BlockDirectoryRecord, 'block directory result not typed');
        requireConsumer($record->id === ($rawBlocks[$index]['id'] ?? null), 'block directory identity mismatch');
    }
    $block = findBlockDiscoveryRecord($blocks, 'id', 'joowp-sdk-card');
    requireConsumer($block->name === 'joowp-sdk/card' && $block->rating === 4.5, 'block directory mapping mismatch');
    matchBlockDiscoveryFields([
        'name' => $block->name,
        'title' => $block->title,
        'description' => $block->description,
        'id' => $block->id,
        'rating' => $block->rating,
        'rating_count' => $block->ratingCount,
        'active_installs' => $block->activeInstalls,
        'author_block_rating' => $block->authorBlockRating,
        'author_block_count' => $block->authorBlockCount,
        'author' => $block->author,
        'icon' => $block->icon,
        'last_updated' => $block->lastUpdated,
        'humanized_updated' => $block->humanizedUpdated,
    ], findRawBlockDiscoveryRecord($rawBlocks, 'id', 'joowp-sdk-card'), 'block-directory');
    requireConsumer($admin->blockDirectory()->search('joowp-sdk-missing') === [], 'missing block search not empty');

    foreach ([[$subscriber, 'wordpresssdk.auth.forbidden'], [$anonymous, 'wordpresssdk.auth.unauthorized']] as [$site, $code]) {
        foreach ([
            static fn() => $site->blockPatterns()->categories(),
            static fn() => $site->blockPatterns()->registered(),
            static fn() => $site->blockPatterns()->directory(),
            static fn() => $site->blockDirectory()->search('joowp-sdk-card'),
        ] as $action) {
            try {
                $action();
                throw new RuntimeException('consumer: lower-role block discovery read succeeded');
            } catch (WordPressSdkException $error) {
                requireConsumer($error->errorCode() === $code, 'block discovery permission category mismatch');
            }
        }
    }
    try {
        $admin->blockDirectory()->search('joowp-sdk-error');
        throw new RuntimeException('consumer: failed upstream block directory read succeeded');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === 'wordpresssdk.server.failed', 'block directory upstream failure category');
    }
}
