<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\People;

use Nowo\ProviderContracts\Actor\ActorRef;

use function array_values;

/**
 * The answer to a {@see PeopleRequest}, checked: only people who were asked for, only the fields that were asked for,
 * and one entry per person.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class People
{
    /** @var array<Person> by actor id */
    private array $byId;

    /** @var list<ActorRef> the people nobody described */
    public array $missing;

    /**
     * @param iterable<Person> $persons what a directory answered
     */
    public function __construct(PeopleRequest $request, iterable $persons)
    {
        $asked = [];

        foreach ($request->actors as $actor) {
            $asked[$actor->id] = $actor;
        }

        $byId = [];

        foreach ($persons as $person) {
            $id = $person->actor->id;

            if (isset($asked[$id])) {
                $byId[$id] = $person->onlyFor($request);
                unset($asked[$id]);
            }
        }

        $this->byId    = $byId;
        $this->missing = array_values($asked);
    }

    public static function ask(PeopleDirectoryInterface $directory, PeopleRequest $request): self
    {
        return new self($request, $request->actors === [] ? [] : $directory->describePeople($request));
    }

    /**
     * The person, or null when the directory did not describe them: show the id, or "somebody".
     */
    public function of(ActorRef $actor): ?Person
    {
        return $this->byId[$actor->id] ?? null;
    }

    /**
     * @return list<Person>
     */
    public function all(): array
    {
        return array_values($this->byId);
    }
}
