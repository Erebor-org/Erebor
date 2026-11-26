-- Rappel membres fantômes → Discord, salon des notifs fantômes
-- Workflow n8n : Schedule (chaque jour) → Postgres (cette requête) → Code (rappel-fantomes.js) → HTTP Request (webhook Discord)
-- Ne renvoie une ligne que le bon jour (3 jours avant la fin de la manche), s'il y a des membres
-- signalés et au moins un lead qui n'a pas donné son avis. Sinon : aucune ligne, le workflow s'arrête.
-- Testé par tests/N8n/ScheduledQueriesTest.php : garder ce fichier identique au nœud n8n.
WITH params AS (
  SELECT 3     AS days_before_end,
         false AS force            -- mettre true pour tester : envoie le rappel quel que soit le jour
),
-- Heure de Paris : le site enregistre ses dates à l'heure de Paris, la base tourne en UTC.
timing AS (
  SELECT date_trunc('month', l.now)                                  AS month_start,
         (date_trunc('month', l.now) + INTERVAL '1 month')::date          AS closes_on,
         (date_trunc('month', l.now) + INTERVAL '1 month')::date - l.now::date AS days_left
  FROM (SELECT (now() AT TIME ZONE 'Europe/Paris')::timestamp AS now) l
),
-- Votants : comptes Enroleur et plus.
voters AS (
  SELECT u.id, u.character_id, COALESCE(c.pseudo, u.username) AS name
  FROM "user" u
  LEFT JOIN characters c ON c.id = u.character_id
  WHERE EXISTS (SELECT 1 FROM json_array_elements_text(u.roles) role
                WHERE role IN ('ROLE_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_OWNERS', 'ROLE_DAMS'))
),
-- Seuil : part des votants réglée sur le site (moitié par défaut), au moins 2.
rule AS (
  SELECT GREATEST(LEAST(2, GREATEST(1, n)), CEIL(percent * n / 100.0))::int AS threshold
  FROM (SELECT (SELECT COUNT(*) FROM voters)::int AS n,
               COALESCE((SELECT trim(both '"' FROM value::text)::int FROM app_setting WHERE key = 'ghost.threshold_percent'), 50) AS percent) s
),
round AS (
  SELECT r.id, r.opened_at
  FROM ghost_round r
  WHERE r.closed_at IS NULL AND r.opened_at >= (SELECT month_start FROM timing)
  ORDER BY r.id DESC
  LIMIT 1
),
-- Signalements retenus = signalements − leads qui l'ont vu actif.
nominees AS (
  SELECT v.character_id AS id, c.pseudo,
         GREATEST(COUNT(*) - COALESCE((SELECT COUNT(DISTINCT m.author_id) FROM ghost_comment m
                                       WHERE m.round_id = v.round_id AND m.character_id = v.character_id
                                         AND m.kind = 'seen_active'), 0), 0)::int AS retained
  FROM ghost_vote v
  JOIN round r ON r.id = v.round_id
  JOIN characters c ON c.id = v.character_id AND NOT c.is_archived
  GROUP BY v.round_id, v.character_id, c.pseudo
),
-- A donné son avis : a signalé, répondu ou indiqué l'avoir vu actif.
participation AS (
  SELECT character_id, voter_id AS user_id FROM ghost_vote WHERE round_id = (SELECT id FROM round)
  UNION
  SELECT character_id, author_id FROM ghost_comment WHERE round_id = (SELECT id FROM round)
),
-- Couples (lead, membre signalé) sans avis ; on ne donne pas son avis sur son propre personnage.
missing AS (
  SELECT vt.id AS voter_id, vt.name, n.id AS character_id
  FROM voters vt
  CROSS JOIN nominees n
  WHERE vt.character_id IS DISTINCT FROM n.id
    AND NOT EXISTS (SELECT 1 FROM participation p WHERE p.character_id = n.id AND p.user_id = vt.id)
)
SELECT
  to_char(round.opened_at, 'YYYY-MM-DD') AS opened_on,
  to_char(timing.closes_on, 'YYYY-MM-DD') AS closes_on,
  timing.days_left,
  rule.threshold,
  (SELECT jsonb_agg(jsonb_build_object(
            'pseudo', n.pseudo,
            'retained', n.retained,
            'reached', n.retained >= rule.threshold,
            'missing', (SELECT COUNT(*) FROM missing m WHERE m.character_id = n.id)::int)
          ORDER BY n.retained DESC, n.pseudo)
   FROM nominees n) AS nominees,
  (SELECT jsonb_agg(jsonb_build_object('name', name, 'count', n) ORDER BY n DESC, name)
   FROM (SELECT name, COUNT(*)::int AS n FROM missing GROUP BY voter_id, name) w) AS waiting
FROM params, timing, rule, round
WHERE (timing.days_left = params.days_before_end OR params.force)
  AND EXISTS (SELECT 1 FROM missing);
