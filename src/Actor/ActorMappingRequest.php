<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Actor;

use LogicException;

/**
 * "Who is this user object?".
 *
 * It holds an object of the host application, so it cannot be serialised.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ActorMappingRequest
{
    /**
     * @param object $user the host's own user object: of the signed-in person or of anybody else
     */
    public function __construct(public object $user)
    {
    }

    /**
     * @throws LogicException always
     */
    public function __serialize(): never
    {
        throw new LogicException('A user object is not stored: store the id of the actor.');
    }
}
