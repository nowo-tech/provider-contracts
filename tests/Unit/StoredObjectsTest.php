<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Tests\Unit;

use Error;
use LogicException;
use Nowo\ProviderContracts\Access\AccessRequest;
use Nowo\ProviderContracts\Access\BatchAccessRequest;
use Nowo\ProviderContracts\Access\SubjectRef;
use Nowo\ProviderContracts\Actor\ActorMappingRequest;
use Nowo\ProviderContracts\Actor\ActorRef;
use Nowo\ProviderContracts\Actor\ActorRequest;
use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Feature\BatchFeatureRequest;
use Nowo\ProviderContracts\Feature\FeatureRequest;
use Nowo\ProviderContracts\People\PeopleRequest;
use Nowo\ProviderContracts\People\Person;
use Nowo\ProviderContracts\People\PersonField;
use Nowo\ProviderContracts\ProviderContext;
use Nowo\ProviderContracts\Scope\Scope;
use Nowo\ProviderContracts\Scope\ScopeChoiceRequest;
use Nowo\ProviderContracts\Scope\ScopeDecision;
use Nowo\ProviderContracts\Scope\ScopeListRequest;
use Nowo\ProviderContracts\Scope\ScopeNamesRequest;
use Nowo\ProviderContracts\Scope\ScopeRef;
use Nowo\ProviderContracts\Scope\TenantRequest;
use Nowo\ProviderContracts\Value\BatchValueRequest;
use Nowo\ProviderContracts\Value\ProvidedValue;
use Nowo\ProviderContracts\Value\ValueRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;
use stdClass;

use function is_array;
use function is_object;
use function serialize;
use function sprintf;
use function str_replace;
use function strlen;
use function substr;
use function unserialize;

/**
 * unserialize() is a second constructor: it must not accept what the first one refuses.
 */
final class StoredObjectsTest extends TestCase
{
    /**
     * @return iterable<string, array{object}>
     */
    public static function objects(): iterable
    {
        $actor   = new ActorRef('ana');
        $scope   = new ScopeRef('organization', '1');
        $board   = new SubjectRef('board', '1');
        $context = new ProviderContext($actor, $scope, ['client' => '9']);
        $access  = new AccessRequest('board.edit', $actor, $scope, $board, ['template' => $board]);

        foreach ([
            $actor, $scope, $board, $context, $access,
            new ActorRequest('crm'),
            new BatchAccessRequest($access, [$board]),
            new FeatureRequest('crm', $scope, $actor),
            new BatchFeatureRequest(['crm'], $scope, $actor),
            new PeopleRequest([$actor], viewer: $actor),
            new Person($actor, 'Ana', teams: [$scope]),
            new Scope($scope, 'Acme'),
            new ScopeChoiceRequest('crm', $scope, $context),
            ScopeDecision::accept($scope),
            new ScopeListRequest('crm', $context),
            new ScopeNamesRequest([$scope], $context),
            new TenantRequest('crm', $context),
            new ValueRequest('chat', 'limit', $scope),
            new BatchValueRequest('chat', ['limit'], $scope),
        ] as $object) {
            yield $object::class => [$object];
        }
    }

    #[DataProvider('objects')]
    public function testAStoredObjectComesBackTheSame(object $object): void
    {
        self::assertEquals($object, unserialize(serialize($object)));
    }

    public function testAForgedReferenceIsRefused(): void
    {
        // Its key would be the one of ScopeRef('a', 'b:c').
        $this->expectException(InvalidProviderArgument::class);
        $this->expectExceptionMessage('A reference type must start');

        unserialize($this->stored(ScopeRef::class, ['type' => 'a:b', 'id' => 'c']));
    }

    public function testAForgedReferenceInsideAnotherObjectIsRefused(): void
    {
        $payload = serialize(new AccessRequest('board.edit', new ActorRef('ana')));

        $this->expectException(InvalidProviderArgument::class);

        unserialize(str_replace('s:3:"ana"', 's:3:"a' . "\n" . 'a"', $payload));
    }

