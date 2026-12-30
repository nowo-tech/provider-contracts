<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Scope;

/**
 * The tenant of the current call.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
interface TenantProviderInterface
{
    /**
     * Null: there is no tenant here. It does not mean "all tenants": the bundle answers "not found". Naming the tenant
     * gives no right; the bundle still asks for access.
     *
     * Read it on every call and keep nothing (worker mode).
     */
    public function tenantScopeFor(TenantRequest $request): ?ScopeRef;
}
