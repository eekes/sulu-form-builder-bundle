<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Domain\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Eekes\Sulu\FormBuilderBundle\Domain\Entity\SpamRule;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\SpamRuleType;

/**
 * @extends ServiceEntityRepository<SpamRule>
 */
class SpamRuleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SpamRule::class);
    }

    public function save(SpamRule $rule, bool $flush = true): void
    {
        $this->getEntityManager()->persist($rule);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(SpamRule $rule, bool $flush = true): void
    {
        $this->getEntityManager()->remove($rule);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findById(int $id): ?SpamRule
    {
        return $this->find($id);
    }

    /**
     * Every rule, in the order the check tries them: by type, then oldest first.
     *
     * @return list<SpamRule>
     */
    public function findAllInOrder(): array
    {
        $rules = $this->findBy([], ['id' => 'ASC']);
        $order = array_flip(array_map(static fn (SpamRuleType $type): string => $type->value, SpamRuleType::cases()));
        usort($rules, static fn (SpamRule $a, SpamRule $b): int => $order[$a->type->value] <=> $order[$b->type->value]);

        return $rules;
    }

    public function findOneByTypeAndValue(SpamRuleType $type, string $value): ?SpamRule
    {
        return $this->findOneBy(['type' => $type, 'value' => $value]);
    }

    /**
     * Counts a catch in the database itself, so two submissions caught at the same moment both
     * count, and without flushing whatever else the entity manager holds.
     */
    public function recordHit(SpamRule $rule): void
    {
        $this->getEntityManager()->createQuery(
            'UPDATE '.SpamRule::class.' r SET r.hits = r.hits + 1, r.lastHitAt = :now WHERE r.id = :id',
        )
            ->setParameter('now', new \DateTimeImmutable(), Types::DATETIME_IMMUTABLE)
            ->setParameter('id', $rule->id)
            ->execute();
    }
}
