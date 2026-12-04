<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Auth;

use InvalidArgumentException;

final readonly class StaticApplicationPassword implements CredentialProvider
{
    public function __construct(private string $username, private string $password)
    {
        if ($username === '' || str_contains($username, ':') || $password === '') {
            throw new InvalidArgumentException('Application Password credentials are invalid.');
        }
    }

    public function credentials(): array
    {
        return ['username' => $this->username, 'password' => $this->password];
    }
}
