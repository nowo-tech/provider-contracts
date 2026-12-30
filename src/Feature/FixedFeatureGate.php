<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Feature;

/**
 * Fixed answers, the same for every scope and person: for a host application whose features do not depend on a plan.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class FixedFeatureGate implements FeatureGateInterface
{
    /**
     * @param array<string, bool> $features feature name => on or off; a feature that is not here is not known
     */
    public function __construct(private array $features = [])
    {
    }

    public function decideFeature(FeatureRequest $request): ?bool
    {
        return $this->features[$request->feature] ?? null;
    }
}
