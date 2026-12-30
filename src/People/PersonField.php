<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\People;

/**
 * What a bundle can ask about people. A directory ignores a field it does not know: later versions may add some.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
enum PersonField: string
{
    case Name = 'name';

    case Avatar = 'avatar';

    case Teams = 'teams';

    case Email = 'email';
}
