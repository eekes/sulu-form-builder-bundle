<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Domain\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Eekes\Sulu\FormBuilderBundle\Domain\Entity\Form;
use Eekes\Sulu\FormBuilderBundle\Domain\Entity\Submission;

/**
 * @extends ServiceEntityRepository<Submission>
 */
class SubmissionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Submission::class);
    }

    public function save(Submission $submission, bool $flush = true): void
    {
        $this->getEntityManager()->persist($submission);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Submission $submission, bool $flush = true): void
    {
        $this->getEntityManager()->remove($submission);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findById(int $id): ?Submission
    {
        return $this->find($id);
    }

    /**
     * One page of the submissions of a form, newest first unless asked otherwise: the real ones,
     * or with $spam the blocked ones.
     *
     * @return list<Submission>
     */
    public function findPage(int $formId, int $page, int $limit, ?string $search = null, string $sortOrder = 'desc', bool $spam = false): array
    {
        /** @var list<Submission> $result */
        $result = $this->pageQuery($formId, $search, $spam)
            ->orderBy('submission.createdAt', strtolower($sortOrder) === 'asc' ? 'ASC' : 'DESC')
            ->addOrderBy('submission.id', strtolower($sortOrder) === 'asc' ? 'ASC' : 'DESC')
            ->setFirstResult(max(0, $page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * One page of the submissions of every form - the real ones, or the blocked ones when the
     * criteria ask for spam - newest first unless asked otherwise, with their form loaded along.
     *
     * @return list<Submission>
     */
    public function findOverviewPage(SubmissionCriteria $criteria, int $page, int $limit, string $sortOrder = 'desc'): array
    {
        $direction = strtolower($sortOrder) === 'asc' ? 'ASC' : 'DESC';

        /** @var list<Submission> $result */
        $result = $this->overviewQuery($criteria)
            ->addSelect('form')
            ->orderBy('submission.createdAt', $direction)
            ->addOrderBy('submission.id', $direction)
            ->setFirstResult(max(0, $page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $result;
    }

    public function countOverview(SubmissionCriteria $criteria): int
    {
        return (int) $this->overviewQuery($criteria)
            ->select('COUNT(submission.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * The languages submissions came in - the real ones, or with $spam the blocked ones - for the
     * filter of the overview.
     *
     * @return list<string>
     */
    public function locales(bool $spam = false): array
    {
        /** @var list<array{locale: string}> $rows */
        $rows = $this->createQueryBuilder('submission')
            ->select('DISTINCT submission.locale AS locale')
            ->where('submission.spam = :spam')
            ->setParameter('spam', $spam)
            ->orderBy('submission.locale')
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, 'locale');
    }

    public function countForForm(int $formId, ?string $search = null, bool $spam = false): int
    {
        return (int) $this->pageQuery($formId, $search, $spam)
            ->select('COUNT(submission.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @param list<int> $ids
     *
     * @return list<Submission>
     */
    public function findByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->findBy(['id' => $ids]);
    }

    /**
     * Every submission of a form, one at a time, so a form with many of them fits in memory.
     *
     * @return iterable<Submission>
     */
    public function iterateByForm(Form|int $form): iterable
    {
        /** @var iterable<Submission> $submissions */
        $submissions = $this->createQueryBuilder('submission')
            ->where('submission.form = :form')
            ->setParameter('form', $form)
            ->getQuery()
            ->toIterable();

        return $submissions;
    }

    /**
     * The spam older than a moment that an editor moved there by hand: unlike a caught submission
     * it can have files, to be deleted before deleteSpamOlderThan() removes the rows.
     *
     * @return iterable<Submission>
     */
    public function findMarkedAsSpamByHandOlderThan(\DateTimeImmutable $before): iterable
    {
        /** @var iterable<Submission> $submissions */
        $submissions = $this->createQueryBuilder('submission')
            ->where('submission.spam = true')
            ->andWhere('submission.spamCheck = :byHand')
            ->andWhere('submission.createdAt < :before')
            ->setParameter('byHand', Submission::SPAM_CHECK_BY_HAND)
            ->setParameter('before', $before)
            ->getQuery()
            ->toIterable();

        return $submissions;
    }

    /**
     * Deletes blocked submissions older than a moment. A caught one never keeps files; delete those
     * of findMarkedAsSpamByHandOlderThan() first.
     *
     * @return int how many there were
     */
    public function deleteSpamOlderThan(\DateTimeImmutable $before, bool $dryRun = false): int
    {
        $queryBuilder = $this->createQueryBuilder('submission')
            ->where('submission.spam = true')
            ->andWhere('submission.createdAt < :before')
            ->setParameter('before', $before);

        if ($dryRun) {
            return (int) $queryBuilder->select('COUNT(submission.id)')->getQuery()->getSingleScalarResult();
        }

        $deleted = $queryBuilder->delete()->getQuery()->execute();

        return \is_int($deleted) ? $deleted : 0;
    }

    /**
     * The context keys the latest submissions of a form were embedded with: the extra columns of
     * its list ("which download scores best").
     *
     * @return list<string>
     */
    public function contextKeys(int $formId, int $latest = 500): array
    {
        $rows = $this->createQueryBuilder('submission')
            ->select('submission.context AS context')
            ->where('IDENTITY(submission.form) = :formId')
            ->andWhere('submission.context IS NOT NULL')
            ->setParameter('formId', $formId)
            ->orderBy('submission.id', 'DESC')
            ->setMaxResults($latest)
            ->getQuery()
            ->getArrayResult();
        $keys = [];

        foreach ($rows as $row) {
            $context = \is_array($row) ? ($row['context'] ?? null) : null;

            foreach (\is_array($context) ? array_keys($context) : [] as $key) {
                if (\is_string($key)) {
                    $keys[$key] = true;
                }
            }
        }

        $keys = array_keys($keys);
        sort($keys);

        return $keys;
    }

    private function overviewQuery(SubmissionCriteria $criteria): QueryBuilder
    {
        $queryBuilder = $this->createQueryBuilder('submission')
            ->innerJoin('submission.form', 'form')
            ->where('submission.spam = :spam')
            ->setParameter('spam', $criteria->spam);

        if ($criteria->formIds !== []) {
            $queryBuilder->andWhere('form.id IN (:formIds)')->setParameter('formIds', $criteria->formIds);
        }

        if ($criteria->locales !== []) {
            $queryBuilder->andWhere('submission.locale IN (:locales)')->setParameter('locales', $criteria->locales);
        }

        if ($criteria->from !== null) {
            $queryBuilder->andWhere('submission.createdAt >= :from')->setParameter('from', $criteria->from);
        }

        if ($criteria->to !== null) {
            $queryBuilder->andWhere('submission.createdAt <= :to')->setParameter('to', $criteria->to);
        }

        if ($criteria->search !== null && trim($criteria->search) !== '') {
            $queryBuilder
                ->andWhere('submission.searchText LIKE :search')
                ->setParameter('search', '%'.addcslashes(mb_strtolower(trim($criteria->search)), '%_').'%');
        }

        return $queryBuilder;
    }

    private function pageQuery(int $formId, ?string $search, bool $spam = false): QueryBuilder
    {
        $queryBuilder = $this->createQueryBuilder('submission')
            ->where('IDENTITY(submission.form) = :formId')
            ->andWhere('submission.spam = :spam')
            ->setParameter('formId', $formId)
            ->setParameter('spam', $spam);

        if ($search !== null && trim($search) !== '') {
            $queryBuilder
                ->andWhere('submission.searchText LIKE :search')
                ->setParameter('search', '%'.addcslashes(mb_strtolower(trim($search)), '%_').'%');
        }

        return $queryBuilder;
    }
}
