<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Feature;

/**
 * A gate that answers for many features at once, with one query instead of one per feature.
 *
 * It must give the same answers as {@see FeatureGateInterface::decideFeature()} asked one by one. A bundle asks through
 * {@see ChainFeatureGate}, which also works with a gate that does not implement this.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
interface BatchFeatureGateInterface extends FeatureGateInterface
{
    /**
     * @return array<string, bool> by feature name. Put false for each feature that is off; do not leave it out: a missing
     *                             name means "not known", and the next gate is asked. Anything else than true is off
     */
    public function decideFeatures(BatchFeatureRequest $request): array;
}
