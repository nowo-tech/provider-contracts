<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Value;

/**
 * Several providers as one: the first that knows the setting answers, also when its value is null. An exception goes
 * through, so a failed provider is never skipped in silence.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ChainValueProvider implements ValueProviderInterface
{
    /** @var array<ValueProviderInterface> */
    private array $providers;

    public function __construct(ValueProviderInterface ...$providers)
    {
        $this->providers = $providers;
    }

    public function findValue(ValueRequest $request): ?ProvidedValue
    {
        foreach ($this->providers as $provider) {
            $value = $provider->findValue($request);

            if ($value instanceof ProvidedValue) {
                return $value;
            }
        }

        return null;
    }
}
