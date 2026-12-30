<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Actor;

use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Internal\RestoresChecked;
use Nowo\ProviderContracts\Internal\Syntax;

/**
 * A person of the host application, by the stable id the host chooses (a user id or a public id, not an e-mail address,
 * which can change).
 *
 * There is no "system" actor: a background job without a person has no actor, and the ports take null for it. A bundle
 * that writes a reserved word such as "system" in its own rows does so itself, and refuses an actor with that id.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ActorRef
{
    use RestoresChecked;

    /**
     * @throws InvalidProviderArgument when the id is malformed
     */
    public function __construct(public string $id)
    {
        Syntax::assertId($id, 'An actor id');
    }

    /**
     * For input that may be anything: null when it cannot be an actor id.
     */
    public static function tryFrom(string $id): ?self
    {
        return Syntax::isId($id) ? new self($id) : null;
    }

    /**
     * Byte for byte. Never compare references with "==": PHP then reads "1" and "01" as the same number.
     */
    public function equals(self $other): bool
    {
        return $this->id === $other->id;
    }
}
