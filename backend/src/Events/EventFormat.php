<?php

namespace App\Events;

use App\Dofus\DofusAssets;
use App\Entity\Events\CommunityEvent;
use App\Media\MediaUrls;

/** Liens et images d'un événement, pour la cloche et Discord. */
final class EventFormat
{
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
}
