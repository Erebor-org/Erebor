<?php

namespace App\Entity\Events;

use App\Events\EventVocabulary as V;
use Doctrine\ORM\Mapping as ORM;

/** Une option du vote du prochain type. */
#[ORM\Entity]
#[ORM\Table(name: 'community_event_type_option')]
#[ORM\Index(name: 'idx_community_event_type_option_poll', columns: ['poll_id'])]
class TypeOption
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: TypePoll::class)]
    #[ORM\JoinColumn(name: 'poll_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private TypePoll $poll;

    #[ORM\Column(type: 'string', length: V::TYPE_OPTION_MAX)]
    private string $label;

    #[ORM\Column(type: 'smallint')]
    private int $position;

    public function __construct(TypePoll $poll, string $label, int $position)
    {
        $this->poll = $poll;
        $this->label = $label;
        $this->position = $position;
    }

    public function getId(): ?int { return $this->id; }
    public function getPoll(): TypePoll { return $this->poll; }
    public function getLabel(): string { return $this->label; }
    public function getPosition(): int { return $this->position; }
}
