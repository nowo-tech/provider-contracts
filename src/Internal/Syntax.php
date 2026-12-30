<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Internal;

use Nowo\ProviderContracts\Exception\InvalidProviderArgument;

use function array_values;
use function is_scalar;
use function is_string;
use function preg_match;
use function strlen;

/**
 * The only place that says which ids, types and names are well formed.
 *
 * Nothing is trimmed, folded or cut: a value is accepted as it is or refused. Lengths in bytes are checked before any
 * pattern runs, so a very long input costs nothing.
 *
 * @internal
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final class Syntax
{
    /** Longest id, in characters. */
    public const MAX_ID_LENGTH = 191;

    /** The same limit in bytes: four bytes per character at most. */
    private const MAX_ID_BYTES = 764;

    private const TYPE_PATTERN = '/\A[a-z][a-z0-9_]{0,31}\z/D';

    private const NAMESPACE_PATTERN = '/\A[a-z][a-z0-9_]{0,63}\z/D';

    private const PATH_PATTERN = '/\A[a-z0-9_]+(?:\.[a-z0-9_]+)*\z/D';

    private const MAX_PATH_BYTES = 128;

    private const PARAMETER_PATTERN = '/\A[A-Za-z_][A-Za-z0-9_.-]{0,63}\z/D';

    /**
     * What a reader cannot see or tell apart: control, format, surrogate, private-use and unassigned characters, every
     * space and separator except the plain space, the rest of Unicode's Default_Ignorable_Code_Point, and the blank
     * Braille pattern.
     */
    private const FORBIDDEN_PATTERN = '/[\p{C}\x{034F}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{180B}-\x{180F}\x{2800}\x{3164}\x{FE00}-\x{FE0F}\x{FFA0}\x{E0100}-\x{E01EF}]|(?! )\p{Z}/u';

    public static function isId(string $id): bool
    {
        return $id !== ''
            && strlen($id) <= self::MAX_ID_BYTES
            && preg_match('/\A.{1,' . self::MAX_ID_LENGTH . '}\z/us', $id) === 1
            && preg_match(self::FORBIDDEN_PATTERN, $id) === 0
            && $id[0] !== ' '
            && $id[-1] !== ' ';
    }

    public static function isType(string $type): bool
    {
        return preg_match(self::TYPE_PATTERN, $type) === 1;
    }

    /**
     * @throws InvalidProviderArgument
     */
    public static function assertId(string $id, string $what): void
    {
        if (!self::isId($id)) {
            throw InvalidProviderArgument::because($what . ' must be 1 to 191 characters of valid UTF-8, without invisible characters, without spaces other than the plain one, and without a space at either end.');
        }
    }

    /**
     * @throws InvalidProviderArgument
     */
    public static function assertType(string $type, string $what): void
    {
        if (!self::isType($type)) {
            throw InvalidProviderArgument::because($what . ' must start with a lowercase letter and have at most 32 lowercase letters, digits or underscores.');
        }
    }

    /**
     * A namespace: the first part of an action, a feature or a setting.
     *
     * @throws InvalidProviderArgument
     */
    public static function assertNamespace(string $namespace, string $what): void
    {
        if (preg_match(self::NAMESPACE_PATTERN, $namespace) !== 1) {
            throw InvalidProviderArgument::because($what . ' must start with a lowercase letter and have at most 64 lowercase letters, digits or underscores.');
        }
    }

    /**
     * What follows the namespace: lowercase segments joined by dots.
     *
     * @throws InvalidProviderArgument
     */
    public static function assertPath(string $path, string $what): void
    {
        if (strlen($path) > self::MAX_PATH_BYTES || preg_match(self::PATH_PATTERN, $path) !== 1) {
            throw InvalidProviderArgument::because($what . ' must be at most 128 characters: lowercase letters, digits and underscores, in segments joined by single dots.');
        }
    }

    /**
     * A name such as "task_board.board.create".
     *
     * @throws InvalidProviderArgument
     */
    public static function assertName(string $name, string $what): void
    {
        self::assertPath($name, $what);

        if (preg_match('/\A[a-z]/', $name) !== 1) {
            throw InvalidProviderArgument::because($what . ' must start with a lowercase letter.');
        }
    }

    /**
     * A copy whose elements are values. An array can hold PHP references, and then its owner, or a second reference in a
     * stored payload, could change an element after it was checked.
     *
     * @template TKey of array-key
     * @template TValue
     *
     * @param array<TKey, TValue> $items
     *
     * @return array<TKey, TValue>
     */
    public static function detached(array $items): array
    {
        $copy = [];

        foreach ($items as $key => $item) {
            $copy[$key] = $item;
        }

        return $copy;
    }

    /**
     * The same as a list, whatever the keys were.
     *
     * @template TValue
     *
     * @param array<TValue> $items
     *
     * @return list<TValue>
     */
    public static function detachedList(array $items): array
    {
        return array_values(self::detached($items));
    }

    /**
     * @param array<mixed> $items
     *
     * @throws InvalidProviderArgument
     */
    public static function assertStrings(array $items, string $what): void
    {
        foreach ($items as $item) {
            if (!is_string($item)) {
                throw InvalidProviderArgument::because($what . ' holds something else than it should.');
            }
        }
    }

    /**
     * @param array<mixed> $items
     * @param class-string $class
     *
     * @throws InvalidProviderArgument
     */
    public static function assertInstances(array $items, string $class, string $what): void
    {
        foreach ($items as $item) {
            if (!$item instanceof $class) {
                throw InvalidProviderArgument::because($what . ' holds something else than it should.');
            }
        }
    }

    /**
     * @param array<mixed> $parameters what a form really sent
     *
     * @throws InvalidProviderArgument
     */
    public static function assertParameters(array $parameters): void
    {
        foreach ($parameters as $name => $value) {
            if (preg_match(self::PARAMETER_PATTERN, (string) $name) !== 1) {
                throw InvalidProviderArgument::because('A parameter name must start with a letter or an underscore and have at most 64 letters, digits, underscores, dots or hyphens.');
            }

            if ($value !== null && !is_scalar($value)) {
                throw InvalidProviderArgument::because('A parameter value must be a string, a number, a boolean or null.');
            }
        }
    }
}
