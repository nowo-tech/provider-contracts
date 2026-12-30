<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Exception;

use InvalidArgumentException;

/**
 * A reference, a name or a parameter is malformed.
 *
 * The message says which rule failed and never repeats the value: the value may come from a browser, and the message
 * may end in a log or on a page.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final class InvalidProviderArgument extends InvalidArgumentException implements ProviderContractsException
{
    /**
     * @internal thrown by the value objects of this package
     */
    public static function because(string $rule): self
    {
        return new self($rule);
    }
}
