<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\People;

/**
 * Names, avatars, teams and e-mail addresses of people, always for a whole page at once.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
interface PeopleDirectoryInterface
{
    /**
     * One call per page, so one query and not one per person. Fill in only the fields the request names. Leave out a
     * person you do not know: a chain then asks the next directory.
     *
     * To hide a person you know, answer `new Person($actor)` without fields. That ends the chain for this person; leaving
     * them out would let the next directory show them.
     *
     * Without a viewer nobody is signed in: give what everybody may see, often nothing. Only `$request->internal` means that
     * no person will see the answer.
     *
     * The fields can be hidden one by one too: a name for everybody, an e-mail address only for some viewers.
     *
     * A bundle reads the answer through {@see People}, which drops what it did not ask for.
     *
     * @return list<Person> in any order
     */
    public function describePeople(PeopleRequest $request): array;
}
