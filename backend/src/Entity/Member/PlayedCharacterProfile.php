<?php

namespace App\Entity\Member;

use App\Entity\Characters;
use App\Entity\Mule;
use App\Repository\Member\PlayedCharacterProfileRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ce qu'un membre dit d'un de ses personnages joués (le principal ou une mule) : niveau,
 * éléments et stuffs Dofusbook (lot 08.1). Exactement un des deux liens est rempli (CHECK en base).
 * Suit le personnage lors de l'échange principal ↔ mule (CharactersController::performSwitch),
 * et ses stuffs avec lui.
 */
#[ORM\Entity(repositoryClass: PlayedCharacterProfileRepository::class)]
#[ORM\Table(name: 'played_character_profile')]
class PlayedCharacterProfile
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\OneToOne(targetEntity: Characters::class)]
    #[ORM\JoinColumn(name: 'character_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?Characters $character = null;

    #[ORM\OneToOne(targetEntity: Mule::class)]
    #[ORM\JoinColumn(name: 'mule_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?Mule $mule = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $level = null;

    /** @var string[] TERRE, FEU, EAU, AIR, NEUTRE */
    #[ORM\Column(type: 'json', options: ['jsonb' => true])]
    private array $elements = [];

    /**
     * L'ancien lien Dofusbook du lot 08, repris en stuff « Mon stuff » mis en avant par la
     * migration Version20261221100000. En lecture seule jusqu'à sa suppression (seconde migration,
     * sur accord de Damien) : plus rien ne l'écrit, plus rien ne le lit hors de la reprise.
     */
    #[ORM\Column(type: 'string', length: 255, nullable: true, insertable: false, updatable: false)]
    private ?string $dofusbookUrl = null;

    /** @var Collection<int, PlayedCharacterStuff> */
    #[ORM\OneToMany(targetEntity: PlayedCharacterStuff::class, mappedBy: 'profile', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
    private Collection $stuffs;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    private function __construct()
    {
        $this->stuffs = new ArrayCollection();
        $this->updatedAt = new \DateTimeImmutable();
    }

    public static function forCharacter(Characters $character): self
    {
        $p = new self();
        $p->character = $character;

        return $p;
    }

    public static function forMule(Mule $mule): self
    {
        $p = new self();
        $p->mule = $mule;

        return $p;
    }

    public function getId(): ?int { return $this->id; }
    public function getCharacter(): ?Characters { return $this->character; }
    public function getMule(): ?Mule { return $this->mule; }

    public function getLevel(): ?int { return $this->level; }
    public function setLevel(?int $level): self { $this->level = $level; return $this->touch(); }

    /** @return string[] */
    public function getElements(): array { return $this->elements; }
    /** @param string[] $elements */
    public function setElements(array $elements): self { $this->elements = array_values($elements); return $this->touch(); }

    /** @return Collection<int, PlayedCharacterStuff> dans l'ordre d'affichage */
    public function getStuffs(): Collection { return $this->stuffs; }

    public function addStuff(PlayedCharacterStuff $stuff): self
    {
        if (!$this->stuffs->contains($stuff)) {
            $this->stuffs->add($stuff);
        }

        return $this->touch();
    }

    public function removeStuff(PlayedCharacterStuff $stuff): self
    {
        $this->stuffs->removeElement($stuff);

        return $this->touch();
    }

    /** Le stuff mis en avant, ou null sans stuff. */
    public function getFeaturedStuff(): ?PlayedCharacterStuff
    {
        foreach ($this->stuffs as $stuff) {
            if ($stuff->isFeatured()) {
                return $stuff;
            }
        }

        return null;
    }

    /** Le lien du stuff mis en avant (onglet Entraide, parcours), ou null. */
    public function getFeaturedUrl(): ?string
    {
        return $this->getFeaturedStuff()?->getUrl();
    }

    /**
     * Le champ Dofusbook du parcours (spec 08.1 § 3) : le lien remplace celui du stuff mis en
     * avant, ou crée « Mon stuff » mis en avant. Le lien doit déjà avoir été validé. Le retrait
     * (lien vide) est fait par MemberProfileService, en deux écritures à cause de l'index unique
     * partiel (Doctrine passe les UPDATE avant les DELETE).
     */
    public function setFeaturedUrl(string $url): self
    {
        $featured = $this->getFeaturedStuff();
        if ($featured !== null) {
            $featured->setUrl($url);
        } else {
            // Sans stuff mis en avant, la liste est vide : il prend la première place.
            $this->addStuff((new PlayedCharacterStuff($this, PlayedCharacterStuff::DEFAULT_LABEL, $url))->setFeatured(true));
            $this->renumberStuffs();
        }

        return $this->touch();
    }

    /** Les positions suivent l'ordre de la liste : 0, 1, 2… */
    public function renumberStuffs(): void
    {
        $i = 0;
        foreach ($this->stuffs as $stuff) {
            $stuff->setPosition($i++);
        }
    }

    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }

    private function touch(): self
    {
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }
}
