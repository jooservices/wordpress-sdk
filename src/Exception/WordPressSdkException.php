<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Exception;

use JOOservices\Exceptions\Base\AbstractContextAwareException;
use JOOservices\Exceptions\Support\ErrorCode;
use JOOservices\Exceptions\Support\ExceptionContext;
use Throwable;

final class WordPressSdkException extends AbstractContextAwareException
{
    public function __construct(
        string $message = '',
        int $code = 0,
        ?Throwable $previous = null,
        ?ExceptionContext $context = null,
        private readonly string $sdkCode = 'wordpresssdk.operation.failed',
    ) {
        ErrorCode::assertValid($sdkCode);
        parent::__construct($message, $code, $previous, $context);
    }

    public function errorCode(): string
    {
        return $this->sdkCode;
    }

    protected function copyWithContext(ExceptionContext $context): static
    {
        return new self($this->getMessage(), $this->getCode(), $this->getPrevious(), $context, $this->sdkCode);
    }
}
