<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Value;

use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Internal\RestoresChecked;
use Nowo\ProviderContracts\Internal\Syntax;
use Nowo\ProviderContracts\Scope\ScopeRef;

/**
 * "What is the value of this setting, here?".
 *
 * The namespace and the key follow the rules of nowo-tech/runtime-setting-contract, so every request can be turned into
 * one of its setting ids. "env" is refused as namespace, because that package reserves it.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ValueRequest
{
    use RestoresChecked;

    /**
     * @param string $namespace the bundle, e.g. "task_board"
     * @param string $key the setting, e.g. "attachments.max_size"
     * @param ScopeRef|null $scope null = the whole installation. Never use it for "I could not find the scope": the
     *                             answer would be the value of the installation, perhaps its secret
     *
     * @throws InvalidProviderArgument when the namespace or the key is malformed
     */
    public function __construct(
        public string $namespace,
        public string $key,
        public ?ScopeRef $scope = null,
    ) {
        Syntax::assertNamespace($namespace, 'A setting namespace');
        Syntax::assertPath($key, 'A setting key');

        if ($namespace === 'env') {
            throw InvalidProviderArgument::because('The setting namespace "env" is reserved.');
        }
    }

    /**
     * "namespace.key". A namespace has no dot, so two different settings never have the same name. The scope is not in it.
     */
    public function name(): string
    {
        return $this->namespace . '.' . $this->key;
    }
}
