<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

function verifyOEmbedProxy(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $adminPassword,
): void {
    $route = $siteUrl . '/wp-json/oembed/1.0/proxy';
    $optionsHandle = curl_init($route);
    requireConsumer($optionsHandle !== false, 'proxy OPTIONS client missing');
    curl_setopt_array($optionsHandle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => 'OPTIONS',
        CURLOPT_TIMEOUT => 10,
    ]);
    $optionsBody = curl_exec($optionsHandle);
    requireConsumer(is_string($optionsBody) && curl_getinfo($optionsHandle, CURLINFO_RESPONSE_CODE) === 200, 'proxy OPTIONS failed');
    $options = json_decode($optionsBody, true, 512, JSON_THROW_ON_ERROR);
    $endpoint = is_array($options) ? ($options['endpoints'][0] ?? null) : null;
    requireConsumer(is_array($endpoint) && ($endpoint['methods'] ?? null) === ['GET'], 'proxy GET contract missing');
    requireConsumer(
        array_keys($endpoint['args'] ?? []) === ['url', 'format', 'maxwidth', 'maxheight', 'discover'],
        'proxy argument contract drifted',
    );

    $post = $admin->posts()->create(new ContentWrite(
        title: 'JOOWP-170 proxy formatting',
        content: '<!-- wp:paragraph --><p>Proxy <strong>đúng định dạng</strong></p><!-- /wp:paragraph -->',
        status: 'publish',
    ));
    try {
        requireConsumer(is_string($post->link), 'proxy fixture post URL missing');
        $params = ['url' => $post->link, 'format' => 'xml', 'maxwidth' => 600, 'maxheight' => 400, 'discover' => false];
        $result = $admin->oEmbed()->proxy($post->link, 600, 400, false, 'xml');
        $rawHandle = curl_init($route . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
        requireConsumer($rawHandle !== false, 'independent proxy client missing');
        curl_setopt_array($rawHandle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD => 'joowp13_admin:' . $adminPassword,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_TIMEOUT => 10,
        ]);
        $rawBody = curl_exec($rawHandle);
        requireConsumer(is_string($rawBody) && curl_getinfo($rawHandle, CURLINFO_RESPONSE_CODE) === 200, 'independent proxy read failed');
        $raw = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        requireConsumer(is_array($raw) && ! array_is_list($raw), 'proxy response was not JSON object');
        requireConsumer(is_string($raw['html'] ?? null), 'independent proxy HTML missing');
        $normalise = static function (string $html): string {
            $matched = preg_match('/data-secret=(?:"|&quot;)([A-Za-z0-9]{10})(?:"|&quot;)/', $html, $parts);
            requireConsumer($matched === 1, 'proxy iframe secret missing');
            requireConsumer(substr_count($html, $parts[1]) === 3, 'proxy secret occurrences drifted');
            return str_replace($parts[1], '<secret>', $html);
        };
        $sdkData = $result->data;
        $sdkData['html'] = $normalise($result->html);
        $raw['html'] = $normalise($raw['html']);
        requireConsumer($sdkData === $raw, 'proxy metadata changed by SDK');
        requireConsumer($result->providerName === ($raw['provider_name'] ?? null), 'proxy provider name mismatch');
        requireConsumer(
            str_contains(independentPublicHtml($siteUrl, $post->link), '<strong>đúng định dạng</strong>'),
            'proxy source post lost formatting',
        );
        foreach ([
            ['client' => $anonymous, 'error' => 'wordpresssdk.auth.unauthorized'],
            ['client' => $subscriber, 'error' => 'wordpresssdk.auth.forbidden'],
        ] as $case) {
            try {
                $case['client']->oEmbed()->proxy($post->link);
                throw new RuntimeException('consumer: lower role unexpectedly accessed proxy');
            } catch (WordPressSdkException $error) {
                requireConsumer(
                    $error->errorCode() === $case['error'],
                    'proxy lower-role error category',
                );
            }
        }
        try {
            $admin->oEmbed()->proxy($siteUrl . '/?p=999999999');
            throw new RuntimeException('consumer: missing proxy URL unexpectedly succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'proxy missing URL category');
        }
    } finally {
        $admin->posts()->delete($post->id, force: true);
    }
}
