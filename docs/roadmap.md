# Roadmap de la refonte d'erebor-dofus.fr

> Tenue à jour par Claude Code : cocher un lot quand sa PR est fusionnée, et ajouter la date. Une case = une branche = une PR = une mise en production.

## Décisions

- **Direction artistique** : thème « Royaume » (noir bordeaux, rouge et or, Cinzel, cadres à coins dorés), avec la montagne comme métaphore de progression.
- **Relief** : fausse 3D partout (SVG isométrique et CSS), **au plus une scène en vraie 3D par page**, avec Three.js. La montagne de l'accueil, et la salle de l'armée du registre (8 décembre 2026).
- **Fond Royaume** : texture de pierre sombre, cartes en « dalle » de pierre à coins dorés, montagnes au bas de la page (8 décembre 2026).
- **Vocabulaire** : le groupe dirigeant s'appelle « la table ronde » (plus « le Conseil »). Le rang « Conseiller » garde son nom (8 décembre 2026).
- **Rangs** : chacun des 8 rangs d'ancienneté a son logo (`docs/design/assets/rangs/`) (8 décembre 2026).
- **Thème** : clair, sombre et royaume (par défaut). La personnalisation des couleurs (`/theme-customizer`) est retirée (décision du 7 décembre 2026).
- **En pause** : le voyage d'arrivée et la salle du trône.
- **Aucune fonctionnalité existante supprimée.**

## Phase 0 : cadrage (fait avec Claude, hors dépôt)

- [x] 0.1 Direction artistique
- [x] 0.2 Maquettes de l'accueil (v1 et v2) et du registre
- [ ] 0.3 Design system complet (complété au fil des lots)
- [ ] 0.4 Modèle de données des nouveautés (événements, entraide, titres, journal)
  - [x] **Entraide** (lot 08) : référentiels Dofus 3 copiés de dofusdb (métiers, donjons, succès), profil d'entraide (personnages joués, métiers, donjons, succès visés, disponibilités, puces, notes) et état du parcours, en migrations Doctrine. Spec `docs/specs/08-profil-onboarding.md` (11 décembre 2026)

## Phase 1 : socle visuel

- [x] 1.1 Tokens, polices, fond et ornements (avec le lot 01) (7 décembre 2026)
- [x] 1.2 Header, footer, structure de page (avec le lot 01) (7 décembre 2026)
- [x] 1.3 Composants de base et page `/styleguide` (avec le lot 01) (7 décembre 2026)
- [x] 1.3b **Menu et navigation** : une seule source pour la barre, le mobile et l'accueil ; « Membres » et l'onglet « Outils », adresses en français avec redirections, « Blacklist » partout. Spec `docs/specs/06-navigation.md` (9 décembre 2026)
- [ ] 1.4 Recherche globale Ctrl+K et aide « ? »
- [ ] 1.5 Bouton « ! » Signaler / Proposer, envoyé vers Discord via n8n

## Phase 2 : nouveau style pour l'existant, et nouveautés sans nouvelles données

- [x] 2.1 **Accueil avec la montagne 3D** : spec `docs/specs/01-accueil.md` (7 décembre 2026)
- [x] 2.1b **Accueil v2** : montagne sur toute la largeur avec porte et autel, logos de rang, logo dans le menu, table ronde, fond pierre. Spec `docs/specs/02-accueil-v2.md` (8 décembre 2026)
- [x] 2.2 **Le registre (Membres)** : salle de l'armée en 3D, cartes, fiches parchemin (spec `docs/specs/03-registre.md`), et toute la gestion (spec `docs/specs/04-registre-gestion.md`) (8 décembre 2026). L'ancienne page `/membres/gestion` est supprimée avec ses composants : l'adresse redirige vers `/membres`.
- [x] 2.3 **Fiche publique du membre** (lot 08) : la fiche parchemin du registre devient la fiche publique, avec les onglets Entraide (par défaut) et Registre, la pastille Discord, et pour la table ronde l'ID Discord et la présence sur le serveur. Spec `docs/specs/08-profil-onboarding.md` (11 décembre 2026)
  - [x] **La table ronde modifie un profil** (lot 08, étape 6) : « Modifier son profil » sur la fiche, profil et parcours d'un membre (`?membre=`), noté dans la chronique de la table ronde. Spec § 9 (13 décembre 2026)
  - [x] **Les stuffs et la collection** (lot 08.1) : jusqu'à 5 stuffs Dofusbook nommés par personnage (un mis en avant), « Ma bibliothèque » de 6 liens par compte (Dofusbook, DofusCollection, Barbofus, DofusDB ou autre, site reconnu à partir du lien), onglet Stuffs de la fiche publique, stuff mis en avant dans l'onglet Entraide et dans « Construis ton équipe ». Reprise des anciens liens en « Mon stuff » (migration Version20261221100000) ; la colonne `dofusbook_url` reste en lecture seule jusqu'à une seconde migration, dans une PR à part. Spec `docs/specs/08-1-liens-stuffs.md`, résumé de PR : `docs/audits/profil-stuffs-pr.md` (21 décembre 2026)
