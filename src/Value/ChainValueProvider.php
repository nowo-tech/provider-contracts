<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Value;

use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Scope\ScopeRef;
use SensitiveParameter;

/**
 * Several providers as one: the first that knows the setting answers, also when its value is null or belongs to the whole
 * installation. So an installation value of an early provider hides a scope's own value in a later one: put the providers
 * that know scopes first.
 *
 * An exception goes through, so a failed provider is never skipped in silence. A value of another scope than the one asked
 * for is an error, not an answer.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ChainValueProvider implements BatchValueProviderInterface
{
    /** @var array<ValueProviderInterface> */
    private array $providers;

    public function __construct(ValueProviderInterface ...$providers)
    {
        $this->providers = $providers;
    }

    /**
     * @throws InvalidProviderArgument when a provider answers with the value of another scope
     */
    public function findValue(ValueRequest $request): ?ProvidedValue
    {
        foreach ($this->providers as $provider) {
            $value = $provider->findValue($request);

            if ($value instanceof ProvidedValue) {
                return $this->checked($value, $request->scope);
            }
        }

        return null;
    }

    /**
     * @throws InvalidProviderArgument when a provider answers with the value of another scope
     */
    public function findValues(BatchValueRequest $request): array
    {
        $values = [];

        foreach ($this->providers as $provider) {
            $open = [];

            foreach ($request->single() as $one) {
                if (!isset($values[$one->name()])) {
                    $open[$one->name()] = $one;
                }
            }

            if ($open === []) {
                break;
            }

            $given = [];

            if ($provider instanceof BatchValueProviderInterface) {
                $keys = [];

                foreach ($open as $one) {
                    $keys[] = $one->key;
                }

                $given = $provider->findValues(new BatchValueRequest($request->namespace, $keys, $request->scope));
            }

            foreach ($open as $name => $one) {
                $value = $provider instanceof BatchValueProviderInterface ? $given[$name] ?? null : $provider->findValue($one);

                if ($value !== null) {
                    $values[$name] = $this->checked($value, $request->scope);
                }
            }
        }

        return $values;
    }

    private function checked(#[SensitiveParameter] mixed $value, ?ScopeRef $asked): ProvidedValue
    {
        if (!$value instanceof ProvidedValue) {
            throw InvalidProviderArgument::because('A value provider answered with something that is not a ProvidedValue.');
        }

        if ($value->scope instanceof ScopeRef && (!$asked instanceof ScopeRef || !$value->scope->equals($asked))) {
            throw InvalidProviderArgument::because('A value provider answered with the value of another scope.');
        }

        return $value;
    }
}
