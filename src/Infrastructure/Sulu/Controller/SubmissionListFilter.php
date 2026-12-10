<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Infrastructure\Sulu\Controller;

use Eekes\Sulu\FormBuilderBundle\Domain\Repository\SubmissionCriteria;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Reads the filters of Sulu's list into what the overview of every form's submissions (and of
 * every form's spam) is narrowed down to.
 *
 * @internal
 */
final class SubmissionListFilter
{
    /**
     * The filters of Sulu's list: "filter[form]=1,3", "filter[locale]=en,nl" and
     * "filter[createdAt][from]=2026-12-01 00:00" (and "to").
     */
    public static function criteria(Request $request, ?string $search, bool $spam = false): SubmissionCriteria
    {
        $filter = $request->query->all('filter');
        $createdAt = \is_array($filter['createdAt'] ?? null) ? $filter['createdAt'] : [];

        return new SubmissionCriteria(
            formIds: array_values(array_map(intval(...), array_filter(self::listFilter($filter['form'] ?? null), is_numeric(...)))),
            from: self::dateFilter($createdAt['from'] ?? null),
            to: self::dateFilter($createdAt['to'] ?? null),
            locales: self::listFilter($filter['locale'] ?? null),
            search: $search,
            spam: $spam,
        );
    }

    /**
     * @return list<string>
     */
    private static function listFilter(mixed $value): array
    {
        $values = \is_array($value) ? $value : explode(',', \is_scalar($value) ? (string) $value : '');

        return array_values(array_filter(
            array_map(static fn (mixed $item): string => \is_scalar($item) ? trim((string) $item) : '', $values),
            static fn (string $item): bool => $item !== '',
        ));
    }

    private static function dateFilter(mixed $value): ?\DateTimeImmutable
    {
        if (!\is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            throw new BadRequestHttpException(\sprintf('"%s" is not a date.', $value));
        }
    }
}
