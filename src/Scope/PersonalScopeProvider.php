<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Scope;

use Nowo\ProviderContracts\Actor\ActorRef;
use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Internal\Syntax;
use Nowo\ProviderContracts\ProviderContext;

/**
 * The default scope provider: one level, owned by the signed-in person, whose id is the person's id. An anonymous
 * visitor gets nothing, and nobody can choose another person's scope.
 *
 * It serves every purpose: whatever the bundle asks for, a person may choose their own scope. Write a provider of your own
 * when a purpose must not offer it.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class PersonalScopeProvider implements ScopeProviderInterface
{
    /**
     * @throws InvalidProviderArgument when the type is malformed
     */
    public function __construct(
        private string $label,
        private string $type = 'personal',
        private ?string $icon = null,
        private ?string $description = null,
    ) {
        Syntax::assertType($type, 'A scope type');
    }

    public function availableScopes(ScopeListRequest $request): array
    {
        $own = $this->ownScope($request->context);

        return $own instanceof ScopeRef ? [new Scope($own, $this->label, null, $this->icon, $this->description)] : [];
    }

    public function resolveScope(ScopeChoiceRequest $request): ?ScopeDecision
    {
        if ($request->requested->type !== $this->type) {
            return null;
        }

        $own = $this->ownScope($request->context);

        return $own instanceof ScopeRef && $own->equals($request->requested) ? ScopeDecision::accept($own) : ScopeDecision::refuse();
    }

    private function ownScope(ProviderContext $context): ?ScopeRef
    {
        return $context->actor instanceof ActorRef ? new ScopeRef($this->type, $context->actor->id) : null;
    }
}
