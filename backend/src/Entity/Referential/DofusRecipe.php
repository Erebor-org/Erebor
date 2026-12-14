<?php

namespace App\Entity\Referential;

use Doctrine\ORM\Mapping as ORM;

/**
 * La recette d'un objet (Chaîne d'artisan), copiée depuis dofusdb : `ingredients` = [{itemId,
 * qty}].
 */
#[ORM\Entity]
#[ORM\Table(name: 'dofus_recipe')]
#[ORM\Index(name: 'idx_dofus_recipe_job', columns: ['job_id'])]
class DofusRecipe
{
    #[ORM\Id]
    #[ORM\Column(name: 'result_id', type: 'integer')]
    private int $resultId;

    #[ORM\Column(name: 'job_id', type: 'integer', nullable: true)]
    private ?int $jobId = null;

    #[ORM\Column(name: 'ingredients', type: 'json', options: ['jsonb' => true])]
    private array $ingredients = [];

    #[ORM\Column(name: 'is_active', type: 'boolean', options: ['default' => true])]
    private bool $isActive;

    #[ORM\Column(name: 'synced_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $syncedAt;

    public function __construct(int $resultId, bool $isActive, \DateTimeImmutable $syncedAt)
    {
        $this->resultId = $resultId;
        $this->isActive = $isActive;
        $this->syncedAt = $syncedAt;
    }

    public function getResultId(): int
    {
        return $this->resultId;
    }

    public function getJobId(): ?int
    {
        return $this->jobId;
    }

    public function setJobId(?int $jobId): static
    {
        $this->jobId = $jobId;

        return $this;
    }

    public function getIngredients(): array
    {
        return $this->ingredients;
    }

    public function setIngredients(array $ingredients): static
    {
        $this->ingredients = $ingredients;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }

    public function getSyncedAt(): \DateTimeImmutable
    {
        return $this->syncedAt;
    }

    public function setSyncedAt(\DateTimeImmutable $syncedAt): static
    {
        $this->syncedAt = $syncedAt;

        return $this;
    }
}
