<?php

namespace App\Controller;

use App\Taverne\Season\ChampionService;
use App\Entity\Characters;
use App\Entity\GuildEvent;
use App\Entity\Mule;
use App\EventListener\GuildEventListener;
use App\Repository\CharactersRepository;
use App\Repository\RanksRepository; // Ensure this is correctly imported
use App\Repository\MuleRepository; // Added for switchWithMule
use App\Service\NotificationService;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use App\Notification\DisplayNames;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use App\Repository\BlacklistRepository;
use App\Validation\MemberFields;
use App\Registre\ChronicleQueries;
use App\Registre\PseudoRegistry;
use Symfony\Contracts\HttpClient\HttpClientInterface;


class CharactersController extends AbstractController
{    
    private HttpClientInterface $httpClient;
    private NotificationService $notificationService;

    public function __construct(HttpClientInterface $httpClient, NotificationService $notificationService, private readonly ChampionService $champions)
    {
        $this->httpClient = $httpClient;
        $this->notificationService = $notificationService;
    }

    /** Enroleur et plus, ou le membre lui-même (page profil). */
    private function canEditCharacter(Characters $character): bool
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            return true;
        }
        $user = $this->getUser();

        return $user instanceof \App\Entity\User
            && $user->getCharacterId() !== null
            && $user->getCharacterId() === $character->getId();
    }

    /**
     * Change le recruteur d'un membre. Obligatoire : null/vide refusé. Un recruteur archivé n'est
     * accepté que s'il l'est déjà (on ne bloque pas la correction de la date d'un ancien membre).
     */
    private function assignRecruiter(Characters $character, mixed $recruiterId, CharactersRepository $repository): ?string
    {
        if (empty($recruiterId) || !is_numeric($recruiterId)) {
            return 'Le recruteur est obligatoire.';
        }
        $recruiter = $repository->find((int) $recruiterId);
        if (!$recruiter) {
            return 'Recruteur introuvable.';
        }
        if ($recruiter->getId() === $character->getId()) {
            return 'Un personnage ne peut pas être son propre recruteur.';
        }
        if ($recruiter->isArchived() && $character->getRecruiter()?->getId() !== $recruiter->getId()) {
            return 'Ce recruteur est archivé.';
        }
        $character->setRecruiter($recruiter);

        return null;
    }

    private static function trimmedString(mixed $value): ?string
    {
        return MemberFields::text($value);
    }

    private static function normalizedClass(mixed $value): ?string
    {
        return MemberFields::className($value);
    }

    /** Mule telle que l'API la renvoie : jamais l'entité brute (elle remonte au personnage principal et à ses notes). */
    private function formatMule(Mule $mule): array
    {
        return [
            'id' => $mule->getId(),
            'pseudo' => $mule->getPseudo(),
            'ankamaPseudo' => $mule->getAnkamaPseudo(),
            'class' => $mule->getClass(),
            'sex' => $mule->getDisplaySex(),
            'isArchived' => $mule->isArchived(),
        ];
    }

    /** Fiche renvoyée par la liste et le détail ; les notes de gestion sont réservées aux Enroleurs et plus. */
    private function formatCharacter(Characters $character, bool $withNotes): array
    {
        $muleList = array_values(array_map(fn (Mule $mule) => $this->formatMule($mule), $character->getMules()->toArray()));

        $data = [
            'id' => $character->getId(),
            'pseudo' => $character->getPseudo(),
            'ankamaPseudo' => $character->getAnkamaPseudo(),
            'class' => $character->getClass(),
            'sex' => $character->getDisplaySex(),
            'createdAt' => $character->getRecruitedAt()?->format('Y-m-d'),
            'isArchived' => $character->isArchived(),
            'recruiter' => $character->getRecruiter() ? [
                'id' => $character->getRecruiter()->getId(),
                'pseudo' => $character->getRecruiter()->getPseudo(),
                'class' => $character->getRecruiter()->getClass(),
                'sex' => $character->getRecruiter()->getDisplaySex(),
            ] : null,
            'rank' => $character->getRank() ? [
                'id' => $character->getRank()->getId(),
                'name' => $character->getRank()->getName(),
                'requiredDays' => $character->getRank()->getRequiredDays(),
                'lead' => $character->getRank()->getLead(),
                'recruiter' => $character->getRank()->getRecruiter(),
            ] : null,
            'mules' => $muleList,
            // La couronne des champions du mois d'avant (spec 10.1, § 11) : une table en cache.
            'crown' => $this->champions->crownOf($character->getId()),
        ];
        if ($withNotes) {
            $data['notes'] = $character->getNotes();
        }

        return $data;
    }

    // Réservée aux comptes connectés. À l'entrée du site, on tape son pseudo (POST /entree/recherche)
    // (AuthController), qui ne renvoie ni pseudo Ankama, ni mules, ni membres archivés.
    #[Route('/characters/', name: 'characters_list', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function getAllCharacters(CharactersRepository $repository, EntityManagerInterface $em): JsonResponse
    {
        // Notes de gestion : Enroleurs et plus seulement.
        $withNotes = $this->isGranted('ROLE_ADMIN');

        // Force refresh from database by clearing entity manager cache
        $em->clear();
        
        // Fetch characters ordered by rank.requiredDays
        $characters = $repository->createQueryBuilder('c')
            ->leftJoin('c.rank', 'r')
            ->leftJoin('c.recruiter', 'recruiter')
            ->leftJoin('c.mules', 'mules')
            ->addSelect('r', 'recruiter', 'mules')
            ->orderBy('r.requiredDays', 'DESC')
            ->addOrderBy('c.recruitedAt', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->getQuery()
            ->setCacheable(false) // Disable query cache
            ->getResult();

        $formattedCharacters = array_map(fn (Characters $character) => $this->formatCharacter($character, $withNotes), $characters);

        return $this->json($formattedCharacters, 200, [], [
            'groups' => 'characters_list',
            'circular_reference_handler' => fn($object) => $object->getId(),
        ]);
    }

    #[Route('/characters', name: 'characters_create', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function create(
        Request $request,
        EntityManagerInterface $em,
        RanksRepository $ranksRepository,
        CharactersRepository $charactersRepository,
        BlacklistRepository $blacklistRepository,
        PseudoRegistry $pseudoRegistry
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Corps de requête JSON invalide.'], 400);
        }

        // Champs obligatoires du personnage principal : le front les exige, le serveur aussi
        // (un appel direct ou un front défaillant ne doit pas créer un membre incomplet).
        $pseudo = self::trimmedString($data['pseudo'] ?? null);
        $ankamaPseudo = self::trimmedString($data['ankamaPseudo'] ?? null);
        $class = self::normalizedClass($data['class'] ?? null);
        if ($pseudo === null) {
            return $this->json(['error' => 'Le pseudo est obligatoire.'], 400);
        }
        if ($ankamaPseudo === null) {
            return $this->json(['error' => 'Le pseudo Ankama est obligatoire.'], 400);
        }
        if ($class === null) {
            return $this->json(['error' => 'La classe est obligatoire et doit être une classe valide.'], 400);
        }
        if (empty($data['recruiterId']) || !is_numeric($data['recruiterId'])) {
            return $this->json(['error' => 'Le recruteur est obligatoire.'], 400);
        }
        if (empty($data['recruitedAt'])) {
            return $this->json(['error' => 'La date de recrutement est obligatoire.'], 400);
        }
        if ($blacklistRepository->matchesPseudo($pseudo) || $blacklistRepository->matchesAnkamaPseudo($ankamaPseudo)) {
            return $this->json(['error' => 'Ce personnage est blacklisté.'], 400);
        }

        $mulesData = [];
        if (isset($data['mules'])) {
            if (!is_array($data['mules'])) {
                return $this->json(['error' => 'Le champ "mules" doit être une liste.'], 400);
            }
            foreach ($data['mules'] as $index => $muleData) {
                $mulePseudo = self::trimmedString($muleData['pseudo'] ?? null);
                $muleAnkama = self::trimmedString($muleData['ankamaPseudo'] ?? null);
                $muleClass = self::normalizedClass($muleData['class'] ?? null);
                if ($mulePseudo === null || $muleAnkama === null || $muleClass === null) {
                    return $this->json(['error' => sprintf('Mule n°%d incomplète : pseudo, pseudo Ankama et classe sont obligatoires.', $index + 1)], 400);
                }
                if ($blacklistRepository->matchesPseudo($mulePseudo) || $blacklistRepository->matchesAnkamaPseudo($muleAnkama)) {
                    return $this->json(['error' => sprintf('La mule "%s" est blacklistée.', $mulePseudo)], 400);
                }
                $mulesData[] = ['pseudo' => $mulePseudo, 'ankamaPseudo' => $muleAnkama, 'class' => $muleClass];
            }
        }

        // Pseudo unique (personnages et mules, actifs ou archivés) : 409 avec le porteur actuel,
        // pour que le registre propose sa fiche ou sa réintégration.
        $seen = [];
        foreach (array_merge([$pseudo], array_column($mulesData, 'pseudo')) as $candidate) {
            $key = mb_strtolower($candidate);
            if (isset($seen[$key])) {
                return $this->json(['error' => sprintf('Le pseudo « %s » est saisi deux fois.', $candidate)], 400);
            }
            $seen[$key] = true;
            if ($found = $pseudoRegistry->find($candidate)) {
                return $this->json(PseudoRegistry::conflict($found), 409);
            }
        }

        $recruiter = $charactersRepository->find((int) $data['recruiterId']);
        if (!$recruiter || $recruiter->isArchived()) {
            return $this->json(['error' => 'Recruteur introuvable ou archivé.'], 400);
        }

        try {
            $recruitedAt = new \DateTime($data['recruitedAt']);
    
            if ($recruitedAt > new \DateTime()) {
                return $this->json(['error' => 'The creation date cannot be in the future'], 400);
            }
        } catch (\Exception $e) {
            return $this->json(['error' => 'Invalid creation date format'], 400);
        }

        // Calcul de la différence de jours
        $now = new \DateTime();
        $daysDifference = $recruitedAt->diff($now)->days;
        // Ensure minimum 1 day difference
        if ($daysDifference === 0) {
            $daysDifference = 1;
        }
        // Rang d'ancienneté classique (jamais un rang de fonction lead, attribué à part par les Meneurs)
        $rank = $ranksRepository->findClassicRankForDays($daysDifference);

        if (!$rank || $rank === 0) {
            return $this->json(['error' => 'No suitable rank found'], 404);
        }

        // Créer le personnage principal
        $character = new Characters();
        // userId / isArchived ne viennent jamais du client : un import crée un membre actif, non lié.
        $character->setPseudo($pseudo)
                ->setAnkamaPseudo($ankamaPseudo)
                ->setClass($class)
                ->setRecruitedAt($recruitedAt)
                ->setRank($rank)
                ->setIsArchived(false)
                ->setNotes(is_string($data['notes'] ?? null) ? $data['notes'] : null)
                ->setRecruiter($recruiter);

        // Persister le personnage principal
        $em->persist($character);
        
        // Traiter les mules si elles sont présentes
        if (count($mulesData) > 0) {
            foreach ($mulesData as $muleData) {
                // Créer une nouvelle mule
                $mule = new Mule();
                $mule->setPseudo($muleData['pseudo'])
                     ->setAnkamaPseudo($muleData['ankamaPseudo'])
                     ->setClass($muleData['class'])
                     ->setIsArchived(false)
                     ->setMainCharacter($character);
                
                // Persister la mule
                $em->persist($mule);
                
                // We don't send mule notification here since this is part of a new character creation
                // Mule notifications are only sent when adding mules to existing characters (in MuleController)
            }
        }
        
        // Exécuter les requêtes en base de données
        $em->flush();
        
        // Refresh the character entity to ensure all relationships are loaded
        $em->refresh($character);
        
        // Préparer la réponse avec le personnage principal et ses mules
        $response = [
            'id' => $character->getId(),
            'pseudo' => $character->getPseudo(),
            'ankamaPseudo' => $character->getAnkamaPseudo(),
            'class' => $character->getClass(),
            'sex' => $character->getDisplaySex(),
            'createdAt' => $character->getRecruitedAt()?->format('Y-m-d'),
            'isArchived' => $character->isArchived(),
            'recruiter' => $character->getRecruiter() ? [
                'id' => $character->getRecruiter()->getId(),
                'pseudo' => $character->getRecruiter()->getPseudo(),
                'class' => $character->getRecruiter()->getClass(),
                'sex' => $character->getRecruiter()->getDisplaySex(),
            ] : null,
            'rank' => $character->getRank() ? [
                'id' => $character->getRank()->getId(),
                'name' => $character->getRank()->getName(),
                'requiredDays' => $character->getRank()->getRequiredDays(),
                'lead' => $character->getRank()->getLead(),
                'recruiter' => $character->getRank()->getRecruiter(),
            ] : null,
            'mules' => [],
            'notes' => $character->getNotes(),
        ];
        
        // Ajouter les mules à la réponse
        $mules = $character->getMules();
        if ($mules->count() > 0) {
            foreach ($mules as $mule) {
                $response['mules'][] = [
                    'id' => $mule->getId(),
                    'pseudo' => $mule->getPseudo(),
                    'ankamaPseudo' => $mule->getAnkamaPseudo(),
                    'class' => $mule->getClass(),
                    'sex' => $mule->getDisplaySex(),
                    'isArchived' => $mule->isArchived()
                ];
            }
        }
        
        // Send notification after ensuring all relationships are loaded
        $this->notificationService->notify('character_import', $character);

        return $this->json($response, 200, [], [
            'groups' => 'characters_list',
            'circular_reference_handler' => function ($object) {
                return $object->getId();
            }
        ]);
        
    }

    #[Route('/characters/recruiters', name: 'characters_with_recruiter_rank', methods: ['GET'])]
    public function getCharactersWithRecruiterRank(CharactersRepository $repository): JsonResponse
    {
        // Query pour trouver tous les personnages avec un rank ayant recruiter = true
        $characters = $repository->createQueryBuilder('c')
            ->join('c.rank', 'r') // Faire une jointure avec la table Rank
            ->where('r.recruiter = :recruiter') // Condition : recruiter = true
            ->setParameter('recruiter', true)
            ->orderBy('c.id', 'ASC') // Tri par ID de personnage en ordre croissant
            ->getQuery()
            ->getResult();

        // Format des données à retourner
        $formattedCharacters = array_map(function ($character) {
            return [
                'id' => $character->getId(),
                'pseudo' => $character->getPseudo(),
                'class' => $character->getClass(),
                'sex' => $character->getDisplaySex(),
                'rank' => $character->getRank() ? [
                    'id' => $character->getRank()->getId(),
                    'name' => $character->getRank()->getName(),
                    'requiredDays' => $character->getRank()->getRequiredDays(),
                    'lead' => $character->getRank()->getLead(),
                    'recruiter' => $character->getRank()->getRecruiter(),
                ] : null,
            ];
        }, $characters);

        return $this->json($formattedCharacters, 200, [], [
            'groups' => 'characters_list',
            'circular_reference_handler' => function ($object) {
                return $object->getId();
            }
        ]);
    }

    /**
     * Registre d'enrôlement : ce pseudo est-il déjà connu ? Personnages et mules, actifs ou
     * archivés. Contrôle en direct seulement : POST /characters et POST /mules refusent eux-mêmes
     * un doublon (409).
     */
    #[Route('/characters/lookup', name: 'characters_lookup', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function lookup(Request $request, PseudoRegistry $pseudoRegistry): JsonResponse
    {
        $pseudo = MemberFields::text($request->query->get('pseudo'));
        if ($pseudo === null) {
            return $this->json(['error' => 'Le paramètre « pseudo » est obligatoire.'], 400);
        }

        return $this->json($pseudoRegistry->find($pseudo) ?? ['status' => 'unknown', 'pseudo' => $pseudo]);
    }

    /**
     * Chronique d'un membre : arrivée, montées de palier, journal. Avertissements et
     * signalements fantômes réservés à la table ronde (ROLE_SUPER_ADMIN), filtrés ici.
     */
    #[Route('/characters/{id<\d+>}/chronicle', name: 'character_chronicle', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function chronicle(int $id, CharactersRepository $repository, ChronicleQueries $chronicle): JsonResponse
    {
        if (!$repository->find($id)) {
            return $this->json(['error' => 'Membre introuvable.'], 404);
        }

        return $this->json($chronicle->forCharacter($id, new \DateTimeImmutable(), $this->isGranted('ROLE_SUPER_ADMIN')));
    }

    #[Route('/characters/{id<\d+>}/mules', name: 'character_mules', methods: ['GET'])]
    public function getCharacterMules(Characters $character): JsonResponse
    {
        return $this->json(array_values(array_map(
            fn (Mule $mule) => $this->formatMule($mule),
            $character->getMules()->toArray()
        )));
    }
    
    #[Route('/characters/{id}/archive', name: 'characters_update_isArchived', methods: ['PUT'])]
    #[IsGranted('ROLE_ADMIN')]
    public function updateIsArchived(
        Request $request,
        CharactersRepository $repository,
        EntityManagerInterface $em,
        DisplayNames $names,
        int $id,
        #[CurrentUser] ?User $user = null
    ): JsonResponse {
        // Fetch the character by ID
        $character = $repository->find($id);
        if (!$character) {
            return $this->json(['error' => 'Character not found'], 404);
        }
    
        // Parse the JSON body and validate
        $data = json_decode($request->getContent(), true);
        if (!isset($data['isArchived']) || !is_bool($data['isArchived'])) {
            return $this->json(['error' => 'The "isArchived" field is required and must be a boolean.'], 400);
        }
    
        // Mules encore actives, archivées avec lui (pour le message Discord).
        $mulesNow = $data['isArchived']
            ? count(array_filter($character->getMules()->toArray(), fn (Mule $m) => !$m->isArchived()))
            : 0;

        // Update the isArchived field
        $character->setIsArchived($data['isArchived']);
        
        // Archive/unarchive all associated mules
        foreach ($character->getMules() as $mule) {
            $mule->setIsArchived($data['isArchived']);
        }
        
        $em->flush();
        // Seulement un archivage : le message « a été archivé » partait aussi sur isArchived=false.
        if ($data['isArchived']) {
            $this->notificationService->notify('archivage_added', [
                'character' => $character,
                'mules' => $mulesNow,
                'by' => $user ? $names->of($user) : null,
            ]);
        }
    
        return $this->json([
            'message' => 'Character archive status updated successfully.',
            'character' => [
                'id' => $character->getId(),
                'pseudo' => $character->getPseudo(),
                'isArchived' => $character->isArchived(),
            ],
        ], 200);
    }

    #[Route('/characters/{id<\d+>}', name: 'characters_show', methods: ['GET'])]
    public function show(CharactersRepository $repository, EntityManagerInterface $em, int $id): JsonResponse
    {
        // Force refresh from database
        $em->clear();
        
        $character = $repository->find($id);
    
        if (!$character) {
            return $this->json(['error' => 'Character not found'], 404);
        }
    
        return $this->json($this->formatCharacter($character, $this->isGranted('ROLE_ADMIN')));
    }


    #[Route('/characters/{id}', name: 'characters_update', methods: ['PUT'])]
    #[IsGranted('ROLE_ADMIN')]
    public function update(
        Request $request,
        CharactersRepository $repository,
        EntityManagerInterface $em,
        int $id
    ): JsonResponse {
        // Find the character to update
        $character = $repository->find($id);
        if (!$character) {
            return $this->json(['error' => 'Character not found'], 404);
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Corps de requête JSON invalide.'], 400);
        }

        // Liste blanche : l'archivage, le rang et le lien au compte ont leurs propres circuits
        // (PUT /characters/{id}/archive, /admin/special-ranks réservé aux Meneurs, /admin/users).
        $forbidden = array_intersect(array_keys($data), ['userId', 'isArchived', 'rankId']);
        if ($forbidden) {
            return $this->json(['error' => sprintf('Champ(s) non modifiable(s) ici : %s.', implode(', ', $forbidden))], 400);
        }

        // Seules les clés présentes sont modifiées (une note seule ne touche à rien d'autre).
        if (array_key_exists('pseudo', $data)) {
            $pseudo = self::trimmedString($data['pseudo']);
            if ($pseudo === null) {
                return $this->json(['error' => 'Le pseudo est obligatoire.'], 400);
            }
            $character->setPseudo($pseudo);
        }
        if (array_key_exists('ankamaPseudo', $data)) {
            $ankamaPseudo = self::trimmedString($data['ankamaPseudo']);
            if ($ankamaPseudo === null) {
                return $this->json(['error' => 'Le pseudo Ankama est obligatoire.'], 400);
            }
            $character->setAnkamaPseudo($ankamaPseudo);
        }
        if (array_key_exists('class', $data)) {
            $class = self::normalizedClass($data['class']);
            if ($class === null) {
                return $this->json(['error' => 'Classe manquante ou invalide.'], 400);
            }
            $character->setClass($class);
        }
        if (array_key_exists('notes', $data)) {
            if ($data['notes'] !== null && !is_string($data['notes'])) {
                return $this->json(['error' => 'Les notes doivent être du texte.'], 400);
            }
            $character->setNotes($data['notes']);
        }
        if (array_key_exists('recruitedAt', $data)) {
            try {
                $recruitedAt = is_string($data['recruitedAt']) && $data['recruitedAt'] !== '' ? new \DateTime($data['recruitedAt']) : null;
            } catch (\Exception $e) {
                $recruitedAt = null;
            }
            if ($recruitedAt === null) {
                return $this->json(['error' => 'Date de recrutement invalide.'], 400);
            }
            if ($recruitedAt > new \DateTime()) {
                return $this->json(['error' => 'La date de recrutement ne peut pas être dans le futur.'], 400);
            }
            $character->setRecruitedAt($recruitedAt);
        }
        if (array_key_exists('recruiterId', $data)) {
            $error = $this->assignRecruiter($character, $data['recruiterId'], $repository);
            if ($error !== null) {
                return $this->json(['error' => $error], 400);
            }
        }

        // Persist changes
        $em->flush();

        // Même fiche que GET /characters/{id} ; route réservée aux Enroleurs et plus, donc notes comprises.
        return $this->json($this->formatCharacter($character, true));
    }


    #[Route('/characters/{id}', name: 'characters_delete', methods: ['DELETE'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(CharactersRepository $repository, EntityManagerInterface $em, int $id): JsonResponse
    {
        $character = $repository->find($id);
        if (!$character) {
            return $this->json(['error' => 'Character not found'], 404);
        }

        $repository->remove($character, true);
        return $this->json(['message' => 'Character deleted successfully'], 200, [], [
            'groups' => 'characters_list',
            'circular_reference_handler' => function ($object) {
                return $object->getId();
            }
        ]);
    }


    // GET /characters/lead (characters_with_lead) est servie par WarningController : format
    // explicite, membres actifs seulement. L'ancien doublon d'ici était masqué par celle-là.

    #[Route('/characters/{id}/update-class', name: 'update_character_class', methods: ['PUT'])]
    public function updateClass(Request $request, CharactersRepository $repository, EntityManagerInterface $em, int $id): JsonResponse
    {
        $character = $repository->find($id);

        if (!$character) {
            return $this->json(['error' => 'Character not found'], 404);
        }

        if (!$this->canEditCharacter($character)) {
            return $this->json(['error' => 'Accès refusé'], 403);
        }

        $data = json_decode($request->getContent(), true);
        $class = self::normalizedClass($data['class'] ?? null);
        if ($class === null) {
            return $this->json(['error' => 'Classe manquante ou invalide.'], 400);
        }

        $character->setClass($class);
        $em->flush();

        return $this->json(['message' => 'Class updated successfully'], 200);
    }
    #[Route('/characters/{id}/update-pseudo', name: 'update_character_pseudo', methods: ['PUT'])]
    public function updatePseudo(Request $request, CharactersRepository $repository, EntityManagerInterface $em, BlacklistRepository $blacklistRepository, PseudoRegistry $pseudoRegistry, int $id): JsonResponse
    {
        $character = $repository->find($id);

        if (!$character) {
            return $this->json(['error' => 'Character not found'], 404);
        }

        if (!$this->canEditCharacter($character)) {
            return $this->json(['error' => 'Accès refusé'], 403);
        }

        $data = json_decode($request->getContent(), true);
        $pseudo = self::trimmedString($data['pseudo'] ?? null);
        if ($pseudo === null) {
            return $this->json(['error' => 'Le pseudo est obligatoire.'], 400);
        }
        if ($blacklistRepository->matchesPseudo($pseudo)) {
            return $this->json(['error' => sprintf('"%s" est blacklisté.', $pseudo)], 400);
        }
        if ($found = $pseudoRegistry->find($pseudo, ['character' => $character->getId()])) {
            return $this->json(PseudoRegistry::conflict($found), 409);
        }

        $character->setPseudo($pseudo);
        $em->flush();

        return $this->json(['message' => 'Pseudo updated successfully'], 200);
    }

    #[Route('/characters/{id}/update-recruitment', name: 'update_character_recruitment', methods: ['PUT'])]
    #[IsGranted('ROLE_ADMIN')]
    public function updateRecruitment(
        Request $request,
        CharactersRepository $repository,
        EntityManagerInterface $em,
        int $id
    ): JsonResponse {
        $character = $repository->find($id);
        if (!$character) {
            return $this->json(['error' => 'Character not found'], 404);
        }

        $data = json_decode($request->getContent(), true);

        if (!is_array($data)) {
            return $this->json(['error' => 'Corps de requête JSON invalide.'], 400);
        }

        if (array_key_exists('recruitedAt', $data)) {
            try {
                $recruitedAt = is_string($data['recruitedAt']) && $data['recruitedAt'] !== '' ? new \DateTime($data['recruitedAt']) : null;
            } catch (\Exception $e) {
                $recruitedAt = null;
            }
            if ($recruitedAt === null) {
                return $this->json(['error' => 'Date de recrutement invalide (format attendu : AAAA-MM-JJ).'], 400);
            }
            if ($recruitedAt > new \DateTime()) {
                return $this->json(['error' => 'La date de recrutement ne peut pas être dans le futur.'], 400);
            }
            $character->setRecruitedAt($recruitedAt);
        }

        // array_key_exists et non isset : isset(null) est faux, un « retrait » passait sans erreur
        // et sans effet. Le recruteur est obligatoire : null est désormais refusé explicitement.
        if (array_key_exists('recruiterId', $data)) {
            $error = $this->assignRecruiter($character, $data['recruiterId'], $repository);
            if ($error !== null) {
                return $this->json(['error' => $error], 400);
            }
        }

        $em->flush();

        // Return updated character data
        return $this->json([
            'message' => 'Recruitment information updated successfully',
            'character' => [
                'id' => $character->getId(),
                'pseudo' => $character->getPseudo(),
                'recruitedAt' => $character->getRecruitedAt()?->format('Y-m-d'),
                'recruiter' => $character->getRecruiter() ? [
                    'id' => $character->getRecruiter()->getId(),
                    'pseudo' => $character->getRecruiter()->getPseudo(),
                    'class' => $character->getRecruiter()->getClass(),
                    'sex' => $character->getRecruiter()->getDisplaySex(),
                ] : null,
            ],
        ], 200);
    }
    #[Route('/characters/{id}/unarchive', name: 'character_unarchive', methods: ['PUT'])]
    #[IsGranted('ROLE_ADMIN')]
    public function unarchive(CharactersRepository $repository, EntityManagerInterface $em, int $id): JsonResponse
    {
        // Find the character by ID
        $character = $repository->find($id);

        // Handle case where character is not found
        if (!$character) {
            return $this->json(['error' => 'Character not found'], 404);
        }

        // Set isArchived to false for character and all associated mules
        $character->setIsArchived(false);
        foreach ($character->getMules() as $mule) {
            $mule->setIsArchived(false);
        }
        $em->flush();

        return $this->json(['message' => 'Character unarchived successfully']);
    }

    /**
     * Une mule devient le personnage principal. Techniquement : création d'un nouveau
     * personnage depuis la mule, l'ancien main devient une mule, puis suppression des anciennes
     * lignes. Tout l'historique rattaché à l'ancien main est transféré AVANT la suppression
     * (sinon les ON DELETE CASCADE / SET NULL l'effacent) : recrues, avertissements (cible et
     * auteur), votes fantômes et leur fil de discussion, journal, lien utilisateur. Le tout dans une transaction, sans
     * journalisation automatique (un seul événement main_switched est écrit à la place).
     */
    #[Route('/characters/{characterId}/switch-with-mule/{muleId}', name: 'character_switch_with_mule', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function switchWithMule(
        Request $request,
        int $characterId,
        int $muleId,
        CharactersRepository $charactersRepository,
        MuleRepository $muleRepository,
        EntityManagerInterface $em,
        GuildEventListener $guildEventListener
    ): JsonResponse {
        $character = $charactersRepository->find($characterId);
        $mule = $muleRepository->find($muleId);
        if (!$character || !$mule) {
            return $this->json(['error' => 'Character or Mule not found'], 404);
        }
        if ($mule->getMainCharacter()->getId() !== $character->getId()) {
            return $this->json(['error' => 'This mule does not belong to the specified main character'], 400);
        }

        $connection = $em->getConnection();
        $connection->beginTransaction();
        try {
            [$character, $newCharacter, $newMule] = $guildEventListener->withoutRecording(
                fn () => $this->performSwitch($character, $mule, $charactersRepository, $muleRepository, $em)
            );

            // Événement unique, écrit hors du mode muet.
            $event = (new GuildEvent(GuildEvent::MAIN_SWITCHED, $newCharacter))
                ->setMule($newMule)
                ->setPayload([
                    'oldMain' => $character->getPseudo(),
                    'newMain' => $newCharacter->getPseudo(),
                    'class' => $newCharacter->getClass(),
                ])
                ->setActor($guildEventListener->resolveActor($em));
            $em->persist($event);
            $em->flush();

            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }

        // Notification Discord via NotificationService avec switchedBy (robuste)
        // DEBUG : log le body brut reçu
        $rawBody = $request->getContent();
        $requestBody = json_decode($rawBody, true);
        $switchedBy = $requestBody['switchedBy'] ?? null;
        if (!$switchedBy) {
            $user = $this->getUser();
            if ($user && method_exists($user, 'getUsername')) {
                $switchedBy = $user->getUsername();
            } elseif ($character && $character->getUserId()) {
                $userRepo = $em->getRepository(\App\Entity\User::class);
                $userEntity = $userRepo->find($character->getUserId());
                if ($userEntity && method_exists($userEntity, 'getUsername')) {
                    $switchedBy = $userEntity->getUsername();
                }
            }
        }
        if (!$switchedBy) {
            $switchedBy = 'Un utilisateur inconnu';
        }
        $this->notificationService->notify('switch_main', [
            'oldMain' => $character ? $character->getPseudo() : '',
            'newMain' => $newCharacter ? $newCharacter->getPseudo() : '',
            'switchedBy' => $switchedBy,
        ]);

        return $this->json([
            'message' => 'Switch successful',
            'newMain' => [
                'id' => $newCharacter->getId(),
                'pseudo' => $newCharacter->getPseudo(),
                'ankamaPseudo' => $newCharacter->getAnkamaPseudo(),
                'class' => $newCharacter->getClass(),
                'sex' => $newCharacter->getDisplaySex(),
            ],
            'newMule' => [
                'id' => $newMule->getId(),
                'pseudo' => $newMule->getPseudo(),
                'ankamaPseudo' => $newMule->getAnkamaPseudo(),
                'class' => $newMule->getClass(),
                'sex' => $newMule->getDisplaySex(),
            ]
        ]);
    }

    /**
     * @return array{0: Characters, 1: Characters, 2: Mule} ancien main (détaché, pour son pseudo),
     *         nouveau main, nouvelle mule (l'ancien main)
     */
    private function performSwitch(
        Characters $character,
        Mule $mule,
        CharactersRepository $charactersRepository,
        MuleRepository $muleRepository,
        EntityManagerInterface $em
    ): array {
        $oldId = $character->getId();
        $otherMuleIds = array_values(array_map(
            fn (Mule $m) => $m->getId(),
            array_filter($character->getMules()->toArray(), fn (Mule $m) => $m->getId() !== $mule->getId())
        ));

        $newCharacter = new Characters();
        $newCharacter->setUserId($character->getUserId())
            ->setPseudo($mule->getPseudo())
            ->setAnkamaPseudo($mule->getAnkamaPseudo())
            ->setClass($mule->getClass())
            ->setIsArchived($mule->isArchived())
            ->setRecruitedAt($character->getRecruitedAt())
            ->setRank($character->getRank())
            ->setNotes($character->getNotes())
            ->setRecruiter($character->getRecruiter());
        // Le membre est le même : on garde sa date de départ éventuelle, pas « maintenant ».
        $newCharacter->setArchivedAt($mule->isArchived() ? ($mule->getArchivedAt() ?? $character->getArchivedAt()) : null);
        $newCharacter->takeArrivalFrom($character);
        $em->persist($newCharacter);
        $em->flush(); // pour obtenir l'ID du nouveau main

        $newId = $newCharacter->getId();
        $connection = $em->getConnection();
        $ids = ['newId' => $newId, 'oldId' => $oldId];
        // Toutes les recrues, que l'ancien main ait encore un rang recruteur ou non.
        $connection->executeStatement('UPDATE characters SET recruiter_id = :newId WHERE recruiter_id = :oldId', $ids);
        $connection->executeStatement('UPDATE warnings SET character_id = :newId WHERE character_id = :oldId', $ids);
        $connection->executeStatement('UPDATE warnings SET author_character_id = :newId WHERE author_character_id = :oldId', $ids);
        $connection->executeStatement('UPDATE ghost_vote SET character_id = :newId WHERE character_id = :oldId', $ids);
        $connection->executeStatement('UPDATE ghost_comment SET character_id = :newId WHERE character_id = :oldId', $ids);
        $connection->executeStatement('UPDATE guild_event SET character_id = :newId WHERE character_id = :oldId', $ids);
        $connection->executeStatement('UPDATE "user" SET character_id = :newId WHERE character_id = :oldId', $ids);

        // Vider le UnitOfWork : les UPDATE ci-dessus ont rendu les entités en mémoire obsolètes.
        $em->clear();
        $newCharacter = $charactersRepository->find($newId);
        $mule = $muleRepository->find($mule->getId());
        $character = $charactersRepository->find($oldId);

        $newMule = new Mule();
        $newMule->setPseudo($character->getPseudo())
            ->setAnkamaPseudo($character->getAnkamaPseudo())
            ->setClass($character->getClass())
            ->setIsArchived($character->isArchived())
            ->setMainCharacter($newCharacter);
        $newMule->setArchivedAt($character->getArchivedAt());
        // L'ancien main n'est pas une « nouvelle mule » : il existe depuis l'arrivée du membre.
        $newMule->setCreatedAt($character->getRecruitedAt());
        $em->persist($newMule);

        // Réassigner les autres mules AVANT de supprimer l'ancien main (ON DELETE CASCADE).
        foreach ($otherMuleIds as $otherMuleId) {
            $muleRepository->find($otherMuleId)?->setMainCharacter($newCharacter);
        }
        $em->flush();

        // Profil d'entraide (lot 08) : niveau, éléments, Dofusbook et métiers suivent le
        // personnage, AVANT la suppression des anciennes lignes (ON DELETE CASCADE).
        $moves = [
            'toMule' => ['old' => $oldId, 'newMule' => $newMule->getId()],
            'toMain' => ['oldMule' => $mule->getId(), 'new' => $newId],
        ];
        foreach (['played_character_profile', 'character_job'] as $table) {
            $connection->executeStatement(sprintf('UPDATE %s SET character_id = NULL, mule_id = :newMule WHERE character_id = :old', $table), $moves['toMule']);
            $connection->executeStatement(sprintf('UPDATE %s SET mule_id = NULL, character_id = :new WHERE mule_id = :oldMule', $table), $moves['toMain']);
        }

        $em->remove($character);
        $em->remove($mule);
        $em->flush();

        return [$character, $newCharacter, $newMule];
    }

    #[Route('/api/characters', name: 'api_characters', methods: ['GET'])]
    public function getActiveCharacters(CharactersRepository $repository): JsonResponse
    {
        $characters = $repository->findBy(['isArchived' => false]);
        $data = array_map(fn($c) => [
            'id' => $c->getId(),
            'pseudo' => $c->getPseudo(),
            'class' => $c->getClass(),
            'sex' => $c->getDisplaySex(),
        ], $characters);
        return $this->json($data);
    }
}
