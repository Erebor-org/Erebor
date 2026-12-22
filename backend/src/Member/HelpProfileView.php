<?php

namespace App\Member;

use App\Dofus\DofusAssets;
use App\Discord\DiscordIdentity;
use App\Entity\Characters;
use App\Entity\Member\CharacterJob;
use App\Entity\Member\MemberAchievementTarget;
use App\Entity\Member\MemberAvailability;
use App\Entity\Member\MemberDungeon;
use App\Entity\Member\MemberProfile;
use App\Entity\Member\MemberTag;
use App\Entity\Member\PlayedCharacterProfile;
use App\Entity\Mule;
use App\Entity\Referential\DofusDungeon;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Les lectures du profil d'entraide :
 * - `mine()` pour GET /me/help-profile (tout, avec l'état du parcours) ;
 * - `public()` pour l'onglet Entraide de la fiche (GET /members/{characterId}/help-profile) ;
 * - `stuffs()` pour l'onglet Stuffs de la fiche (GET /members/{characterId}/stuffs, lot 08.1).
 *
 * Même forme dans les deux cas. Les personnages et mules archivés ne sont pas montrés (leurs
 * métiers restent en base). L'avatar Discord est visible de tout membre connecté ; l'ID et
 * l'appartenance au serveur ne sont ajoutés que si `$sensitive` (ROLE_SUPER_ADMIN et plus,
 * décidé par le contrôleur).
 */
class HelpProfileView
{
    public function __construct(
        private EntityManagerInterface $em,
        private MemberProfileService $profiles,
        private DofusAssets $assets,
        private MemberStuffService $stuffs,
    ) {
    }

    public function mine(User $user): array
    {
        $main = $this->profiles->mainCharacter($user);
        // Son propre profil : on voit aussi son ID Discord et sa présence sur le serveur.
        $view = $this->build($user, $main, true, true);
        $view['onboarding'] = $this->profiles->onboarding($user);
        $view['noJobs'] = ($view['onboarding']['steps']['jobs'] ?? null) !== null && $this->countJobs($view) === 0;
        // Lot 08.1 : « Ma bibliothèque ».
        $view['links'] = array_map(MemberStuffService::linkView(...), $this->stuffs->links($user));
        $view['account'] = [
            'hasPassword' => $user->hasPassword(),
            'discordLinked' => $user->getDiscordId() !== null,
        ];

        return $view;
    }

    public function public(Characters $character, ?User $user, bool $sensitive): array
    {
        return $this->build($user, $character, false, $sensitive);
    }

    /**
     * L'onglet Stuffs de la fiche (spec 08.1 § 3 et § 4) : les personnages qui ont au moins un
     * stuff (le principal, puis ses mules non archivées), le mis en avant d'abord, puis la
     * bibliothèque du compte. Un membre archivé : aucun personnage, sa bibliothèque reste
     * (décision du 21 décembre 2026). Rien de privé : ni pseudo Ankama, ni notes.
     */
    public function stuffs(Characters $main, ?User $user, bool $mine): array
    {
        $played = [];
        if (!$main->isArchived()) {
            $played[] = ['type' => 'character', 'entity' => $main];
            $mules = array_filter($main->getMules()->toArray(), fn (Mule $m) => !$m->isArchived());
            usort($mules, fn (Mule $a, Mule $b) => $a->getId() <=> $b->getId());
            foreach ($mules as $mule) {
                $played[] = ['type' => 'mule', 'entity' => $mule];
            }
        }

        $characters = [];
        foreach ($this->characters($played) as $c) {
            if ($c['stuffs'] === []) {
                continue;
            }
            $stuffs = $c['stuffs'];
            usort($stuffs, fn ($a, $b) => $b['featured'] <=> $a['featured']);
            $characters[] = [
                'type' => $c['type'],
                'id' => $c['id'],
                'pseudo' => $c['pseudo'],
                'class' => $c['class'],
                'sex' => $c['sex'],
                'displaySex' => $c['displaySex'],
                'level' => $c['level'],
                'stuffs' => $stuffs,
            ];
        }

        return [
            'characterId' => $main->getId(),
            'pseudo' => $main->getPseudo(),
            'mine' => $mine,
            'characters' => $characters,
            'links' => $user !== null ? array_map(MemberStuffService::linkView(...), $this->stuffs->links($user)) : [],
        ];
    }

