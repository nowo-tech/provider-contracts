<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Access;

use function array_diff;
use function array_keys;
use function array_values;

/**
 * Several deciders as one. The first that knows the answer decides, also when it says no. Without any answer the result
 * is null, which {@see AccessGate} reads as no.
 *
 * A yes of a decider that does not know every related subject of the question becomes a no, see
 * {@see RelatedAccessDeciderInterface}.
 *
 * An exception goes through at once. A later decider is not asked, because it could say yes to something the failed one
 * would have refused.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ChainAccessDecider implements BatchAccessDeciderInterface, RelatedAccessDeciderInterface
{
    /** @var array<AccessDeciderInterface> */
    private array $deciders;

    public function __construct(AccessDeciderInterface ...$deciders)
    {
        $this->deciders = $deciders;
    }

    public function decideAccess(AccessRequest $request): ?bool
    {
        foreach ($this->deciders as $decider) {
            $answer = $decider->decideAccess($request);

            if ($answer !== null) {
                return $answer && $this->mayGrant($decider, $request);
            }
        }

        return null;
    }

    public function decideAccessToMany(BatchAccessRequest $request): array
    {
        $question = $request->question;
        $answers  = [];
        $open     = [];

        foreach ($request->subjects as $subject) {
            $open[$subject->key()] = $subject;
        }

        foreach ($this->deciders as $decider) {
            if ($open === []) {
                break;
            }

            $given = $decider instanceof BatchAccessDeciderInterface
                ? $decider->decideAccessToMany(new BatchAccessRequest($question, array_values($open)))
                : $this->oneByOne($decider, $question, $open);
            $mayGrant = $this->mayGrant($decider, $question);

            // Only the subjects that were asked. Something that is neither true nor null is a careless no, and as final as
            // a real one.
            foreach (array_keys($open) as $key) {
                $answer = $given[$key] ?? null;

                if ($answer !== null) {
                    $answers[$key] = $answer === true && $mayGrant;
                    unset($open[$key]);
                }
            }
        }

        return $answers;
    }

    /**
     * All of them: this class has already checked each decider it asks.
     */
    public function knownRelatedNames(AccessRequest $request): array
    {
        return array_keys($request->related);
    }

    private function mayGrant(AccessDeciderInterface $decider, AccessRequest $request): bool
    {
        if ($request->related === []) {
            return true;
        }

        // Always without the subject, so one question and a page of them get the same answer.
        $request = $request->withSubject(null);

        return $decider instanceof RelatedAccessDeciderInterface
            && array_diff(array_keys($request->related), $decider->knownRelatedNames($request)) === [];
    }

    /**
     * @param array<string, SubjectRef> $subjects
     *
     * @return array<string, bool|null>
     */
    private function oneByOne(AccessDeciderInterface $decider, AccessRequest $request, array $subjects): array
    {
        $answers = [];

        foreach ($subjects as $key => $subject) {
            $answers[$key] = $decider->decideAccess($request->withSubject($subject));
        }

        return $answers;
    }
}
