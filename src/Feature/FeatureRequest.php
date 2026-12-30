<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Feature;

use Nowo\ProviderContracts\Actor\ActorRef;
use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Internal\RestoresChecked;
use Nowo\ProviderContracts\Internal\Syntax;
use Nowo\ProviderContracts\Scope\ScopeRef;

/**
 * "Is this feature on, here?" (a plan, a module, a switch of the host application).
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class FeatureRequest
{
    use RestoresChecked;

    /**
     * @param string $feature a constant of the bundle, such as "crm" or "task_board.client_api"
     * @param ScopeRef|null $scope null = the whole installation; it does not mean "in any scope of the actor"
     * @param ActorRef|null $actor null = no person is known, so the answer is for the scope alone: a public page, a
     *                             background job
     *
     * @throws InvalidProviderArgument when the feature name is malformed
     */
    public function __construct(
        public string $feature,
        public ?ScopeRef $scope = null,
        public ?ActorRef $actor = null,
    ) {
        Syntax::assertName($feature, 'A feature');
    }
}
