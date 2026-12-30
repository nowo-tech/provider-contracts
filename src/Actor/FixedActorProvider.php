<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Actor;

/**
 * Always the same actor: a console command that runs as one person, or a test. Without an argument, nobody.
 *
 * Never register it for web requests.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class FixedActorProvider implements ActorProviderInterface
{
    public function __construct(private ?ActorRef $actor = null)
    {
    }

    public function actingActor(ActorRequest $request): ?ActorRef
    {
        return $this->actor;
    }
}
