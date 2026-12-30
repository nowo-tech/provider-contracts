<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Scope;

/**
 * What a bundle calls for a choice of scope: it turns the decision of a provider into the scope to store, or null.
 *
 * Null is always "refused": the provider refused, or nobody knows the type or the purpose. Exceptions go through.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ScopeGate
{
    private ChainScopeProvider $provider;

    public function __construct(ScopeProviderInterface ...$providers)
    {
        $this->provider = new ChainScopeProvider(...$providers);
    }

    /**
     * The scope to store, never the requested one: the provider may answer with the canonical id.
     */
    public function chosenScope(ScopeChoiceRequest $request): ?ScopeRef
    {
        return $this->provider->resolveScope($request)?->scope;
    }
}
