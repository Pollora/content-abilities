<?php

declare(strict_types=1);

namespace Pollora\ContentAbilities\Adapter\Out\WordPress\Changes;

use Closure;
use Pollora\Abilities\Domain\Model\Input;
use Pollora\Abilities\Domain\Model\Preview;

/**
 * Builds the entries a preview answers with, and the Preview itself.
 */
final class Plan
{
    private function __construct() {}

    /**
     * @param  Closure(Input): mixed  $changes  A list of changes, or a `WP_Error`.
     * @return Preview|null Null when an older `pollora/abilities` is in charge, such as
     *                      the copy of a Pollora project: a plugin bundling this
     *                      package must not take the site down for it.
     */
    public static function preview(Closure $changes): ?Preview
    {
        if (! class_exists(Preview::class)) {
            return null;
        }

        return new Preview(
            changes: $changes,
            state: ObjectState::read(...),
            createdId: static fn (mixed $result): ?string => is_array($result) && is_scalar($result['id'] ?? null)
                ? (string) $result['id']
                : null,
            restore: ObjectState::restore(...),
        );
    }

    /**
     * A change to an object that exists, limited to the fields of `$after`.
     *
     * @param  array<string, mixed>  $after
     * @return array{type: string, id: string, before: ?array<string, mixed>, after: array<string, mixed>, reversible: bool}
     */
    public static function update(string $type, int|string $id, array $after, bool $reversible = true): array
    {
        return [
            'type' => $type,
            'id' => (string) $id,
            'before' => ObjectState::read($type, (string) $id, array_keys($after)),
            'after' => $after,
            'reversible' => $reversible,
        ];
    }

    /**
     * An object the call creates. `$id` is given only when it is known beforehand.
     *
     * @param  array<string, mixed>  $after  Every field to record once it exists.
     * @return array{type: string, id: ?string, before: null, after: array<string, mixed>, reversible: bool}
     */
    public static function creation(string $type, array $after, ?string $id = null): array
    {
        return ['type' => $type, 'id' => $id, 'before' => null, 'after' => $after, 'reversible' => true];
    }

    /**
     * An object the call removes for good: what is kept of it is for a person to read.
     *
     * @param  list<string>  $fields
     * @return array{type: string, id: string, before: ?array<string, mixed>, after: null, reversible: bool}
     */
    public static function removal(string $type, int|string $id, array $fields): array
    {
        return [
            'type' => $type,
            'id' => (string) $id,
            'before' => ObjectState::read($type, (string) $id, $fields),
            'after' => null,
            'reversible' => false,
        ];
    }
}
