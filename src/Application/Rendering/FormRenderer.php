<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Application\Rendering;

use Eekes\Sulu\FormBuilderBundle\Application\Definition\FormDefinitionProvider;
use Eekes\Sulu\FormBuilderBundle\Application\Form\FormFlowFactory;
use Eekes\Sulu\FormBuilderBundle\Application\Form\HandledFormRegistry;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\AfterSubmit;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\EmbedContext;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\FormDefinition;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Environment;

/**
 * Renders a form where a template asks for it: the success message right after it was sent, the
 * step the visitor is on when a submission was handled earlier in the request, and a fresh first
 * step otherwise.
 *
 * The options a template passes may hold the embed's `context` (values for notifications, flows
 * and conditions) and the media id it `unlock`s after the form was sent; see EmbedContext.
 */
final readonly class FormRenderer
{
    public const string SCRIPT = __DIR__.'/../../../public/js/form-builder.js';

    /**
     * @param array{plausible?: bool, gtm?: bool, event_name?: string} $tracking
     */
    public function __construct(
        private FormDefinitionProvider $formDefinitionProvider,
        private FormFlowFactory $formFlowFactory,
        private HandledFormRegistry $handledFormRegistry,
        private RequestStack $requestStack,
        private Environment $twig,
        private string $template,
        private string $successTemplate,
        private string $formTheme,
        private string $successParameter,
        private bool $includeScript,
        private bool $turboFrame = false,
        private ?SubmittedForms $submittedForms = null,
        private ?UnlockedFileResolverInterface $unlockedFileResolver = null,
        private array $tracking = [],
    ) {
    }

    /**
     * @param FormDefinition|int|string $form a definition, a form key or a form id
     * @param array<string, mixed> $context extra variables for the template, plus the embed's
     *                                      `context` and `unlock` (see EmbedContext::fromOptions())
     */
    public function render(FormDefinition|string|int $form, array $context = []): string
    {
        $definition = $this->definition($form);

        if ($definition === null) {
            return '';
        }

        $request = $this->requestStack->getCurrentRequest();

        $turboFrame = \is_bool($context['turbo_frame'] ?? null) ? $context['turbo_frame'] : $this->turboFrame;
        $embed = EmbedContext::fromOptions($context['context'] ?? null, $context['unlock'] ?? null);
        $instance = EmbedContext::instance($definition->key, $embed);
        $anchor = FormFlowFactory::NAME_PREFIX.$instance;

        if ($request !== null && $request->query->get($this->successParameter) === $instance && $definition->afterSubmit === AfterSubmit::Message) {
            $this->submittedForms?->markPersonal();
            $submitted = $this->submittedForms?->find($instance);

            // A file is only handed out to the visitor who sent the form: the parameter alone
            // shows the form again.
            if ($submitted !== null || $embed?->unlock === null) {
                return $this->renderSuccess($definition, $submitted, [...$context, 'turbo_frame' => $turboFrame, 'anchor' => $anchor, 'embed_context' => $embed]);
            }
        }

        $flow = $this->handledFormRegistry->get($definition->key, $instance) ?? $this->formFlowFactory->createFresh($definition, $embed);

        return $this->twig->render($this->template, [
            ...$context,
            'definition' => $definition,
            'form' => $flow->createView(),
            'form_theme' => $this->formTheme,
            'include_script' => $this->includeScript,
            'script_version' => self::scriptVersion(),
            'turbo_frame' => $turboFrame,
            // A redirect leads to another page, which has no frame to put into this one.
            'break_out_of_frame' => $turboFrame && $definition->afterSubmit === AfterSubmit::Redirect,
            'anchor' => $anchor,
            'embed_context' => $embed,
        ]);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function renderSuccess(FormDefinition $definition, ?SubmittedForm $submitted, array $context): string
    {
        $file = null;
        $event = null;

        if ($submitted !== null) {
            $unlock = $submitted->context->unlock;
            $file = $unlock !== null ? $this->unlockedFileResolver?->resolve($unlock, $definition->locale) : null;

            if (!$submitted->tracked) {
                $event = [
                    'form' => $definition->key,
                    'event' => $definition->trackingEvent ?? ($this->tracking['event_name'] ?? 'form_submitted'),
                    'context' => (object) $submitted->context->values,
                    'download' => $file?->url,
                    'plausible' => $this->tracking['plausible'] ?? false,
                    'gtm' => $this->tracking['gtm'] ?? false,
                ];
                $this->submittedForms?->markTracked($submitted->instance);
            }
        }

        return $this->twig->render($this->successTemplate, [
            ...$context,
            'definition' => $definition,
            'file' => $file,
            'submitted_event' => $event,
            'include_script' => $this->includeScript,
            'script_version' => self::scriptVersion(),
        ]);
    }

    /**
     * A short hash of the website script: part of its URL, so a browser that cached an older
     * version (one without a feature the form needs) loads the new one.
     */
    public static function scriptVersion(): string
    {
        // xxh3 over a file of a few kilobytes: cheaper than anything that would cache it.
        $hash = is_file(self::SCRIPT) ? hash_file('xxh3', self::SCRIPT) : false;

        return $hash === false ? '' : substr($hash, 0, 8);
    }

    public function definition(FormDefinition|string|int $form): ?FormDefinition
    {
        if ($form instanceof FormDefinition) {
            return $form;
        }

        $locale = $this->requestStack->getCurrentRequest()?->getLocale() ?? 'en';

        return \is_int($form) || ctype_digit($form)
            ? $this->formDefinitionProvider->getById((int) $form, $locale)
            : $this->formDefinitionProvider->getByKey($form, $locale);
    }
}
