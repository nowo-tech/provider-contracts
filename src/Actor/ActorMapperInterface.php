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
 * It only says who somebody is. It gives no right, and it says nothing about whether the account may act.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
interface ActorMapperInterface
{
    /**
     * The reference of any person of the host application, active or not: an old task still shows who wrote it. A disabled
     * account is refused by {@see ActorProviderInterface::actingActor()} and by the access decider, not here.
     *
     * Null: the object is not a person of the host application.
     *
     * A host application with two kinds of users (staff 42 and customer 42) must make the ids different itself, for
     * example "staff:42": a reference has no type.
     */
    public function actorOf(ActorMappingRequest $request): ?ActorRef;
}
