<?php

namespace App\Registre;

use Doctrine\DBAL\Connection;

/**
 * La chronique d'un membre (GET /characters/{id}/chronicle), la plus récente d'abord.
 *
 * Une seule requête SQL (UNION ALL), sans N+1 :
 *  - l'arrivée : recruited_at et le recruteur ;
 *  - les montées de palier, déduites comme sur l'accueil (HomeDashboardQueries) : rangs
 *    classiques (lead = false, required_days renseigné) au-delà du premier, atteints à
 *    recruited_at + required_days, tant que le membre n'était pas encore parti ;
 *  - le journal guild_event du personnage (ses mules y sont rattachées par character_id) ;
 *  - pour la table ronde seulement ($withSensitive, ROLE_SUPER_ADMIN et plus) : les
 *    avertissements, les signalements de la Veille et les modifications de profil faites par la
 *    table ronde (profile.edited_by_lead), les mots de passe réinitialisés (account.*) et les demandes
 *    d'entraide closes par la table ronde (help_request.closed_by_lead, lot 09). Le filtre est fait ici, côté serveur.
 *
 * Les mules qui partent ou reviennent avec leur principal ne font pas de ligne à part :
 * le départ ou le retour du membre suffit.
 */
final class ChronicleQueries
{
    private const SQL = <<<'SQL'
        SELECT * FROM (
          SELECT 'joined' AS type, c.recruited_at AS occurred_at, NULL::varchar AS mule_pseudo,
                 jsonb_build_object('recruiter', rec.pseudo) AS details, rec.pseudo AS actor
          FROM characters c
          LEFT JOIN characters rec ON rec.id = c.recruiter_id
          WHERE c.id = :id

          UNION ALL

          SELECT 'promoted', CAST(c.recruited_at::date + r.required_days AS timestamp), NULL,
                 jsonb_build_object('rank', r.name, 'requiredDays', r.required_days), NULL
          FROM characters c
          JOIN ranks r ON r.lead = false AND r.required_days IS NOT NULL
                    AND r.required_days > (SELECT MIN(required_days) FROM ranks WHERE lead = false AND required_days IS NOT NULL)
          WHERE c.id = :id
            AND c.recruited_at::date + r.required_days <= CAST(:now AS date)
            AND NOT (c.is_archived AND (c.archived_at IS NULL OR c.archived_at < c.recruited_at::date + r.required_days))

          UNION ALL

          SELECT e.type, e.occurred_at, e.mule_pseudo, e.payload,
                 COALESCE(ac.pseudo, u.username)
          FROM guild_event e
          LEFT JOIN "user" u ON u.id = e.actor_user_id
          LEFT JOIN characters ac ON ac.id = u.character_id
          WHERE e.character_id = :id
            AND NOT (e.type IN ('mule_left', 'mule_returned') AND COALESCE((e.payload->>'withMain')::boolean, false))
            %s
          %s
        ) chronicle
        WHERE occurred_at <= CAST(:now AS timestamp)
        ORDER BY occurred_at DESC, type
    SQL;

    /** Lignes du journal réservées à la table ronde : retirées de la chronique des autres. */
    private const LEAD_ONLY_EVENTS = "AND e.type NOT IN ('profile.edited_by_lead', 'account.password_reset_link', 'account.password_reset', 'help_request.closed_by_lead', 'account.linked', 'account.link_refused', 'account.unlinked', 'account.status_forced')";
    private const SENSITIVE_SQL = <<<'SQL'
          UNION ALL

          SELECT 'warning', w.created_at, NULL, jsonb_build_object('description', w.description), a.pseudo
          FROM warnings w
          LEFT JOIN characters a ON a.id = w.author_character_id
          WHERE w.character_id = :id

          UNION ALL

          SELECT 'ghost_vote', v.created_at, NULL, jsonb_build_object('reason', v.reason),
                 COALESCE(vc.pseudo, u.username)
          FROM ghost_vote v
          JOIN "user" u ON u.id = v.voter_id
          LEFT JOIN characters vc ON vc.id = u.character_id
          WHERE v.character_id = :id
    SQL;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return list<array{date: string, type: string, text: string, actor: ?string, mule: ?string, details: array}>
     */
    public function forCharacter(int $characterId, \DateTimeImmutable $now, bool $withSensitive): array
    {
        $rows = $this->connection->fetchAllAssociative(
            sprintf(self::SQL, $withSensitive ? '' : self::LEAD_ONLY_EVENTS, $withSensitive ? self::SENSITIVE_SQL : ''),
            ['id' => $characterId, 'now' => $now->format('Y-m-d H:i:s')]
        );

        return array_map(function (array $r) {
            $details = json_decode($r['details'] ?? 'null', true) ?: [];

            return [
                'date' => (new \DateTimeImmutable($r['occurred_at']))->format('Y-m-d\TH:i:s'),
                'type' => $r['type'],
                'text' => self::text($r['type'], $details, $r['mule_pseudo']),
                'actor' => $r['actor'],
                'mule' => $r['mule_pseudo'],
                'details' => $details,
            ];
        }, $rows);
    }

