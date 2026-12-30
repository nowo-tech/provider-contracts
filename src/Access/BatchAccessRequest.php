<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Access;

use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Internal\RestoresChecked;
use Nowo\ProviderContracts\Internal\Syntax;

use function array_values;

/**
 * One access question about many subjects.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class BatchAccessRequest
{
    use RestoresChecked;

    /** The question. Its own subject is always null. */
    public AccessRequest $question;

    /** @var list<SubjectRef> without repeats */
    public array $subjects;

    /**
     * @param AccessRequest $question its own subject is dropped; its related subjects apply to every subject
     * @param array<SubjectRef> $subjects all stored in the scope of the question
     *
     * @throws InvalidProviderArgument when the list holds something else
     */
    public function __construct(AccessRequest $question, array $subjects)
    {
        Syntax::assertInstances($subjects, SubjectRef::class, 'The list of subjects');

        $unique = [];

        foreach ($subjects as $subject) {
            $unique[$subject->key()] ??= $subject;
        }

        $this->question = $question->withSubject(null);
        $this->subjects = array_values($unique);
    }
}
