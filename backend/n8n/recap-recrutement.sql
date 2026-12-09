-- Récap recrutement hebdomadaire → Discord #recrutement
-- Workflow n8n : Schedule (lundi) → Postgres (cette requête) → Code (recap-recrutement.js) → HTTP Request (webhook Discord)
-- Bilan de la semaine précédente, du lundi au dimanche. Mêmes règles que le dashboard recrutement.
-- Testé par tests/N8n/ScheduledQueriesTest.php : garder ce fichier identique au nœud n8n.
-- Heure de Paris : le site enregistre ses dates à l'heure de Paris, la base tourne en UTC.
-- Réglage « Masquer les recruteurs partis » du dashboard : s'il est coché, ils sortent des
-- classements (par recruteur, meilleurs recruteurs). Le nom du recruteur reste sur chaque recrue.
-- Début du suivi des départs (MEP des dashboards, 26/11/2026) : seules les recrues arrivées depuis
-- comptent dans le classement des meilleurs recruteurs (RecruitmentQueries::RETENTION_SINCE).
WITH p AS (
  SELECT date_trunc('week', l.now) - INTERVAL '7 days' AS ws, l.now, l.now::date AS today,
         DATE '2026-11-26' AS tracked_since,
         COALESCE((SELECT value = 'true'::jsonb FROM app_setting WHERE key = 'recruitment.hide_departed_recruiters'), false) AS hide_departed
  FROM (SELECT (now() AT TIME ZONE 'Europe/Paris')::timestamp AS now) l
),
counts AS (
  SELECT
    COUNT(*) FILTER (WHERE c.recruited_at >= p.ws AND c.recruited_at < p.ws + INTERVAL '7 days')::int                  AS recruits,
    COUNT(*) FILTER (WHERE c.recruited_at >= p.ws - INTERVAL '7 days' AND c.recruited_at < p.ws)::int                  AS previous,
    ROUND(COUNT(*) FILTER (WHERE c.recruited_at >= p.ws - INTERVAL '56 days' AND c.recruited_at < p.ws) / 8.0, 1)::float AS usual,
    COUNT(*) FILTER (WHERE c.archived_at >= p.ws AND c.archived_at < p.ws + INTERVAL '7 days')::int                    AS departures
  FROM characters c CROSS JOIN p
),
week_recruits AS (
  SELECT c.pseudo, c.class, rec.pseudo AS recruiter, rec.is_archived AS recruiter_departed,
         NOT c.is_archived AS still_here, c.recruited_at
  FROM characters c
  LEFT JOIN characters rec ON rec.id = c.recruiter_id
  CROSS JOIN p
  WHERE c.recruited_at >= p.ws AND c.recruited_at < p.ws + INTERVAL '7 days'
),
-- Classement sur 12 mois : recrues restées plus de 2 mois (61 jours).
top AS (
  SELECT rec.pseudo,
         COUNT(*)::int AS volume,
         COUNT(*) FILTER (WHERE (NOT c.is_archived OR c.archived_at IS NOT NULL)
                            AND c.recruited_at >= p.tracked_since
                            AND c.recruited_at + INTERVAL '61 days' <= p.now
                            AND (NOT c.is_archived OR c.archived_at >= c.recruited_at + INTERVAL '61 days'))::int AS stayed
  FROM characters c
  JOIN characters rec ON rec.id = c.recruiter_id
  CROSS JOIN p
  WHERE c.recruited_at <= p.now AND c.recruited_at > p.now - INTERVAL '12 months'
    AND NOT (p.hide_departed AND rec.is_archived)
  GROUP BY rec.id, rec.pseudo
),
-- Recrues de moins de 30 jours avec un avertissement ou un signalement fantôme.
watch AS (
  SELECT * FROM (
    SELECT c.pseudo,
           (p.today - c.recruited_at::date)::int AS days,
           rec.pseudo AS recruiter,
           (SELECT COUNT(*) FROM warnings w WHERE w.character_id = c.id)::int AS warnings,
           (SELECT COUNT(*) FROM ghost_vote v WHERE v.character_id = c.id)::int AS ghost_votes
    FROM characters c
    LEFT JOIN characters rec ON rec.id = c.recruiter_id
    CROSS JOIN p
    WHERE NOT c.is_archived
      AND c.recruited_at <= p.now
      AND c.recruited_at::date > p.today - 30
  ) x
  WHERE x.warnings > 0 OR x.ghost_votes > 0
)
SELECT
  to_char(p.ws, 'YYYY-MM-DD')                     AS week_start,
  to_char(p.ws + INTERVAL '6 days', 'YYYY-MM-DD') AS week_end,
  counts.recruits,
  counts.previous,
  counts.usual,
  counts.departures,
  counts.recruits - counts.departures             AS net,
  COALESCE((SELECT jsonb_agg(jsonb_build_object('pseudo', pseudo, 'class', class, 'recruiter', recruiter, 'stillHere', still_here)
                             ORDER BY recruited_at, pseudo) FROM week_recruits), '[]'::jsonb) AS recruits_list,
  COALESCE((SELECT jsonb_agg(jsonb_build_object('name', name, 'count', n) ORDER BY n DESC, name)
            FROM (SELECT COALESCE(recruiter, 'Sans recruteur') AS name, COUNT(*)::int AS n
                  FROM week_recruits CROSS JOIN p
                  WHERE NOT (p.hide_departed AND COALESCE(recruiter_departed, false))
                  GROUP BY 1) b), '[]'::jsonb) AS by_recruiter,
  COALESCE((SELECT jsonb_agg(jsonb_build_object('pseudo', pseudo, 'stayed', stayed) ORDER BY stayed DESC, volume DESC, pseudo)
            FROM (SELECT * FROM top WHERE stayed > 0 ORDER BY stayed DESC, volume DESC, pseudo LIMIT 3) t), '[]'::jsonb) AS top,
  COALESCE((SELECT jsonb_agg(jsonb_build_object('pseudo', pseudo, 'days', days, 'recruiter', recruiter,
                                                'warnings', warnings, 'ghostVotes', ghost_votes)
                             ORDER BY warnings + ghost_votes DESC, days, pseudo) FROM watch), '[]'::jsonb) AS watchlist
FROM p, counts;
