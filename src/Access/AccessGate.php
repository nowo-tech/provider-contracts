<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Access;

/**
 * What a bundle calls: it turns the answers of a decider into yes or no. Only a real "true" is a yes.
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
     * @param list<SubjectRef> $subjects
     *
     * @return list<SubjectRef>
     */
    public function grantedAmong(AccessRequest $request, array $subjects): array
    {
        $answers = $this->decider->decideAccessToMany($request, $subjects);
        $granted = [];

        foreach ($subjects as $subject) {
            $key = $subject->key();

            if (($answers[$key] ?? null) === true) {
                $granted[] = $subject;
                unset($answers[$key]);
            }
        }

        return $granted;
    }
}
