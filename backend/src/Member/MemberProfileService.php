<?php

namespace App\Member;

use App\Entity\Characters;
use App\Entity\GuildEvent;
use App\Entity\Member\CharacterJob;
use App\Entity\Member\MemberAchievementTarget;
use App\Entity\Member\MemberAvailability;
use App\Entity\Member\MemberDungeon;
use App\Entity\Member\MemberProfile;
use App\Entity\Member\MemberTag;
use App\Entity\Member\PlayedCharacterProfile;
use App\Entity\Member\PlayedCharacterStuff;
use App\Entity\Mule;
use App\Entity\Referential\DofusAchievement;
use App\Entity\Referential\DofusDungeon;
use App\Entity\Referential\DofusJob;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Les écritures du profil d'entraide d'un compte (routes /me/*), avec leurs règles (spec 08) :
 * - on ne modifie que ses propres personnages : le principal relié à `user.character_id` et ses
 *   mules non archivées ;
 * - tous les codes sont vérifiés contre HelpVocabulary, les niveaux de 1 à 200, les succès
 *   doivent appartenir au donjon indiqué, l'Expédition n'existe qu'avec PARTANT ou CARRY sur un
 *   donjon qui en a une ;
 * - le parcours se termine côté serveur dès que les étapes obligatoires sont validées.
 *
 * Toute saisie invalide lève HelpProfileError avant la moindre écriture.
 */
class MemberProfileService
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function profile(User $user): MemberProfile
    {
        $profile = $this->em->find(MemberProfile::class, $user->getId());
        if ($profile === null) {
            $profile = new MemberProfile($user);
            $this->em->persist($profile);
        }

        return $profile;
    }

    /** « Profil d'entraide mis à jour il y a… » sur la fiche : toute modification du profil compte. */
    public function touch(User $user): void
    {
        $this->profile($user)->touch();
        $this->em->flush();
    }

    public function mainCharacter(User $user): ?Characters
    {
        return $user->getCharacterId() !== null ? $this->em->find(Characters::class, $user->getCharacterId()) : null;
    }

    public function mainCharacterById(int $id): ?Characters
    {
        return $this->em->find(Characters::class, $id);
    }

    /**
     * Le principal (même archivé) et les mules non archivées du compte, dans l'ordre d'affichage.
     *
     * @return array<array{type: string, entity: Characters|Mule}>
     */
    public function playedCharacters(User $user): array
    {
        $main = $this->mainCharacter($user);
        if ($main === null) {
            return [];
        }
        $played = [['type' => 'character', 'entity' => $main]];
        $mules = array_filter($main->getMules()->toArray(), fn (Mule $m) => !$m->isArchived());
        usort($mules, fn (Mule $a, Mule $b) => $a->getId() <=> $b->getId());
        foreach ($mules as $mule) {
            $played[] = ['type' => 'mule', 'entity' => $mule];
        }

        return $played;
    }

    /** Le personnage ou la mule visé, s'il appartient au compte. */
    public function ownedPlayed(User $user, string $type, int $id): Characters|Mule
    {
        if ($type === 'character') {
            $entity = $this->em->find(Characters::class, $id);
            if ($entity === null) {
                throw HelpProfileError::notFound('Personnage introuvable.');
            }
            if ($user->getCharacterId() === null || $user->getCharacterId() !== $entity->getId()) {
                throw HelpProfileError::forbidden();
            }

            return $entity;
        }
        if ($type === 'mule') {
            $entity = $this->em->find(Mule::class, $id);
            if ($entity === null || $entity->isArchived()) {
                throw HelpProfileError::notFound('Mule introuvable.');
            }
            if ($user->getCharacterId() === null || $user->getCharacterId() !== $entity->getMainCharacter()?->getId()) {
                throw HelpProfileError::forbidden('Cette mule n\'est pas la tienne.');
            }

            return $entity;
        }

        throw HelpProfileError::notFound('Type de personnage inconnu.');
    }

    /** Niveau, éléments et lien Dofusbook d'un personnage joué. Seules les clés présentes changent. */
    public function updatePlayed(Characters|Mule $owner, array $data): PlayedCharacterProfile
    {
        $level = array_key_exists('level', $data) ? $this->level($data['level'], 'Le niveau', true) : null;
        $elements = array_key_exists('elements', $data) ? $this->elements($data['elements']) : null;
        $url = array_key_exists('dofusbookUrl', $data) ? $this->dofusbookUrl($data['dofusbookUrl']) : null;
        if (array_key_exists('sex', $data) && !in_array($data['sex'], [null, 0, 1], true)) {
            throw HelpProfileError::invalid('Le sexe est 0 (homme), 1 (femme) ou null (non choisi).');
        }

        $profile = $this->playedProfile($owner, true);
        if (array_key_exists('level', $data)) {
            $profile->setLevel($level);
        }
        if ($elements !== null) {
            $profile->setElements($elements);
        }
        if (array_key_exists('dofusbookUrl', $data)) {
            // Lot 08.1 : le champ Dofusbook du parcours est le stuff mis en avant.
            $this->setFeaturedUrl($profile, $url);
        }
        if (array_key_exists('sex', $data)) {
            // Porté par le personnage lui-même (portraits partout sur le site), pas par le profil joué.
            $owner->setSex($data['sex']);
        }
        $this->em->flush();

        return $profile;
    }

    /**
     * Remplace la liste complète des métiers d'un personnage joué.
     *
     * @return CharacterJob[]
     */
    public function replaceJobs(Characters|Mule $owner, mixed $data): array
    {
        if (!is_array($data) || !array_is_list($data)) {
            throw HelpProfileError::invalid('La liste des métiers est attendue : [{jobId, level}].');
        }
        $wanted = [];
        foreach ($data as $row) {
            $jobId = is_array($row) ? ($row['jobId'] ?? null) : null;
            if (!is_int($jobId)) {
                throw HelpProfileError::invalid('Chaque métier doit avoir un jobId.');
            }
            if (isset($wanted[$jobId])) {
                throw HelpProfileError::invalid('Un métier est en double.');
            }
            $job = $this->em->find(DofusJob::class, $jobId);
            if ($job === null || !$job->isActive()) {
                throw HelpProfileError::invalid(sprintf('Métier inconnu : %d.', $jobId));
            }
            $wanted[$jobId] = [$job, $this->level($row['level'] ?? null, 'Le niveau du métier', false)];
        }

        $existing = [];
        foreach ($this->em->getRepository(CharacterJob::class)->findBy($this->ownerCriteria($owner)) as $characterJob) {
            $existing[$characterJob->getJob()->getId()] = $characterJob;
        }
        foreach ($existing as $jobId => $characterJob) {
            if (!isset($wanted[$jobId])) {
                $this->em->remove($characterJob);
            }
        }
        $result = [];
        foreach ($wanted as $jobId => [$job, $level]) {
            if (isset($existing[$jobId])) {
                $result[] = $existing[$jobId]->setLevel($level);
            } else {
                $characterJob = $owner instanceof Characters
                    ? new CharacterJob($owner, null, $job, $level)
                    : new CharacterJob(null, $owner, $job, $level);
                $this->em->persist($characterJob);
                $result[] = $characterJob;
            }
        }
        $this->em->flush();

        return $result;
    }

    /**
     * Contact, disponibilités, tags et notes. Seules les clés présentes sont remplacées.
     */
    public function updateHelpProfile(User $user, array $data): void
    {
        $voice = null;
        if (array_key_exists('voice', $data)) {
            $voice = $data['voice'];
            if ($voice !== null && !isset(HelpVocabulary::VOICE[$voice])) {
                throw HelpProfileError::invalid('Réponse inconnue pour le vocal.');
            }
        }
        $availability = array_key_exists('availability', $data) ? $this->availability($data['availability']) : null;
        $tags = array_key_exists('tags', $data) ? $this->tags($data['tags']) : null;
        $notes = [];
        foreach (['canHelpNote', 'needHelpNote'] as $key) {
            if (array_key_exists($key, $data)) {
                $notes[$key] = $this->note($data[$key]);
            }
        }

        $profile = $this->profile($user);
        if (array_key_exists('voice', $data)) {
            $profile->setVoice($voice);
        }
        if (array_key_exists('canHelpNote', $notes)) {
            $profile->setCanHelpNote($notes['canHelpNote']);
        }
        if (array_key_exists('needHelpNote', $notes)) {
            $profile->setNeedHelpNote($notes['needHelpNote']);
        }

        if ($availability !== null) {
            foreach ($this->em->getRepository(MemberAvailability::class)->findBy(['user' => $user]) as $row) {
                $this->em->remove($row);
            }
            $this->em->flush();
            foreach ($availability as [$day, $slot]) {
                $this->em->persist(new MemberAvailability($user, $day, $slot));
            }
        }
        if ($tags !== null) {
            foreach ($tags as $kind => $codes) {
                foreach ($this->em->getRepository(MemberTag::class)->findBy(['user' => $user, 'kind' => $kind]) as $row) {
                    $this->em->remove($row);
                }
            }
            $this->em->flush();
            foreach ($tags as $kind => $codes) {
                foreach ($codes as $code) {
                    $this->em->persist(new MemberTag($user, $kind, $code));
                }
            }
        }
        $profile->touch();
        $this->em->flush();
    }

    /**
     * Upsert des états de donjon : [{dungeonId, status|null, withExpedition}]. `null` retire l'état.
     */
    public function updateDungeons(User $user, mixed $data): void
    {
        if (!is_array($data) || !array_is_list($data)) {
            throw HelpProfileError::invalid('La liste des donjons est attendue : [{dungeonId, status, withExpedition}].');
        }
        if (count($data) > 300) {
            throw HelpProfileError::invalid('Trop de donjons en une fois.');
        }
        $changes = [];
        foreach ($data as $row) {
            $dungeon = $this->classicDungeon(is_array($row) ? ($row['dungeonId'] ?? null) : null);
            $status = $row['status'] ?? null;
            if ($status !== null && !isset(HelpVocabulary::DUNGEON_STATUSES[$status])) {
                throw HelpProfileError::invalid('État de donjon inconnu.');
            }
            $withExpedition = $row['withExpedition'] ?? false;
            if (!is_bool($withExpedition)) {
                throw HelpProfileError::invalid('withExpedition doit valoir vrai ou faux.');
            }
            if ($withExpedition && !$dungeon->hasExpedition()) {
                throw HelpProfileError::invalid(sprintf('%s n\'a pas d\'Expédition.', $dungeon->getName()));
            }
            if ($withExpedition && !in_array($status, HelpVocabulary::EXPEDITION_STATUSES, true)) {
                throw HelpProfileError::invalid('L\'Expédition se coche seulement avec « Partant pour y aller » ou « Je fais passer ».');
            }
            $changes[$dungeon->getId()] = [$dungeon, $status, $withExpedition];
        }

        foreach ($changes as $dungeonId => [$dungeon, $status, $withExpedition]) {
            $row = $this->em->find(MemberDungeon::class, ['user' => $user->getId(), 'dungeon' => $dungeonId]);
            if ($status === null) {
                if ($row !== null) {
                    $this->em->remove($row);
                }
            } elseif ($row !== null) {
                $row->update($status, $withExpedition);
            } else {
                $this->em->persist(new MemberDungeon($user, $dungeon, $status, $withExpedition));
            }
        }
        $this->em->flush();
    }

    /**
     * Remplace les succès visés d'un donjon : {dungeonId, achievementIds: []}.
     *
     * @return int[] les succès visés de ce donjon après l'enregistrement
     */
    public function replaceAchievementTargets(User $user, array $data): array
    {
        $dungeon = $this->classicDungeon($data['dungeonId'] ?? null);
        $ids = $data['achievementIds'] ?? null;
        if (!is_array($ids) || !array_is_list($ids)) {
            throw HelpProfileError::invalid('achievementIds doit être une liste.');
        }
        $wanted = [];
        foreach (array_unique($ids, SORT_REGULAR) as $id) {
            $achievement = is_int($id) ? $this->em->find(DofusAchievement::class, $id) : null;
            if ($achievement === null || !$achievement->isActive() || $achievement->getDungeon()->getId() !== $dungeon->getId()) {
                throw HelpProfileError::invalid(sprintf('Ce succès n\'appartient pas à %s.', $dungeon->getName()));
            }
            $wanted[$achievement->getId()] = $achievement;
        }

        $current = $this->em->createQueryBuilder()
            ->select('t')->from(MemberAchievementTarget::class, 't')
            ->join('t.achievement', 'a')
            ->where('t.user = :user')->andWhere('a.dungeon = :dungeon')
            ->setParameter('user', $user)->setParameter('dungeon', $dungeon)
            ->getQuery()->getResult();
        $kept = [];
        foreach ($current as $target) {
            $id = $target->getAchievement()->getId();
            if (isset($wanted[$id])) {
                $kept[$id] = true;
            } else {
                $this->em->remove($target);
            }
        }
        foreach ($wanted as $id => $achievement) {
            if (!isset($kept[$id])) {
                $this->em->persist(new MemberAchievementTarget($user, $achievement));
            }
        }
        $this->em->flush();

        $result = array_keys($wanted);
        sort($result);

        return $result;
    }

    /**
     * Valide une étape du parcours. `characters` exige le niveau du personnage principal ; `jobs`
     * exige au moins un métier, ou le choix explicite « aucun métier » (`noJobs`). Les autres
     * étapes se valident telles quelles (leur contenu est enregistré par les autres routes).
     */
    public function validateStep(User $user, string $step, array $data = []): MemberProfile
    {
        $main = $this->mainCharacter($user);
        if (!in_array($step, HelpVocabulary::steps($main !== null), true)) {
            throw HelpProfileError::notFound('Étape inconnue.');
        }
        if ($step === HelpVocabulary::STEP_CHARACTERS) {
            $profile = $this->playedProfile($main, false);
            if ($profile?->getLevel() === null) {
                throw HelpProfileError::invalid('Indique au moins le niveau de ton personnage principal.');
            }
        }
        if ($step === HelpVocabulary::STEP_JOBS && ($data['noJobs'] ?? false) !== true && $this->jobCount($user) === 0) {
            throw HelpProfileError::invalid('Ajoute au moins un métier, ou coche « Je n\'ai aucun métier pour l\'instant ».');
        }

        $now = new \DateTimeImmutable();
        $profile = $this->profile($user);
        $profile->markStep($step, $now);

        if ($profile->getOnboardingCompletedAt() === null && $this->requiredDone($profile, $main !== null)) {
            $profile->setOnboardingCompletedAt($now);
            if ($main !== null) {
                $this->em->persist((new GuildEvent(GuildEvent::PROFILE_ONBOARDING_COMPLETED, $main))->setActor($user));
            }
        }
        $this->em->flush();

        return $profile;
    }

    public function markPrompted(User $user): void
    {
        $profile = $this->profile($user);
        if ($profile->getOnboardingPromptedAt() === null) {
            $profile->setOnboardingPromptedAt(new \DateTimeImmutable());
        }
        $this->em->flush();
    }

    public function dismissHomeCard(User $user): void
    {
        $this->profile($user)->setHomeCardDismissedAt(new \DateTimeImmutable());
        $this->em->flush();
    }

    /**
     * L'état du parcours pour GET /user/profile et /me/help-profile.
     *
     * @return array{steps: array<string, ?string>, required: string[], percent: int, completed: bool, prompted: bool, cardDismissed: bool, hasCharacter: bool}
     */
    public function onboarding(User $user): array
    {
        $profile = $this->em->find(MemberProfile::class, $user->getId());
        $hasCharacter = $user->getCharacterId() !== null;
        $done = $profile?->getOnboardingSteps() ?? [];
        $steps = [];
        foreach (HelpVocabulary::steps($hasCharacter) as $step) {
            $steps[$step] = $done[$step] ?? null;
        }
        $validated = count(array_filter($steps));

        return [
            'steps' => $steps,
            'required' => HelpVocabulary::requiredSteps($hasCharacter),
            'percent' => (int) round($validated / count($steps) * 100),
            'completed' => $profile?->getOnboardingCompletedAt() !== null,
            'prompted' => $profile?->getOnboardingPromptedAt() !== null,
            'cardDismissed' => $profile?->getHomeCardDismissedAt() !== null,
            'hasCharacter' => $hasCharacter,
        ];
    }

    public function playedProfile(Characters|Mule|null $owner, bool $create): ?PlayedCharacterProfile
    {
        if ($owner === null) {
            return null;
        }
        $profile = $this->em->getRepository(PlayedCharacterProfile::class)->findOneBy($this->ownerCriteria($owner));
        if ($profile === null && $create) {
            $profile = $owner instanceof Characters ? PlayedCharacterProfile::forCharacter($owner) : PlayedCharacterProfile::forMule($owner);
            $this->em->persist($profile);
        }

        return $profile;
    }

    /** Nombre de métiers du principal et de ses mules non archivées. */
    public function jobCount(User $user): int
    {
        $count = 0;
        foreach ($this->playedCharacters($user) as $played) {
            $count += $this->em->getRepository(CharacterJob::class)->count($this->ownerCriteria($played['entity']));
        }

        return $count;
    }

    private function requiredDone(MemberProfile $profile, bool $hasCharacter): bool
    {
        foreach (HelpVocabulary::requiredSteps($hasCharacter) as $step) {
            if (!$profile->hasStep($step)) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, Characters|Mule> */
    private function ownerCriteria(Characters|Mule $owner): array
    {
        return $owner instanceof Characters ? ['character' => $owner] : ['mule' => $owner];
    }

    private function classicDungeon(mixed $id): DofusDungeon
    {
        $dungeon = is_int($id) ? $this->em->find(DofusDungeon::class, $id) : null;
        if ($dungeon === null || !$dungeon->isActive() || $dungeon->getKind() !== DofusDungeon::CLASSIQUE) {
            throw HelpProfileError::invalid('Donjon inconnu.');
        }

        return $dungeon;
    }

    private function level(mixed $value, string $label, bool $nullable): ?int
    {
        if ($value === null && $nullable) {
            return null;
        }
        if (!is_int($value) || $value < HelpVocabulary::LEVEL_MIN || $value > HelpVocabulary::LEVEL_MAX) {
            throw HelpProfileError::invalid(sprintf('%s doit être un nombre de %d à %d.', $label, HelpVocabulary::LEVEL_MIN, HelpVocabulary::LEVEL_MAX));
        }

        return $value;
    }

    /** @return string[] */
    private function elements(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw HelpProfileError::invalid('Les éléments sont attendus en liste.');
        }
        $elements = [];
        foreach ($value as $element) {
            if (!is_string($element) || !isset(HelpVocabulary::ELEMENTS[$element])) {
                throw HelpProfileError::invalid('Élément inconnu.');
            }
            $elements[$element] = true;
        }

        // Toujours dans l'ordre du vocabulaire.
        return array_values(array_filter(array_keys(HelpVocabulary::ELEMENTS), fn ($e) => isset($elements[$e])));
    }

    /**
     * Le stuff mis en avant d'après le champ Dofusbook du parcours (spec 08.1 § 3). Un lien vide
     * retire le stuff mis en avant et le suivant dans l'ordre prend sa place : deux écritures,
     * car l'index unique partiel refuserait deux stuffs mis en avant le temps d'un flush
     * (Doctrine passe les UPDATE avant les DELETE).
     */
    private function setFeaturedUrl(PlayedCharacterProfile $profile, ?string $url): void
    {
        if ($url !== null) {
            $profile->setFeaturedUrl($url);

            return;
        }
        $featured = $profile->getFeaturedStuff();
        if ($featured === null) {
            return;
        }
        $profile->removeStuff($featured);
        $this->em->flush();
        $next = $profile->getStuffs()->first();
        if ($next instanceof PlayedCharacterStuff) {
            $next->setFeatured(true);
        }
        $profile->renumberStuffs();
    }

    private function dofusbookUrl(mixed $value): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        if (!is_string($value) || !str_starts_with(trim($value), HelpVocabulary::DOFUSBOOK_PREFIX) || mb_strlen(trim($value)) > 255) {
            throw HelpProfileError::invalid('Le lien Dofusbook doit commencer par https://www.dofusbook.net/');
        }

        return trim($value);
    }

    private function note(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw HelpProfileError::invalid('Une note est un texte.');
        }
        $value = trim($value);
        if (mb_strlen($value) > MemberProfile::NOTE_MAX) {
            throw HelpProfileError::invalid(sprintf('Une note fait %d caractères au plus.', MemberProfile::NOTE_MAX));
        }

        return $value === '' ? null : $value;
    }

    /** @return array<array{0: int, 1: string}> */
    private function availability(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw HelpProfileError::invalid('Les disponibilités sont attendues en liste : [{day, slot}].');
        }
        $slots = [];
        foreach ($value as $row) {
            $day = is_array($row) ? ($row['day'] ?? null) : null;
            $slot = is_array($row) ? ($row['slot'] ?? null) : null;
            if (!is_int($day) || $day < 0 || $day > 6 || !is_string($slot) || !isset(HelpVocabulary::SLOTS[$slot])) {
                throw HelpProfileError::invalid('Créneau inconnu : jour de 0 (lundi) à 6, moment MATIN, APRES_MIDI, SOIR ou NUIT.');
            }
            $slots[$day . '|' . $slot] = [$day, $slot];
        }

        return array_values($slots);
    }

    /** @return array<string, string[]> */
    private function tags(mixed $value): array
    {
        if (!is_array($value) || array_is_list($value) && $value !== []) {
            throw HelpProfileError::invalid('Les puces sont attendues par groupe : {INTEREST: [...], ...}.');
        }
        $tags = [];
        foreach ($value as $kind => $codes) {
            if (!isset(HelpVocabulary::TAGS[$kind])) {
                throw HelpProfileError::invalid(sprintf('Groupe de puces inconnu : %s.', (string) $kind));
            }
            if (!is_array($codes) || !array_is_list($codes)) {
                throw HelpProfileError::invalid('Chaque groupe de puces est une liste.');
            }
            $tags[$kind] = [];
            foreach ($codes as $code) {
                if (!is_string($code) || !HelpVocabulary::isTag($kind, $code)) {
                    throw HelpProfileError::invalid(sprintf('Puce inconnue : %s.', is_scalar($code) ? (string) $code : '?'));
                }
                $tags[$kind][$code] = $code;
            }
            $tags[$kind] = array_values($tags[$kind]);
        }

        return $tags;
    }
}
