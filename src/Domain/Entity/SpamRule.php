<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Domain\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\SpamRuleType;
use Eekes\Sulu\FormBuilderBundle\Domain\Repository\SpamRuleRepository;

/**
 * One rule of the "Spam rules" check: a blocked word, e-mail address or domain, writing system,
 * or the most links a submission may hold. Rules apply to every form that has the check switched
 * on, and count how often they caught something.
 */
#[ORM\Entity(repositoryClass: SpamRuleRepository::class)]
#[ORM\Table(name: 'eekes_form_spam_rule')]
#[ORM\UniqueConstraint(name: 'uniq_eekes_form_spam_rule', columns: ['type', 'value'])]
class SpamRule
{
    final public const string RESOURCE_KEY = 'eekes_form_spam_rules';
    final public const string LIST_KEY = 'eekes_form_spam_rules';
    final public const string FORM_KEY = 'eekes_form_spam_rule_details';

    /**
     * Form builder → Settings → Spam rules. Its own permission: a rule blocks submissions of every
     * form at once.
     */
    final public const string SECURITY_CONTEXT = 'sulu.form_builder.spam_rules';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public int $id;

    /**
     * How many submissions the rule caught.
     */
    #[ORM\Column]
    public int $hits = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $lastHitAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public \DateTimeImmutable $createdAt;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $createdBy = null;

    #[ORM\Column(length: 16, enumType: SpamRuleType::class)]
    public SpamRuleType $type;

    /**
     * The word or phrase, the address or domain, the name of the script, or the number of links,
     * as SpamRuleValue::normalize() made it.
     */
    #[ORM\Column(length: 255)]
    public string $value;

    public function __construct(SpamRuleType $type, string $value, ?string $createdBy = null)
    {
        $this->type = $type;
        $this->value = $value;
        $this->createdBy = $createdBy;
        $this->createdAt = new \DateTimeImmutable();
    }
}
