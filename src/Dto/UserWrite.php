<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Fields accepted by the stock WordPress user create and update endpoints. */
final readonly class UserWrite
{
    /**
     * @param list<string>|null $roles
     * @param array<string, mixed>|null $meta
     * @param array<string, mixed> $additional Registered extension fields only.
     */
    public function __construct(
        public ?string $username = null,
        public ?string $email = null,
        #[\SensitiveParameter] private ?string $password = null,
        public ?string $name = null,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $url = null,
        public ?string $description = null,
        public ?string $locale = null,
        public ?string $nickname = null,
        public ?string $slug = null,
        public ?array $roles = null,
        public ?array $meta = null,
        public array $additional = [],
    ) {
    }

    /** @return array<string, mixed> */
    public function toBody(): array
    {
        $body = [];
        foreach (
            [
            'username' => $this->username,
            'email' => $this->email,
            'password' => $this->password,
            'name' => $this->name,
            'first_name' => $this->firstName,
            'last_name' => $this->lastName,
            'url' => $this->url,
            'description' => $this->description,
            'locale' => $this->locale,
            'nickname' => $this->nickname,
            'slug' => $this->slug,
            'roles' => $this->roles,
            'meta' => $this->meta,
            ] as $field => $value
        ) {
            if ($value !== null) {
                $body[$field] = $value;
            }
        }
        if (
            array_intersect_key($this->additional, array_flip([
            'username', 'email', 'password', 'name', 'first_name', 'last_name', 'url',
            'description', 'locale', 'nickname', 'slug', 'roles', 'meta', 'id',
            ])) !== []
        ) {
            throw new WordPressSdkException(
                'Duplicate or reserved user field.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        return array_replace($body, $this->additional);
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['password' => '[REDACTED]'];
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new WordPressSdkException('User writes cannot be serialized.', sdkCode: 'wordpresssdk.request.invalid');
    }
}
