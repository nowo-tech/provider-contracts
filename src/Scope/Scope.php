<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Scope;

use Nowo\ProviderContracts\Internal\RestoresChecked;

/**
 * A scope with what a page shows for it. All texts are already translated, and the page must escape them.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class Scope
{
    use RestoresChecked;

    /**
     * @param string $label the name of this scope, e.g. of the organization
     * @param string|null $group the name of its level, e.g. "Organization"; a page can group a long list by it
     * @param string|null $icon an icon name the pages of the host application understand
     * @param string|null $description one line of help
     */
    public function __construct(
        public ScopeRef $ref,
        public string $label,
        public ?string $group = null,
        public ?string $icon = null,
        public ?string $description = null,
    ) {
    }
}