- [ ] 2.4 La table ronde
- [x] 2.5 **Les outils du registre** : les 7 pages d'administration au style outil, gabarit commun avec compteurs, avertissements en une vue (spec `docs/specs/05-outils-registre.md`, PR `docs/audits/outils-registre-pr.md`) (9 décembre 2026)
- [ ] 2.6 Tableau de bord de la direction
- [x] 2.6b **Dashboard recruteur** : « Le tableau du recrutement » restylé bloc par bloc (semaine, podium, qui reste, recrues à surveiller, départs, mois par mois, réglages des Meneurs), mode TV supprimé, droits inchangés (`RecruitmentAccess`). Spec `docs/specs/07-statistiques.md` (10 décembre 2026)
- [ ] 2.7 Gazette et chronologie d'un membre (le journal `GuildEvent` et le fil d'activité existent déjà : il reste les pages)
- [x] 2.8 **Statistiques** : « Le recensement d'Erebor », filtres combinés, paliers cliquables, figures, arrivées et départs, graphiques partagés avec bulle et vue tableau. Spec `docs/specs/07-statistiques.md` (10 décembre 2026)
- [x] 2.8b **Roues** (lot 11) : une vraie roue 3D (Three.js, repli 2D) commune aux trois roues, tirage au sort `crypto` avant l'animation, roue des membres sur `GET /roues/membres` (scellé pendant Erebordle) avec portraits par sexe, apparence, couronne, fiche et révélation en pied, un ornement par rang d'ancienneté, roues des classes (en pied, deux apparences) et des nombres (0 à 9999, 200 au plus), choix gardés sur l'appareil, ancien code et `canvas-confetti` retirés. Spec `docs/specs/11-roues.md`, PR `docs/audits/roues-pr.md` (15 décembre 2026)
- [x] 2.8c **Ornement de rang par défaut** : partout où l'apparence s'affiche (fiche, profil, classements, podium), le titre et l'ornement du rang d'ancienneté sont montrés tant que le membre n'en a pas choisi d'autres ; rangs atteints débloqués sans avoir joué ; la page Apparence s'ouvre sur « Obtenus ». Spec `docs/specs/10-mini-jeux.md` § 6, PR `docs/audits/ornement-de-rang-pr.md` (15 décembre 2026)
- [x] 2.8d **Construis ton équipe** (lot 11 v9) : la roue des classes devient un constructeur d'équipe du solo au B8, toujours tiré à la roue (classes choisies, « Toutes / Toutes sauf / Seulement », tirage un à un ou enchaîné), cartes avec élément conseillé selon le palier (Leveling ou Niveau 200), couverture des rôles, bilan (verdict, relances, difficulté, 8 conseils sourcés, profil), fiche de classe avec les Dofusbook des membres et des mules sur `GET /roues/classes/{breedId}/stuffs` (scellé pendant Erebordle). Spec `docs/specs/11-roues.md` § 5, PR `docs/audits/roues-equipe-pr.md` (16 décembre 2026)

## Phase 3 : nouvelles données communautaires