    private function build(?User $user, ?Characters $main, bool $own, bool $sensitive): array
    {
        $played = [];
        if ($main !== null && ($own || !$main->isArchived())) {
            $played[] = ['type' => 'character', 'entity' => $main];
            $mules = array_filter($main->getMules()->toArray(), fn (Mule $m) => !$m->isArchived());
            usort($mules, fn (Mule $a, Mule $b) => $a->getId() <=> $b->getId());
            foreach ($mules as $mule) {
                $played[] = ['type' => 'mule', 'entity' => $mule];
            }
        }

        $characters = $this->characters($played);
        $profile = $user ? $this->em->find(MemberProfile::class, $user->getId()) : null;
        $dungeons = $user ? $this->dungeons($user) : $this->emptyDungeons();
        $targets = $user ? $this->targets($user) : [];
        $availability = $user ? $this->availability($user) : [];
        $tags = $user ? $this->tags($user) : $this->emptyTags();

        $view = [
            'characterId' => $main?->getId(),
            'pseudo' => $main?->getPseudo() ?? $user?->getUsername(),
            'discord' => $this->discord($user, $sensitive),
            'voice' => $profile?->getVoice(),
            'canHelpNote' => $profile?->getCanHelpNote(),
            'needHelpNote' => $profile?->getNeedHelpNote(),
            'characters' => $characters,
            'dungeons' => $dungeons,
            'achievementTargets' => $targets,
            'availability' => $availability,
            'tags' => $tags,
            'onboardingCompleted' => $profile?->getOnboardingCompletedAt() !== null,
            'updatedAt' => $profile?->getUpdatedAt()->format(DATE_ATOM),
        ];
        $view['empty'] = $this->isEmpty($view);

        return $view;
    }

    private function discord(?User $user, bool $sensitive): ?array
    {
        if ($user === null || $user->getDiscordId() === null) {
            return null;
        }
        // Pseudo et avatar : visibles de tous les membres (décision du 13 décembre 2026 ; l'adresse
        // de l'avatar contient l'ID, Damien l'accepte).
        $discord = [
            'username' => $user->getDiscordUsername(),
            'globalName' => $user->getDiscordGlobalName(),
            'avatarUrl' => DiscordIdentity::avatarUrl($user->getDiscordId(), $user->getDiscordAvatar()),
        ];
        // L'ID affiché et la présence sur le serveur : table ronde (et soi-même) seulement.
        if ($sensitive) {
            $discord['id'] = $user->getDiscordId();
            $discord['inGuild'] = $user->isDiscordInGuild();
            $discord['checkedAt'] = $user->getDiscordCheckedAt()?->format(DATE_ATOM);
        }

        return $discord;
    }

    /** @param array<array{type: string, entity: Characters|Mule}> $played */
    private function characters(array $played): array
    {
        if ($played === []) {
            return [];
        }
        $characterIds = [];
        $muleIds = [];
        foreach ($played as $p) {
            $p['type'] === 'character' ? $characterIds[] = $p['entity']->getId() : $muleIds[] = $p['entity']->getId();
        }

        $profiles = [];
        foreach ($this->fetchByOwner(PlayedCharacterProfile::class, 'p', $characterIds, $muleIds) as $profile) {
            $profiles[$this->ownerKey($profile->getCharacter(), $profile->getMule())] = $profile;
        }
        $jobs = [];
        foreach ($this->fetchByOwner(CharacterJob::class, 'j', $characterIds, $muleIds, true) as $characterJob) {
            $jobs[$this->ownerKey($characterJob->getCharacter(), $characterJob->getMule())][] = [
                'jobId' => $characterJob->getJob()->getId(),
                'name' => $characterJob->getJob()->getName(),
                'category' => $characterJob->getJob()->getCategory(),
                'level' => $characterJob->getLevel(),
                'icon' => $this->assets->job($characterJob->getJob()),
            ];
        }

        $stuffs = $this->stuffs->stuffsByProfile(array_map(fn (PlayedCharacterProfile $p) => $p->getId(), array_values($profiles)));

        return array_map(function (array $p) use ($profiles, $jobs, $stuffs) {
            $entity = $p['entity'];
            $key = $p['type'] . ':' . $entity->getId();
            $profile = $profiles[$key] ?? null;
            $list = $jobs[$key] ?? [];
            $own = $profile !== null ? ($stuffs[$profile->getId()] ?? []) : [];
            $featured = array_values(array_filter($own, fn ($s) => $s['featured']))[0] ?? null;
            usort($list, fn ($a, $b) => [$b['level'], $a['name']] <=> [$a['level'], $b['name']]);

            return [
                'type' => $p['type'],
                'id' => $entity->getId(),
                'pseudo' => $entity->getPseudo(),
                'class' => $entity->getClass(),
                'sex' => $entity->getSex(),
                'displaySex' => $entity->getDisplaySex(),
                'level' => $profile?->getLevel(),
                'elements' => $profile?->getElements() ?? [],
                // Lot 08.1 : le champ Dofusbook du parcours et l'onglet Entraide lisent le stuff mis en avant.
                'dofusbookUrl' => $featured['url'] ?? null,
                'featuredStuff' => $featured !== null ? ['label' => $featured['label'], 'url' => $featured['url']] : null,
                'stuffs' => $own,
                'jobs' => $list,
            ];
        }, $played);
    }

    /**
     * @param int[] $characterIds
     * @param int[] $muleIds
     */
    private function fetchByOwner(string $class, string $alias, array $characterIds, array $muleIds, bool $withJob = false): array
    {
        $qb = $this->em->createQueryBuilder()->select($alias)->from($class, $alias);
        if ($withJob) {
            $qb->join("$alias.job", 'job')->addSelect('job');
        }
        $or = [];
        if ($characterIds !== []) {
            $or[] = "IDENTITY($alias.character) IN (:characterIds)";
            $qb->setParameter('characterIds', $characterIds);
        }
        if ($muleIds !== []) {
            $or[] = "IDENTITY($alias.mule) IN (:muleIds)";
            $qb->setParameter('muleIds', $muleIds);
        }
        $qb->where(implode(' OR ', $or));

        return $qb->getQuery()->getResult();
    }

