<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Tests\Unit;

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
use Nowo\ProviderContracts\ProviderContext;
use Nowo\ProviderContracts\Scope\Scope;
use Nowo\ProviderContracts\Scope\ScopeChoiceRequest;
use Nowo\ProviderContracts\Scope\ScopeDecision;
use Nowo\ProviderContracts\Scope\ScopeListRequest;
use Nowo\ProviderContracts\Scope\ScopeNamesRequest;
use Nowo\ProviderContracts\Scope\ScopeRef;
use Nowo\ProviderContracts\Scope\TenantRequest;
use Nowo\ProviderContracts\Value\BatchValueRequest;
use Nowo\ProviderContracts\Value\ValueRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

use function serialize;
use function sprintf;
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
     * @param class-string $class
     * @param array<string, mixed> $fields
     */
    private function stored(string $class, array $fields): string
    {
        // An object is stored like an array, with another head.
        return sprintf('O:%d:"%s"', strlen($class), $class) . substr(serialize($fields), 1);
    }
}
