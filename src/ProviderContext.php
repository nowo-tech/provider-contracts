<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts;

use Nowo\ProviderContracts\Actor\ActorRef;
use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Internal\Syntax;
use Nowo\ProviderContracts\Scope\ScopeRef;

/**
 * The situation a bundle asks from: who, where, and extra values the host application declared.
 *
 * `$actor` and `$current` are facts the server has checked. `$parameters` are not: they may come straight from a browser
 * (a form, a query string), so a provider checks each one that it reads.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ProviderContext
{
    /**
     * @param ActorRef|null $actor the signed-in person; null = nobody (anonymous visitor or background job)
     * @param ScopeRef|null $current the scope of the page, already resolved on the server; null = none
     * @param array<string, bool|float|int|string|null> $parameters untrusted
     *
     * @throws InvalidProviderArgument when a parameter name is malformed or a value is not a scalar or null
     */
    public function __construct(
        public ?ActorRef $actor = null,
        public ?ScopeRef $current = null,
        public array $parameters = [],
    ) {
        Syntax::assertParameters($parameters);
    }

    /**
     * An untrusted value, or null when it is absent.
     */
    public function parameter(string $name): bool|float|int|string|null
    {
        return $this->parameters[$name] ?? null;
    }
}