    private function ownerKey(?Characters $character, ?Mule $mule): string
    {
        return $character !== null ? 'character:' . $character->getId() : 'mule:' . $mule?->getId();
    }

    /** @return array<string, array> les donjons par état, du plus haut niveau au plus bas */
    private function dungeons(User $user): array
    {
        $rows = $this->em->createQueryBuilder()
            ->select('m', 'd', 'a')
            ->from(MemberDungeon::class, 'm')
            ->join('m.dungeon', 'd')
            ->leftJoin('d.area', 'a')
            ->where('m.user = :user')->setParameter('user', $user)
            ->andWhere('d.isActive = true')
            ->orderBy('d.optimalLevel', 'DESC')->addOrderBy('d.name', 'ASC')
            ->getQuery()->getResult();

        $result = $this->emptyDungeons();
        foreach ($rows as $row) {
            $result[$row->getStatus()][] = $this->dungeonSummary($row->getDungeon()) + ['withExpedition' => $row->isWithExpedition()];
        }

        return $result;
    }

    private function emptyDungeons(): array
    {
        return array_fill_keys(array_keys(HelpVocabulary::DUNGEON_STATUSES), []);
    }

    /** Les succès visés, groupés par donjon (du plus haut niveau au plus bas). */
    private function targets(User $user): array
    {
        $rows = $this->em->createQueryBuilder()
            ->select('t', 's', 'd')
            ->from(MemberAchievementTarget::class, 't')
            ->join('t.achievement', 's')
            ->join('s.dungeon', 'd')
            ->where('t.user = :user')->setParameter('user', $user)
            ->andWhere('s.isActive = true')
            ->orderBy('d.optimalLevel', 'DESC')->addOrderBy('d.name', 'ASC')->addOrderBy('s.position', 'ASC')
            ->getQuery()->getResult();

        $groups = [];
        foreach ($rows as $row) {
            $achievement = $row->getAchievement();
            $dungeon = $achievement->getDungeon();
            $groups[$dungeon->getId()] ??= ['dungeon' => $this->dungeonSummary($dungeon), 'achievements' => []];
            $groups[$dungeon->getId()]['achievements'][] = [
                'id' => $achievement->getId(),
                'name' => $achievement->getShortName(),
                'description' => $achievement->getDescription(),
                'points' => $achievement->getPoints(),
            ];
        }

        return array_values($groups);
    }

    private function dungeonSummary(DofusDungeon $d): array
    {
        return [
            'id' => $d->getId(),
            'name' => $d->getName(),
            'level' => $d->getOptimalLevel(),
            'area' => $d->getArea()?->getName(),
            'boss' => $d->getBossName(),
            'image' => $this->assets->monster($d->getBossGfxId()),
            'hasExpedition' => $d->hasExpedition(),
        ];
    }

    private function availability(User $user): array
    {
        $rows = $this->em->getRepository(MemberAvailability::class)->findBy(['user' => $user]);
        $order = array_flip(array_keys(HelpVocabulary::SLOTS));
        usort($rows, fn ($a, $b) => [$a->getDay(), $order[$a->getSlot()] ?? 9] <=> [$b->getDay(), $order[$b->getSlot()] ?? 9]);

        return array_map(fn (MemberAvailability $a) => ['day' => $a->getDay(), 'slot' => $a->getSlot()], $rows);
    }

    /** @return array<string, string[]> les codes par groupe, dans l'ordre du vocabulaire */
    private function tags(User $user): array
    {
        $have = [];
        foreach ($this->em->getRepository(MemberTag::class)->findBy(['user' => $user]) as $tag) {
            $have[$tag->getKind()][$tag->getCode()] = true;
        }
        $result = [];
        foreach (HelpVocabulary::TAGS as $kind => $codes) {
            $result[$kind] = array_values(array_filter(array_keys($codes), fn ($c) => isset($have[$kind][$c])));
        }

        return $result;
    }

    private function emptyTags(): array
    {
        return array_fill_keys(array_keys(HelpVocabulary::TAGS), []);
    }

    private function countJobs(array $view): int
    {
        return array_sum(array_map(fn ($c) => count($c['jobs']), $view['characters']));
    }

    /** Vrai si le membre n'a encore rien renseigné d'utile à l'entraide. */
    private function isEmpty(array $view): bool
    {
        foreach ($view['characters'] as $c) {
            if ($c['level'] !== null || $c['elements'] !== [] || $c['stuffs'] !== [] || $c['jobs'] !== []) {
                return false;
            }
        }
        foreach ($view['dungeons'] as $list) {
            if ($list !== []) {
                return false;
            }
        }
        foreach ($view['tags'] as $codes) {
            if ($codes !== []) {
                return false;
            }
        }

        return $view['achievementTargets'] === [] && $view['availability'] === []
            && $view['voice'] === null && $view['canHelpNote'] === null && $view['needHelpNote'] === null;
    }
}
