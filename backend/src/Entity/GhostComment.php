<?php

namespace App\Entity;

use App\Repository\GhostCommentRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Message du fil de discussion d'un membre signalé, pour une manche donnée. Permet aux
 * leads d'échanger à leur rythme sans être connectés en même temps.
 *
 *  - comment     : simple réponse ;
 *  - seen_active : « Je l'ai vu actif » — compense un signalement (un seul par lead et par manche).
 */
#[ORM\Entity(repositoryClass: GhostCommentRepository::class)]
#[ORM\Table(name: "ghost_comment")]
#[ORM\Index(name: "idx_ghost_comment_round_character", columns: ["round_id", "character_id"])]
class GhostComment
{
    public const COMMENT = 'comment';
    public const SEEN_ACTIVE = 'seen_active';
    public const KINDS = [self::COMMENT, self::SEEN_ACTIVE];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: GhostRound::class)]
    #[ORM\JoinColumn(name: "round_id", nullable: false, onDelete: "CASCADE")]
    private GhostRound $round;

    #[ORM\ManyToOne(targetEntity: Characters::class)]
    #[ORM\JoinColumn(name: "character_id", nullable: false, onDelete: "CASCADE")]
    private Characters $character;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: "author_id", nullable: false, onDelete: "CASCADE")]
    private User $author;

    #[ORM\Column(type: 'string', length: 16)]
    private string $kind = self::COMMENT;

    #[ORM\Column(type: 'text')]
    private string $body;

    #[ORM\Column(type: 'datetime')]
    private \DateTimeInterface $createdAt;

    public function __construct(GhostRound $round, Characters $character, User $author, string $kind, string $body)
    {
        $this->round = $round;
        $this->character = $character;
        $this->author = $author;
        $this->kind = $kind;
        $this->body = $body;
        $this->createdAt = new \DateTime();
    }

    public function getId(): ?int { return $this->id; }
    public function getRound(): GhostRound { return $this->round; }
    public function getCharacter(): Characters { return $this->character; }
    public function getAuthor(): User { return $this->author; }
    public function getKind(): string { return $this->kind; }
    public function getBody(): string { return $this->body; }
    public function getCreatedAt(): \DateTimeInterface { return $this->createdAt; }
}
