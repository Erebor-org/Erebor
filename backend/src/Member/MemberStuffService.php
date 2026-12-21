<?php

namespace App\Member;

use App\Entity\Characters;
use App\Entity\Member\MemberLink;
use App\Entity\Member\PlayedCharacterProfile;
use App\Entity\Member\PlayedCharacterStuff;
use App\Entity\Mule;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Les stuffs des personnages joués et la bibliothèque du compte (lot 08.1, spec 08.1 § 2 et § 3).
 *
 * Les deux listes sont toujours remplacées en entier, dans l'ordre reçu :
 * - stuffs : 5 au plus, nom de 1 à 60 caractères, lien Dofusbook (LinkSites::stuff), un seul mis
 *   en avant ; si aucun ne l'est, le premier le devient ;
 * - bibliothèque : 6 liens au plus, nom de 1 à 60 caractères, tout lien valable
 *   (LinkSites::library) ; le site est déduit du lien.
 *
 * L'appartenance (son personnage, sa mule non archivée) est vérifiée avant, par
 * MemberProfileService::ownedPlayed. Toute saisie invalide lève HelpProfileError avant la
 * moindre écriture.
 */
class MemberStuffService
{
    public function __construct(
        private EntityManagerInterface $em,
        private MemberProfileService $profiles,
    ) {
    }

    /**
     * @return PlayedCharacterProfile le profil, ses stuffs à jour
     */
    public function replaceStuffs(Characters|Mule $owner, mixed $data): PlayedCharacterProfile
    {
        if (!is_array($data) || !array_is_list($data)) {
            throw HelpProfileError::invalid('La liste des stuffs est attendue : [{label, url, featured}].');
        }
        if (count($data) > PlayedCharacterStuff::MAX_PER_CHARACTER) {
            throw HelpProfileError::invalid('Cinq stuffs au plus par personnage.');
        }
        $wanted = [];
        $featured = null;
        foreach ($data as $i => $row) {
            if (!is_array($row)) {
                throw HelpProfileError::invalid('Chaque stuff est un objet {label, url, featured}.');
            }
            $isFeatured = $row['featured'] ?? false;
            if (!is_bool($isFeatured)) {
                throw HelpProfileError::invalid('« featured » est vrai ou faux.');
            }
            if ($isFeatured) {
                if ($featured !== null) {
                    throw HelpProfileError::invalid('Un seul stuff peut être mis en avant.');
                }
                $featured = $i;
            }
            $wanted[] = ['label' => self::label($row['label'] ?? null, 'Le nom du stuff'), 'url' => LinkSites::stuff($row['url'] ?? null)];
        }
        if ($wanted !== [] && $featured === null) {
            $featured = 0;
        }

        $profile = $this->profiles->playedProfile($owner, true);
        $this->em->wrapInTransaction(function () use ($profile, $wanted, $featured) {
            // L'index unique partiel refuse deux stuffs mis en avant, même un instant : on retire
            // d'abord la mise en avant, dans une écriture à part (Doctrine ordonne mal les UPDATE).
            $existing = $profile->getStuffs()->toArray();
            foreach ($existing as $stuff) {
                $stuff->setFeatured(false);
            }
            $this->em->flush();

            // Un lien déjà présent garde sa ligne (et sa date de création).
            $byUrl = [];
            foreach ($existing as $stuff) {
                $byUrl[$stuff->getUrl()][] = $stuff;
            }
            $kept = [];
            foreach ($wanted as $i => $w) {
                $stuff = isset($byUrl[$w['url']]) && $byUrl[$w['url']] !== [] ? array_shift($byUrl[$w['url']]) : null;
                if ($stuff === null) {
                    $stuff = new PlayedCharacterStuff($profile, $w['label'], $w['url']);
                    $profile->addStuff($stuff);
                } elseif ($stuff->getLabel() !== $w['label']) {
                    $stuff->setLabel($w['label']);
                }
                $stuff->setPosition($i)->setFeatured($i === $featured);
                $kept[] = $stuff;
            }
            foreach ($existing as $stuff) {
                if (!in_array($stuff, $kept, true)) {
                    $profile->removeStuff($stuff);
                }
            }
            $this->em->flush();
        });

        return $profile;
    }

