<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Access;

/**
 * Says no to everything. It is the safe default while the host application has not chosen a decider. At the end of a
 * chain it changes nothing for {@see AccessGate}, which already denies when nobody answers.
 *
 * There is no "allow all" class on purpose.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class DenyAllAccessDecider implements AccessDeciderInterface
{
    public function decideAccess(AccessRequest $request): bool
    {
        return false;
    }
}
