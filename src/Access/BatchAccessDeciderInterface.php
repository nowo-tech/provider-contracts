<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Access;

/**
 * A decider that answers for a whole list at once, with one query instead of one per row.
 *
 * It must give the same answers as {@see AccessDeciderInterface::decideAccess()} asked one by one.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
interface BatchAccessDeciderInterface extends AccessDeciderInterface
{
    /**
     * @return array<string, bool> by {@see SubjectRef::key()}. Put false for each refused subject; do not leave it out: a
     *                             missing key means "not known", and the next decider is asked. Anything else than true is a no
     */
    public function decideAccessToMany(BatchAccessRequest $request): array;
}
