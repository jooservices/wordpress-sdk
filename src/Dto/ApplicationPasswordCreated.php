<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Context;
use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JsonException;
use SensitiveParameterValue;

/** One-time creation result. Explicitly reveal the generated secret when needed. */
final class ApplicationPasswordCreated extends Dto
{
    private readonly ?SensitiveParameterValue $password;

    private function __construct(
        public readonly ApplicationPasswordRecord $metadata,
        #[\SensitiveParameter] ?string $password,
    ) {
        $this->password = $password === null ? null : new SensitiveParameterValue($password);
    }

    public static function fromHttpResult(#[\SensitiveParameter] HttpResult $result): self
    {
        try {
            $data = json_decode($result->body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw self::invalid();
        }
        if (! is_array($data) || ($data !== [] && array_is_list($data))) {
            throw self::invalid();
        }
        return self::fromWordPress($data);
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(#[\SensitiveParameter] array $data): self
    {
        $password = null;
        if (array_key_exists('password', $data)) {
            if (! is_string($data['password']) || $data['password'] === '') {
                throw self::invalid();
            }
            $password = $data['password'];
        }
        unset($data['password']);
        return new self(ApplicationPasswordRecord::fromWordPress($data), $password);
    }

    public function revealPassword(): ?string
    {
        $value = $this->password?->getValue();
        return is_string($value) ? $value : null;
    }

    /** @return array{metadata: array<string, mixed>} */
    public function toArray(?Context $ctx = null): array
    {
        return ['metadata' => $this->metadata->toArray($ctx)];
    }

    /** @return array{metadata: array<string, mixed>, password: string} */
    public function __debugInfo(): array
    {
        return ['metadata' => $this->metadata->toArray(), 'password' => '[REDACTED]'];
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new WordPressSdkException(
            'Application Password creation results cannot be serialized.',
            sdkCode: 'wordpresssdk.request.invalid',
        );
    }

    /** @return array{metadata: array<string, mixed>, password: string} */
    protected function stateView(): array
    {
        return ['metadata' => $this->metadata->toArray(), 'password' => '[REDACTED]'];
    }

    /** @throws WordPressSdkException One-time results cannot be copied. */
    public function with(mixed ...$changes): static
    {
        throw new WordPressSdkException(
            'One-time Application Password results cannot be copied.',
            sdkCode: 'wordpresssdk.request.invalid',
        );
    }

    /** @throws WordPressSdkException One-time results cannot be copied. */
    public function __clone(): void
    {
        throw new WordPressSdkException(
            'One-time Application Password results cannot be copied.',
            sdkCode: 'wordpresssdk.request.invalid',
        );
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid Application Password creation data.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
