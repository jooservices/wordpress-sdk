<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Dto\RawRenderedField;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use PHPUnit\Framework\TestCase;

final class RawRenderedFieldTest extends TestCase
{
    public function testContextDependentFieldsAndUnknownKeys(): void
    {
        $edit = RawRenderedField::fromWordPress([
            'raw' => '<!-- wp:paragraph -->Hello<!-- /wp:paragraph -->',
            'rendered' => '<p>Hello</p>',
            'protected' => false,
            'future_key' => ['value' => 1],
        ]);
        self::assertStringContainsString('wp:paragraph', (string) $edit->raw);
        self::assertSame('<p>Hello</p>', $edit->rendered);
        self::assertFalse($edit->protected);
        self::assertSame(['future_key' => ['value' => 1]], $edit->additional);

        $view = RawRenderedField::fromWordPress(['rendered' => '<p>Public</p>']);
        self::assertNull($view->raw);
        self::assertNull($view->protected);
        self::assertSame('<p>Public</p>', $view->rendered);
    }

    public function testInvalidKnownFieldTypesFail(): void
    {
        foreach ([['raw' => null], ['rendered' => 1], ['protected' => 'false']] as $payload) {
            try {
                RawRenderedField::fromWordPress($payload);
                self::fail('Expected an invalid field.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.response.invalid', $error->errorCode());
            }
        }
    }
}
