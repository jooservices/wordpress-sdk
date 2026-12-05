<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\BlockRenderInput;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** @param array<string, mixed> $params
 *  @return array<string, mixed>
 */
function independentBlockRender(string $siteUrl, string $password, string $method, array $params): array
{
    $target = $siteUrl . '/wp-json/wp/v2/block-renderer/joowp-sdk/echo';
    if ($method === 'GET') {
        $target .= '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }
    $handle = curl_init($target);
    requireConsumer($handle !== false, 'independent block renderer client missing');
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_USERPWD => 'joowp13_admin:' . $password,
        CURLOPT_TIMEOUT => 15,
    ];
    if ($method === 'POST') {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = json_encode($params, JSON_THROW_ON_ERROR);
        $options[CURLOPT_HTTPHEADER] = ['Content-Type: application/json'];
    }
    curl_setopt_array($handle, $options);
    $body = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    requireConsumer(is_string($body) && $status === 200, 'independent block renderer request failed');
    $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($data), 'independent block renderer result invalid');
    return $data;
}

function verifyBlockRenderer(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $password,
    int $postId,
): void {
    $route = 'wp/v2/block-renderer/joowp-sdk/echo';
    $options = json_decode($admin->request('OPTIONS', $route)->body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($options), 'block renderer OPTIONS missing');
    requireConsumer(array_keys($options['schema']['properties'] ?? []) === ['rendered'], 'block renderer schema drift');
    $endpoint = null;
    foreach ($options['endpoints'] ?? [] as $candidate) {
        if (is_array($candidate) && in_array('GET', $candidate['methods'] ?? [], true)) {
            $endpoint = $candidate;
            break;
        }
    }
    requireConsumer(is_array($endpoint), 'block renderer GET endpoint missing');
    $methods = $endpoint['methods'] ?? [];
    sort($methods);
    requireConsumer($methods === ['GET', 'POST'], 'block renderer methods drift');
    $args = array_keys($endpoint['args'] ?? []);
    sort($args);
    requireConsumer($args === ['attributes', 'context', 'name', 'post_id'], 'block renderer args drift');

    $block = $admin->blockTypes()->get('joowp-sdk', 'echo');
    requireConsumer($block->isDynamic === true, 'fixture block is not dynamic');
    $input = new BlockRenderInput(
        'joowp-sdk/echo',
        ['message' => 'Tiếng Việt 😊', 'options' => ['tone' => 'bold', 'meta' => ['level' => 2]]],
        'edit',
        $postId,
    );
    $get = $admin->blockRenderer()->get($input);
    $post = $admin->blockRenderer()->render($input);
    $rawGet = independentBlockRender($siteUrl, $password, 'GET', $input->toParams());
    $rawPost = independentBlockRender($siteUrl, $password, 'POST', $input->toParams());
    requireConsumer($get->rendered === ($rawGet['rendered'] ?? null), 'block renderer GET mismatch with raw REST');
    requireConsumer($post->rendered === ($rawPost['rendered'] ?? null), 'block renderer POST mismatch with raw REST');
    requireConsumer($get->rendered === $post->rendered, 'block renderer GET and POST disagree');
    requireConsumer(
        str_contains($get->rendered, '<strong>Tiếng Việt 😊</strong>')
        && str_contains($get->rendered, 'data-tone="bold"')
        && str_contains($get->rendered, 'data-level="2"'),
        'block renderer lost Unicode, nested attributes or HTML formatting',
    );

    $permissionInput = new BlockRenderInput('joowp-sdk/echo', $input->attributes);
    foreach ([[$subscriber, 'wordpresssdk.auth.forbidden'], [$anonymous, 'wordpresssdk.auth.unauthorized']] as [$site, $code]) {
        foreach ([
            'get/no-post' => static fn() => $site->blockRenderer()->get($permissionInput),
            'post/no-post' => static fn() => $site->blockRenderer()->render($permissionInput),
            'get/post' => static fn() => $site->blockRenderer()->get($input),
            'post/post' => static fn() => $site->blockRenderer()->render($input),
        ] as $case => $action) {
            try {
                $action();
                throw new RuntimeException('consumer: lower-role block renderer succeeded');
            } catch (WordPressSdkException $error) {
                requireConsumer(
                    $error->errorCode() === $code,
                    'block renderer permission category mismatch: ' . $case . ' expected ' . $code
                        . ' got ' . $error->errorCode(),
                );
            }
        }
    }
    foreach (['joowp-sdk/missing', 'core/paragraph'] as $missing) {
        foreach (['get', 'render'] as $method) {
            try {
                $admin->blockRenderer()->$method(new BlockRenderInput($missing));
                throw new RuntimeException('consumer: missing/static block rendered');
            } catch (WordPressSdkException $error) {
                requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'missing block error category');
            }
        }
    }
    try {
        $admin->blockRenderer()->render(new BlockRenderInput('joowp-sdk/echo', ['not_allowed' => true]));
        throw new RuntimeException('consumer: invalid block attributes rendered');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === 'wordpresssdk.validation.failed', 'block attribute validation category');
    }
}
