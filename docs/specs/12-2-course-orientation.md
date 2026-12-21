# Spec 12.2 : la course d'orientation

> Lot 12.2, après le lot 12 (événements, fusionné) et le lot 12.1 (les équipes, `docs/specs/12-1-equipes.md`). Le lot 12 reste la base : événement, inscription, cagnotte, résultats, points, Discord ; les écarts actés sont dans `docs/audits/evenements-etape0.md`, § 6 à 8. Maquettes : rangée **Q** du canevas, **Q7 à Q9**, https://claude.ai/artifact/KAHDHNKipUMwXkHvmjM67d. Captures : `docs/design/maquettes/evenements-course-*.jpg`.
>
> **Le principe** : une course à indices enchaînés, **en individuel ou par équipes** (le réglage « Participation » du lot 12.1). Chaque étape est un personnage placé en jeu par un organisateur, « le donneur ». Un indice mène à lui. Toute l'équipe sur sa map, le capitaine lui écrit en jeu, il donne un mot de passe, l'équipe le tape sur le site, et l'indice suivant s'affiche. Le site remplace l'Excel de l'animateur, les indices envoyés en message privé et le message de fin écrit à la main.
>
> **Les données des maquettes** sont celles de l'édition 12 de Pierrick (18 mai 2025) : 6 étapes (Lord-Julietta, Fasciolose, Paranoia, Lord-Julith, Ontas, Graveyard), 7 équipes de 2, cagnotte de 28 000 000.

## 0. Les décisions (Damien, 16 décembre 2026)

| Sujet | Décision |
|---|---|
| Type | **La course d'orientation** (anciennement « cache-cache », renommée au lot 12.1) : type `ORIENTATION`, libellé « Course d'orientation ». |
| Participation | **Au choix, comme tout événement** (lot 12.1) : en individuel, chacun court seul ; par équipes, libres ou tirées au sort, avec un capitaine. La mécanique de la course est la même. |
| Validation d'une étape | **Mot de passe et bouton** : le donneur donne un mot de passe en jeu, le coureur (ou un membre de l'équipe) le tape sur le site. Le donneur peut aussi valider d'un clic depuis sa page. L'animateur peut valider à la main. |
| Aides | **Gratuites, comme en 2025** : l'indice de secours est disponible 10 minutes après le début de l'étape, la zone 5 minutes après que le coureur a vu l'indice de secours. |
| Parcours | **Le même ordre pour tous les coureurs**, avec une option « départs décalés » : chaque coureur commence à une étape différente, l'arrivée reste commune. |

**Repris tel quel de l'édition 12** :
- les noms des personnages à trouver sont montrés dès les inscriptions ;
- seul le capitaine écrit aux donneurs en jeu, pour éviter le flood ;
- par équipes, toute l'équipe doit être sur la map du donneur, ce que le donneur vérifie en jeu ;
- des volontaires peuvent aider à l'organisation au lieu de courir ;
- le message de fin donne le classement, les chronos, les gains, puis les indices et leurs réponses.

**Le coureur** : dans toute cette spec, « le coureur » est **l'équipe** quand l'événement est par équipes, et **le membre** quand il est individuel. En individuel, il n'y a ni capitaine ni « toute l'équipe sur la map » : le coureur écrit lui-même au donneur.

## 1. Le déroulé

1. **Avant** (lot 12) : l'événement est publié, les membres s'inscrivent avec leur personnage principal, la cagnotte grossit. **« Je veux aider à l'organisation »** sur la page : l'animateur voit les volontaires et leur confie des étapes.
2. **La préparation** (onglet Parcours, Q8) : les étapes, dans l'ordre, avec leur donneur, leurs coordonnées, l'indice, l'indice de secours, la zone, la réponse et le mot de passe ; le lieu du départ ; les réglages.
3. **Le jour J, avant le départ** : l'animateur pointe les présents (lot 12). Par équipes, les équipes sont prêtes (libres) ou il les tire au sort et les annonce (onglet Équipes du lot 12.1).
4. **Le top départ** (onglet En direct) : l'animateur clique. Le chrono démarre pour tout le monde au même instant, et chaque coureur voit son premier indice.
5. **La course** : la page « Ma course » de chaque coureur, la page « Ma station » de chaque donneur, la régie de l'animateur et le classement en direct, rafraîchis toutes les 5 secondes.
6. **L'arrivée** : la validation de la dernière étape arrête le chrono du coureur. Un message Discord par arrivée.
7. **La fin** : « Terminer la course ». Le classement est calculé, l'onglet Résultats est prérempli (par équipes : gains par équipe, partagés entre ses membres), puis « Publier les résultats » (lot 12) : points, gains, **parcours dévoilé** sur la page et sur Discord.

