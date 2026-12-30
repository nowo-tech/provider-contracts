<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Feature;

use Nowo\ProviderContracts\Internal\Syntax;

/**
 * Fixed answers, the same for every scope and person: for a host application whose features do not depend on a plan.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class FixedFeatureGate implements FeatureGateInterface
{
    /** @var array<string, bool> */
    private array $features;

    /**
     * @param array<string, bool> $features feature name => on or off; a feature that is not here is not known
     */
    public function __construct(array $features = [])
    {
        $this->features = Syntax::detached($features);
    }

    public function decideFeature(FeatureRequest $request): ?bool
    {
        return $this->features[$request->feature] ?? null;
    }
}
