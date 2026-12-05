<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

function verifyOEmbed(SiteClient $admin, SiteClient $anonymous, string $siteUrl): void
{
    $content = '<!-- wp:paragraph --><p>JOOWP-168 <strong>đúng định dạng</strong></p><!-- /wp:paragraph -->';
    $created = $admin->posts()->create(new ContentWrite(
        title: 'JOOWP-168 oEmbed formatting',
        content: $content,
        status: 'publish',
    ));
    try {
        requireConsumer(is_string($created->link), 'oEmbed fixture post link missing');
        $result = $anonymous->oEmbed()->embed($created->link, 600);
        $target = $siteUrl . '/wp-json/oembed/1.0/embed?' . http_build_query(
            ['url' => $created->link, 'format' => 'json', 'maxwidth' => 600],
            '',
            '&',
            PHP_QUERY_RFC3986,
        );
        $handle = curl_init($target);
        requireConsumer($handle !== false, 'independent oEmbed client missing');
        curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        requireConsumer(is_string($body) && $status === 200, 'independent oEmbed read failed');
        $raw = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        requireConsumer(is_array($raw), 'independent oEmbed shape invalid');
        requireConsumer($result->type === ($raw['type'] ?? null), 'oEmbed type mismatch');
        requireConsumer($result->version === ($raw['version'] ?? null), 'oEmbed version mismatch');
        requireConsumer($result->title === ($raw['title'] ?? null), 'oEmbed title mismatch');
        requireConsumer(is_string($raw['html'] ?? null), 'independent oEmbed HTML missing');
        // Core generates a new 10-character iframe secret on each request.
        // Compare the complete HTML after replacing only that random value.
        $normalise = static function (string $html): string {
            $matched = preg_match('/data-secret=(?:"|&quot;)([A-Za-z0-9]{10})(?:"|&quot;)/', $html, $parts);
            requireConsumer($matched === 1, 'oEmbed iframe secret missing');
            requireConsumer(substr_count($html, $parts[1]) === 3, 'oEmbed secret occurrences drifted');
            return str_replace($parts[1], '<secret>', $html);
        };
        requireConsumer($normalise($result->html) === $normalise($raw['html']), 'oEmbed HTML changed by SDK');
        requireConsumer(str_contains($result->html, '<iframe'), 'oEmbed iframe missing');
        $xml = $anonymous->oEmbed()->embedXml($created->link, 600);
        $xmlTarget = $siteUrl . '/wp-json/oembed/1.0/embed?' . http_build_query(
            ['url' => $created->link, 'format' => 'xml', 'maxwidth' => 600],
            '',
            '&',
            PHP_QUERY_RFC3986,
        );
        $xmlHandle = curl_init($xmlTarget);
        requireConsumer($xmlHandle !== false, 'independent XML client missing');
        curl_setopt_array($xmlHandle, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
        $rawXml = curl_exec($xmlHandle);
        $xmlStatus = curl_getinfo($xmlHandle, CURLINFO_RESPONSE_CODE);
        requireConsumer(is_string($rawXml) && $xmlStatus === 200, 'independent oEmbed XML failed');
        requireConsumer($normalise($xml->body) === $normalise($rawXml), 'oEmbed XML changed by SDK');
        requireConsumer(str_contains($xml->body, '&lt;iframe'), 'oEmbed XML lost iframe markup');
        requireConsumer(
            str_contains(independentPublicHtml($siteUrl, $created->link), '<strong>đúng định dạng</strong>'),
            'published post lost formatting',
        );
        try {
            $anonymous->oEmbed()->embed($siteUrl . '/?p=999999999');
            throw new RuntimeException('consumer: missing oEmbed resource unexpectedly succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'missing oEmbed error category');
        }
    } finally {
        $admin->posts()->delete($created->id, force: true);
    }
}
