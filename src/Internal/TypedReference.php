<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Internal;

use Nowo\ProviderContracts\Exception\InvalidProviderArgument;

use function explode;
use function str_contains;

/**
 * What a scope and a subject have in common: a type, an id, and one key that no other pair can produce.
 *
 * A type never contains ":", so the first ":" of a key always ends the type, whatever the id contains.
 *
 * @internal
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
trait TypedReference
{
    use RestoresChecked;

    /**
     * @throws InvalidProviderArgument when the type or the id is malformed
     */
    public function __construct(
        public readonly string $type,
        public readonly string $id,
    ) {
        Syntax::assertType($type, 'A reference type');
        Syntax::assertId($id, 'A reference id');
    }

    /**
     * Reads a key made by {@see key()}.
     *
     * @throws InvalidProviderArgument when it is not such a key
     */
    public static function fromKey(string $key): self
    {
        return self::tryFromKey($key) ?? throw InvalidProviderArgument::because('A reference key must be a type and an id joined by ":".');
    }

    /**
     * The same for input that may be anything, such as a form value: null when it is not a key.
     */
    public static function tryFromKey(string $key): ?self
    {
        if (!str_contains($key, ':')) {
            return null;
        }

        [$type, $id] = explode(':', $key, 2);

        return Syntax::isType($type) && Syntax::isId($id) ? new self($type, $id) : null;
    }

    /**
     * "type:id". Two references have the same key only when they are equal. It is never a numeric string, so it is a
     * safe array key.
     */
    public function key(): string
    {
        return $this->type . ':' . $this->id;
    }

    /**
     * Byte for byte. Never compare references with "==": PHP then reads "1" and "01" as the same number.
     */
    public function equals(self $other): bool
    {
        return $this->type === $other->type && $this->id === $other->id;
    }

    /**
     * The id when the reference has this type, else null. Use it before you store an id without its type:
     * "organization:42" and "project:42" have the same id.
     */
    public function idIfType(string $type): ?string
    {
        return $this->type === $type ? $this->id : null;
    }
}
