<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Application\Event;

use Eekes\Sulu\FormBuilderBundle\Domain\Entity\Submission;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\FormDefinition;

/**
 * Dispatched when an editor moves a real submission to spam. Its notifications and flows have
 * already run: the place to undo what a listener of SubmissionCreatedEvent did with it, e.g.
 * remove the lead from a CRM.
 */
final readonly class SubmissionMarkedAsSpamEvent
{
    public function __construct(
        public FormDefinition $definition,
        public Submission $submission,
    ) {
    }
}
