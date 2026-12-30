<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Actor;

/**
 * The reference of a user object of the host application.
 *
 * Many bundles receive the host's own user object. Without this port each of them would work out the id by itself, and
 * two of them could choose different ids for one person. It must agree with {@see ActorProviderInterface}: the object
 * of the signed-in person gives the same reference.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
interface ActorMapperInterface
{
    /**
     * Null: the object is not a person of the host application, or the account may not act.
     */
    public function actorOf(object $user): ?ActorRef;
}
