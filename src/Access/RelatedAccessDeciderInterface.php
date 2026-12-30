<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Access;

/**
 * A decider that takes the related subjects of a question into account, and says which ones.
 *
 * Without this interface a decider never grants a question that has related subjects: an older decider would otherwise say
 * yes without having looked at them. {@see ChainAccessDecider}, and so {@see AccessGate}, checks it.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
interface RelatedAccessDeciderInterface extends AccessDeciderInterface
{
    /**
     * The names in {@see AccessRequest::$related} that this decider checks for the action of the request. Write them down
     * as constants; do not return the names of the request.
     *
     * Answer by the action only. The package always asks without a subject, for one question and for a page alike.
     *
     * When the request has a name that is not in the list, a yes of this decider counts as no.
     *
     * @return list<string>
     */
    public function knownRelatedNames(AccessRequest $request): array;
}
