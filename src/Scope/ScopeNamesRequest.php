<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Scope;

use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Internal\RestoresChecked;
use Nowo\ProviderContracts\Internal\Syntax;
use Nowo\ProviderContracts\ProviderContext;

/**
 * "What are these scopes called, for this person?".
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ScopeNamesRequest
{
    use RestoresChecked;

    /** @var list<ScopeRef> */
    public array $scopes;

    /**
     * @param list<ScopeRef> $scopes all the scopes of the page
     *
     * @throws InvalidProviderArgument when the list holds something else
     */
    public function __construct(
        array $scopes,
        public ProviderContext $context = new ProviderContext(),
    ) {
        $scopes = Syntax::detachedList($scopes);
        Syntax::assertInstances($scopes, ScopeRef::class, 'The list of scopes');

        $this->scopes = $scopes;
    }
}
