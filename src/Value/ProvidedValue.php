<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Value;

use LogicException;
use Nowo\ProviderContracts\Scope\ScopeRef;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * A value a provider knows, null included: ProvidedValue(null) is "known and empty", no ProvidedValue is "not known".
 *
 * Any value may be a secret, so none is shown: not by var_dump(), var_export(), print_r(), json_encode() or a stack
 * trace, nor by a serialiser that reads public getters. It cannot be serialised. Call {@see reveal()} where you use it, and do not log the result.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ProvidedValue
{
    /** Not named like a public method: a serialiser takes such a method for the getter of the property. */
    private SensitiveParameterValue $hidden;

    /**
     * @param ScopeRef|null $scope where the value was found: null = the whole installation. A bundle that must not use an
     *                             inherited value (another owner's API key) compares it with the scope it asked for.
     */
    public function __construct(
        #[SensitiveParameter]
        bool|float|int|string|null $value,
        public ?ScopeRef $scope = null,
    ) {
        $this->hidden = new SensitiveParameterValue($value);
    }

    /**
     * The value as the provider gave it. It is not validated: the bundle checks type and range.
     */
    public function reveal(): bool|float|int|string|null
    {
        /** @var bool|float|int|string|null $value */
        $value = $this->hidden->getValue();

        return $value;
    }

    /**
     * @return array<string, string|null>
     */
    public function __debugInfo(): array
    {
        return ['value' => '(hidden)', 'scope' => $this->scope?->key()];
    }

    /**
     * @throws LogicException always
     */
    public function __serialize(): never
    {
        throw new LogicException('A provided value cannot be serialised: it may be a secret.');
    }

    /**
     * @param array<mixed> $data
     *
     * @throws LogicException always
     */
    public function __unserialize(#[SensitiveParameter] array $data): never
    {
        throw new LogicException('A provided value cannot be unserialised.');
    }
}