## 2. Le modèle de données

**Migrations Doctrine uniquement.** Sur `community_event` (lot 12), des colonnes en plus, utilisées seulement pour le type `ORIENTATION` :

| Colonne | Rôle |
|---|---|
| `course_shifted_starts` (bool, false) | Départs décalés. |
| `course_backup_after_min` (smallint, 10) | L'indice de secours, après le début de l'étape. |
| `course_zone_after_min` (smallint, 5) | La zone, après que le coureur a vu l'indice de secours. |
| `course_show_names` (bool, true) | Les noms des personnages visibles dès les inscriptions. |
| `course_live_public` (bool, true) | Le classement en direct visible de tous les membres. |
| `course_started_at`, `course_finished_at` | Le top départ, la fin. |

Le lieu du départ est le `location` de l'événement (lot 12).

**Les nouvelles tables** :

| Table | Colonnes | Contraintes |
|---|---|---|
| `community_event_course_step` | `id`, `event_id`, `position`, `character_name` (40), `holder_user_id` → `user` (le donneur), `map_x`, `map_y` (smallint), `place` (120, dévoilé à la fin), `clue` (300), `backup_clue` (300), `zone` (120), `answer` (500, dévoilée à la fin), `password` (40) | unique `(event_id, position)` ; la dernière position est l'arrivée |
| `community_event_course_helper` | `event_id`, `user_id`, `created_at` | clé `(event_id, user_id)` ; un volontaire ne peut pas être inscrit |
| `community_event_course_runner` | `id`, `event_id`, `team_id` → `community_event_team` (par équipes) **ou** `user_id` → `user` (en individuel), `start_offset` (smallint, 0), `finished_at`, `abandoned_at` | exactement un des deux renseigné ; unique `(event_id, team_id)` et `(event_id, user_id)` ; créés au top départ, à partir des équipes non dissoutes ou des présents |
| `community_event_checkpoint` | `id`, `runner_id`, `step_id`, `started_at`, `backup_seen_at`, `zone_seen_at`, `validated_at`, `method` (`CODE`, `HOLDER`, `MANAGER`), `validated_by` → `user`, `failed_attempts` (smallint) | unique `(runner_id, step_id)` ; créée quand l'étape devient l'étape en cours du coureur |

**Le mot de passe est stocké en clair** : le donneur doit le lire sur sa page. Il ne sort jamais vers les coureurs ni vers l'API publique (§ 6).

**Le parcours d'un coureur** : les étapes dans l'ordre. Avec les départs décalés, les étapes intermédiaires (toutes sauf la dernière) tournent de `start_offset` ; l'arrivée reste la dernière pour tout le monde. Au top départ, les décalages sont distribués à tour de rôle (coureur 1 : 0, coureur 2 : 1…, modulo le nombre d'étapes intermédiaires).

## 3. Les règles

