<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Scope;

use function array_values;

/**
 * Several scope providers as one: the lists one after the other, without repeating a scope, and the decision of the first
 * provider that knows the type of a choice.
 *
 * A refusal ends the chain, also when a later provider would accept. Only null, "not mine", passes to the next one. An
 * exception goes through: the next provider is not asked.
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

    public function availableScopes(ScopeListRequest $request): array
    {
        $scopes = [];

        foreach ($this->providers as $provider) {
            foreach ($provider->availableScopes($request) as $scope) {
                $scopes[$scope->ref->key()] ??= $scope;
            }
        }

        return array_values($scopes);
    }

    public function resolveScope(ScopeChoiceRequest $request): ?ScopeDecision
    {
        foreach ($this->providers as $provider) {
            $decision = $provider->resolveScope($request);

            if ($decision instanceof ScopeDecision) {
                return $decision;
            }
        }

        return null;
    }
}
