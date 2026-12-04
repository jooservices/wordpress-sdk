<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Auth;

interface CredentialProvider
{
    /** @return array{username: string, password: string} */
    public function credentials(): array;
}
