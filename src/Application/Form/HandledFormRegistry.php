<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Application\Form;

use Symfony\Component\Form\Flow\FormFlowInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Hands a flow that was handled early in the request - by the request listener, before Sulu
 * renders the page - to the Twig function that renders it, so the visitor sees their errors or
 * the next step instead of a fresh form.
 *
 * Kept per embed (see EmbedContext::instance()): the same form in two blocks of one page, each
 * with its own context, shows the errors only in the block the visitor sent.
 */
final class HandledFormRegistry implements ResetInterface
{
    /**
     * @var array<string, FormFlowInterface>
     */
    private array $flows = [];

    /**
     * @param null|string $instance the embed, when it is not the form without a context
     */
    public function set(string $formKey, FormFlowInterface $flow, ?string $instance = null): void
    {
        $this->flows[$instance ?? $formKey] = $flow;
    }

    public function get(string $formKey, ?string $instance = null): ?FormFlowInterface
    {
        return $this->flows[$instance ?? $formKey] ?? null;
    }

    public function hasInvalid(): bool
    {
        foreach ($this->flows as $flow) {
            if ($flow->isSubmitted() && !$flow->isValid()) {
                return true;
            }
        }

        return false;
    }

    public function reset(): void
    {
        $this->flows = [];
    }
}
