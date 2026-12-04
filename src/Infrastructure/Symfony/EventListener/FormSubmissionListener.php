<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Infrastructure\Symfony\EventListener;

use Eekes\Sulu\FormBuilderBundle\Application\Definition\FormDefinitionProvider;
use Eekes\Sulu\FormBuilderBundle\Application\Event\StepCompletedEvent;
use Eekes\Sulu\FormBuilderBundle\Application\Form\FlowData;
use Eekes\Sulu\FormBuilderBundle\Application\Form\FormFlowFactory;
use Eekes\Sulu\FormBuilderBundle\Application\Form\HandledFormRegistry;
use Eekes\Sulu\FormBuilderBundle\Application\Rendering\SubmittedForms;
use Eekes\Sulu\FormBuilderBundle\Application\Submission\RedirectUrlResolver;
use Eekes\Sulu\FormBuilderBundle\Application\Submission\SubmissionContext;
use Eekes\Sulu\FormBuilderBundle\Application\Submission\SubmissionProcessor;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\AfterSubmit;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\EmbedContext;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\FormDefinition;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Form\Flow\ButtonFlowInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Handles a form submission before Sulu renders the page it was posted to.
 *
 * A form posts back to the page it is on. Handling it here, rather than while the template
 * renders, is what makes a redirect possible after the last step; a step that is invalid or not
 * the last one is handed to the Twig function through HandledFormRegistry, and the page renders
 * as usual with the errors or the next step in it.
 *
 * After the last step the visitor is always redirected (post/redirect/get), also for a success
 * message: refreshing the page then shows the message again instead of sending the form twice.
 * The session remembers the submission (SubmittedForms), so what the message hands out - a file,
 * a tracking event - depends on having sent the form, not on the query parameter.
 */
final readonly class FormSubmissionListener
{
    public function __construct(
        private FormDefinitionProvider $formDefinitionProvider,
        private FormFlowFactory $formFlowFactory,
        private HandledFormRegistry $handledFormRegistry,
        private SubmissionProcessor $submissionProcessor,
        private RedirectUrlResolver $redirectUrlResolver,
        private EventDispatcherInterface $eventDispatcher,
        private string $successParameter,
        private ?SubmittedForms $submittedForms = null,
    ) {
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest() || !$request->isMethod('POST')) {
            return;
        }

        foreach ($this->submittedFormKeys($request) as $key) {
            $definition = $this->formDefinitionProvider->getByKey($key, $request->getLocale());

            if ($definition === null) {
                continue;
            }

            $response = $this->handle($definition, $request);

            if ($response !== null) {
                $event->setResponse($response);

                return;
            }
        }
    }

    /**
     * Answers an invalid step with 422, which is what Turbo and most fetch-based form libraries
     * expect before they render the response in place. A page with a success message depends on
     * the visitor's session, so no shared cache may keep it.
     */
    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $response = $event->getResponse();

        if ($response->getStatusCode() === Response::HTTP_OK && $this->handledFormRegistry->hasInvalid()) {
            $response->setStatusCode(Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($this->submittedForms?->isPersonal() === true) {
            $response->setPrivate();
            $response->setMaxAge(0);
            $response->headers->addCacheControlDirective('no-store');
            $response->headers->removeCacheControlDirective('s-maxage');
            // Sulu's own cache reads its lifetime from this header, whatever Cache-Control says.
            $response->headers->remove('X-Reverse-Proxy-TTL');
        }
    }

    private function handle(FormDefinition $definition, Request $request): ?Response
    {
        $embed = $this->formFlowFactory->submittedContext($definition, $request);
        $instance = EmbedContext::instance($definition->key, $embed);
        $flow = $this->formFlowFactory->createForRequest($definition, $request, $embed);
        $currentStep = $flow->getCursor()->getCurrentStep();

        $flow->handleRequest($request);

        if (!$flow->isSubmitted()) {
            $this->handledFormRegistry->set($definition->key, $flow, $instance);

            return null;
        }

        $context = SubmissionContext::fromRequest($request, $embed);
        $button = $flow->getClickedButton();

        // Moving on can also finish the flow: "next" on a step after which every remaining step
        // is skipped by its condition ends the form right there.
        $stepForm = $flow->isFinished() ? $flow : $flow->getStepForm();

        if ($flow->isFinished()) {
            $data = $flow->getData();
            $result = $this->submissionProcessor->process($definition, \is_array($data) ? $data : [], $context);

            if ($definition->afterSubmit === AfterSubmit::Message) {
                $this->submittedForms?->remember($instance, $embed, $result->submission->isPersisted() ? $result->submission->id : null);
            }

            return $result->response ?? new RedirectResponse($this->targetUrl($definition, $request, $instance));
        }

        if ($flow->isValid() && $button instanceof ButtonFlowInterface && $button->isNextAction()) {
            $step = $definition->step($currentStep);
            $data = $flow->getData();

            if ($step !== null) {
                $this->eventDispatcher->dispatch(new StepCompletedEvent($definition, $step, FlowData::values(\is_array($data) ? $data : []), $context));
            }
        }

        $this->handledFormRegistry->set($definition->key, $stepForm, $instance);

        return null;
    }

    private function targetUrl(FormDefinition $definition, Request $request, string $instance): string
    {
        if ($definition->afterSubmit === AfterSubmit::Redirect) {
            $url = $this->redirectUrlResolver->resolve($definition);

            if ($url !== null) {
                return $url;
            }
        }

        $query = $request->query->all();
        $query[$this->successParameter] = $instance;

        return $request->getSchemeAndHttpHost().$request->getBaseUrl().$request->getPathInfo().'?'.http_build_query($query).'#'.FormFlowFactory::NAME_PREFIX.$instance;
    }

    /**
     * @return list<string>
     */
    private function submittedFormKeys(Request $request): array
    {
        $keys = [];

        foreach ([...array_keys($request->request->all()), ...array_keys($request->files->all())] as $name) {
            if (str_starts_with($name, FormFlowFactory::NAME_PREFIX)) {
                $keys[] = substr($name, \strlen(FormFlowFactory::NAME_PREFIX));
            }
        }

        return array_values(array_unique($keys));
    }
}
