<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\People;

/**
 * A fixed list of people, for tests and small installations. Without arguments it knows nobody, which is the default:
 * the pages then show the ids only.
 *
 * It does not look at the viewer: list only what everybody may see.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ArrayPeopleDirectory implements PeopleDirectoryInterface
{
    /** @var array<Person> */
    private array $persons;

    public function __construct(Person ...$persons)
    {
        $this->persons = $persons;
    }

    public function describePeople(PeopleRequest $request): array
    {
        return (new People($request, $this->persons))->all();
    }
}
