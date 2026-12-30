<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Actor;

/**
 * Who is acting now.
 *
 * Read it from the session or token on every call and keep nothing: the same object serves the next person in worker
 * mode.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
interface ActorProviderInterface
{
    /**
     * The signed-in person. Null: nobody, that is an anonymous visitor, a console command or a background job.
     *
     * An account that may not act now (disabled, deleted) must be null too. The bundles rely on it: an actor given here
     * is a person who may act.
     */
    public function actingActor(ActorRequest $request): ?ActorRef;
}
