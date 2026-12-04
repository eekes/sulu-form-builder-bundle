<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Application\Rendering;

use Eekes\Sulu\FormBuilderBundle\Domain\Model\EmbedContext;

/**
 * The proof, kept in the session, that the visitor sent one embed of a form.
 */
final readonly class SubmittedForm
{
    public function __construct(
        public string $instance,
        public EmbedContext $context,
        public ?int $submissionId,
        public bool $tracked,
    ) {
    }
}
