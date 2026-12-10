<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Application\Event;

use Eekes\Sulu\FormBuilderBundle\Domain\Entity\Submission;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\FormDefinition;

/**
 * Dispatched when a submission an editor moved to spam by hand is moved back. Its notifications
 * and flows are not run again, and no SubmissionCreatedEvent follows: they ran when it came in.
 * A submission a spam check caught is released with SubmissionCreatedEvent instead.
 */
final readonly class SubmissionUnmarkedAsSpamEvent
{
    public function __construct(
        public FormDefinition $definition,
        public Submission $submission,
    ) {
    }
}