    public function testAFieldOfANewerVersionGetsItsDefault(): void
    {
        $old = unserialize($this->stored(AccessRequest::class, ['action' => 'board.edit', 'actor' => null]));

        self::assertInstanceOf(AccessRequest::class, $old);
        self::assertNull($old->scope);
        self::assertSame([], $old->related);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function brokenFields(): iterable
    {
        yield 'missing' => [['type' => 'a']];
        yield 'wrong type' => [['type' => 'a', 'id' => 1]];
        yield 'not known' => [['type' => 'a', 'id' => '1', 'restriction' => 'x']];
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[DataProvider('brokenFields')]
    public function testABrokenPayloadIsRefused(array $fields): void
    {
        $this->expectException(InvalidProviderArgument::class);
        $this->expectExceptionMessage('A stored object has a field that is missing, not known or of the wrong type.');

        unserialize($this->stored(ScopeRef::class, $fields));
    }

    public function testAnObjectCannotBeChangedThroughUnserialize(): void
    {
        $scope = new ScopeRef('organization', '1');

        try {
            $scope->__unserialize(['type' => 'organization', 'id' => '2']);
            self::fail('It must be refused.');
        } catch (InvalidProviderArgument) {
            self::assertSame('organization:1', $scope->key());
        }
    }

    public function testAUserObjectIsNotStored(): void
    {
        $this->expectException(LogicException::class);

        serialize(new ActorMappingRequest(new stdClass()));
    }

    /**
     * @return iterable<string, array{string, int|string, mixed, callable(array<mixed>): object}>
     */
    public static function lists(): iterable
    {
        $scope = new ScopeRef('organization', '1');
        $board = new SubjectRef('board', '1');
        $actor = new ActorRef('ana');

        yield 'parameters' => ['parameters', 'client', '9', static fn (array $list): object => new ProviderContext(parameters: $list)];
        yield 'related' => ['related', 'board', $board, static fn (array $list): object => new AccessRequest('board.edit', $actor, related: $list)];
        yield 'subjects' => ['subjects', 0, $board, static fn (array $list): object => new BatchAccessRequest(new AccessRequest('board.edit', $actor), $list)];
        /* @phpstan-ignore argument.type (the test needs the array as it is) */
        yield 'scopes' => ['scopes', 0, $scope, static fn (array $list): object => new ScopeNamesRequest($list)];
        yield 'actors' => ['actors', 0, $actor, static fn (array $list): object => new PeopleRequest($list)];
        /* @phpstan-ignore argument.type (the test needs the array as it is) */
        yield 'fields' => ['fields', 0, PersonField::Email, static fn (array $list): object => new PeopleRequest([], $list)];
        /* @phpstan-ignore argument.type (the test needs the array as it is) */
        yield 'teams' => ['teams', 0, $scope, static fn (array $list): object => new Person($actor, teams: $list)];
        /* @phpstan-ignore argument.type (the test needs the array as it is) */
        yield 'features' => ['features', 0, 'crm', static fn (array $list): object => new BatchFeatureRequest($list)];
        /* @phpstan-ignore argument.type (the test needs the array as it is) */
        yield 'keys' => ['keys', 0, 'limit', static fn (array $list): object => new BatchValueRequest('chat', $list)];
    }

    /**
     * @param callable(array<mixed>): object $build
     */
    #[DataProvider('lists')]
    public function testAReferenceInAListCannotChangeTheObject(string $property, int|string $key, mixed $good, callable $build): void
    {
        $element = $good;
        $list    = [];
        // The caller keeps a reference to the element.
        $list[$key] = &$element;

        $object  = $build($list);
        $element = ['changed' => true];
        self::assertSame([$key => $good], (new ReflectionProperty($object, $property))->getValue($object));

        // A stored payload whose list element is also reachable from outside the object.
        $fields            = (array) $object;
        $shared            = $good;
        $fields[$property] = [$key => &$shared];
        $payload           = 'a:2:{i:0;' . $this->stored($object::class, $fields) . 'i:1;R:%d;}';
        $changed           = 0;

        // The number of the element differs per class, so try them all. 1 is the pair and 2 the object itself.
        for ($number = 3; $number < 20; ++$number) {
            $pair = @unserialize(str_replace('i:1;R:%d;', 'i:1;R:' . $number . ';', $payload));

            if (!is_array($pair) || !is_object($pair[0])) {
                continue;
            }

            $before  = serialize($pair[0]);
            $pair[1] = ['changed' => true];

            self::assertSame($before, serialize($pair[0]), 'Reference ' . $number);
            ++$changed;
        }

        self::assertGreaterThan(0, $changed);
    }

    public function testAListOfNamesHoldsOnlyText(): void
    {
        $refused = 0;

        foreach ([
            /* @phpstan-ignore argument.type (the point of the test) */
            static fn (): object => new BatchFeatureRequest([42]),
            /* @phpstan-ignore argument.type (the point of the test) */
            static fn (): object => new BatchValueRequest('chat', [['a']]),
        ] as $build) {
            try {
                $build();
            } catch (InvalidProviderArgument) {
                ++$refused;
            }
        }

        self::assertSame(2, $refused);
    }

    /**
     * The old "C:" format can make an object without any constructor. It holds nothing, so every use of it must fail.
     */
    #[DataProvider('objects')]
    public function testAnObjectMadeWithoutChecksIsUseless(object $object): void
    {
        $class = $object::class;
        $empty = @unserialize(sprintf('C:%d:"%s":0:{}', strlen($class), $class));

        if ($empty === false) {
            $this->addToAssertionCount(1); // this PHP refuses the format

            return;
        }

        self::assertInstanceOf($class, $empty);

        foreach ((new ReflectionClass($class))->getProperties() as $property) {
            self::assertFalse($property->isInitialized($empty), $property->getName());
        }
    }

    public function testAValueMadeWithoutChecksIsUseless(): void
    {
        $empty = @unserialize(sprintf('C:%d:"%s":0:{}', strlen(ProvidedValue::class), ProvidedValue::class));

        if (!$empty instanceof ProvidedValue) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->expectException(Error::class);

        self::assertNull($empty->reveal());
    }

    public function testAnUncheckedReferenceGivesNoKey(): void
    {
        $empty = @unserialize(sprintf('C:%d:"%s":0:{}', strlen(ScopeRef::class), ScopeRef::class));

        if (!$empty instanceof ScopeRef) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->expectException(Error::class);

        self::fail($empty->key());
    }

    /**
     * @param class-string $class
     * @param array<string, mixed> $fields
     */
    private function stored(string $class, array $fields): string
    {
        // An object is stored like an array, with another head.
        return sprintf('O:%d:"%s"', strlen($class), $class) . substr(serialize($fields), 1);
    }
}
