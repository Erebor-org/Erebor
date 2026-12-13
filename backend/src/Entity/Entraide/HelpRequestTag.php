<?php

namespace App\Entity\Entraide;

use Doctrine\ORM\Mapping as ORM;

/** Une étiquette d'une demande (vocabulaire fermé, par type : EntraideVocabulary::TAGS). */
#[ORM\Entity]
#[ORM\Table(name: 'help_request_tag')]
class HelpRequestTag
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: HelpRequest::class, inversedBy: 'tags')]
    #[ORM\JoinColumn(name: 'request_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private HelpRequest $request;

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 12)]
    private string $code;

    public function __construct(HelpRequest $request, string $code)
    {
        $this->request = $request;
        $this->code = $code;
    }

    public function getRequest(): HelpRequest { return $this->request; }
    public function getCode(): string { return $this->code; }
}
