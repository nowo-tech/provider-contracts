<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Tests\Unit;

use Nowo\ProviderContracts\Access\AccessDeciderInterface;
use Nowo\ProviderContracts\Access\AccessGate;
use Nowo\ProviderContracts\Access\AccessRequest;
use Nowo\ProviderContracts\Access\BatchAccessDeciderInterface;
use Nowo\ProviderContracts\Access\BatchAccessRequest;
use Nowo\ProviderContracts\Access\ChainAccessDecider;
use Nowo\ProviderContracts\Access\DenyAllAccessDecider;
use Nowo\ProviderContracts\Access\RelatedAccessDeciderInterface;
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
        $batch = $this->batch(static function (BatchAccessRequest $request) use ($calls): array {
            $calls->list[] = [$request->question->subject?->key(), array_map(static fn (SubjectRef $s): string => $s->key(), $request->subjects)];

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

    public function testAnAnswerThatIsNotTrueIsAFinalNo(): void
    {
        /* @phpstan-ignore argument.type (a careless host application) */
        $careless = $this->batch(static fn (): array => ['board:1' => 0, 'board:2' => 'no', 'board:3' => 1, 'board:4' => [true], 'board:5' => null]);
        $boards   = $this->boards('1', '2', '3', '4', '5', '6');
        $lax      = $this->decider(true);

        self::assertSame([], (new AccessGate($careless))->grantedAmong($this->request(), $boards));

        // Null and a missing key are "not known", so only these two reach the lax decider.
        self::assertSame(['board:5', 'board:6'], $this->keys((new AccessGate($careless, $lax))->grantedAmong($this->request(), $boards)));
        self::assertSame(
            ['board:1' => false, 'board:2' => false, 'board:3' => false, 'board:4' => false],
            (new ChainAccessDecider($careless))->decideAccessToMany(new BatchAccessRequest($this->request(), $boards)),
        );
    }

    public function testRelatedNamesAreAskedWithoutTheSubject(): void
    {
        // This decider answers by subject, against the contract: one question and a page must still agree.
        $decider = new class implements RelatedAccessDeciderInterface {
            public function decideAccess(AccessRequest $request): bool
            {
                return true;
            }

            public function knownRelatedNames(AccessRequest $request): array
            {
                return $request->subject instanceof SubjectRef ? ['board'] : [];
            }
        };
        $request = $this->useTemplate(['board' => new SubjectRef('board', '1')]);

        self::assertFalse((new AccessGate($decider))->isGranted($request));
        self::assertSame([], (new AccessGate($decider))->grantedAmong($request, [new SubjectRef('template', '5')]));
    }

    public function testADeciderThatDoesNotKnowTheRelatedSubjectsNeverGrants(): void
    {
        $request = $this->useTemplate(['board' => new SubjectRef('board', '1')]);

        foreach ([$this->decider(true), $this->batch(static fn (): array => ['board:1' => true]), $this->related([])] as $unaware) {
            // Final: a later decider that knows it is not asked.
            $gate = new AccessGate($unaware, $this->related(['board']));

            self::assertFalse((new AccessGate($this->decider(true)))->isGranted($request));
            if (!$unaware instanceof BatchAccessDeciderInterface) {
                self::assertFalse($gate->isGranted($request));
            }
            self::assertSame([], $gate->grantedAmong($request, $this->boards('1')));
        }

        self::assertTrue((new AccessGate($this->decider(true)))->isGranted($this->useTemplate([])));
    }

    public function testADeciderThatKnowsEveryRelatedSubjectDecides(): void
    {
        $board   = new SubjectRef('board', '1');
        $decider = $this->related(['board', 'column']);
        $gate    = new AccessGate($this->decider(null), new ChainAccessDecider($decider));

        self::assertTrue($gate->isGranted($this->useTemplate(['board' => $board])));
        self::assertSame(['board:1'], $this->keys($gate->grantedAmong($this->useTemplate(['board' => $board]), $this->boards('1'))));
        self::assertFalse($gate->isGranted($this->useTemplate(['board' => $board, 'tab' => new SubjectRef('tab', 'files')])));
        self::assertFalse((new AccessGate(new ChainAccessDecider($this->decider(true))))->isGranted($this->useTemplate(['board' => $board])));
    }

    public function testARefusalNeedsNoRelatedNames(): void
    {
        $request = $this->useTemplate(['board' => new SubjectRef('board', '1')]);

        self::assertFalse((new ChainAccessDecider($this->decider(false)))->decideAccess($request));
        self::assertNull((new ChainAccessDecider($this->decider(null)))->decideAccess($request));
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function badRelated(): iterable
    {
        yield 'no name' => [[new SubjectRef('board', '1')]];
        yield 'malformed name' => [['Board' => new SubjectRef('board', '1')]];
        yield 'a scope' => [['board' => new ScopeRef('board', '1')]];
        yield 'null' => [['board' => null]];
    }

    /**
     * @param array<mixed> $related
     */
    #[DataProvider('badRelated')]
    public function testMalformedRelatedSubjectsAreRefused(array $related): void
    {
        $this->expectException(InvalidProviderArgument::class);

        /* @phpstan-ignore argument.type (the point of the test) */
        $this->useTemplate($related);
    }

    public function testAPageHoldsOnlySubjects(): void
    {
        $this->expectException(InvalidProviderArgument::class);

        /* @phpstan-ignore argument.type (the point of the test) */
        new BatchAccessRequest($this->request(), [new ScopeRef('board', '1')]);
    }

    public function testTheRequestKeepsItsPartsForAnotherSubject(): void
    {
        $board   = new SubjectRef('board', '1');
        $request = $this->useTemplate(['board' => $board])->withSubject($board);

        self::assertSame(['board' => $board], $request->related);
        self::assertSame('task_board.template.use', $request->action);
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
     * @param array<string, SubjectRef> $related
     */
    private function useTemplate(array $related): AccessRequest
    {
        return new AccessRequest('task_board.template.use', new ActorRef('ana'), new ScopeRef('organization', '1'), new SubjectRef('template', '5'), $related);
    }

    /**
     * Says yes to everything and declares these related names.
     *
     * @param list<string> $names
     */
    private function related(array $names): RelatedAccessDeciderInterface
    {
        return new class($names) implements RelatedAccessDeciderInterface {
            /**
             * @param list<string> $names
             */
            public function __construct(private readonly array $names)
            {
            }

            public function decideAccess(AccessRequest $request): bool
            {
                return true;
            }

            public function knownRelatedNames(AccessRequest $request): array
            {
                return $this->names;
            }
        };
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
     * @param callable(BatchAccessRequest): array<string, bool> $answers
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

            public function decideAccessToMany(BatchAccessRequest $request): array
            {
                return ($this->answers)($request);
            }
        };
    }

    private function broken(): AccessDeciderInterface
    {
        return $this->decider(static fn (): bool => throw new RuntimeException('down'));
    }
}
