<?php

namespace App\Events;

use App\Dofus\DofusAssets;
use App\Entity\Events\CommunityEvent;
use App\Entraide\ParisTime;
use App\Media\MediaUrls;
use App\Notification\FrenchDates;

/** Liens, images et dates d'un événement, pour la cloche et Discord (toujours à l'heure de Paris). */
final class EventFormat
{
    private const WEEKDAYS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

    public function __construct(private readonly DofusAssets $assets, private readonly MediaUrls $media)
    {
    }

    public static function link(CommunityEvent $e): string
    {
        return '/evenements/' . $e->getSlug();
    }

    /** L'illustration : un chemin du pack servi par le front, ou la vignette d'un média envoyé. */
    public function image(CommunityEvent $e): ?string
    {
        $hash = MediaUrls::hashOf($e->getIllustration());
        if ($hash !== null) {
            return $this->media->thumb($hash);
        }

        return $e->getIllustration() !== null ? $this->assets->path($e->getIllustration()) : null;
    }

    /** « dimanche 20 décembre à 21 h », « samedi 19 décembre à 18 h 30 » */
    public static function date(\DateTimeInterface $at): string
    {
        $local = ParisTime::local($at);

        return sprintf('%s %s à %s', self::WEEKDAYS[(int) $local->format('N') - 1], FrenchDates::day($local), self::hour($local));
    }

    /** « 21 h », « 18 h 30 » */
    public static function hour(\DateTimeInterface $at): string
    {
        $local = ParisTime::local($at);
        $minutes = (int) $local->format('i');

        return $local->format('G') . ' h' . ($minutes > 0 ? sprintf(' %02d', $minutes) : '');
    }

    /** Le jour de Paris de $at est le lendemain de celui de $now. */
    public static function isTomorrow(\DateTimeInterface $at, \DateTimeInterface $now): bool
    {
        return ParisTime::local($at)->format('Y-m-d') === ParisTime::local($now)->modify('+1 day')->format('Y-m-d');
    }

    /** « 6 500 000 kamas » */
    public static function kamas(int $kamas): string
    {
        return number_format($kamas, 0, ',', "\u{202F}") . ' kamas';
    }

    /** « 1ᵉʳ », « 2ᵉ » ; au féminin (une équipe) « 1ʳᵉ ». */
    public static function place(int $place, bool $feminine = false): string
    {
        return $place === 1 ? ($feminine ? '1ʳᵉ' : '1ᵉʳ') : $place . 'ᵉ';
    }

    /** Quand : la date, ou pour un skin la période du vote. */
    public static function when(CommunityEvent $e): string
    {
        if ($e->isSkin() && $e->getSkinVoteStartsAt() && $e->getSkinVoteEndsAt()) {
            return sprintf('Dépôt jusqu\'au %s, vote jusqu\'au %s', self::date($e->getRegistrationClosesAt() ?? $e->getSkinVoteStartsAt()), self::date($e->getSkinVoteEndsAt()));
        }

        return $e->getStartsAt() ? ucfirst(self::date($e->getStartsAt())) : 'Date à fixer';
    }
}
