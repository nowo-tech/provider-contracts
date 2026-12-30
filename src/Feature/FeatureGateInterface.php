<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Feature;

/**
 * Whether a feature is on.
 *
 * It is not an access check: "on" means the feature exists here, and the bundle still asks who may use it.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
interface FeatureGateInterface
{
    /**
     * True: on. False: off, for everybody, background jobs included. Null: this gate does not know the feature.
     *
     * With null the bundle applies the default it documents; for a feature that opens access or costs money, that
     * default is off. Write declare(strict_types=1) in the file: without it PHP turns a returned "off" into true. An exception goes through and is never read as on.
     */
    public function decideFeature(FeatureRequest $request): ?bool;
}
