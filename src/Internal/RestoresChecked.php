<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Internal;

use Error;
use Nowo\ProviderContracts\Exception\InvalidProviderArgument;

/**
 * unserialize() through the constructor, so a stored object passes the same checks as a new one.
 *
 * A field that a newer version added is missing in an older payload and gets the default of the constructor. A field this
 * version does not know is refused: it may be a restriction.
 *
 * @internal
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
trait RestoresChecked
{
    /**
     * @param array<mixed> $data
     *
     * @throws InvalidProviderArgument when a field is malformed, missing without a default, or not known
     */
    public function __unserialize(array $data): void
    {
        try {
            $this->__construct(...$data);
        } catch (Error) {
            throw InvalidProviderArgument::because('A stored object has a field that is missing, not known or of the wrong type.');
        }
    }
}
