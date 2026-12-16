# PR « Les événements de guilde » (lot 12, branche `feature/evenements`, 16 décembre 2026)

Remplace la carte « bientôt » de l'accueil par de vrais événements : quiz, concours de skin,
tournoi, loto Skeunk, cache-cache et le reste, avec les inscriptions, un sondage de date, la
cagnotte, les résultats, un classement de saison et ses récompenses. Spec :
`docs/specs/12-evenements.md` ; audit, plan, réponses de Damien et écarts à la spec :
`docs/audits/evenements-etape0.md` (§ 6 à 8).

## Ce qui a changé

**1. La base et les droits (étape 1)**
- Les 4 anciennes tables (`events`, `event_participants`, `skin_submissions`, `skin_votes`),
  venues de branches abandonnées, sont supprimées, avec leurs mentions et 12 vieilles images de
  `backend/public/uploads/events/`. **En prod, ces tables n'existent pas** (vérifié le 16 déc.) :
  la migration ne fait rien là-bas.
- 15 tables `community_event*`, plus `media` et `community_event_idea`. Migrations
  `Version20261216150000`, `Version20261216151000` et `Version20261216160000`.
- Un nouveau rôle, **Animateur** (`ROLE_ANIMATEUR`), avec une case à part sur la page Utilisateurs.
  Le voter `EVENT_MANAGE` laisse gérer les animateurs et la table ronde. Tout est vérifié côté
  serveur ; le front ne fait que masquer.
- Les images envoyées (illustration, skin) sont lues par leur contenu (PNG, JPEG ou WebP), limitées
  à 8 Mo et 40 mégapixels, réencodées en WebP sans métadonnées, puis gardées en base (`bytea`).
  Elles sont servies par `/media/{hash}.webp`, jamais telles qu'envoyées.

**2. L'API (étape 2)** : l'agenda, la fiche, l'inscription avec le personnage principal seulement
(prospection pour le loto, liste d'attente), le sondage de date, le concours de skin (votes secrets
jusqu'aux résultats, pénalité ou exclusion), la roue du loto (l'animateur saisit le numéro sorti),
la cagnotte saisie par l'animateur, les résultats et les points, le classement, le vote du prochain
type, les idées des membres et le `.ics`. Toutes les dates sont en heure de Paris.

**3. Discord, la cloche et les échéances (étape 3)**
- Messages vers n8n seulement (webhook `evenements`, et `entraide_dm` pour le rappel privé) ;
  aucun jeton Discord dans le site. Détail : `docs/discord-evenements.md`.
- `app:events:echeances` toutes les 5 minutes (CronJob `events-echeances`) gère :
  - la veille de la clôture, la clôture et le rappel 1 h avant ;
  - les hausses de cagnotte, regroupées sur 15 min ;
  - l'ouverture et la fin du vote, la fin du vote du prochain type ;
  - la purge des images qui ne servent plus.
- Cloche, chronique (`event.published`, `event.closed`, `event.cancelled`) et récompenses de
  saison : Champion (ornement 183), Podium 2ᵉ et 3ᵉ (182 et 181), Fidèle (8 participations).

**4. Les pages des membres (étape 4)**
- `/evenements` : à venir, en cours, terminés, vote du prochain type et idées.
- `/evenements/:slug` : la fiche (inscription, sondage, skins et vote, roue du loto en direct,
  cagnotte, résultats).
- `/evenements/classement` : le classement de la saison.
- La carte de l'accueil.
- Un lien « Événements » dans la barre et dans `/classements`.

**5. La gestion (étape 5)** : `/evenements/gestion`, réservée aux animateurs et à la table ronde.
- **À gauche** : la liste, brouillons compris, triée par ce qui attend une action (résultats à
  publier, sondage en cours…), et « + Nouvel événement ».
- **Infos** : brouillon, publication, annulation avec une raison, suppression d'un brouillon.
  L'illustration vient du pack ou d'une image envoyée.
