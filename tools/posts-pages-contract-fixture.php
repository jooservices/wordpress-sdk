<?php

declare(strict_types=1);

/** Independently verify all stock post/page CRUD route methods on the live site. */
function verifyPostsPagesContracts(string $siteUrl, string $adminPassword): void
{
    foreach (['posts', 'pages'] as $resource) {
        foreach ([
            ['', [['GET'], ['POST']]],
            ['/1', [['GET'], ['POST', 'PUT', 'PATCH'], ['DELETE']]],
        ] as [$suffix, $expectedMethods]) {
            $handle = curl_init($siteUrl . '/wp-json/wp/v2/' . $resource . $suffix);
            requireConsumer($handle !== false, 'content OPTIONS HTTP client missing');
            curl_setopt_array($handle, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST => 'OPTIONS',
                CURLOPT_USERPWD => 'joowp13_admin:' . $adminPassword,
                CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
                CURLOPT_TIMEOUT => 10,
            ]);
            $body = curl_exec($handle);
            $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            requireConsumer(is_string($body) && $status === 200, 'content OPTIONS request failed');
            $options = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            requireConsumer(is_array($options), 'content OPTIONS response malformed');
            $actual = array_map(static fn(array $endpoint): array => $endpoint['methods'], $options['endpoints'] ?? []);
            requireConsumer($actual === $expectedMethods, 'content OPTIONS methods changed');
            requireConsumer(
                isset($options['schema']['properties']['id'], $options['schema']['properties']['content']),
                'content OPTIONS schema changed',
            );
            $args = $options['endpoints'][0]['args'] ?? [];
            requireConsumer(
                isset($args['context']) && ($suffix !== '' || isset($args['page'], $args['per_page'])),
                'content OPTIONS arguments changed',
            );
        }
    }
}
