# PR « Lenteurs en production » (branche `fix/performance`, 15 décembre 2026)

Le site était très lent en prod depuis les dernières PR, surtout sur l'entraide et la Taverne
(jusqu'à 5 s à chaque page ou à chaque clic). Audit, mesures et détail de chaque étape :
`docs/audits/performance-etape0.md`.

## Ce qui a changé

**1. Serveur et journaux**
- PHP-FPM : 20 processus au lieu des 5 de l'image de base (`backend/docker/php/zz-erebor-pool.conf`).
  Avec 5, la 6e requête simultanée attendait qu'une autre se libère.
- Cache Symfony préparé dans l'image (`cache:warmup`) : le pod et les CronJobs démarrent chauds.
- `server_version: '16'` pour Doctrine.
- Appels de plus d'1 s journalisés (canal `perf`, JSON sur la sortie d'erreur : « Appel lent : … »,
  avec la durée, le nombre de requêtes SQL et leur temps). nginx journalise `rt=` et `urt=`.
- Le front abandonne un appel au bout de 30 s au lieu d'attendre sans fin.

**2. Notifications Discord après la réponse**
- Les messages vers n8n partent une fois la réponse envoyée au membre, en parallèle, et une erreur
  ne bloque plus rien. Les invitations de l'entraide partent en parallèle.

**3. La Taverne côté serveur**
- `/taverne/today` : 55 → 18 requêtes (2,0 → 0,7 s sur la base de dev) ; premier appel du jour
  73 → 40 (4,9 → 2,9 s). Tirage tenté au plus toutes les 5 min, réponses d'hier en cache.
- Chaîne d'artisan : 9 → 1 à 2 requêtes par affichage ; référentiel lu une fois par minute.

**4. L'entraide côté serveur**
- Résumé (badge des onglets) 12 → 3 requêtes, tableau 10 → 1, « Je peux aider » 18 → 9,
  « Mes demandes » 13 → 4.

**5. Le front**
- Paquet principal 1,08 Mo → 523 Ko ; affichage sans attendre la vérification du pack d'images.
- Plus de transition de 300 ms sur tous les éléments (150 ms sur les éléments qu'on touche).
- Profil relu au plus toutes les 30 s ; Classements sans appel en double et périodes gardées ;
  « Mes demandes » mise à jour sur place ; ornements de l'Apparence chargés à l'approche de l'écran ;
  rechargement automatique quand un déploiement a remplacé les fichiers d'un onglet ouvert.

**6. L'API sur le domaine du site**
- Le site appelle `erebor-dofus.fr/api/…` : plus de requête `OPTIONS` avant chaque appel, plus de
  seconde connexion TLS. `api.erebor-dofus.fr` reste en place, et la connexion Discord en part
  toujours.

Aucune fonctionnalité retirée. Tests : backend 595 (1 ignoré, comme avant), front 203, ESLint
propre ; pages parcourues dans le navigateur en local ; image de prod et conf nginx testées en
local.

## Écarts avec le plan annoncé

- Délai des notifications gardé à 5 s (au lieu de 3) : elles partent après la réponse, le membre
  n'attend plus.
- Écartés après mesure : cache du manifeste des visuels, index trigramme de la recherche, cache des
  classements côté serveur, point d'accès dédié à la fiche d'un membre. Chacun coûtait moins que
  ce qu'il aurait ajouté de complexité (détail dans l'audit).
- Délai maximum des appels du front : 30 s plutôt que 15 (imports et synchros longues).

## À configurer

Rien d'obligatoire : pas de migration, pas de nouvelle variable GitHub, pas de changement Helm.

- Pour revenir à l'ancien domaine d'API sans revenir sur la PR : passer
  `--build-arg VITE_API_BASE=` au build de l'image nginx (`.github/workflows/build.yml`).

## À vérifier après la mise en ligne

1. **Cloudflare** (zone erebor-dofus.fr) :
   - aucune règle « Cache Everything » ni règle de cache sur `erebor-dofus.fr/*` (elle mettrait en
     cache les réponses de `/api`) ;
   - les règles WAF ou de limitation propres à `api.erebor-dofus.fr` doivent aussi couvrir
     `erebor-dofus.fr/api/*` ;
   - « Bot Fight Mode », « Under Attack », Rocket Loader : à couper s'ils sont actifs ;
   - mesure depuis chez toi : `curl -s -o /dev/null -w "%{time_starttransfer}\n" https://erebor-dofus.fr/cdn-cgi/trace`.
     Au-dessus de 0,1 s de façon répétée, une partie de la lenteur vient de Cloudflare, pas du site.
2. **Journaux du pod** (Lens) : les lignes « Appel lent » du conteneur symfony, et `rt=` / `urt=`
   dans celui de nginx. Un `urt` faible avec un ressenti lent pointe vers le réseau ou Cloudflare.
3. **Connexion Discord** : un essai « Se connecter avec Discord » et un « Lier mon compte ».

## Ce qui reste ouvert

- Où est la base de prod (hôte de `DATABASE_URL`) ? Hors du cluster, chaque requête SQL coûte un
  aller-retour réseau, et des connexions persistantes deviendraient utiles.
- 2 CPU pour le conteneur Symfony, ou 2 répliques, si les journaux montrent des appels lents sous
  charge.
- La lenteur mesurée de Cloudflare sur cette zone (0,3 à 7 s pour `/cdn-cgi/trace`, contre 0,03 s
  pour un autre site au même point de présence) : hors du code, à voir dans le tableau de bord.
