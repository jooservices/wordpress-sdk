<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Integration;

use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Tests\ConsumerE2E\IndependentVerifier;
use JOOservices\WordPressSdk\Tests\Fixtures\TestWordPress;
use PHPUnit\Framework\TestCase;

final class WordPressContentTemplateTest extends TestCase
{
    private const TEMPLATE = 'sdk-fixture-template.php';

    public function testNonDefaultTemplateIsStoredRenderedAndResetForPostAndPageWrites(): void
    {
        $fixture = TestWordPress::load();
        $site = $fixture->client();

        foreach (['posts', 'pages'] as $resource) {
            $ids = [];
            try {
                $created = $site->{$resource}()->create(new ContentWrite(
                    title: 'SDK template create ' . bin2hex(random_bytes(5)),
                    content: '<!-- wp:paragraph --><p>SDK template content</p><!-- /wp:paragraph -->',
                    status: 'publish',
                    additional: ['template' => self::TEMPLATE],
                ));
                $ids[] = $created->id;
                $this->assertTemplate($fixture, $resource, $created->id, self::TEMPLATE);
                self::assertNotNull($created->link);
                self::assertStringContainsString(
                    'SDK template content',
                    IndependentVerifier::readPublicHtml($fixture->url, $created->link),
                );

                foreach (['update', 'replace', 'patch'] as $operation) {
                    $original = $site->{$resource}()->create(new ContentWrite(
                        title: 'SDK template ' . $operation . ' ' . bin2hex(random_bytes(5)),
                        status: 'publish',
                    ));
                    $ids[] = $original->id;
                    $this->assertTemplate($fixture, $resource, $original->id, '');

                    $changed = $site->{$resource}()->{$operation}(
                        $original->id,
                        new ContentWrite(additional: ['template' => self::TEMPLATE]),
                    );
                    self::assertSame($original->id, $changed->id);
                    $this->assertTemplate($fixture, $resource, $original->id, self::TEMPLATE);

                    $site->{$resource}()->{$operation}(
                        $original->id,
                        new ContentWrite(additional: ['template' => '']),
                    );
                    $this->assertTemplate($fixture, $resource, $original->id, '');
                }

                try {
                    $site->{$resource}()->create(new ContentWrite(
                        title: 'Invalid SDK template',
                        status: 'draft',
                        additional: ['template' => 'missing-sdk-template.php'],
                    ));
                    self::fail('WordPress accepted an unregistered template.');
                } catch (WordPressSdkException $error) {
                    self::assertSame('wordpresssdk.validation.failed', $error->errorCode());
                }
            } finally {
                foreach (array_reverse($ids) as $id) {
                    $site->{$resource}()->delete($id, force: true);
                }
            }
        }
    }

    private function assertTemplate(TestWordPress $fixture, string $resource, int $id, string $expected): void
    {
        $stored = IndependentVerifier::readResource(
            $fixture->url,
            $fixture->user,
            $fixture->password,
            $resource,
            $id,
        );
        self::assertSame($expected, $stored['template'] ?? null, $resource . ' ' . $id);
        $link = $stored['link'] ?? null;
        self::assertIsString($link);
        $html = IndependentVerifier::readPublicHtml($fixture->url, $link);
        if ($expected === self::TEMPLATE) {
            self::assertStringContainsString('data-sdk-template="fixture"', $html);
        } else {
            self::assertStringNotContainsString('data-sdk-template="fixture"', $html);
        }
    }
}
