<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Feature;

/**
 * Several gates as one: the first that knows the feature answers. An exception goes through.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ChainFeatureGate implements BatchFeatureGateInterface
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

    public function decideFeatures(BatchFeatureRequest $request): array
    {
        $answers = [];

        foreach ($this->gates as $gate) {
            $open = [];

            foreach ($request->features as $feature) {
                if (!isset($answers[$feature])) {
                    $open[] = $feature;
                }
            }

            if ($open === []) {
                break;
            }

            $question = new BatchFeatureRequest($open, $request->scope, $request->actor);
            $given    = $gate instanceof BatchFeatureGateInterface ? $gate->decideFeatures($question) : $this->oneByOne($gate, $question);

            foreach ($open as $feature) {
                $answer = $given[$feature] ?? null;

                // Something that is neither true nor null is a careless no, and as final as a real one.
                if ($answer !== null) {
                    $answers[$feature] = $answer === true;
                }
            }
        }

        return $answers;
    }

    /**
     * @return array<string, bool|null>
     */
    private function oneByOne(FeatureGateInterface $gate, BatchFeatureRequest $request): array
    {
        $answers = [];

        foreach ($request->single() as $one) {
            $answers[$one->feature] = $gate->decideFeature($one);
        }

        return $answers;
    }
}
