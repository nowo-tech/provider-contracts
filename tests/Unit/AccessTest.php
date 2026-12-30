<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Tests\Unit;

use Nowo\ProviderContracts\Access\AccessDeciderInterface;
use Nowo\ProviderContracts\Access\AccessGate;
use Nowo\ProviderContracts\Access\AccessRequest;
use Nowo\ProviderContracts\Access\BatchAccessDeciderInterface;
use Nowo\ProviderContracts\Access\ChainAccessDecider;
use Nowo\ProviderContracts\Access\DenyAllAccessDecider;
use Nowo\ProviderContracts\Access\SubjectRef;
use Nowo\ProviderContracts\Actor\ActorRef;
use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Scope\ScopeRef;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function array_map;
use function is_callable;
use function str_repeat;

final class AccessTest extends TestCase
{
    public function testNobodyAnswersMeansNo(): void
    {
        self::assertFalse((new AccessGate())->isGranted($this->request()));
        self::assertFalse((new AccessGate($this->decider(null)))->isGranted($this->request()));
        self::assertSame([], (new AccessGate())->grantedAmong($this->request(), $this->boards('1', '2')));
        self::assertSame([], (new AccessGate($this->decider(null)))->grantedAmong($this->request(), $this->boards('1')));
    }

    public function testOnlyTrueIsAYes(): void
    {
        self::assertTrue((new AccessGate($this->decider(true)))->isGranted($this->request()));
        self::assertFalse((new AccessGate($this->decider(false)))->isGranted($this->request()));
        self::assertFalse((new AccessGate(new DenyAllAccessDecider()))->isGranted($this->request()));
    }

    public function testTheFirstAnswerDecides(): void
    {
        self::assertTrue((new AccessGate($this->decider(null), $this->decider(true), $this->decider(false)))->isGranted($this->request()));
        self::assertFalse((new AccessGate($this->decider(false), $this->decider(true)))->isGranted($this->request()));
        self::assertNull((new ChainAccessDecider())->decideAccess($this->request()));
    }

    public function testAnExceptionIsNeverAYes(): void
    {
        $gate  = new AccessGate($this->broken(), $this->decider(true));
        $asked = [];

        try {
            $asked[] = $gate->isGranted($this->request());
        } catch (RuntimeException $e) {
            self::assertSame('down', $e->getMessage());
        }

        try {
            $asked[] = $gate->grantedAmong($this->request(), $this->boards('1'));
        } catch (RuntimeException $e) {
            self::assertSame('down', $e->getMessage());
        }

        self::assertCount(0, $asked);
    }

    public function testAPageIsDecidedOneByOneWithoutABatchDecider(): void
    {
        $even = $this->decider(static fn (AccessRequest $request): bool => (int) $request->subject?->id % 2 === 0);

        $granted = (new AccessGate($even))->grantedAmong($this->request(), $this->boards('4', '1', '2', '4'));

        self::assertSame(['board:4', 'board:2'], $this->keys($granted));
    }

    public function testABatchDeciderIsAskedOnce(): void
    {
        $calls = new class {
            /** @var list<array{string|null, list<string>}> */
            public array $list = [];
        };
        $batch = $this->batch(static function (AccessRequest $request, array $subjects) use ($calls): array {
            $calls->list[] = [$request->subject?->key(), array_map(static fn (SubjectRef $s): string => $s->key(), $subjects)];

            return ['board:1' => true, 'board:2' => false, 'board:99' => true];
        });
        $one = $this->decider(static fn (AccessRequest $request): bool => $request->subject?->id === '3');

        $request = $this->request()->withSubject(new SubjectRef('board', '1'));
        $granted = (new AccessGate($batch, $one))->grantedAmong($request, $this->boards('1', '2', '3', '4', '1'));

        // 2 was refused by the first decider, so the second is not asked; 99 was never in the question.
        self::assertSame(['board:1', 'board:3'], $this->keys($granted));
        self::assertSame([[null, ['board:1', 'board:2', 'board:3', 'board:4']]], $calls->list);
    }

    public function testAPageStopsWhenEverySubjectHasAnAnswer(): void
    {
        $gate = new AccessGate($this->decider(true), $this->broken());

        self::assertSame(['board:1'], $this->keys($gate->grantedAmong($this->request(), $this->boards('1'))));
    }

    public function testAnAnswerThatIsNotABooleanIsNoAnswer(): void
    {
        /* @phpstan-ignore argument.type (a careless host application) */
        $gate = new AccessGate($this->batch(static fn (): array => ['board:1' => 1, 'board:2' => 'yes', 'board:3' => [true]]));

        self::assertSame([], $gate->grantedAmong($this->request(), $this->boards('1', '2', '3')));
    }

    public function testTheRequestKeepsItsPartsForAnotherSubject(): void
    {
        $request = $this->request()->withSubject(new SubjectRef('board', '1'));

        self::assertSame('task_board.board.edit', $request->action);
        self::assertSame('ana', $request->actor?->id);
        self::assertSame('organization:1', $request->scope?->key());
        self::assertSame('board:1', $request->subject?->key());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badActions(): iterable
    {
        yield 'empty' => ['', 'must be at most 128 characters'];
        yield 'upper case' => ['Board.edit', 'must be at most 128 characters'];
        yield 'two dots' => ['board..edit', 'must be at most 128 characters'];
        yield 'line feed' => ["board.edit\n", 'must be at most 128 characters'];
        yield 'too long' => ['a' . str_repeat('b', 128), 'must be at most 128 characters'];
        yield 'digit first' => ['1.edit', 'must start with a lowercase letter'];
    }

    #[DataProvider('badActions')]
    public function testAMalformedActionIsRefused(string $action, string $rule): void
    {
        $this->expectException(InvalidProviderArgument::class);
        $this->expectExceptionMessage('An action ' . $rule);

        new AccessRequest($action, null);
    }

    private function request(): AccessRequest
    {
        return new AccessRequest('task_board.board.edit', new ActorRef('ana'), new ScopeRef('organization', '1'));
    }

    /**
     * @return list<SubjectRef>
     */
    private function boards(string ...$ids): array
    {
        $boards = [];
        foreach ($ids as $id) {
            $boards[] = new SubjectRef('board', $id);
        }

        return $boards;
    }

    /**
     * @param list<SubjectRef> $subjects
     *
     * @return list<string>
     */
    private function keys(array $subjects): array
    {
        return array_map(static fn (SubjectRef $subject): string => $subject->key(), $subjects);
    }

    /**
     * @param bool|(callable(AccessRequest): ?bool)|null $answer
     */
    private function decider(bool|callable|null $answer): AccessDeciderInterface
    {
        return new class($answer) implements AccessDeciderInterface {
            public function __construct(private readonly mixed $answer)
            {
            }

            public function decideAccess(AccessRequest $request): ?bool
            {
                return is_callable($this->answer) ? ($this->answer)($request) : $this->answer;
            }
        };
    }

    /**
     * @param callable(AccessRequest, list<SubjectRef>): array<string, bool> $answers
     */
    private function batch(callable $answers): BatchAccessDeciderInterface
    {
        return new class($answers) implements BatchAccessDeciderInterface {
            public function __construct(private readonly mixed $answers)
            {
            }

            public function decideAccess(AccessRequest $request): ?bool
            {
                return null;
            }

            public function decideAccessToMany(AccessRequest $request, array $subjects): array
            {
                return ($this->answers)($request, $subjects);
            }
        };
    }

    private function broken(): AccessDeciderInterface
    {
        return $this->decider(static fn (): bool => throw new RuntimeException('down'));
    }
}
