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
     * @return array<string, bool> by {@see SubjectRef::key()}; a missing key means "not known", as null does
     */
    public function decideAccessToMany(BatchAccessRequest $request): array;
}
