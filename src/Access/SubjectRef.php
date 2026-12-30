<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Access;

use Nowo\ProviderContracts\Internal\TypedReference;

/**
 * The one thing an access question is about: a type the bundle defines ("board", "task", …) and its id.
 *
 * It looks like a scope but is another class on purpose, so the two cannot be swapped by mistake.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class SubjectRef
{
    use TypedReference;
}
