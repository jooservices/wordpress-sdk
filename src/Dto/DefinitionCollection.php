<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;

/** A slug-keyed, non-paginated WordPress definition collection.
 *  @template T of Dto
 */
final class DefinitionCollection extends Dto
{
    /** @param array<string, T> $items */
    private function __construct(public readonly array $items)
    {
    }

    /** @template R of Dto
     *  @param callable(array<array-key, mixed>, string): R $parse
     *  @return self<R>
     */
    public static function fromResponse(ApiResponse $response, callable $parse): self
    {
        $data = $response->data;
        if (! is_array($data) || ($data !== [] && array_is_list($data))) {
            throw DefinitionFields::invalid();
        }
        $items = [];
        foreach ($data as $slug => $record) {
            if (! is_string($slug) || $slug === '' || ! is_array($record)) {
                throw DefinitionFields::invalid();
            }
            $items[$slug] = $parse($record, $slug);
        }
        return new self($items);
    }
}
