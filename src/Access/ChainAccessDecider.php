<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Access;

use function array_values;

/**
 * Several deciders as one. The first that knows the answer decides, also when it says no. Without any answer the result
 * is null, which {@see AccessGate} reads as no.
 *
 * An exception goes through at once. A later decider is not asked, because it could say yes to something the failed one
 * would have refused.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ChainAccessDecider implements BatchAccessDeciderInterface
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
                return $answer;
            }
        }

        return null;
    }

    public function decideAccessToMany(AccessRequest $request, array $subjects): array
    {
        $request = $request->withSubject(null);
        $answers = [];
        $open    = [];

        foreach ($subjects as $subject) {
            $open[$subject->key()] = $subject;
        }

        foreach ($this->deciders as $decider) {
            if ($open === []) {
                break;
            }

            $given = $decider instanceof BatchAccessDeciderInterface
                ? $decider->decideAccessToMany($request, array_values($open))
                : $this->oneByOne($decider, $request, $open);

            // Only the subjects that were asked, and only real booleans: 1 or "yes" is not an answer.
            foreach ($open as $key => $subject) {
                $answer = $given[$key] ?? null;

                if ($answer === true || $answer === false) {
                    $answers[$key] = $answer;
                    unset($open[$key]);
                }
            }
        }

        return $answers;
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