- **Ce que voit un coureur** : le nom et l'indice de son étape en cours ; ses étapes passées (nom, heure) ; les noms de tous les personnages si `course_show_names` (sans l'ordre quand les départs sont décalés). Jamais les coordonnées, lieux, réponses ou mots de passe avant la fin.
- **Le mot de passe** : comparé sans majuscules, accents, espaces ni ponctuation (« Rouleau », « rouleau », « ROULEAU ! » sont bons). Seul celui de l'étape en cours du coureur compte. Le message d'erreur reste général (« Ce n'est pas le bon mot de passe »). **5 essais par minute et par équipe** (RateLimiter Symfony), comptés dans `failed_attempts`. N'importe quel membre de l'équipe peut le taper.
- **La validation par le donneur** : il ne peut valider qu'un coureur dont l'étape en cours est la sienne. **Par l'animateur** : l'étape en cours de n'importe quel coureur ; il peut aussi annuler la dernière validation d'un coureur (l'étape redevient en cours, l'annulation est inscrite au journal de la course).
- **Les aides** : l'indice de secours est disponible à `started_at + course_backup_after_min` ; le coureur clique pour le voir (`backup_seen_at`). La zone est disponible à `backup_seen_at + course_zone_after_min`. **Aucune pénalité** ; l'usage apparaît dans la régie et dans les résultats (« sans aide », « indice de secours », « et zone »).
- **Le chrono** : de `course_started_at` à la validation de la dernière étape, en heure du serveur. Les décomptes affichés par le navigateur ne décident de rien.
- **Les équipes** (par équipes) viennent du lot 12.1 et sont figées au top départ. En individuel, chaque présent est un coureur.
- **Les donneurs et les volontaires** ne courent pas. Un membre peut tenir plusieurs personnages (plusieurs comptes).
- **Abandon** : le coureur (le capitaine, par équipes) ou l'animateur peut déclarer l'abandon ; il reste présent (points de participation) et se classe après les coureurs arrivés.
- **La fin** : « Terminer la course » fige tout (plus de validation). Le classement : les coureurs arrivés au chrono, puis les autres au nombre d'étapes passées, puis à l'heure de leur dernière validation.
- **Les résultats** : ceux du lot 12 en individuel ; ceux du lot 12.1 par équipes (une ligne par membre avec la place de son équipe, les points de la place pour chacun, le gain de l'équipe partagé et arrondi au millier inférieur). « Remis » se coche membre par membre.

## 4. L'API

**Les membres** :

| Méthode et route | Rôle |
|---|---|
| `GET /events/{slug}/course` | Le public : réglages, noms des personnages (si `course_show_names`), coureurs (équipes et capitaines, ou membres), progression en direct (étapes passées, heure de la dernière validation, chrono d'arrivée) si `course_live_public`. **Après `CLOSED`** : le parcours dévoilé (personnage, indice, lieu, coordonnées, réponse, donneur). |
| `GET /events/{slug}/course/mine` | Mon coureur (mon équipe ou moi) : membres et capitaine par équipes, parcours passé avec les heures, l'étape en cours (personnage, indice, `started_at`, heure de disponibilité du secours et de la zone, leur texte s'ils ont été vus), dernier message de l'animateur. 404 si je ne cours pas. |
| `POST /events/{slug}/course/mine/code` | `{code}` → l'étape validée et la suivante, ou 422 (message général), ou 429. |
| `POST /events/{slug}/course/mine/backup` · `.../zone` | Voir l'indice de secours, la zone. 409 si c'est trop tôt. |
| `POST /events/{slug}/course/mine/abandon` | Abandon (moi en individuel, le capitaine par équipes). |
| `POST` / `DELETE /events/{slug}/helpers` | Me proposer pour aider, retirer ma proposition (pas si je suis inscrit ; jusqu'à la clôture des inscriptions). |

**Les donneurs** :

| Méthode et route | Rôle |
|---|---|
| `GET /events/{slug}/course/station` | Mes étapes (une ou plusieurs) : personnage, coordonnées, lieu, **mot de passe**, et les coureurs avec leur état (passée à…, te cherche depuis…, pas encore là). |
| `POST /events/{slug}/course/station/{stepId}/runners/{runnerId}/validate` | Valider un coureur sur mon étape. |

**Les gestionnaires** (`EVENT_MANAGE`, lot 12) :

| Méthode et route | Rôle |
|---|---|
| `GET /admin/events/{id}/course` | Tout : réglages, étapes, volontaires, coureurs, tableau en direct, alertes, fil. |
| `PUT /admin/events/{id}/course/settings` | Les réglages (§ 2). |
| `PUT /admin/events/{id}/course/steps` | Les étapes (liste complète, dans l'ordre). Verrouillé après le top départ, sauf les textes. |
| `POST /admin/events/{id}/course/start` | Le top départ. Refusé s'il manque un donneur, un indice ou un mot de passe, ou s'il n'y a pas de coureur (ou une équipe sous le minimum, lot 12.1). |
| `POST /admin/events/{id}/course/runners/{runnerId}/validate` · `DELETE .../validate/last` | Valider l'étape en cours, annuler la dernière. |
| `POST /admin/events/{id}/course/runners/{runnerId}/abandon` | Abandon. |
| `POST /admin/events/{id}/course/message` | `{text}` (200) : un message à tous les coureurs (cloche et « Ma course »). |
| `POST /admin/events/{id}/course/finish` | Terminer : classement calculé, résultats préremplis (`PUT /admin/events/{id}/results`, lot 12 ou 12.1). |

**Le direct** : « Ma course », « Ma station », la régie et le classement interrogent leur route toutes les **5 secondes** pendant la course (réponse 304 si rien n'a changé, avec un `ETag`). Pas de websocket.

## 5. Les écrans

### 5.1 La page de l'événement (`/evenements/:slug`, maquette Q7)
Pour le type `ORIENTATION`, la page du lot 12 change selon le moment :
- **Avant le départ** : le départ (compte à rebours, rendez-vous, « comment ça marche » en 4 étapes), les personnages à trouver, par équipes, les équipes (la mienne en surbrillance, les capitaines), et à droite mon équipe, les règles, la cagnotte (répartition par équipe).
- **Pendant la course, pour un coureur : « Ma course »** (le titre dit « Ma course » en individuel, « Ma course · Équipe 3 » par équipes) :
  - la frise des étapes (passées avec leur heure, en cours, à venir) ;
  - trois compteurs : sur cette étape, depuis le départ, la place en ce moment ;
  - l'indice sur un parchemin ;
  - l'indice de secours et la zone, avec leur décompte puis leur bouton ;
  - le champ du mot de passe, avec le rappel « toute l'équipe sur la map, le capitaine écrit au donneur » par équipes, ou « écris-lui en message privé » en individuel ;
  - à droite, mon équipe (par équipes), le classement en direct, et « Un souci ? Écris à l'animateur en jeu ».
- **Pendant la course, pour les autres membres** : le classement en direct (sans lieux ni indices).
- **Terminé** : les résultats (place, coureur, chrono, gains, par équipes la part de chacun, « remis ✓ », points, aides utilisées), **le parcours dévoilé** (personnage, indice, réponse, coordonnées, lieu, donneur) et, pour un coureur, « Ta course » (temps de chaque étape).
- Sur téléphone (maquette Q9), « Ma course » tient en un écran : frise, indice, compteurs, mot de passe, boutons d'aide, classement replié.

### 5.2 La gestion (`/evenements/gestion`, maquette Q8)
Pour le type `ORIENTATION`, deux onglets s'ajoutent à ceux du lot 12 : Parcours et En direct. Par équipes, l'onglet Équipes du lot 12.1 sert à former les équipes ; la maquette Q8 en montre une version simplifiée.
- **Parcours** : les étapes à glisser, chacune repliée en une ligne (personnage, donneur, coordonnées, lieu, mot de passe, ce qui est rempli) et dépliée en formulaire (personnage, donneur parmi les volontaires et les gestionnaires, position, lieu, indice, indice de secours, zone, réponse, mot de passe avec « Un autre »). À droite : le départ, les délais des aides, les interrupteurs (noms visibles, départs décalés, direct public), les volontaires, et la vérification « Prêt ».
- **En direct** : avant le départ, le grand bouton **Top départ** ; ensuite, le chrono et les arrivées, le **tableau coureurs × étapes** (heure de passage, aides vues, étape en cours avec sa durée : jaune après 10 minutes, rouge après 20), « Valider l'étape » et « Annuler » par coureur, **À surveiller** (coureurs bloqués, arrivées), **le fil** (validations avec leur méthode, aides vues), « Message à toutes les équipes », « Terminer la course ».
- **Résultats** : prérempli au chrono ; par équipes, le gain de l'équipe (modifiable), la part de chacun ; les points, « Remis » par membre, **le message de fin** prérempli (modifiable) et « Dévoiler le parcours ».

### 5.3 Le donneur (`/evenements/:slug/station`, maquette Q9)
Faite pour le téléphone : mon personnage, son étape et ses coordonnées, **le mot de passe en grand**, le rappel « par équipes, seulement quand toute l'équipe est sur ta map », la liste des coureurs (passé à…, te cherche depuis…, pas encore à ton étape) avec « Valider ». Si je tiens plusieurs personnages, un onglet par personnage.

### 5.4 Aider à l'orga (maquette Q9)
Sur la page de l'événement, jusqu'à la clôture des inscriptions : « Je veux aider à l'organisation » (ou « Retirer ma proposition »). Pas pour un inscrit.

## 6. Ce qui ne doit pas fuiter

- Un indice ne part que vers le coureur qui a atteint l'étape (tous les membres de son équipe, par équipes). Ni la page, ni l'API, ni le code source ne contiennent les indices suivants.
- Les mots de passe ne partent que vers le donneur de l'étape et les gestionnaires.
- Les coordonnées, lieux et réponses ne sont publics qu'après `CLOSED`, si l'animateur dévoile le parcours.
- Toutes les heures viennent du serveur.

## 7. Discord, cloche et journal

**#évènements** (webhook `evenements` du lot 12) :

| Moment | Message |
|---|---|
| Top départ | « Top départ ! 7 équipes sont lancées » (ou « 14 coureurs »), lien vers le direct. |
| Chaque arrivée | « RaifQa et Cheaker-Mautin franchissent la ligne d'arrivée en 36:04. » Rien sur le parcours. |
| Résultats | Le message de fin : remerciements (co-organisateurs, donateurs), classement, chronos et gains, puis **le parcours dévoilé** (personnage, indice, lieu), lien vers la page. |

Pas de message à chaque étape : ce serait du flood, et un indice pour les autres.

**La cloche** (en plus de celle du lot 12.1) : tu tiens l'étape n (donneur) ; top départ ; message de l'animateur ; résultats (place, gains, points).

**Le journal** (`GuildEvent`) : `course.started`, `course.finished`.

## 8. Les tests

**PHPUnit** :
- parcours avec et sans départs décalés (l'arrivée reste la dernière) ;
- mot de passe : normalisation, mauvaise étape, essais limités ;
- aides : secours trop tôt (409), zone avant d'avoir vu le secours (409), heures enregistrées ;
- droits : un donneur ne valide que sur son étape et que le coureur qui y est ; un autre coureur ne voit rien ; un volontaire ne peut pas s'inscrire ; validation refusée après la fin ;
- en individuel et par équipes : coureurs créés au top départ (équipes non dissoutes ou présents) ; le même parcours de bout en bout dans les deux cas ;
- top départ refusé s'il manque quelque chose ;
- fin : classement (arrivées au chrono, puis étapes passées, puis dernière validation), abandon, résultats par membre (points de la place de l'équipe, gains partagés et arrondis) ;
- fuites : aucun indice, mot de passe, lieu ou réponse dans les réponses publiques ou d'un autre coureur avant la fin ; parcours dévoilé après `CLOSED`.

**Vitest** : décomptes des aides, états de « Ma course », tri du classement en direct, liste de « Ma station », couleurs du tableau de la régie.

**Captures** à 1440 et 375 px, à comparer à Q7, Q8 et Q9.

## 9. Hors de ce lot

- Vérifier en jeu la position des coureurs : impossible sans API du jeu, c'est le donneur qui regarde.
- Des points ou des pénalités par étape.
- Une carte du monde avec les coordonnées.
- Une variante « chasse libre » (tous les cachés d'une zone, dans l'ordre qu'on veut).
