<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Scope;

use Nowo\ProviderContracts\ProviderContext;

use function array_values;

/**
 * Several scope providers as one: the lists one after the other, without repeating a scope, and the first provider that
 * accepts a choice.
 *
 * One provider's refusal does not stop another from accepting, so give each provider its own scope types. An exception
 * goes through: the next provider is not asked.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ChainScopeProvider implements ScopeProviderInterface
{
    /** @var array<ScopeProviderInterface> */
    private array $providers;

    public function __construct(ScopeProviderInterface ...$providers)
    {
        $this->providers = $providers;
    }

    public function availableScopes(ProviderContext $context, string $purpose): array
    {
        $scopes = [];

        foreach ($this->providers as $provider) {
            foreach ($provider->availableScopes($context, $purpose) as $scope) {
                $scopes[$scope->ref->key()] ??= $scope;
            }
        }

        return array_values($scopes);
    }

    public function resolveScope(ProviderContext $context, string $purpose, ScopeRef $requested): ?ScopeRef
    {
        foreach ($this->providers as $provider) {
            $resolved = $provider->resolveScope($context, $purpose, $requested);

            if ($resolved instanceof ScopeRef) {
                return $resolved;
            }
        }

        return null;
    }
}
