<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Security;

/** Supplies the Authorization value at request time; implementations must never log or persist secrets. */
interface CredentialProvider
{
    public function authorizationHeader(): string;
}
