<?php

namespace App\Entraide;

use App\Dofus\DofusAssets;
use App\Entity\Entraide\HelpRequest;
use App\Entraide\EntraideVocabulary as V;

/**
 * Les textes d'une demande, partagés par les notifications du site, l'API et Discord :
 * son titre, son image et son moment (« Jeudi 17 déc. · 21 h », « Dès que possible »),
 * toujours en heure de Paris.
 */
final class EntraideFormat
{
    private const DAYS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];
    private const MONTHS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

    /** « Œil de Vortex », « Costumage 160 et plus », ou l'objectif libre. */
    public static function title(HelpRequest $r): string
    {
        return match ($r->getType()) {
            V::DONJON => $r->getDungeon()?->getName() ?? 'Donjon',
            V::METIER => self::jobTitle($r),
            default => $r->getObjective() ?? V::TYPE_SHORT[$r->getType()] ?? 'Demande',
        };
    }

    /** Image du boss ou icône du métier (chemins du front : pack des visuels du jeu, sinon dépôt). */
    public static function image(HelpRequest $r, DofusAssets $assets): ?string
    {
        if ($r->getType() === V::DONJON && $r->getDungeon()?->getBossGfxId() !== null) {
            return $assets->monster($r->getDungeon()->getBossGfxId());
        }
        if ($r->getType() === V::METIER && $r->getJob() !== null) {
            return $assets->job($r->getJob());
        }

        return null;
    }

    public static function link(HelpRequest $r): string
    {
        return sprintf('/entraide/demandes/%d', $r->getId());
    }

    /** « Jeudi 17 déc. · 21 h » ou « Dès que possible ». */
    public static function when(HelpRequest $r): string
    {
        return $r->getStartsAt() !== null ? self::dateTime($r->getStartsAt()) : 'Dès que possible';
    }

    public static function dateTime(\DateTimeInterface $at): string
    {
        $local = ParisTime::local($at);

        return sprintf('%s · %s', self::day($local), self::hour($local));
    }

    /** « Jeudi 17 déc. » */
    public static function day(\DateTimeInterface $at): string
    {
        $local = ParisTime::local($at);

        return sprintf('%s %d %s', self::DAYS[(int) $local->format('N') - 1], (int) $local->format('j'), self::MONTHS[(int) $local->format('n') - 1]);
    }

    /** « 21 h », « 21 h 30 » */
    public static function hour(\DateTimeInterface $at): string
    {
        $local = ParisTime::local($at);
        $minutes = (int) $local->format('i');

        return $minutes === 0 ? sprintf('%d h', (int) $local->format('G')) : sprintf('%d h %02d', (int) $local->format('G'), $minutes);
    }

    private static function jobTitle(HelpRequest $r): string
    {
        $name = $r->getJob()?->getName() ?? 'Métier';
        $level = $r->getJobMinLevel() ?? 0;

        return $level > 0 ? sprintf('%s %d et plus', $name, $level) : $name;
    }
}
