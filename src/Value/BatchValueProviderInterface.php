<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Value;

/**
 * A provider that finds many settings at once, with one query instead of one per setting.
 *
 * It must give the same answers as {@see ValueProviderInterface::findValue()} asked one by one. A bundle asks through
 * {@see ChainValueProvider}, which also works with a provider that does not implement this.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
interface BatchValueProviderInterface extends ValueProviderInterface
{
    /**
     * @return array<string, ProvidedValue> by {@see ValueRequest::name()}; a missing name means "not known". Anything that is
     *                                      not a ProvidedValue is an error
     */
    public function findValues(BatchValueRequest $request): array;
}
