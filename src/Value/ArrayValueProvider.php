<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Value;

use SensitiveParameter;

/**
 * Installation-wide values from an array: the configuration of a bundle, which already covers environment variables, or
 * a test. It answers for any scope, and says that the value belongs to the installation.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ArrayValueProvider implements ValueProviderInterface
{
    /** @var array<string, ProvidedValue> */
    private array $values;

    /**
     * @param array<string, bool|float|int|string|null> $values {@see ValueRequest::name()} => value
     */
    public function __construct(#[SensitiveParameter] array $values)
    {
        $provided = [];

        // Not array_map(): it would be a frame of its own in a stack trace, with the plain values as argument.
        foreach ($values as $name => $value) {
            $provided[$name] = new ProvidedValue($value);
        }

        $this->values = $provided;
    }

    public function findValue(ValueRequest $request): ?ProvidedValue
    {
        return $this->values[$request->name()] ?? null;
    }
}