    /**
     * @return MemberLink[] la bibliothèque à jour, dans l'ordre
     */
    public function replaceLinks(User $user, mixed $data): array
    {
        if (!is_array($data) || !array_is_list($data)) {
            throw HelpProfileError::invalid('La liste des liens est attendue : [{label, url}].');
        }
        if (count($data) > MemberLink::MAX_PER_ACCOUNT) {
            throw HelpProfileError::invalid('Six liens au plus dans la bibliothèque.');
        }
        $wanted = [];
        foreach ($data as $row) {
            if (!is_array($row)) {
                throw HelpProfileError::invalid('Chaque lien est un objet {label, url}.');
            }
            $wanted[] = ['label' => self::label($row['label'] ?? null, 'Le nom du lien')] + LinkSites::library($row['url'] ?? null);
        }

        $existing = $this->links($user);
        $byUrl = [];
        foreach ($existing as $link) {
            $byUrl[$link->getUrl()][] = $link;
        }
        $kept = [];
        foreach ($wanted as $i => $w) {
            $link = isset($byUrl[$w['url']]) && $byUrl[$w['url']] !== [] ? array_shift($byUrl[$w['url']]) : null;
            if ($link === null) {
                $link = new MemberLink($user, $w['site'], $w['label'], $w['url'], $i);
                $this->em->persist($link);
            } else {
                $link->update($w['site'], $w['label'], $w['url'], $i);
            }
            $kept[] = $link;
        }
        foreach ($existing as $link) {
            if (!in_array($link, $kept, true)) {
                $this->em->remove($link);
            }
        }
        $this->em->flush();

        return $kept;
    }

    /** @return MemberLink[] */
    public function links(User $user): array
    {
        return $this->em->getRepository(MemberLink::class)->findBy(['user' => $user], ['position' => 'ASC', 'id' => 'ASC']);
    }

    /**
     * Les stuffs de plusieurs profils en une requête, par id de profil, dans l'ordre.
     *
     * @param int[] $profileIds
     *
     * @return array<int, list<array>>
     */
    public function stuffsByProfile(array $profileIds): array
    {
        if ($profileIds === []) {
            return [];
        }
        $rows = $this->em->createQueryBuilder()
            ->select('s')->from(PlayedCharacterStuff::class, 's')
            ->where('IDENTITY(s.profile) IN (:ids)')->setParameter('ids', $profileIds)
            ->orderBy('s.position', 'ASC')->addOrderBy('s.id', 'ASC')
            ->getQuery()->getResult();
        $out = [];
        foreach ($rows as $stuff) {
            $out[$stuff->getProfile()->getId()][] = self::stuffView($stuff);
        }

        return $out;
    }

    /** @return array{id: ?int, label: string, url: string, featured: bool} */
    public static function stuffView(PlayedCharacterStuff $stuff): array
    {
        return ['id' => $stuff->getId(), 'label' => $stuff->getLabel(), 'url' => $stuff->getUrl(), 'featured' => $stuff->isFeatured()];
    }

    /** @return array{id: ?int, site: string, siteName: string, domain: string, label: string, url: string} */
    public static function linkView(MemberLink $link): array
    {
        $recognized = LinkSites::library($link->getUrl());

        return [
            'id' => $link->getId(),
            'site' => $link->getSite(),
            'siteName' => LinkSites::NAMES[$link->getSite()] ?? LinkSites::NAMES[MemberLink::SITE_AUTRE],
            'domain' => $recognized['domain'],
            'label' => $link->getLabel(),
            'url' => $link->getUrl(),
        ];
    }

    /** @return list<array> les stuffs d'un profil, dans l'ordre des positions */
    public static function stuffsOf(PlayedCharacterProfile $profile): array
    {
        $stuffs = $profile->getStuffs()->toArray();
        usort($stuffs, fn (PlayedCharacterStuff $a, PlayedCharacterStuff $b) => $a->getPosition() <=> $b->getPosition());

        return array_map(self::stuffView(...), $stuffs);
    }

    private static function label(mixed $value, string $what): string
    {
        $label = is_string($value) ? trim(preg_replace('~\s+~u', ' ', $value) ?? '') : '';
        if ($label === '') {
            throw HelpProfileError::invalid("$what est vide.");
        }
        if (mb_strlen($label) > PlayedCharacterStuff::LABEL_MAX) {
            throw HelpProfileError::invalid("$what fait 60 caractères au plus.");
        }

        return $label;
    }
}
