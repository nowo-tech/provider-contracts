<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Actor;

use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Internal\RestoresChecked;
use Nowo\ProviderContracts\Internal\Syntax;

/**
 * "Who is acting, for this bundle?".
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ActorRequest
{
    use RestoresChecked;

    /**
     * @param string $purpose who asks: a constant of the bundle, such as "task_board". Most host applications ignore it
     *
     * @throws InvalidProviderArgument when the purpose is malformed
     */
    public function __construct(public string $purpose)
    {
        Syntax::assertName($purpose, 'A purpose');
    }
}
