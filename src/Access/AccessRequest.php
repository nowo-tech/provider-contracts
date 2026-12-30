<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Access;

use Nowo\ProviderContracts\Actor\ActorRef;
use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Internal\RestoresChecked;
use Nowo\ProviderContracts\Internal\Syntax;
use Nowo\ProviderContracts\Scope\ScopeRef;

use function array_keys;

/**
 * "May this person do this, here, on this?".
 *
 * Some questions are about two things: "may she use this template on this board?". The template is then the subject, and
 * the board is in `$related` under a name the bundle documents. A decider that does not know one of the names must not say
 * yes; {@see ChainAccessDecider} and {@see AccessGate} enforce it, see {@see RelatedAccessDeciderInterface}.
 *
 * Everything in it is known by the bundle on the server. In particular `$scope` is the scope the subject is stored in,
 * not the scope a browser names.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class AccessRequest
{
    use RestoresChecked;

    /** @var array<string, SubjectRef> by name */
    public array $related;

    /**
     * @param string $action a constant of the bundle, such as "task_board.board.create"
     * @param ActorRef|null $actor null = nobody is signed in, which gives the least rights, also in a background job
     * @param ScopeRef|null $scope null = outside any scope; it does not mean "in every scope"
     * @param SubjectRef|null $subject null = the action in general (list, create, open the settings)
     * @param array<string, SubjectRef> $related what else the question is about, by name, such as ['board' => …]; a name is
     *                                           written like the type of a reference
     *
     * @throws InvalidProviderArgument when the action or a related name is malformed
     */
    public function __construct(
        public string $action,
        public ?ActorRef $actor,
        public ?ScopeRef $scope = null,
        public ?SubjectRef $subject = null,
        array $related = [],
    ) {
        Syntax::assertName($action, 'An action');
        $related = Syntax::detached($related);
        Syntax::assertInstances($related, SubjectRef::class, 'The list of related subjects');

        foreach (array_keys($related) as $name) {
            Syntax::assertType((string) $name, 'A related name');
        }

        $this->related = $related;
    }

    /**
     * The same question about another subject. The related subjects stay.
     */
    public function withSubject(?SubjectRef $subject): self
    {
        return new self($this->action, $this->actor, $this->scope, $subject, $this->related);
    }
}
