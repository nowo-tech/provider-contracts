<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\People;

use Nowo\ProviderContracts\Actor\ActorRef;
use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Internal\RestoresChecked;
use Nowo\ProviderContracts\Internal\Syntax;
use Nowo\ProviderContracts\Scope\ScopeRef;

use function array_values;
use function in_array;

/**
 * The people of one page, and what the page needs to know about them.
 *
 * A bundle names each field it needs, so a page that shows names never makes the host application read e-mail addresses.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class PeopleRequest
{
    use RestoresChecked;

    public const DEFAULT_AVATAR_SIZE = 64;

    /** @var list<ActorRef> without repeats */
    public array $actors;

    /**
     * @param array<ActorRef> $actors
     * @param list<PersonField> $fields
     * @param ScopeRef|null $scope where the people are shown; null = no scope in particular
     * @param ActorRef|null $viewer who will see the answer: give it for every page, because a directory hides people and
     *                              fields by it; null = nobody in particular (a mail, a background job)
     * @param int $avatarSize side of the picture, in pixels
     *
     * @throws InvalidProviderArgument when the avatar size is not positive or a list holds something else
     */
    public function __construct(
        array $actors,
        public array $fields = [PersonField::Name],
        public ?ScopeRef $scope = null,
        public ?ActorRef $viewer = null,
        public int $avatarSize = self::DEFAULT_AVATAR_SIZE,
    ) {
        if ($avatarSize < 1) {
            throw InvalidProviderArgument::because('An avatar size must be at least 1 pixel.');
        }

        Syntax::assertInstances($actors, ActorRef::class, 'The list of actors');
        Syntax::assertInstances($fields, PersonField::class, 'The list of fields');

        $unique = [];

        // PHP turns "42" into 42 as an array key, but no two different ids become the same key.
        foreach ($actors as $actor) {
            $unique[$actor->id] ??= $actor;
        }

        $this->actors = array_values($unique);
    }

    public function wants(PersonField $field): bool
    {
        return in_array($field, $this->fields, true);
    }

    /**
     * The same question about other people.
     *
     * @param array<ActorRef> $actors
     */
    public function withActors(array $actors): self
    {
        return new self($actors, $this->fields, $this->scope, $this->viewer, $this->avatarSize);
    }
}
