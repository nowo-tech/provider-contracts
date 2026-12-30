<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Scope;

/**
 * For a host application with one tenant: the same scope for every purpose, "tenant:default" unless you give another.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class SingleTenantProvider implements TenantProviderInterface
{
    public function __construct(private ScopeRef $tenant = new ScopeRef('tenant', 'default'))
    {
    }

    public function tenantScopeFor(TenantRequest $request): ScopeRef
    {
        return $this->tenant;
    }
}
