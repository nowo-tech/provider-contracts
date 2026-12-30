<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Scope;

use Nowo\ProviderContracts\Internal\TypedReference;

/**
 * Where something belongs: a type the host application defines ("personal", "organization", "project", …) and an id.
 *
 * A tenant is a ScopeRef too (docs/DESIGN.md says why). The whole installation is not a scope: the ports take null for
 * it. A level that has only one member can use its type as id, for example ScopeRef('platform', 'platform').
 *
 * A bundle stores {@see key()}, or both fields. A bundle whose column holds only the id must accept one type only, see
 * {@see idIfType()}. A bundle whose column is shorter than the key must refuse the scope, never cut it.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ScopeRef
{
    use TypedReference;
}
