<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Scope;

use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Internal\RestoresChecked;
use Nowo\ProviderContracts\Internal\Syntax;
use Nowo\ProviderContracts\ProviderContext;

/**
 * "Which tenant is this call about, for this bundle?".
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class TenantRequest
{
    use RestoresChecked;

    /**
     * @param string $purpose who asks: "crm", "task_board", or a finer name. In one host application the tenant can be an
     *                        organization for one bundle and a project for another
     *
     * @throws InvalidProviderArgument when the purpose is malformed
     */
    public function __construct(
        public string $purpose,
        public ProviderContext $context = new ProviderContext(),
    ) {
        Syntax::assertName($purpose, 'A purpose');
    }
}
