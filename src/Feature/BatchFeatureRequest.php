<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Feature;

use Nowo\ProviderContracts\Actor\ActorRef;
use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Internal\RestoresChecked;
use Nowo\ProviderContracts\Internal\Syntax;
use Nowo\ProviderContracts\Scope\ScopeRef;

/**
 * Many features of one scope in one question, for a menu or a settings page.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class BatchFeatureRequest
{
    use RestoresChecked;

    /** @var list<string> */
    public array $features;

    /**
     * @param list<string> $features constants of the bundle, see {@see FeatureRequest::$feature}
     *
     * @throws InvalidProviderArgument when a feature name is malformed
     */
    public function __construct(
        array $features,
        public ?ScopeRef $scope = null,
        public ?ActorRef $actor = null,
    ) {
        $features = Syntax::detachedList($features);
        Syntax::assertStrings($features, 'The list of features');

        $this->features = $features;
        $this->single();
    }

    /**
     * The same as one question per feature.
     *
     * @return list<FeatureRequest>
     */
    public function single(): array
    {
        $requests = [];

        foreach ($this->features as $feature) {
            $requests[] = new FeatureRequest($feature, $this->scope, $this->actor);
        }

        return $requests;
    }
}
