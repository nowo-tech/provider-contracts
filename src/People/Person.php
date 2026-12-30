<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\People;

use Nowo\ProviderContracts\Actor\ActorRef;
use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Internal\RestoresChecked;
use Nowo\ProviderContracts\Internal\Syntax;
use Nowo\ProviderContracts\Scope\ScopeRef;

/**
 * What the host application says about one person. Null means "not given": not asked, not known, or not for this viewer.
 *
 * A Person with an actor and nothing else hides somebody: "I know this person, and this viewer may not see them".
 *
 * The texts are the host application's: a page escapes them, and checks the avatar URL before it uses it.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class Person
{
    use RestoresChecked;

    /** @var list<ScopeRef>|null */
    public ?array $teams;

    /**
     * @param string|null $name the name others may see
     * @param string|null $avatarUrl an https URL or a path of the same site
     * @param list<ScopeRef>|null $teams the person's teams, e.g. ScopeRef('team', '7'); [] = in no team
     *
     * @throws InvalidProviderArgument when the list of teams holds something else
     */
    public function __construct(
        public ActorRef $actor,
        public ?string $name = null,
        public ?string $avatarUrl = null,
        ?array $teams = null,
        public ?string $email = null,
    ) {
        $teams = $teams === null ? null : Syntax::detachedList($teams);
        Syntax::assertInstances($teams ?? [], ScopeRef::class, 'The list of teams');

        $this->teams = $teams;
    }

    /**
     * Only the fields the request names.
     */
    public function onlyFor(PeopleRequest $request): self
    {
        return new self(
            $this->actor,
            $request->wants(PersonField::Name) ? $this->name : null,
            $request->wants(PersonField::Avatar) ? $this->avatarUrl : null,
            $request->wants(PersonField::Teams) ? $this->teams : null,
            $request->wants(PersonField::Email) ? $this->email : null,
        );
    }
}
