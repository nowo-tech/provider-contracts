<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Access;

use Nowo\ProviderContracts\Actor\ActorRef;
use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Internal\Syntax;
use Nowo\ProviderContracts\Scope\ScopeRef;

/**
 * "May this person do this, here, on this?".
 *
 * Everything in it is known by the bundle on the server. In particular `$scope` is the scope the subject is stored in,
 * not the scope a browser names.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class AccessRequest
{
    /**
     * @param string $action a constant of the bundle, such as "task_board.board.create"
     * @param ActorRef|null $actor null = nobody (anonymous visitor or background job)
     * @param ScopeRef|null $scope null = outside any scope; it does not mean "in every scope"
     * @param SubjectRef|null $subject null = the action in general (list, create, open the settings)
     *
     * @throws InvalidProviderArgument when the action is malformed
     */
    public function __construct(
        public string $action,
        public ?ActorRef $actor,
        public ?ScopeRef $scope = null,
        public ?SubjectRef $subject = null,
    ) {
        Syntax::assertName($action, 'An action');
    }

    /**
     * The same question about another subject.
     */
    public function withSubject(?SubjectRef $subject): self
    {
        return new self($this->action, $this->actor, $this->scope, $subject);
    }
}
