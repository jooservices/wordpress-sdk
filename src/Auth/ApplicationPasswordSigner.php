<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Auth;

use InvalidArgumentException;
use JOOservices\Client\Contracts\RequestSignerInterface;
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use Psr\Http\Message\RequestInterface;
use Throwable;

final readonly class ApplicationPasswordSigner implements RequestSignerInterface
{
    public function __construct(private SiteConfig $config, private CredentialProvider $provider)
    {
    }

    public function sign(RequestInterface $request): RequestInterface
    {
        if (! $this->config->isSameOrigin((string) $request->getUri())) {
            throw new WordPressSdkException(
                'Authentication is limited to the configured site origin.',
                sdkCode: 'wordpresssdk.auth.origin',
            );
        }
        try {
            $credentials = $this->provider->credentials();
        } catch (Throwable) {
            throw new WordPressSdkException(
                'The credential provider failed.',
                sdkCode: 'wordpresssdk.auth.providerfailed',
            );
        }
        $username = $credentials['username'];
        $password = $credentials['password'];
        if ($username === '' || str_contains($username, ':') || $password === '') {
            throw new InvalidArgumentException('Application Password credentials are invalid.');
        }

        return $request->withHeader('Authorization', 'Basic ' . base64_encode($username . ':' . $password));
    }
}
