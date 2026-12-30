<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Scope;

use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Internal\RestoresChecked;
use Nowo\ProviderContracts\Internal\Syntax;
use Nowo\ProviderContracts\ProviderContext;

/**
 * "May this person use this scope, for this purpose?".
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ScopeChoiceRequest
{
    use RestoresChecked;

    /**
     * @param string $purpose a constant of the bundle that asks, such as "task_board.create_board"
     * @param ScopeRef $requested untrusted: what the browser sent
     *
     * @throws InvalidProviderArgument when the purpose is malformed
     */
    public function __construct(
        public string $purpose,
        public ScopeRef $requested,
        public ProviderContext $context = new ProviderContext(),
    ) {
        Syntax::assertName($purpose, 'A purpose');
    }
}
