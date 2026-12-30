<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Access;

/**
 * Answers access questions. The host application implements it; a bundle asks through {@see AccessGate}.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
interface AccessDeciderInterface
{
    /**
     * True: yes. False: no. Null: this decider does not know the action, so ask the next one. When nobody knows, the
     * answer is no.
     *
     * An exception is never a yes and never a null: it goes through, and the request fails.
     */
    public function decideAccess(AccessRequest $request): ?bool;
}
