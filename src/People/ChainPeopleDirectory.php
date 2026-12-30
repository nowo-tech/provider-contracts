<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\People;

/**
 * Several directories as one: each is asked only for the people the ones before it did not describe. Fields of one person
 * are never mixed from two directories. A Person without fields is an answer too, and hides somebody from the rest of the
 * chain. An exception goes through.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ChainPeopleDirectory implements PeopleDirectoryInterface
{
    /** @var array<PeopleDirectoryInterface> */
    private array $directories;

    public function __construct(PeopleDirectoryInterface ...$directories)
    {
        $this->directories = $directories;
    }

    public function describePeople(PeopleRequest $request): array
    {
        $persons = [];

        foreach ($this->directories as $directory) {
            $people  = People::ask($directory, $request);
            $persons = [...$persons, ...$people->all()];
            $request = $request->withActors($people->missing);
        }

        return $persons;
    }
}
