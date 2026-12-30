<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Scope;

use Nowo\ProviderContracts\Internal\RestoresChecked;

/**
 * The answer of a provider that knows the type of the scope: accepted, with the scope to use, or refused.
 *
 * Never write "if ($provider->resolveScope($request))": a refusal is an object too, and every object is true. A bundle asks
 * through {@see ScopeGate}.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ScopeDecision
{
    use RestoresChecked;

    /**
     * @param ScopeRef|null $scope the scope to use; null = refused
     */
    public function __construct(public ?ScopeRef $scope)
    {
    }

    /**
     * @param ScopeRef $scope the scope to store, which may be the canonical form of the requested one
     */
    public static function accept(ScopeRef $scope): self
    {
        return new self($scope);
    }

    /**
     * Not allowed, or there is no such scope: the same answer for both, so ids cannot be probed.
     */
    public static function refuse(): self
    {
        return new self(null);
    }
}
