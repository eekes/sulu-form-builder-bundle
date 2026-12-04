<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Application\Rendering;

use Eekes\Sulu\FormBuilderBundle\Domain\Model\EmbedContext;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Remembers in the session which forms the visitor sent, so the success message can prove it.
 *
 * ?submitted=<form> alone is something anybody can type. What a success message hands out - the
 * file a form unlocks, a tracking event - only appears for a visitor whose session holds the
 * marker the request listener left after the submission. A refresh shows the file again but does
 * not track again.
 *
 * Reading the marker makes the page personal: the request listener then keeps it out of shared
 * caches (see isPersonal()).
 */
final class SubmittedForms implements ResetInterface
{
    public const string SESSION_KEY = 'eekes_form_builder.submitted';

    /**
     * Older markers are let go of: nobody needs the success message of a form from long ago.
     */
    private const int KEEP = 10;

    private bool $personal = false;

    public function __construct(
        private readonly RequestStack $requestStack,
    ) {
    }

    public function remember(string $instance, ?EmbedContext $context, ?int $submissionId = null): void
    {
        $session = $this->requestStack->getCurrentRequest()?->hasSession() === true ? $this->requestStack->getSession() : null;

        if ($session === null) {
            return;
        }

        $all = $this->all();
        unset($all[$instance]);
        $all[$instance] = [
            'context' => $context->values ?? [],
            'unlock' => $context?->unlock,
            'submission' => $submissionId,
            'tracked' => false,
        ];

        $session->set(self::SESSION_KEY, \array_slice($all, -self::KEEP, null, true));
    }

    /**
     * The marker of an embed of a form, without starting a session for a visitor who has none.
     */
    public function find(string $instance): ?SubmittedForm
    {
        $data = $this->all()[$instance] ?? null;

        if (!\is_array($data)) {
            return null;
        }

        return new SubmittedForm(
            $instance,
            EmbedContext::fromArray($data['context'] ?? [], $data['unlock'] ?? null),
            \is_int($data['submission'] ?? null) ? $data['submission'] : null,
            ($data['tracked'] ?? false) === true,
        );
    }

    /**
     * A tracking event fires once per submission, also when the visitor refreshes the page.
     */
    public function markTracked(string $instance): void
    {
        $all = $this->all();

        if (isset($all[$instance]) && \is_array($all[$instance])) {
            $all[$instance]['tracked'] = true;
            $this->requestStack->getSession()->set(self::SESSION_KEY, $all);
        }
    }

    /**
     * The page shows what depends on the visitor's session: a success message, and maybe a file.
     */
    public function markPersonal(): void
    {
        $this->personal = true;
    }

    public function isPersonal(): bool
    {
        return $this->personal;
    }

    public function reset(): void
    {
        $this->personal = false;
    }

    /**
     * @return array<string, mixed>
     */
    private function all(): array
    {
        $request = $this->requestStack->getCurrentRequest();

        if ($request === null || !$request->hasSession() || (!$request->hasPreviousSession() && !$request->getSession()->isStarted())) {
            return [];
        }

        $all = $request->getSession()->get(self::SESSION_KEY);
        $result = [];

        foreach (\is_array($all) ? $all : [] as $key => $value) {
            if (\is_string($key)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }
}
