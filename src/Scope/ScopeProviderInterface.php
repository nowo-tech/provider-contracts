<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Scope;

use Nowo\ProviderContracts\ProviderContext;

/**
 * Which scopes a person may choose for a purpose, and whether a choice is allowed.
 *
 * A purpose is a constant of the bundle that asks, such as "task_board.create_board". A provider that does not know the
 * purpose offers nothing and refuses every choice.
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
    public function availableScopes(ProviderContext $context, string $purpose): array;

    /**
     * Checks a choice on the server. `$requested` and every value in `$context->parameters` come from the browser: check
     * that the scope exists, that this person may use it for this purpose now, and that the parameters agree with it.
     *
     * Null: refused. "Unknown" and "not allowed" get the same answer, so ids cannot be probed. The bundle uses the
     * returned reference, never the requested one: the provider may answer with the canonical id.
     */
    public function resolveScope(ProviderContext $context, string $purpose, ScopeRef $requested): ?ScopeRef;
}
