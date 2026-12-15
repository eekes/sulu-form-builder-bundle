<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Infrastructure\Sulu\Controller;

use Eekes\Sulu\FormBuilderBundle\Application\Spam\Rules\SpamRuleValue;
use Eekes\Sulu\FormBuilderBundle\Domain\Entity\SpamRule;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\SpamRuleType;
use Eekes\Sulu\FormBuilderBundle\Domain\Repository\SpamRuleRepository;
use Sulu\Component\Security\Authentication\UserInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Form builder → Settings → Spam rules: the words, e-mail addresses, scripts and link limit the
 * "Spam rules" check blocks on every form that uses it, with how often each one caught something.
 *
 * Also posted to from a submission's modal, to add a word or address of a submission as a rule.
 * Rules are few, so the list is sorted, searched and paged here instead of by Sulu's list builder:
 * the type and the value are shown translated.
 */
final class SpamRuleController extends AbstractAdminController
{
    public const string LIST_ROUTE = 'eekes_form_builder.get_spam_rules';
    public const string DETAIL_ROUTE = 'eekes_form_builder.get_spam_rule';

    public function __construct(
        private readonly SpamRuleRepository $spamRuleRepository,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function getSecurityContext(): string
    {
        return SpamRule::SECURITY_CONTEXT;
    }

    #[Route(path: '/form-spam-rules', name: self::LIST_ROUTE, methods: ['GET'])]
    public function list(Request $request): Response
    {
        $locale = $this->userLocale($request);
        $rows = array_map(fn (SpamRule $rule): array => $this->toRow($rule, $locale), $this->spamRuleRepository->findAllInOrder());

        $search = mb_strtolower(trim($request->query->getString('search')));

        if ($search !== '') {
            $rows = array_values(array_filter(
                $rows,
                static fn (array $row): bool => str_contains(mb_strtolower($row['value'].' '.$row['type']), $search),
            ));
        }

        $sortBy = $request->query->getString('sortBy');

        if (\in_array($sortBy, ['value', 'type', 'hits', 'lastHitAt', 'createdAt', 'createdBy'], true)) {
            $direction = strtolower($request->query->getString('sortOrder')) === 'desc' ? -1 : 1;
            usort($rows, static fn (array $a, array $b): int => $direction * ($a[$sortBy] <=> $b[$sortBy]));
        }

        $limit = max(1, $request->query->getInt('limit', 50));
        $page = max(1, $request->query->getInt('page', 1));

        return $this->listResponse(
            SpamRule::RESOURCE_KEY,
            \array_slice($rows, ($page - 1) * $limit, $limit),
            $page,
            $limit,
            \count($rows),
        );
    }

    #[Route(path: '/form-spam-rules/{id}', name: self::DETAIL_ROUTE, requirements: ['id' => '\d+'], methods: ['GET'])]
    public function get(int $id): Response
    {
        return $this->json($this->toArray($this->load($id)));
    }

    #[Route(path: '/form-spam-rules', name: 'eekes_form_builder.post_spam_rule', methods: ['POST'])]
    public function post(Request $request): Response
    {
        $rule = new SpamRule(SpamRuleType::Keyword, '', $this->getUser()?->getUserIdentifier());

        return $this->apply($rule, self::payload($request), $this->userLocale($request)) ?? $this->json($this->toArray($rule), Response::HTTP_CREATED);
    }

    #[Route(path: '/form-spam-rules/{id}', name: 'eekes_form_builder.put_spam_rule', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function put(int $id, Request $request): Response
    {
        $rule = $this->load($id);

        return $this->apply($rule, self::payload($request), $this->userLocale($request)) ?? $this->json($this->toArray($rule));
    }

    #[Route(path: '/form-spam-rules/{id}', name: 'eekes_form_builder.delete_spam_rule', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id): Response
    {
        $this->spamRuleRepository->remove($this->load($id));

        return $this->noContent();
    }

    #[Route(path: '/form-spam-rules', name: 'eekes_form_builder.delete_spam_rules', methods: ['DELETE'])]
    public function deleteSelection(Request $request): Response
    {
        foreach (self::ids($request) as $id) {
            $rule = $this->spamRuleRepository->findById($id);

            if ($rule !== null) {
                $this->spamRuleRepository->remove($rule);
            }
        }

        return $this->noContent();
    }

    /**
     * Stores what the modal sent: the type, and the input of that type as the value. A rule whose
     * type or value changes is a new rule, so it starts counting again.
     *
     * @param array<mixed> $data
     *
     * @return null|JsonResponse why it cannot be stored, or null when it was
     */
    private function apply(SpamRule $rule, array $data, ?string $locale): ?JsonResponse
    {
        $type = SpamRuleType::tryFrom(\is_string($data['type'] ?? null) ? $data['type'] : '');

        if ($type === null) {
            return $this->problem('eekes_form_builder.spam_rule_invalid.type', $locale);
        }

        $input = $data[$type->value] ?? $data['value'] ?? null;
        $value = SpamRuleValue::normalize($type, is_scalar($input) ? (string) $input : '');

        if ($value === null) {
            return $this->problem(SpamRuleValue::problem($type, is_scalar($input) ? (string) $input : '') ?? 'eekes_form_builder.spam_rule_invalid.type', $locale);
        }

        $existing = $type === SpamRuleType::Links
            ? $this->firstOfType(SpamRuleType::Links)
            : $this->spamRuleRepository->findOneByTypeAndValue($type, $value);

        if ($existing !== null && $existing !== $rule) {
            return $this->problem($type === SpamRuleType::Links ? 'eekes_form_builder.spam_rule_one_links_rule' : 'eekes_form_builder.spam_rule_exists', $locale);
        }

        if ($rule->type !== $type || $rule->value !== $value) {
            $rule->hits = 0;
            $rule->lastHitAt = null;
        }

        $rule->type = $type;
        $rule->value = $value;
        $this->spamRuleRepository->save($rule);

        return null;
    }

    private function firstOfType(SpamRuleType $type): ?SpamRule
    {
        foreach ($this->spamRuleRepository->findAllInOrder() as $rule) {
            if ($rule->type === $type) {
                return $rule;
            }
        }

        return null;
    }

    private function problem(string $message, ?string $locale): JsonResponse
    {
        $text = $this->translator->trans($message, [], 'admin', $locale);

        return $this->json(['title' => $text, 'detail' => $text], Response::HTTP_BAD_REQUEST);
    }

    /**
     * @return array<string, mixed>
     */
    private function toArray(SpamRule $rule): array
    {
        return [
            'id' => $rule->id,
            'type' => $rule->type->value,
            'keyword' => $rule->type === SpamRuleType::Keyword ? $rule->value : null,
            'email' => $rule->type === SpamRuleType::Email ? $rule->value : null,
            'script' => $rule->type === SpamRuleType::Script ? $rule->value : null,
            'links' => $rule->type === SpamRuleType::Links ? (int) $rule->value : null,
            'value' => $rule->value,
            'hits' => $rule->hits,
            'lastHitAt' => $rule->lastHitAt?->format(\DATE_ATOM),
        ];
    }

    /**
     * @return array{id: int, value: string, type: string, hits: int, lastHitAt: null|string, createdAt: string, createdBy: null|string}
     */
    private function toRow(SpamRule $rule, ?string $locale): array
    {
        return [
            'id' => $rule->id,
            'value' => match ($rule->type) {
                SpamRuleType::Script => $this->translator->trans('eekes_form_builder.spam_rule_script.'.strtolower($rule->value), [], 'admin', $locale),
                SpamRuleType::Links => $this->translator->trans('eekes_form_builder.spam_rule_links_value', ['%count%' => $rule->value], 'admin', $locale),
                default => $rule->value,
            },
            'type' => $this->translator->trans('eekes_form_builder.spam_rule_type.'.$rule->type->value, [], 'admin', $locale),
            'hits' => $rule->hits,
            'lastHitAt' => $rule->lastHitAt?->format(\DATE_ATOM),
            'createdAt' => $rule->createdAt->format(\DATE_ATOM),
            'createdBy' => $rule->createdBy,
        ];
    }

    private function load(int $id): SpamRule
    {
        return $this->spamRuleRepository->findById($id) ?? throw self::notFound('spam rule', $id);
    }

    /**
     * The language of the admin user, for the texts of the list and the problems; the rules
     * themselves have none.
     */
    private function userLocale(Request $request): ?string
    {
        $user = $this->getUser();

        return $request->query->getString('userLocale') ?: ($user instanceof UserInterface ? $user->getLocale() : null);
    }
}
