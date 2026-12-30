<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Value;

use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Internal\RestoresChecked;
use Nowo\ProviderContracts\Internal\Syntax;
use Nowo\ProviderContracts\Scope\ScopeRef;

/**
 * Many settings of one bundle and one scope in one question, for a settings page.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class BatchValueRequest
{
    use RestoresChecked;

    /** @var list<string> */
    public array $keys;

    /**
     * @param string $namespace the bundle, see {@see ValueRequest::$namespace}
     * @param list<string> $keys the settings, see {@see ValueRequest::$key}
     *
     * @throws InvalidProviderArgument when the namespace or a key is malformed
     */
    public function __construct(
        public string $namespace,
        array $keys,
        public ?ScopeRef $scope = null,
    ) {
        $keys = Syntax::detachedList($keys);
        Syntax::assertStrings($keys, 'The list of keys');

        $this->keys = $keys;
        $this->single();
    }

    /**
     * The same as one question per setting.
     *
     * @return list<ValueRequest>
     */
    public function single(): array
    {
        $requests = [];

        foreach ($this->keys as $key) {
            $requests[] = new ValueRequest($this->namespace, $key, $this->scope);
        }

        return $requests;
    }
}
