<?php

declare(strict_types=1);

namespace DimePayments\Sdk\DataObjects;

use DimePayments\Sdk\Support\Arr;

/**
 * A fund (item) or campaign a {@see Transaction} is credited to.
 *
 * A deleted fund or campaign keeps its name.
 */
final class Designation
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?string $name,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: Arr::int($data, 'id'),
            name: Arr::string($data, 'name'),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromKey(array $data, string $key): ?self
    {
        return is_array($data[$key] ?? null) ? self::fromArray($data[$key]) : null;
    }
}