    /** Phrase de la chronique : le front l'affiche telle quelle. */
    private static function text(string $type, array $d, ?string $mule): string
    {
        $arrow = fn (?string $from, ?string $to) => sprintf('%s → %s', $from ?? '?', $to ?? '?');
        $cls = fn (?string $c) => $c !== null ? mb_convert_case($c, MB_CASE_TITLE) : null;

        return match ($type) {
            'joined' => isset($d['recruiter']) ? sprintf('Arrive dans la guilde, recruté par %s.', $d['recruiter']) : 'Arrive dans la guilde.',
            'promoted' => sprintf('Atteint le palier %s.', $d['rank'] ?? '?'),
            'left' => 'Quitte la guilde.',
            'returned' => 'Revient dans la guilde.',
            'rank_changed' => sprintf('Change de rang : %s.', $arrow($d['from']['name'] ?? null, $d['to']['name'] ?? null)),
            'mule_added' => sprintf('Nouvelle mule : %s.', $mule ?? '?'),
            'mule_left' => sprintf('La mule %s est archivée.', $mule ?? '?'),
            'mule_returned' => sprintf('La mule %s revient.', $mule ?? '?'),
            'main_switched' => sprintf('%s devient le personnage principal, à la place de %s.', $d['newMain'] ?? '?', $d['oldMain'] ?? '?'),
            'renamed' => $mule !== null || ($d['mule'] ?? false)
                ? sprintf('La mule %s est renommée %s.', $d['from'] ?? '?', $d['to'] ?? '?')
                : sprintf('Change de nom : %s.', $arrow($d['from'] ?? null, $d['to'] ?? null)),
            'class_changed' => $mule !== null || ($d['mule'] ?? false)
                ? sprintf('La mule %s change de classe : %s.', $mule ?? '?', $arrow($cls($d['from'] ?? null), $cls($d['to'] ?? null)))
                : sprintf('Change de classe : %s.', $arrow($cls($d['from'] ?? null), $cls($d['to'] ?? null))),
            'recruitment_corrected' => self::recruitmentText($d),
            'warning' => sprintf('Avertissement : %s', $d['description'] ?? ''),
            'ghost_vote' => sprintf('Mis sous veille : %s', $d['reason'] ?? ''),
            'profile.onboarding_completed' => 'Complète son profil d\'entraide.',
            'discord.linked' => 'Relie son compte Discord.',
            'discord.unlinked' => 'Délie son compte Discord.',
            'account.password_reset_link' => 'Lien de réinitialisation du mot de passe généré.',
            'account.password_reset' => 'Mot de passe réinitialisé avec le lien.',
            'account.linked' => sprintf('Le compte « %s » est relié à cette fiche%s.', $d['username'] ?? '?', ($d['request'] ?? false) ? ' après vérification' : ' grâce à son rôle Discord'),
            'account.link_refused' => sprintf('La demande du compte « %s » est refusée.', $d['username'] ?? '?'),
            'account.unlinked' => sprintf('Le compte « %s » est délié de cette fiche.', $d['username'] ?? '?'),
            'account.status_forced' => ($d['to'] ?? null) !== null
                ? sprintf('Statut du compte « %s » forcé : %s.', $d['username'] ?? '?', $d['to'])
                : sprintf('Statut du compte « %s » de nouveau automatique.', $d['username'] ?? '?'),
            'help_request.closed_by_lead' => sprintf('Sa demande d\'entraide « %s » est close par la table ronde.', $d['title'] ?? '?'),
            'event.published' => sprintf('Publie l\'événement « %s ».', $d['title'] ?? '?'),
            'event.closed' => ($d['won'] ?? false)
                ? sprintf('Remporte l\'événement « %s ».', $d['title'] ?? '?')
                : sprintf('Publie les résultats de l\'événement « %s ».', $d['title'] ?? '?'),
            'event.cancelled' => sprintf('Annule l\'événement « %s ».', $d['title'] ?? '?'),
            'course.started' => sprintf('Donne le top départ de « %s » (%s).', $d['title'] ?? '?', $d['runnersText'] ?? '?'),
            'course.finished' => sprintf('Termine la course « %s ».', $d['title'] ?? '?'),
            'profile.edited_by_lead' => sprintf('Profil d\'entraide modifié par la table ronde (%s).', implode(', ', $d['sections'] ?? []) ?: '?'),
            default => $type,
        };
    }

    private static function recruitmentText(array $d): string
    {
        $parts = [];
        if (isset($d['date'])) {
            $day = fn (?string $v) => $v ? (new \DateTimeImmutable($v))->format('d/m/Y') : '?';
            $parts[] = sprintf('arrivée le %s (au lieu du %s)', $day($d['date']['to'] ?? null), $day($d['date']['from'] ?? null));
        }
        if (isset($d['recruiter'])) {
            $parts[] = sprintf('recruteur %s (au lieu de %s)', $d['recruiter']['to'] ?? '?', $d['recruiter']['from'] ?? 'personne');
        }

        return $parts ? sprintf('Recrutement corrigé : %s.', implode(', ', $parts)) : 'Recrutement corrigé.';
    }
}
