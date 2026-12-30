<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts;

use Nowo\ProviderContracts\Actor\ActorRef;
use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Internal\RestoresChecked;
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
    use RestoresChecked;

    /** @var array<string, bool|float|int|string|null> untrusted */
    public array $parameters;

    /**
     * @param ActorRef|null $actor the signed-in person; null = nobody is signed in, which gives the least rights, also in
     *                             a background job
     * @param ScopeRef|null $current the scope of the page, already resolved on the server; null = none
     * @param array<string, bool|float|int|string|null> $parameters untrusted
     *
     * @throws InvalidProviderArgument when a parameter name is malformed or a value is not a scalar or null
     */
    public function __construct(
        public ?ActorRef $actor = null,
        public ?ScopeRef $current = null,
        array $parameters = [],
    ) {
        $parameters = Syntax::detached($parameters);
        Syntax::assertParameters($parameters);

        $this->parameters = $parameters;
    }

    /**
     * For parameters that come from a form, which can hold anything: null when a name is malformed or a value is a list.
     * Treat null as a refused choice.
     *
     * @param array<mixed> $parameters
     */
    public static function tryFrom(?ActorRef $actor, ?ScopeRef $current, array $parameters): ?self
    {
        try {
            /* @var array<string, bool|float|int|string|null> $parameters the constructor checks it */
            return new self($actor, $current, $parameters);
        } catch (InvalidProviderArgument) {
            return null;
        }
    }

    /**
     * An untrusted value, or null when it is absent.
     */
    public function parameter(string $name): bool|float|int|string|null
    {
        return $this->parameters[$name] ?? null;
    }
}
