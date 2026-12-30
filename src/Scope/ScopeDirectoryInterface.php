<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Scope;

/**
 * Names and icons of scopes that are already stored, for lists and headings.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
interface ScopeDirectoryInterface
{
    /**
     * One call per page, so one query and not one per row. Leave out a scope that does not exist or that
     * `$request->context->actor` may not see by name: the page then shows it without a name. The answer gives no right.
     *
     * @return list<Scope> in any order; the bundle matches them with {@see ScopeRef::equals()}
     */
    public function describeScopes(ScopeNamesRequest $request): array;
}
