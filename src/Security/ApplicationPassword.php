<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Security;

use InvalidArgumentException;
use JsonSerializable;
use LogicException;
use SensitiveParameter;
use stdClass;

final readonly class ApplicationPassword implements CredentialProvider, JsonSerializable
{
    public function __construct(private string $username, #[SensitiveParameter] private string $password)
    {
        if (
            $username === '' || $password === '' || str_contains($username, ':')
            || preg_match('/[\x00-\x1F\x7F]/', $username . $password) === 1
        ) {
            throw new InvalidArgumentException('Invalid application password credentials.');
        }
    }

    public function authorizationHeader(): string
    {
        return 'Basic ' . base64_encode($this->username . ':' . $this->password);
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['credentials' => '[REDACTED]'];
    }

    public function jsonSerialize(): stdClass
    {
        return new stdClass();
    }

    /** @return never */
    public function __serialize(): array
    {
        throw new LogicException('Credentials cannot be serialized.');
    }
}
