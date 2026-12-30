<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Feature;

/**
 * Several gates as one: the first that knows the feature answers. An exception goes through.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ChainFeatureGate implements FeatureGateInterface
{
    /** @var array<FeatureGateInterface> */
    private array $gates;

    public function __construct(FeatureGateInterface ...$gates)
    {
        $this->gates = $gates;
    }

    public function decideFeature(FeatureRequest $request): ?bool
    {
        foreach ($this->gates as $gate) {
            $answer = $gate->decideFeature($request);

            if ($answer !== null) {
                return $answer;
            }
        }

        return null;
    }
}
