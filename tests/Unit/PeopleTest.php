<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Tests\Unit;

use Nowo\ProviderContracts\Actor\ActorRef;
use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\People\ArrayPeopleDirectory;
use Nowo\ProviderContracts\People\ChainPeopleDirectory;
use Nowo\ProviderContracts\People\People;
use Nowo\ProviderContracts\People\PeopleDirectoryInterface;
use Nowo\ProviderContracts\People\PeopleRequest;
use Nowo\ProviderContracts\People\Person;
use Nowo\ProviderContracts\People\PersonField;
use Nowo\ProviderContracts\Scope\ScopeRef;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function array_map;

final class PeopleTest extends TestCase
{
    public function testARequestHasEachPersonOnce(): void
    {
        $request = new PeopleRequest($this->actors('42', '042', '42', '0'));

        self::assertSame(['42', '042', '0'], $this->ids($request->actors));
        self::assertTrue($request->wants(PersonField::Name));
        self::assertFalse($request->wants(PersonField::Email));
    }

    public function testARequestForOtherPeopleKeepsTheRest(): void
    {
        $request = (new PeopleRequest($this->actors('1'), [PersonField::Avatar], new ScopeRef('organization', '1'), new ActorRef('9'), 32))
            ->withActors($this->actors('2'));

        self::assertSame(['2'], $this->ids($request->actors));
        self::assertSame([PersonField::Avatar], $request->fields);
        self::assertSame('organization:1', $request->scope?->key());
        self::assertSame('9', $request->viewer?->id);
        self::assertSame(32, $request->avatarSize);
    }

    public function testAnAvatarHasASize(): void
    {
        $this->expectException(InvalidProviderArgument::class);

        new PeopleRequest([], avatarSize: 0);
    }

    public function testOnlyTheAskedPeopleAndFieldsAreKept(): void
    {
        $directory = $this->directory(
            $this->person('0', 'Zero'),
            $this->person('1', 'One'),
            $this->person('1', 'One again'),
            $this->person('2', 'Not asked'),
        );

        $people = People::ask($directory, new PeopleRequest($this->actors('1', '01', '0'), [PersonField::Name, PersonField::Teams]));

        self::assertSame('One', $people->of(new ActorRef('1'))?->name);
        self::assertSame('Zero', $people->of(new ActorRef('0'))?->name);
        self::assertNull($people->of(new ActorRef('01')));
        self::assertNull($people->of(new ActorRef('2')));
        self::assertSame(['01'], $this->ids($people->missing));
        self::assertCount(2, $people->all());

        foreach ($people->all() as $person) {
            self::assertNull($person->email);
            self::assertNull($person->avatarUrl);
            self::assertSame(['team:7'], array_map(static fn (ScopeRef $team): string => $team->key(), $person->teams ?? []));
        }
    }

    public function testTheOtherFieldsAreGivenWhenAsked(): void
    {
        $person = $this->person('1', 'One')->onlyFor(new PeopleRequest([], [PersonField::Avatar, PersonField::Email]));

        self::assertSame([null, '/avatar/1', null, '1@example.org'], [$person->name, $person->avatarUrl, $person->teams, $person->email]);
    }

    public function testADirectoryIsNotAskedAboutNobody(): void
    {
        $people = People::ask($this->broken(), new PeopleRequest([]));

        self::assertSame([], $people->all());
        self::assertSame([], $people->missing);
    }

    public function testAnEmptyDirectoryKnowsNobody(): void
    {
        self::assertSame([], (new ArrayPeopleDirectory())->describePeople(new PeopleRequest($this->actors('1'))));
    }

    public function testAChainAsksOnlyForTheMissingPeople(): void
    {
        $chain = new ChainPeopleDirectory(
            new ArrayPeopleDirectory($this->person('1', 'First')),
            new ArrayPeopleDirectory($this->person('1', 'Second'), $this->person('2', 'Two')),
            $this->broken(),
        );

        $people = $chain->describePeople(new PeopleRequest($this->actors('1', '2')));

        self::assertSame(['First', 'Two'], array_map(static fn (Person $person): ?string => $person->name, $people));
    }

    public function testAFailedDirectoryIsNotSkipped(): void
    {
        $this->expectException(RuntimeException::class);

        (new ChainPeopleDirectory($this->broken(), new ArrayPeopleDirectory()))->describePeople(new PeopleRequest($this->actors('1')));
    }

    public function testListsHoldWhatTheySay(): void
    {
        $refused = 0;

        foreach ([
            /* @phpstan-ignore argument.type (the point of the test) */
            static fn (): object => new PeopleRequest(['1']),
            /* @phpstan-ignore argument.type (the point of the test) */
            static fn (): object => new PeopleRequest([], ['email']),
            /* @phpstan-ignore argument.type (the point of the test) */
            static fn (): object => new Person(new ActorRef('1'), teams: ['7']),
        ] as $build) {
            try {
                $build();
            } catch (InvalidProviderArgument) {
                ++$refused;
            }
        }

        self::assertSame(3, $refused);
    }

    public function testAPersonWithoutFieldsIsHiddenFromTheRestOfTheChain(): void
    {
        $hidden = new Person(new ActorRef('1'));
        $chain  = new ChainPeopleDirectory(new ArrayPeopleDirectory($hidden), new ArrayPeopleDirectory($this->person('1', 'One'), $this->person('2', 'Two')));

        $people = People::ask($chain, new PeopleRequest($this->actors('1', '2')));

        self::assertEquals($hidden, $people->of(new ActorRef('1')));
        self::assertSame('Two', $people->of(new ActorRef('2'))?->name);
        self::assertSame([], $people->missing);
    }

    public function testAnInternalRequestIsExplicitAndHasNoViewer(): void
    {
        self::assertFalse((new PeopleRequest([]))->internal);

        // The chain asks the next directory with withActors(): the flag must stay.
        self::assertTrue((new PeopleRequest([], internal: true))->withActors($this->actors('1'))->internal);

        $this->expectException(InvalidProviderArgument::class);
        $this->expectExceptionMessage('An internal request has no viewer.');

        new PeopleRequest([], viewer: new ActorRef('1'), internal: true);
    }

    private function person(string $id, string $name): Person
    {
        return new Person(new ActorRef($id), $name, '/avatar/' . $id, [new ScopeRef('team', '7')], $id . '@example.org');
    }

    /**
     * @return list<ActorRef>
     */
    private function actors(string ...$ids): array
    {
        $actors = [];
        foreach ($ids as $id) {
            $actors[] = new ActorRef($id);
        }

        return $actors;
    }

    /**
     * @param list<ActorRef> $actors
     *
     * @return list<string>
     */
    private function ids(array $actors): array
    {
        return array_map(static fn (ActorRef $actor): string => $actor->id, $actors);
    }

    /**
     * A directory that answers more than it was asked.
     */
    private function directory(Person ...$persons): PeopleDirectoryInterface
    {
        return new class($persons) implements PeopleDirectoryInterface {
            /**
             * @param array<Person> $persons
             */
            public function __construct(private readonly array $persons)
            {
            }

            public function describePeople(PeopleRequest $request): array
            {
                return array_values($this->persons);
            }
        };
    }

    private function broken(): PeopleDirectoryInterface
    {
        return new class implements PeopleDirectoryInterface {
            public function describePeople(PeopleRequest $request): array
            {
                throw new RuntimeException('down');
            }
        };
    }
}