- [x] 3.1 Événements et inscriptions (remplace la carte « bientôt » de l'accueil). Lot 12, spec `docs/specs/12-evenements.md` ; les anciennes tables `events`, `event_participants`, `skin_submissions` et `skin_votes` (branches abandonnées, absentes de la prod) sont supprimées par la migration Version20261216150000. Pages `/evenements`, fiche, classement de saison, carte de l'accueil et gestion `/evenements/gestion` (animateurs et table ronde) ; rôle Animateur ; Discord par n8n ; résumé de PR : `docs/audits/evenements-pr.md` (16 décembre 2026)
- [x] 3.1b **Les équipes** (lot 12.1) : tous les types d'événement se jouent aussi par équipes, en équipes libres (capitaine, invitations, équipes ouvertes) ou tirées au sort le jour J parmi les présents ; bloc Participation et onglet Équipes dans la gestion, « Équipes à régler », page de l'événement par équipes (« Je participe » sans équipe, membre, capitaine, au tirage), résultats, skin et loto par équipe, « avec … » dans le profil ; cloche, Discord (`event_teams`) et échéances. Le cache-cache devient la course d'orientation (`ORIENTATION`). Migrations Version20261217090000 et Version20261217100000. Spec `docs/specs/12-1-equipes.md`, résumé de PR : `docs/audits/equipes-pr.md` (17 décembre 2026)
- [x] 3.1c **La course d'orientation** (lot 12.2) : une course à indices de 1 à 12 étapes, chacune un personnage tenu en jeu par un donneur ; parcours préparé dans la gestion (onglet Parcours, étapes à glisser, délais des aides, volontaires, « Prêt »), top départ et régie en direct (onglet En direct : coureurs × étapes, à surveiller, fil, validation et annulation à la main, abandon, message, fin) ; « Ma course » sur la page de l'événement (indice, indice de secours puis zone, mot de passe, frise, chrono), « Ma station » pour le donneur (`/evenements/:slug/station`), classement en direct pour tous ; résultats préremplis au chrono, message de fin et parcours dévoilé à la publication ; en individuel et par équipes. Direct toutes les 5 s avec `ETag` et 304, heures du serveur ; cloche, Discord (`event_course_started`, `event_course_arrival`, `event_course_results`) et journal. Migration Version20261217120000. Spec `docs/specs/12-2-course-orientation.md`, résumé de PR : `docs/audits/course-orientation-pr.md` (17 décembre 2026)
- [x] 3.2 **Entraide** (lot 09) : tableau des demandes, assistant pour poster, page de la demande (inscriptions, validation, invitations, clôture), annuaire par donjon, succès et métier, « Je peux aider », « Mes demandes », cloche de notifications, rappel en message privé, carte de l'accueil (remplace « Bientôt ») et invitation depuis la fiche. Annonces dans #entraide et messages privés par n8n (bot et flux à créer). Spec `docs/specs/09-entraide.md` (13 décembre 2026)
- [x] 3.2b **Les statuts et un personnage pour tous** (lot 16) : Membre, Ami de la Montagne ou Voyageur, calculé par le serveur ; `characters` devient une vue limitée à la guilde sur `all_characters` ; entrée « Qui frappe à la porte ? » avec les rôles Discord ; page `/portes` (demandes, voyageurs, amis, recruter sur la même ligne, délier) ; menu et accueil courts hors de la guilde ; statut choisi et deux réglages d'ouverture, coupés, dans Utilisateurs. Spec `docs/specs/16-statuts-personnages.md`, résumé de PR `docs/audits/statuts-personnages-pr.md` (24 décembre 2026)
- [ ] 3.3 Parcours du nouveau membre
  - [x] **Base** (lot 08) : parcours guidé `/profil/parcours`, Mon profil au style Royaume, connexion et création de compte avec Discord, proposition à la connexion et carte « Complète ton profil » sur l'accueil (11 décembre 2026)
  - [x] **Mot de passe oublié** (lot 08, étape 6) : par Discord (sans l'ancien mot de passe dans les 15 minutes) ou par un lien à usage unique de 24 h généré par un Owner dans Utilisateurs. Spec § 9 (13 décembre 2026)
  - [x] **Notifications du salon recrutement** (lot 08, étape 7) : « Nouveau compte » (déplacé de site-web, avec ou sans Discord) et « Profil complété » avec un résumé, pour les comptes créés après la mise en ligne. Flux n8n `recrutement` à créer. Spec § 10 (13 décembre 2026)

## Phase 4 : gamification

- [ ] 4.1 Titres de guilde
- [ ] 4.2 Classements bienveillants
- [ ] 4.3 Titres débloqués (parcours, participation)
- [ ] 4.4 **La Taverne** (lot 10, spec `docs/specs/10-mini-jeux.md`), en quatre PR :
  - [x] **10a, le socle** : visuels du jeu depuis le pack d'images (`tools/dofus-assets/`), Dofusdle (Normal et Expert, mode libre) et Erebordle, sceau anti-triche, Renommée et classements (jour, semaine, saison, entraide), récompenses (titres et ornements, rareté, séries), Apparence, onglet Taverne de la fiche, carte de l'accueil, cloche « Récompense » et salon #taverne par n8n (ouverture avec le rôle @Joueurs, récap, récompenses rares, podium du mois). Flux n8n `taverne`, rôle @Joueurs et variable `DISCORD_TAVERNE_ROLE_ID` à créer : `docs/discord-taverne.md` (14 décembre 2026)
  - [x] **10b, les autres jeux** : Sortdle (classe puis sort en bonus, icône floutée par le serveur), Fragment (cadre qui s'élargit), Panoplie (pièces dans leurs emplacements), Chaîne d'artisan (ressources communes de trois maillons), Avis de recherche (affiche sans prime), tous à 15 essais ratés et indices après 4, 8 et 12 ; mode libre des 7 jeux avec records par jeu et difficulté (Sortdle Facile, Difficile, Expert ; Fragment Normal, Expert) ; récap #taverne sur les 7 jeux. À la mise en ligne : migration `Version20261215090000`, puis une fois à la main la synchro dofusdb complète (objets, panoplies, recettes, détails des sorts) ; le pack reste celui de la 10a. Résumé : `docs/audits/taverne-jeux-pr.md` (14 décembre 2026)
  - [x] **Taverne : retours du 15 décembre** (lot 10.1, spec `docs/specs/10.1-retours-taverne.md`) : une cible incomplète n'est plus tirée, proposée ni acceptée (et la table ronde voit les fiches à compléter pour Erebordle) ; Dofusdle Normal = les boss ; suggestions d'Erebordle avec classe, arrivée et recruteur ; Panoplie en saisie libre et tolérante ; Chaîne d'artisan explicite (deux recettes, retour par recette, mode Difficile) ; ornements joués une fois ; « comment le débloquer » sur les récompenses ; une page `/classements` avec l'Ascension et la Précision ; sur l'accueil, les sorties du jour et le podium du mois ; un clic sur un portrait ouvre la fiche partout ; les champions du mois (couronne, palmarès, Panthéon, cloche). À la mise en ligne : migration `Version20261215180000`. Résumé : `docs/audits/taverne-retours-pr.md` (15 décembre 2026)
  - [ ] 10c, les duels : Mêlée de sorts, Chaîne de zone, Elo et ligues
  - [ ] 10d, les skins animés (si l'étude aboutit)

## Phase 5 : vitrine et immersion (en pause)

- [ ] 5.1 Page publique « Rejoindre Erebor »
- [ ] 5.2 Salle du trône
- [ ] 5.3 Décorations de saison
- [ ] 5.4 Ressources et veille Dofus
- [ ] 5.5 Teaser des prochaines fonctionnalités

## Correctifs hors lots

- [x] Sécurité de l'API personnages (R4, R6a, R6b, R6c) : registre complet réservé aux comptes, liste d'inscription minimale, doublon `/characters/lead` retiré, mules au format explicite, rang classique à l'import, routes brutes `/characters/all` et `/characters/with-recruiters` supprimées (8 décembre 2026)
- [x] Bellaphone, 20e classe : partout où l'on choisit ou affiche une classe, avec des visuels provisoires en contour grisé (à remplacer : `docs/design/assets/README.md`) (9 décembre 2026)
- [x] **Lenteurs en production** (branche `fix/performance`) : 20 processus PHP au lieu de 5, cache Symfony préparé dans l'image, appels lents journalisés (canal `perf`) ; notifications Discord envoyées après la réponse ; Taverne et entraide en requêtes groupées (`/taverne/today` 55 → 18 requêtes, résumé de l'entraide 12 → 3) ; front plus léger (paquet principal 1,08 Mo → 523 Ko, plus de transition globale, profil relu au plus toutes les 30 s, données gardées entre les pages) ; l'API sous `erebor-dofus.fr/api` (plus de requête OPTIONS). Audit et mesures : `docs/audits/performance-etape0.md` ; à vérifier côté Cloudflare (§ 4) (15 décembre 2026)
- [x] **Accès réservé aux membres actifs** (branche `fix/acces-membres-actifs`, préalable du lot 16) : un compte sans personnage, ou dont le personnage est archivé, reçoit 403 `not_member` sur toute l'API sauf son propre compte, dès l'archivage et sans reconnexion ; page « aucun membre actif » (`/sans-membre`), qui rouvre le site seule quand la fiche est réactivée ; un rôle d'administration garde l'accès sans personnage. Résumé : `docs/audits/acces-membres-actifs-pr.md` (24 décembre 2026)