- **Sondage de date** : créneaux, qui a répondu, déplacer, choisir (ce qui publie), relancer.
- **Inscrits** :
  - présents et absents ;
  - inscrire un membre (prospection du loto) et la liste d'attente ;
  - pour un skin : les dépôts, les votes, la pénalité ou l'exclusion.
- **Cagnotte** : montant, objets, objectif, répartition par place, historique.
- **Résultats** :
  - places avec ▲▼ ; points et gains proposés selon la répartition (les ex æquo partagent) ;
  - « remis » ;
  - publication, puis réouverture pour corriger.
- **Le prochain type** : lancer un vote de 2 à 6 options, changer sa fin, le clore, lire les idées.
- **Sur téléphone**, la liste devient un menu déroulant et les résultats une carte par membre.

**6. L'en-tête** : le lien « Événements » faisait déborder la barre, de 44 à 214 px à 1440 selon les
rubriques du compte (et c'était déjà le cas à 1024 pour la table ronde). La barre mesure maintenant
sa place : elle resserre l'espacement, masque le texte du profil, **puis le nom « Erebor » à côté du
blason** pour les comptes qui ont beaucoup de rubriques, et passe au burger en dernier recours. Aucun
lien ne disparaît.

Aucune fonctionnalité existante retirée en dehors des 4 anciennes tables et de leurs mentions.

**Étape 6 : calendrier, menus et profil (retours de Damien du 16 décembre)**
- **Champs du site à la place de ceux du système** (`frontend/src/components/forms/`) :
  `ErDateField` (calendrier du mois, heures et minutes en boutons, valeurs en heure de Paris au
  même format qu'avant), `ErDuration` (durées courantes en boutons, réglage au quart d'heure, « fin à
  21 h 30 ») et `ErSelect` (menu Royaume, flèches, Début, Fin, Entrée, Échap et lettres au clavier,
  recherche sans accents au-delà de 12 choix, groupes, validation des formulaires conservée).
- **Plus aucun `<select>` ni champ date ou heure natif sur le site** : gestion des événements,
  registre (filtres, fiche, livre d'enrôlement, outils), profil, statistiques, veille, rangs,
  comptes, avertissements, recrutement, entraide, GW2, guide de style. Sur le parchemin des fiches,
  menus et calendrier passent en papier et encre.
- **Profil : « Mes événements » / « Ses événements »** : classement de la saison et depuis
  toujours, inscriptions à venir (liste d'attente comprise), participations passées avec place,
  points, kamas et objets gagnés, absences. API `GET /events/history` (moi, `?character=` pour le
  profil d'un membre), ouverte à tout membre comme le classement.

**Tests**
- Backend : 696 tests, 1 ignoré comme avant.
- Front : 427 tests Vitest dans 54 fichiers.
- ESLint : propre sur les fichiers du lot (les 5 erreurs restantes sont antérieures :
  AdvancedNotification, Notification, NotificationDemo, Pagination, Kicker).
- Pages parcourues dans le navigateur à 1440 et 375 px, sur la base de dev, avec Discord coupé.
- Captures : `docs/design/captures/evenements-etape4/`, `evenements-etape5/` et `evenements-etape6/`.

## Ce qui reste ouvert

- **Les illustrations par type** : la bibliothèque montre tout `images/illustrations/` du pack. Un
  tri par type (quiz, loto…) reste à faire.
- **Les lenteurs de la base de dev** : en local, `/admin/events` répond en 1,3 s et la fiche de
  gestion en 2,2 s (base distante). À surveiller en prod ; la liste et la fiche se chargent déjà en
  parallèle.
- **La roue du loto** reste à la main de l'animateur : le serveur ne tire rien (réponse 3 du § 6).

- **Les nouveaux menus et calendriers** ont été vérifiés dans la gestion des événements, le
  registre, une fiche, les statistiques et le profil. Les autres pages converties (veille, rangs,
  comptes, avertissements, recrutement, GW2) passent les tests et le lint mais n'ont pas été
  ouvertes une à une dans le navigateur.

## À configurer

1. **Avant la fusion** : rien à lancer en prod pour les anciennes tables (elles n'existent pas).
   Les migrations passent au déploiement comme d'habitude (`doctrine:migrations:migrate`, jamais
   `schema:update`).
2. **Helm** : le CronJob `events-echeances` est activé par `eventsEcheances.enabled` dans
   `values.prod.yaml`.
3. **Nginx** : `client_max_body_size` est passé à 10 Mo dans `symfony.conf` et dans le proxy `/api/`
   de `front.conf`. **Vérifier que la Gateway (namespace `gateway-api`) ne limite pas le corps des
   requêtes** en dessous.
4. **En dev** : recréer le conteneur backend (`docker compose up -d backend`) pour la limite d'envoi
   de 20 Mo (`backend/docker/php/uploads-dev.ini`).
5. **Le pack des visuels** : `make dofus-assets ZIP="Dofus 3 visuels Erebor.zip"` pour ajouter
   `images/illustrations/` (la liste blanche a changé).
6. **n8n** (quand le site ouvrira aux guildeux) :
   - créer le workflow `evenements` vers le salon #évènements ;
   - laisser passer `event: "community_event_reminder"` dans `entraide_dm` ;
   - régler les mentions (`@Joueurs`…) dans n8n.

   Tant que ces webhooks n'existent pas, rien ne bloque : la cloche du site suffit.
7. **Les animateurs** : cocher la case Animateur sur la page Utilisateurs, puis annoncer le rôle
   dans #site_web.

🤖 Generated with [Claude Code](https://claude.com/claude-code)

### Étape 6g : des messages Discord mis en forme

- Chaque message du salon et le rappel privé partent aussi en **Components V2** (champ `discord`, `DiscordCard`) : liseré or (bordeaux pour une annulation), type en petit, titre en lien, illustration en grand (sinon le blason de la guilde à côté du titre), faits, **boutons lien** (« S'inscrire », « Déposer mon skin », « Répondre au sondage », « Voter », « Voir les résultats », « Le classement de la saison », « Voir l'événement »).
- L'embed classique garde l'illustration en grand pour tous les messages : un workflow n8n non modifié continue de poster, sans boutons.
- La page d'un événement suit les ancres des boutons : `#participer` (inscription, sondage, dépôt), `#vote`, `#resultats`.
- **À configurer** : dans n8n, adresse du webhook Discord suivie de `?with_components=true` et corps `{{ JSON.stringify($json.body.discord) }}` (docs/discord-evenements.md). Les boutons gardent l'apparence de Discord ; leur affichage par un webhook ordinaire est à confirmer au premier message réel.

### Étape 6h : les objets de la cagnotte choisis dans le jeu

- Dans la gestion de la cagnotte, le champ « Objets » devient une recherche comme dans les jeux de la Taverne : tous les objets du jeu (icône, type), mot par mot (« coiffe bou »), un clic ajoute l'objet. Chaque objet a sa quantité ; un lot qui n'est pas un objet du jeu s'ajoute en lot libre.
- La page de l'événement montre les objets en tuiles (icône dans un cadre doré, type, « ×2 ») ; le compte « plus N objets » tient compte des quantités.
- Migration `Version20261216170000` : colonne `community_event.pot_item_list` (JSON). Le texte `pot_items` reste rempli (« 2 × Coiffe du Bouftou, Wabbit »), pour l'historique, Discord et les cagnottes déjà saisies, qui s'affichent en lots libres.
- Nouvelle route `GET /admin/events/items?q=` (droit de gestion des événements, couvert par le test des routes de gestion).
- Un objet ajouté seul, même sans kamas, est annoncé sur #évènements (regroupé par 15 minutes comme les kamas) : « La cagnotte de « X » s'enrichit », « Nouvel objet : Fëanor », et la liste « Dans la cagnotte ». Un objet retiré ne l'est pas.
