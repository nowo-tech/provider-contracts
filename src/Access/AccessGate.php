<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Access;

/**
 * What a bundle calls: it turns the answers of a decider into yes or no. Only a real "true" is a yes, and only from a
 * decider that knows every related subject of the question.
 *
 * Exceptions go through. Do not catch one and go on as if the answer were yes.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class AccessGate
{
    private ChainAccessDecider $decider;

    public function __construct(AccessDeciderInterface ...$deciders)
    {
        $this->decider = new ChainAccessDecider(...$deciders);
    }

    public function isGranted(AccessRequest $request): bool
    {
        return $this->decider->decideAccess($request) === true;
    }

    /**
     * The subjects of a page the person may act on, in the order given and without repeats. The subject of the request is
     * ignored. With a decider that is not a {@see BatchAccessDeciderInterface} it asks one by one.
     *
     * @param array<SubjectRef> $subjects all stored in the scope of the request
     *
     * @return list<SubjectRef>
     */
    public function grantedAmong(AccessRequest $request, array $subjects): array
    {
        $batch   = new BatchAccessRequest($request, $subjects);
        $answers = $this->decider->decideAccessToMany($batch);
        $granted = [];

        foreach ($batch->subjects as $subject) {
            if (($answers[$subject->key()] ?? null) === true) {
                $granted[] = $subject;
            }
        }

        return $granted;
    }
}
