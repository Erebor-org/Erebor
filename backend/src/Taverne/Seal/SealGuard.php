<?php

namespace App\Taverne\Seal;

use App\Taverne\ParisDay;
use Doctrine\DBAL\Connection;

/**
 * Le verrou d'Erebordle (spec 10, § 4 ; plan de l'étape 0, § 3.9) : pendant sa partie, un membre
 * ne voit plus les pages qui montrent des membres. Une seule requête indexée
 * (`idx_taverne_play_status`).
 *
 * Scellé = une partie d'Erebordle en cours qui compte encore : celle du jour **d'aujourd'hui**
 * (une partie d'hier non close ne scelle plus rien, même si la commande de minuit n'est pas
 * passée), ou une course libre commencée il y a moins de 92 s (90 s et 2 s de tolérance).
 * Le verrou ne touche que ce membre, droits de la table ronde compris.
 */
final class SealGuard
{
    public const FREE_RUN_SECONDS = 92;
    public const MESSAGE = 'Les registres sont scellés le temps de ta partie.';

    public function __construct(private readonly Connection $db, private readonly ParisDay $paris)
    {
    }

    public function isSealed(int $userId): bool
    {
        $now = $this->paris->now();

        return (bool) $this->db->fetchOne(<<<'SQL'
            SELECT EXISTS (
                SELECT 1 FROM taverne_play p LEFT JOIN taverne_puzzle z ON z.id = p.puzzle_id
                WHERE p.user_id = :user AND p.game = 'EREBORDLE' AND p.status = 'EN_COURS'
                  AND ((p.mode = 'DAILY' AND z.day = :today) OR (p.mode = 'FREE' AND p.started_at > :since))
            )
            SQL, [
            'user' => $userId,
            'today' => ParisDay::format($this->paris->today()),
            'since' => $now->modify(sprintf('-%d seconds', self::FREE_RUN_SECONDS))->format(DATE_ATOM),
        ]);
    }
}
