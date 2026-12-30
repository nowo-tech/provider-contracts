<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Value;

/**
 * Configuration values by name, wherever the host application keeps them: a table of its own, a file, environment
 * variables.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
interface ValueProviderInterface
{
    /**
     * The value that applies to the scope of the request: the scope's own value, else the installation's. Say in the
     * answer where it was found; no other scope is a valid answer.
     *
     * Null: this provider does not know the setting; ask the next one. ProvidedValue(null): the setting is known, and
     * its value is null; do not ask further.
     *
     * An exception means "cannot read now". It goes through, so an unreadable database is never taken for "not set". Do
     * not put a value in its message.
     */
    public function findValue(ValueRequest $request): ?ProvidedValue;
}
