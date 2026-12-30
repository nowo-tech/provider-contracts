<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Scope;

/**
 * Which scopes a person may choose for a purpose, and whether a choice is allowed.
 *
 * A provider that does not know the purpose offers nothing and answers null.
 *
 * The list is a menu and gives no right. {@see resolveScope()} is the check, and it runs again on every submit.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
interface ScopeProviderInterface
{
    /**
     * The scopes to offer, in the order to show them. It may run on every page view, so it must be cheap. When there are
     * too many, offer the useful ones: resolveScope() may accept a scope that is not in the list.
     *
     * @return list<Scope>
     */
    public function availableScopes(ScopeListRequest $request): array;

    /**
     * Checks a choice on the server. `$request->requested` and every value in `$request->context->parameters` come from the
     * browser: check that the scope exists, that this person may use it for this purpose now, and that the parameters agree with it.
     *
     * A decision is final. {@see ScopeDecision::refuse()} is the answer for "not allowed" and for "there is no such scope"
     * of a type this provider knows, so ids cannot be probed. The bundle uses the scope of the decision, never the
     * requested one: the provider may answer with the canonical id.
     *
     * Warning for callers: a refusal is an object, so it is true in a condition. Ask through {@see ScopeGate}.
     *
     * Null: not mine, that is, a type or a purpose this provider does not know. Only then a chain asks the next one. When
     * nobody decides, the choice is refused.
     */
    public function resolveScope(ScopeChoiceRequest $request): ?ScopeDecision;
}
