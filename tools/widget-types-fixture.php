<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\WidgetEncodeResult;
use JOOservices\WordPressSdk\Dto\WidgetRenderResult;
use JOOservices\WordPressSdk\Dto\WidgetTypeRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Verify four widget-type operations through the installed SDK and independent REST. */
function verifyWidgetTypes(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $adminPassword,
): void {
    $base = $siteUrl . '/wp-json/wp/v2/widget-types';
    $direct = static function (string $method, string $path, ?array $body = null) use ($base, $adminPassword): array {
        $handle = curl_init($base . $path);
        requireConsumer($handle !== false, 'widget type independent client missing');
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_USERPWD => 'joowp13_admin:' . $adminPassword,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_TIMEOUT => 30,
        ]);
        if ($body !== null) {
            curl_setopt($handle, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
        }
        $result = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        requireConsumer(is_string($result), 'widget type independent HTTP call failed');
        $data = json_decode($result, true, 512, JSON_THROW_ON_ERROR);
        requireConsumer(is_array($data), 'widget type independent response malformed');
        return [$status, $data];
    };

    $routes = [
        ['', 'GET', ['context']],
        ['/text', 'GET', ['id', 'context']],
        ['/text/encode', 'POST', ['id', 'instance', 'form_data']],
        ['/text/render', 'POST', ['id', 'instance']],
    ];
    foreach ($routes as [$path, $method, $args]) {
        [$status, $options] = $direct('OPTIONS', $path);
        requireConsumer(
            $status === 200 && ($options['methods'] ?? null) === [$method],
            'widget type OPTIONS methods changed',
        );
        $actual = array_keys($options['endpoints'][0]['args'] ?? []);
        sort($actual);
        sort($args);
        requireConsumer($actual === $args, 'widget type OPTIONS arguments changed');
        if ($method === 'GET') {
            requireConsumer(
                isset($options['schema']['properties']['id'], $options['schema']['properties']['is_multi']),
                'widget type response schema changed',
            );
        }
    }

    $widgets = $admin->widgetTypes();
    [$listStatus, $rawList] = $direct('GET', '');
    $listed = $widgets->list();
    requireConsumer($listStatus === 200 && $listed !== [] && array_is_list($rawList), 'widget type list missing');
    requireConsumer(
        array_map(static fn(WidgetTypeRecord $item): string => $item->id, $listed)
        === array_column($rawList, 'id'),
        'widget type list differs from independent REST',
    );

    [$getStatus, $rawType] = $direct('GET', '/text');
    $text = $widgets->get('text');
    requireConsumer(
        $getStatus === 200 && $text->id === 'text' && ($rawType['id'] ?? null) === 'text',
        'widget type detail identity changed'
    );
    requireConsumer(
        $text->name === ($rawType['name'] ?? null)
        && $text->description === ($rawType['description'] ?? null)
        && $text->isMulti === ($rawType['is_multi'] ?? null)
        && $text->classname === ($rawType['classname'] ?? null),
        'widget type detail differs from independent REST',
    );

    $instance = ['title' => 'JOOWP-178', 'text' => '<p>Tiếng Việt <strong>đúng</strong></p>'];
    [$encodeStatus, $rawEncode] = $direct('POST', '/text/encode', ['instance' => $instance]);
    $encoded = $widgets->encode('text', $instance);
    requireConsumer($encodeStatus === 200 && $encoded instanceof WidgetEncodeResult, 'widget type encode failed');
    requireConsumer(
        $encoded->instance === ($rawEncode['instance'] ?? null)
        && is_string($rawEncode['form'] ?? null)
        && is_string($rawEncode['preview'] ?? null),
        'widget type encode instance contract changed',
    );

    $formData = http_build_query([
        'widget-text[2][title]' => 'JOOWP-178',
        'widget-text[2][text]' => $instance['text'],
    ], '', '&', PHP_QUERY_RFC3986);
    [$formStatus, $rawForm] = $direct('POST', '/text/encode', ['form_data' => $formData]);
    $formEncoded = $widgets->encode('text', formData: $formData);
    requireConsumer(
        $formStatus === 200 && $formEncoded->instance === ($rawForm['instance'] ?? null)
        && ($formEncoded->instance['raw']['text'] ?? null) === $instance['text']
        && str_contains($formEncoded->preview, $instance['text'])
        && str_contains((string) ($rawForm['preview'] ?? ''), $instance['text']),
        'widget type form_data encoding changed formatted HTML',
    );

    [$renderStatus, $rawRender] = $direct('POST', '/text/render', ['instance' => $formEncoded->instance]);
    $rendered = $widgets->render('text', $formEncoded->instance);
    requireConsumer(
        $renderStatus === 200 && $rendered instanceof WidgetRenderResult
        && str_contains($rendered->preview, $instance['text'])
        && str_contains((string) ($rawRender['preview'] ?? ''), $instance['text']),
        'widget type rendered HTML lost formatting',
    );

    foreach ([$anonymous, $subscriber] as $denied) {
        foreach ($routes as [$path, $method]) {
            $operation = match ($path) {
                '' => static fn() => $denied->widgetTypes()->list(),
                '/text' => static fn() => $denied->widgetTypes()->get('text'),
                '/text/encode' => static fn() => $denied->widgetTypes()->encode('text', $instance),
                default => static fn() => $denied->widgetTypes()->render('text', $instance),
            };
            try {
                $operation();
                throw new RuntimeException('consumer: restricted widget type call succeeded');
            } catch (WordPressSdkException $error) {
                $expected = $denied === $anonymous ? 'wordpresssdk.auth.unauthorized' : 'wordpresssdk.auth.forbidden';
                requireConsumer($error->errorCode() === $expected, 'widget type permission category changed');
            }
        }
    }
    try {
        $widgets->get('missing_widget_type');
        throw new RuntimeException('consumer: missing widget type returned');
    } catch (WordPressSdkException $error) {
        requireConsumer(
            $error->errorCode() === 'wordpresssdk.resource.missing',
            'widget type missing category changed',
        );
    }
}
